<?php
/**
 * The bridge to Judging practice (the Competitions plugin, BTM_Remote). Its training videos are bouts that are already
 * on YouTube, each with the time every round starts and ends in the video, every judge's scores and the warnings.
 * Athlete Review reads them for three things: the list of bouts an analysis can be asked for, the request itself
 * (which goes to the bout-analysis repository as a queue item), and the judges' scores on a bout's page.
 * Nothing is written to Judging practice. Without the Competitions plugin all of this is simply absent.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCAR_Judging {

	/** "Red v Blue", or the one name there is. */
	private static function who( $v ) {
		return implode( ' v ', array_filter( array( trim( $v['red'] ), trim( $v['blue'] ) ), 'strlen' ) );
	}

	private static function table() {
		global $wpdb;
		return class_exists( 'BTM_Remote' ) && method_exists( 'BTM_Remote', 'vt' ) ? BTM_Remote::vt() : $wpdb->prefix . 'btm_training_videos';
	}

	public static function available() {
		global $wpdb;
		$t = self::table();
		return (bool) apply_filters( 'bcar_judging_available', $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t );
	}

	/** One training video as Athlete Review uses it, or null when it has no YouTube video or no round times. */
	private static function shape( $row ) {
		$d  = json_decode( (string) $row['data'], true );
		$d  = is_array( $d ) ? $d : array();
		$yt = BCAR_Store::yt_id( isset( $d['yt'] ) && is_string( $d['yt'] ) ? $d['yt'] : '' );
		$rs = array();
		foreach ( isset( $d['rounds'] ) && is_array( $d['rounds'] ) ? array_values( $d['rounds'] ) : array() as $i => $r ) {
			if ( ! is_array( $r ) || ! isset( $r['end'] ) || ! is_numeric( $r['end'] ) ) {
				continue;
			}
			// older videos have only each round's end: the first round then starts where the video was set to start
			$start = isset( $r['start'] ) && is_numeric( $r['start'] ) ? (float) $r['start'] : ( 0 === $i && isset( $d['start'] ) && is_numeric( $d['start'] ) ? (float) $d['start'] : null );
			$rs[]  = array( 'start' => $start, 'end' => (float) $r['end'] );
		}
		if ( ! $yt || ! $rs ) {
			return null;
		}
		$n   = max( 1, min( 5, (int) ( $d['judges'] ?? 1 ) ) );
		$ref = array();
		for ( $p = 1; $p <= $n; $p++ ) {
			foreach ( $rs as $i => $unused ) {
				$x = $d['ref'][ $p ][ $i + 1 ] ?? ( $d['ref'][ (string) $p ][ (string) ( $i + 1 ) ] ?? null );
				if ( is_array( $x ) && isset( $x['red'], $x['blue'] ) ) {
					$ref[ $p ][ $i + 1 ] = array( 'red' => (int) $x['red'], 'blue' => (int) $x['blue'] );
				}
			}
		}
		$warn = array();
		foreach ( isset( $d['warnings'] ) && is_array( $d['warnings'] ) ? $d['warnings'] : array() as $w ) {
			if ( is_array( $w ) && isset( $w['round'], $w['corner'] ) && in_array( $w['corner'], array( 'red', 'blue' ), true ) ) {
				$warn[] = array( 'round' => (int) $w['round'], 'corner' => $w['corner'] );
			}
		}
		$from = null !== $rs[0]['start'] ? $rs[0]['start'] : 0.0;
		return array(
			'id'        => (int) $row['id'],
			'title'     => (string) $row['title'],
			'published' => ! empty( $row['published'] ),
			'yt'        => $yt,
			'red'       => isset( $d['red'] ) && is_string( $d['red'] ) ? $d['red'] : '',
			'blue'      => isset( $d['blue'] ) && is_string( $d['blue'] ) ? $d['blue'] : '',
			'age'       => isset( $d['age'] ) && is_string( $d['age'] ) ? $d['age'] : '',
			'kind'      => isset( $d['kind'] ) && is_string( $d['kind'] ) ? $d['kind'] : '',
			'rounds'    => $rs,
			'span'      => array( $from, $rs[ count( $rs ) - 1 ]['end'] ),
			'judges'    => $n,
			'ref'       => $ref,
			'warnings'  => $warn,
			// one YouTube video can hold a whole day of bouts, so a bout is named by its video and the second it starts at
			'tag'       => 'bout-' . $yt . '-' . (int) floor( $from ),
		);
	}

	/** Every training video that can be analysed, in the library's own order. */
	public static function videos() {
		global $wpdb;
		if ( ! self::available() ) {
			return array();
		}
		$rows = $wpdb->get_results( 'SELECT id, title, data, published FROM ' . self::table() . ' ORDER BY sort ASC, id DESC LIMIT 2000', ARRAY_A ); // phpcs:ignore
		return array_values( array_filter( array_map( array( __CLASS__, 'shape' ), (array) $rows ) ) );
	}

	public static function video( $id ) {
		global $wpdb;
		if ( ! self::available() ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, title, data, published FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
		return $row ? self::shape( $row ) : null;
	}

	/**
	 * The training video of an analysed bout: the one with its tag, else the one in the same YouTube video whose rounds
	 * overlap the bout's (a video that holds one bout only needs no overlap).
	 */
	public static function for_bout( $b ) {
		$yt = (string) $b['source_video'];
		if ( '' === $yt ) {
			return null;
		}
		$same = array();
		foreach ( self::videos() as $v ) {
			if ( $v['tag'] === $b['tag'] ) {
				return $v;
			}
			if ( $v['yt'] === $yt ) {
				$same[] = $v;
			}
		}
		$tl = isset( $b['data']['timeline'] ) && is_array( $b['data']['timeline'] ) ? array_values( $b['data']['timeline'] ) : array();
		$a  = $tl && isset( $tl[0]['video_start_s'] ) ? (float) $tl[0]['video_start_s'] : null;
		$z  = $tl && isset( $tl[ count( $tl ) - 1 ]['video_end_s'] ) ? (float) $tl[ count( $tl ) - 1 ]['video_end_s'] : null;
		foreach ( $same as $v ) {
			if ( null !== $a && null !== $z && $v['span'][0] < $z && $v['span'][1] > $a ) {
				return $v;
			}
		}
		return 1 === count( $same ) && ( null === $a || null === $z ) ? $same[0] : null;
	}

	/** Each judge's total over the rounds, with a point off for every warning, as on the official card. */
	public static function totals( $v ) {
		$off = array();
		foreach ( $v['warnings'] as $w ) {
			$off[ $w['round'] ][ $w['corner'] ] = ( $off[ $w['round'] ][ $w['corner'] ] ?? 0 ) + 1;
		}
		$out = array();
		foreach ( $v['ref'] as $p => $rounds ) {
			$t = array( 'red' => 0, 'blue' => 0 );
			foreach ( $rounds as $r => $x ) {
				$t['red']  += $x['red'] - ( $off[ $r ]['red'] ?? 0 );
				$t['blue'] += $x['blue'] - ( $off[ $r ]['blue'] ?? 0 );
			}
			$out[ $p ] = $t;
		}
		return $out;
	}

	/* ------------------------------------------------ asking for an analysis */

	/** The requests made from here: tag => array( number, url, at ). Kept until the bout arrives. */
	public static function queue() {
		$q = get_option( 'bcar_queue' );
		return is_array( $q ) ? $q : array();
	}

	/** Puts a training video in the analysis queue: an issue labelled "queue" in the repository, with everything the agent needs. */
	public static function request( $id ) {
		$v = self::video( (int) $id );
		if ( ! $v ) {
			return new WP_Error( 'gone', BCAR_Text::t( 'This video is not in Judging practice any more, or it has no YouTube link and round times.' ), array( 'status' => 404 ) );
		}
		$q = self::queue();
		if ( isset( $q[ $v['tag'] ] ) ) {
			return new WP_Error( 'twice', BCAR_Text::t( 'An analysis of this bout was already asked for.' ), array( 'status' => 409 ) );
		}
		if ( BCAR_Store::by_tag( $v['tag'], false ) || BCAR_Store::by_tag( 'bout-' . $v['yt'], false ) ) {
			return new WP_Error( 'done', BCAR_Text::t( 'This bout is already analysed.' ), array( 'status' => 409 ) );
		}
		$ask = array(
			'tag'              => $v['tag'],
			'source'           => 'judging-practice',
			'judging_video_id' => $v['id'],
			'youtube_id'       => $v['yt'],
			'title'            => $v['title'],
			'red'              => $v['red'],
			'blue'             => $v['blue'],
			'age'              => $v['age'],
			'kind'             => $v['kind'],
			'rounds'           => $v['rounds'],
			'judges'           => $v['judges'],
			'scores'           => $v['ref'],
			'warnings'         => $v['warnings'],
		);
		$who  = self::who( $v );
		$body = "Requested from Ring (Athlete Review, Judging practice video {$v['id']}).\n\n"
			. '- Video: https://youtu.be/' . $v['yt'] . '?t=' . (int) floor( $v['span'][0] ) . "\n"
			. '- Bout: ' . $v['title'] . ( $who ? ' (' . $who . ')' : '' ) . "\n"
			. '- Rounds: ' . count( $v['rounds'] ) . ', from ' . BCAR_View::clock( $v['span'][0] ) . ' to ' . BCAR_View::clock( $v['span'][1] ) . " of the video\n\n"
			. "For the analysis agent:\n\n```json\n" . wp_json_encode( $ask, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n```\n";
		$res  = BCAR_Source::issue( 'Analyse: ' . $v['title'], $body );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$q[ $v['tag'] ] = array( 'number' => (int) $res['number'], 'url' => esc_url_raw( (string) $res['url'] ), 'at' => gmdate( 'Y-m-d\TH:i:s\Z' ) );
		update_option( 'bcar_queue', $q, false );
		BCAR_Store::log( 'Analysis asked for: ' . $v['title'] . ' (' . $v['tag'] . ', queue item ' . (int) $res['number'] . ').' );
		return $v;
	}

	/** For the manage page: the training videos, each with where its analysis stands. */
	public static function listing() {
		if ( ! self::available() ) {
			return null;
		}
		$q    = self::queue();
		$have = array();
		foreach ( BCAR_Store::all( true ) as $b ) {
			$have[ $b['tag'] ] = 1;
		}
		$out = array();
		foreach ( self::videos() as $v ) {
			// analysed under its own tag, or as a whole video of one bout (analyses made before there was this list)
			$open  = isset( $have[ $v['tag'] ] ) ? $v['tag'] : ( isset( $have[ 'bout-' . $v['yt'] ] ) ? 'bout-' . $v['yt'] : '' );
			$state = $open ? 'analysed' : ( isset( $q[ $v['tag'] ] ) ? 'asked' : '' );
			$out[] = array(
				'id'        => $v['id'],
				'title'     => $v['title'],
				'who'       => self::who( $v ),
				'published' => $v['published'],
				'yt'        => $v['yt'],
				'at'        => (int) floor( $v['span'][0] ),
				'rounds'    => count( $v['rounds'] ),
				'tag'       => $open ? $open : $v['tag'],
				'state'     => $state,
				'asked'     => 'asked' === $state ? $q[ $v['tag'] ] : null,
			);
		}
		// a request is forgotten once its bout has arrived
		$left = array_diff_key( $q, $have );
		if ( count( $left ) !== count( $q ) ) {
			update_option( 'bcar_queue', $left, false );
		}
		return $out;
	}
}
