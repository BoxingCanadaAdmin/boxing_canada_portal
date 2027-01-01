<?php
/**
 * Where the bouts come from: the private bout-analysis repository on GitHub, read with a token that is kept in the
 * settings. bouts/index.json lists the analysed bouts; each has a folder bouts/<tag>/ with bout-data.json and report.pdf.
 * The import runs every hour and on request, and only reads. The one thing ever written is a request for an analysis (issue()).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCAR_Source {

	const HOOK     = 'bcar_import';
	const LOCK     = 'bcar_import_lock';
	const MAX_DATA = 5242880;   // a bout-data.json is about 0.2 MB

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/** The hourly import is on while there is a token and the settings ask for it. */
	public static function schedule() {
		$s    = BCAR_Store::settings();
		$want = $s['auto'] && '' !== $s['token'];
		$next = wp_next_scheduled( self::HOOK );
		if ( $want && ! $next ) {
			wp_schedule_event( time() + 300, 'hourly', self::HOOK );
		} elseif ( ! $want && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	public static function run() {
		self::import();
	}

	private static function api() {
		return untrailingslashit( (string) apply_filters( 'bcar_github_api', 'https://api.github.com' ) );
	}

	/** One file of the repository, as it is. Returns its text, or a WP_Error that says in plain words what went wrong. */
	private static function file( $path, $timeout = 20 ) {
		$s = BCAR_Store::settings();
		if ( '' === $s['token'] ) {
			return new WP_Error( 'token', BCAR_Text::t( 'There is no GitHub token yet. Paste one under Connection.' ) );
		}
		$res = wp_remote_get( self::api() . '/repos/' . $s['repo'] . '/contents/' . str_replace( '%2F', '/', rawurlencode( $path ) ), array(
			'timeout'             => $timeout,
			'redirection'         => 0,   // the token is never carried to another address
			'limit_response_size' => self::MAX_DATA + 1,
			'headers'             => array(
				'Authorization'        => 'Bearer ' . $s['token'],
				'Accept'               => 'application/vnd.github.raw+json',
				'X-GitHub-Api-Version' => '2022-11-28',
				'User-Agent'           => 'BoxingCanadaAthleteReview/' . BCAR_VERSION,
			),
		) );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'net', BCAR_Text::t( 'GitHub could not be reached: {why}', array( 'why' => $res->get_error_message() ) ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 === $code ) {
			return (string) wp_remote_retrieve_body( $res );
		}
		if ( 401 === $code ) {
			return new WP_Error( 'http', BCAR_Text::t( 'GitHub refused the token (401). It may have expired: make a new one and paste it under Connection.' ) );
		}
		if ( 403 === $code || 429 === $code ) {
			return new WP_Error( 'http', BCAR_Text::t( 'GitHub refused the request ({code}). The token may not be allowed to read this repository, or GitHub’s hourly limit was reached.', array( 'code' => $code ) ) );
		}
		if ( 404 === $code ) {
			return new WP_Error( 'http', BCAR_Text::t( 'GitHub can’t find {path} in {repo} (404). A private repository answers the same when the token can’t read it.', array( 'path' => $path, 'repo' => $s['repo'] ) ) );
		}
		return new WP_Error( 'http', BCAR_Text::t( 'GitHub answered {code} for {path}.', array( 'code' => $code, 'path' => $path ) ) );
	}

	/**
	 * Brings in every bout of the index that is new or has changed. Returns what it did:
	 * array( 'ok' => bool, 'added' => n, 'updated' => n, 'same' => n, 'errors' => array of lines ).
	 */
	public static function import( $again = false ) {
		$out = array( 'ok' => false, 'added' => 0, 'updated' => 0, 'same' => 0, 'errors' => array() );
		if ( get_transient( self::LOCK ) ) {
			$out['errors'][] = BCAR_Text::t( 'An import is already running. Try again in a minute.' );
			return $out;
		}
		set_transient( self::LOCK, 1, 120 );
		$body = self::file( 'bouts/index.json' );
		if ( is_wp_error( $body ) ) {
			$out['errors'][] = $body->get_error_message();
		} else {
			$index = json_decode( $body, true );
			if ( ! is_array( $index ) || ( $index && array_keys( $index ) !== range( 0, count( $index ) - 1 ) ) ) {
				$out['errors'][] = BCAR_Text::t( 'bouts/index.json is not the list that was expected.' );
			} else {
				$out['ok'] = true;
				foreach ( $index as $e ) {
					$tag = is_array( $e ) && isset( $e['tag'] ) && is_string( $e['tag'] ) ? $e['tag'] : '';
					if ( ! preg_match( BCAR_Store::TAG, $tag ) ) {
						continue;
					}
					$sha = isset( $e['data_sha256'] ) && is_string( $e['data_sha256'] ) ? $e['data_sha256'] : 'analysed:' . ( isset( $e['analysed'] ) && is_string( $e['analysed'] ) ? $e['analysed'] : '' );
					$old = BCAR_Store::by_tag( $tag, false );
					$f   = array(
						'title'              => $e['title'] ?? '',
						'event'              => $e['event'] ?? '',
						'red'                => $e['red'] ?? '',
						'blue'               => $e['blue'] ?? '',
						'referee'            => $e['referee'] ?? '',
						'result'             => $e['result'] ?? '',
						'source_video'       => $e['source_video_id'] ?? '',
						'animation_video'    => $e['animation_video_id'] ?? '',
						'animation_timeline' => $e['animation_timeline'] ?? '',
						'analysed'           => $e['analysed'] ?? '',
						'data_sha'           => $sha,
					);
					foreach ( $f as $k => $v ) {
						$f[ $k ] = is_scalar( $v ) ? (string) $v : '';
					}
					if ( $old && ! $again && $old['data_sha'] === $sha ) {
						// the analysis is the one we have: only a new animation link is worth a fetch
						$anim = BCAR_Store::yt_id( $f['animation_video'] );
						if ( ! $anim || $anim === $old['animation_video'] || 'manual' === $old['animation_by'] ) {
							++$out['same'];
							continue;
						}
					}
					$data = self::file( 'bouts/' . $tag . '/bout-data.json', 30 );
					if ( is_wp_error( $data ) ) {
						$out['errors'][] = $tag . ': ' . $data->get_error_message();
						continue;
					}
					$d = strlen( $data ) <= self::MAX_DATA ? json_decode( $data, true ) : null;
					if ( ! is_array( $d ) || ! isset( $d['timeline'] ) || ! is_array( $d['timeline'] ) ) {
						$out['errors'][] = BCAR_Text::t( '{tag}: its bout-data.json could not be read.', array( 'tag' => $tag ) );
						continue;
					}
					$did = BCAR_Store::put( $tag, $f, wp_json_encode( $d ) );
					if ( 'failed' === $did ) {
						$out['errors'][] = BCAR_Text::t( '{tag}: could not be saved.', array( 'tag' => $tag ) );
					} else {
						++$out[ $did ];
					}
				}
			}
		}
		delete_transient( self::LOCK );
		$line = $out['ok']
			? BCAR_Text::t( 'Import: {a} new, {u} updated, {s} unchanged.', array( 'a' => $out['added'], 'u' => $out['updated'], 's' => $out['same'] ) )
			: BCAR_Text::t( 'The import did not work.' );
		BCAR_Store::log( $line . ( $out['errors'] ? ' ' . implode( ' ', array_slice( $out['errors'], 0, 3 ) ) : '' ) );
		update_option( 'bcar_last_import', array( 'at' => gmdate( 'Y-m-d\TH:i:s\Z' ), 'ok' => $out['ok'] && ! $out['errors'] ), false );
		return $out;
	}

	/**
	 * Adds a queue item for the analysis agent: an issue labelled "queue". The one thing this plugin writes to the
	 * repository, and only when someone who manages Athlete Review asks for an analysis. Needs a token with
	 * Issues: Read and write. Returns array( 'number', 'url' ) or a WP_Error in plain words.
	 */
	public static function issue( $title, $body ) {
		$s = BCAR_Store::settings();
		if ( '' === $s['token'] ) {
			return new WP_Error( 'token', BCAR_Text::t( 'There is no GitHub token yet. Paste one under Connection.' ), array( 'status' => 400 ) );
		}
		$res = wp_remote_post( self::api() . '/repos/' . $s['repo'] . '/issues', array(
			'timeout'     => 20,
			'redirection' => 0,
			'headers'     => array(
				'Authorization'        => 'Bearer ' . $s['token'],
				'Accept'               => 'application/vnd.github+json',
				'Content-Type'         => 'application/json',
				'X-GitHub-Api-Version' => '2022-11-28',
				'User-Agent'           => 'BoxingCanadaAthleteReview/' . BCAR_VERSION,
			),
			'body'        => wp_json_encode( array( 'title' => mb_substr( (string) $title, 0, 240 ), 'body' => (string) $body, 'labels' => array( 'queue' ) ) ),
		) );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'net', BCAR_Text::t( 'GitHub could not be reached: {why}', array( 'why' => $res->get_error_message() ) ), array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$j    = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 201 === $code && is_array( $j ) && isset( $j['number'] ) ) {
			return array( 'number' => (int) $j['number'], 'url' => isset( $j['html_url'] ) ? (string) $j['html_url'] : '' );
		}
		if ( 401 === $code ) {
			return new WP_Error( 'http', BCAR_Text::t( 'GitHub refused the token (401). It may have expired: make a new one and paste it under Connection.' ), array( 'status' => 502 ) );
		}
		if ( 403 === $code || 404 === $code ) {
			return new WP_Error( 'http', BCAR_Text::t( 'GitHub did not accept the request ({code}). To ask for analyses, the token also needs “Issues: Read and write” on {repo}. Change the token’s permissions on GitHub, or make a new one, then try again.', array( 'code' => $code, 'repo' => $s['repo'] ) ), array( 'status' => 502 ) );
		}
		return new WP_Error( 'http', BCAR_Text::t( 'GitHub answered {code} for {path}.', array( 'code' => $code, 'path' => 'issues' ) ), array( 'status' => 502 ) );
	}

	/** The bout's PDF report, straight from the repository. */
	public static function report( $tag ) {
		return self::file( 'bouts/' . $tag . '/report.pdf', 30 );
	}
}
