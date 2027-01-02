<?php
/**
 * What the plugin keeps: its settings, and one row for each analysed bout (the bout's details and its whole
 * bout-data.json, as the bout-analysis repository publishes it). The videos themselves stay on YouTube.
 * What people tag on a bout is kept by class-bcar-tags.php (the punches) and class-bcar-referee.php (the referee), in
 * tables of their own.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCAR_Store {

	const TAG = '/^bout-[A-Za-z0-9_-]{5,40}$/';   // bout-<YouTube video ID>, as the repository names its folders
	const SURE  = '"ring_ft_source":"confirmed"';   // in a bout's data: the analysis was told the size of the ring by a person
	const MOVES = '"movement":{';   // how a bout's data holds the positions (wp_json_encode writes no spaces)

	public static function t() {
		global $wpdb;
		return $wpdb->prefix . 'bcar_bouts';
	}

	public static function install() {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		global $wpdb;
		$c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::t() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			tag varchar(60) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'shown',
			title varchar(250) NOT NULL DEFAULT '',
			event varchar(250) NOT NULL DEFAULT '',
			red varchar(190) NOT NULL DEFAULT '',
			blue varchar(190) NOT NULL DEFAULT '',
			referee varchar(190) NOT NULL DEFAULT '',
			result varchar(190) NOT NULL DEFAULT '',
			source_video varchar(20) NOT NULL DEFAULT '',
			animation_video varchar(20) NOT NULL DEFAULT '',
			animation_by varchar(20) NOT NULL DEFAULT '',
			animation_timeline varchar(20) NOT NULL DEFAULT '',
			analysed varchar(20) NOT NULL DEFAULT '',
			data_sha varchar(80) NOT NULL DEFAULT '',
			ring_ft varchar(8) NOT NULL DEFAULT '',
			data longtext NOT NULL,
			imported_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY tag (tag)
		) $c;" );
		BCAR_Tags::install();
		BCAR_Referee::install();
		if ( false === get_option( 'bcar_settings' ) ) {
			add_option( 'bcar_settings', array(), '', 'no' );   // holds the GitHub token: never loaded with every page
		}
		if ( false === get_option( 'bcar_log' ) ) {
			add_option( 'bcar_log', array(), '', 'no' );
		}
		update_option( 'bcar_db_version', BCAR_DB_VERSION );
	}

	public static function maybe_upgrade() {
		if ( BCAR_DB_VERSION !== get_option( 'bcar_db_version' ) ) {
			self::install();
		}
	}

	/* ------------------------------------------------ settings */

	public static function settings() {
		$s = get_option( 'bcar_settings' );
		$s = is_array( $s ) ? $s : array();
		return array(
			'repo'    => isset( $s['repo'] ) && is_string( $s['repo'] ) && '' !== $s['repo'] ? $s['repo'] : 'BoxingCanadaAdmin/bout-analysis',
			'token'   => isset( $s['token'] ) && is_string( $s['token'] ) ? $s['token'] : '',
			'auto'    => ! isset( $s['auto'] ) || ! empty( $s['auto'] ),
			'open_to' => isset( $s['open_to'] ) && 'signed_in' === $s['open_to'] ? 'signed_in' : 'listed',
			'viewers' => isset( $s['viewers'] ) && is_array( $s['viewers'] ) ? array_values( array_filter( $s['viewers'], 'is_string' ) ) : array(),
			'referees' => isset( $s['referees'] ) && is_array( $s['referees'] ) ? array_values( array_filter( $s['referees'], 'is_string' ) ) : array(),   // who tags the referee
		);
	}

	/** Saves what the manage page sends. The token changes only when a new one is typed, or when it is removed on purpose. */
	public static function save_settings( $in ) {
		$s = self::settings();
		if ( isset( $in['repo'] ) ) {
			$repo = trim( (string) $in['repo'] );
			$repo = preg_replace( '#^https?://github\.com/#i', '', $repo );
			$repo = preg_replace( '#(\.git|/)$#', '', $repo );
			if ( ! preg_match( '#^[A-Za-z0-9_.-]{1,100}/[A-Za-z0-9_.-]{1,100}$#', $repo ) ) {
				return new WP_Error( 'repo', BCAR_Text::t( 'Write the repository as owner/name, for example BoxingCanadaAdmin/bout-analysis.' ), array( 'status' => 400 ) );
			}
			$s['repo'] = $repo;
		}
		if ( ! empty( $in['clear_token'] ) ) {
			$s['token'] = '';
		} elseif ( isset( $in['token'] ) && '' !== trim( (string) $in['token'] ) ) {
			$token = trim( (string) $in['token'] );
			if ( ! preg_match( '/^[A-Za-z0-9_\-\.]{20,255}$/', $token ) ) {
				return new WP_Error( 'token', BCAR_Text::t( 'That doesn’t look like a GitHub token. Paste the whole token, with nothing before or after it.' ), array( 'status' => 400 ) );
			}
			$s['token'] = $token;
		}
		if ( isset( $in['auto'] ) ) {
			$s['auto'] = (bool) $in['auto'];
		}
		if ( isset( $in['open_to'] ) ) {
			$s['open_to'] = 'signed_in' === $in['open_to'] ? 'signed_in' : 'listed';
		}
		foreach ( array( 'viewers', 'referees' ) as $who ) {
			if ( ! isset( $in[ $who ] ) ) {
				continue;
			}
			$list = is_array( $in[ $who ] ) ? $in[ $who ] : preg_split( '/[\s,;]+/', (string) $in[ $who ] );
			$ok   = array();
			foreach ( (array) $list as $e ) {
				$e = strtolower( sanitize_email( (string) $e ) );
				if ( $e && is_email( $e ) ) {
					$ok[ $e ] = 1;
				}
			}
			$s[ $who ] = array_slice( array_keys( $ok ), 0, 500 );
		}
		update_option( 'bcar_settings', $s, false );
		BCAR_Source::schedule();
		return $s;
	}

	public static function log( $line = null ) {
		$log = get_option( 'bcar_log' );
		$log = is_array( $log ) ? $log : array();
		if ( null !== $line ) {
			$log[] = array( 'at' => gmdate( 'Y-m-d\TH:i:s\Z' ), 'line' => wp_strip_all_tags( (string) $line ) );
			$log   = array_slice( $log, -30 );
			update_option( 'bcar_log', $log, false );
		}
		return $log;
	}

	/* ------------------------------------------------ bouts */

	/** A YouTube video ID from an ID or from any of YouTube's addresses; '' when it is neither. */
	public static function yt_id( $s ) {
		$s = trim( (string) $s );
		if ( preg_match( '/^[A-Za-z0-9_-]{11}$/', $s ) ) {
			return $s;
		}
		if ( preg_match( '#^https?://(?:www\.|m\.)?(?:youtube\.com|youtube-nocookie\.com)/(?:watch\?(?:[^\#]*&)?v=|embed/|shorts/|live/|v/)([A-Za-z0-9_-]{11})(?:[?&\#/]|$)#', $s, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '#^https?://youtu\.be/([A-Za-z0-9_-]{11})(?:[?&\#/]|$)#', $s, $m ) ) {
			return $m[1];
		}
		return '';
	}

	private static function row( $r, $with_data = false ) {
		if ( ! $r ) {
			return null;
		}
		$out = array();
		foreach ( array( 'tag', 'status', 'title', 'event', 'red', 'blue', 'referee', 'result', 'source_video', 'animation_video', 'animation_by', 'animation_timeline', 'analysed', 'data_sha', 'imported_at' ) as $k ) {
			$out[ $k ] = (string) $r[ $k ];
		}
		// the ring map is drawn live from the positions in the data, so the bout needs no animation on YouTube
		$out['live'] = isset( $r['live'] ) ? (bool) $r['live'] : false !== strpos( (string) $r['data'], self::MOVES );
		// the ring: the size confirmed here comes before the one the analysis used (class-bcar-ring.php)
		$used = isset( $r['ring_at'] ) ? (string) $r['ring_at'] : ( preg_match( '/"ring_ft":([\d.]{1,6})/', (string) $r['data'], $m ) ? $m[1] : '' );
		$used = (float) $used > 5 ? (float) $used : (float) BCAR_Ring::USUAL;
		$here = BCAR_Ring::size( $r['ring_ft'] ?? '' );
		$out['ring'] = array(
			'ft'   => $here ? (float) $here : $used,
			'used' => $used,
			'sure' => $here || ( isset( $r['ring_ok'] ) ? (bool) $r['ring_ok'] : false !== strpos( (string) $r['data'], self::SURE ) ),
		);
		if ( $with_data ) {
			$d           = json_decode( (string) $r['data'], true );
			$out['data'] = BCAR_Ring::scale( is_array( $d ) ? $d : array(), $out['ring']['ft'] );
		}
		return $out;
	}

	/** Every bout, newest analysis first, without its data. */
	public static function all( $hidden_too = false ) {
		global $wpdb;
		$cols = 'tag, status, title, event, red, blue, referee, result, source_video, animation_video, animation_by, animation_timeline, analysed, data_sha, ring_ft, imported_at';
		$cols .= ", INSTR( data, '" . self::MOVES . "' ) > 0 AS live";
		$cols .= ", INSTR( data, '" . self::SURE . "' ) > 0 AS ring_ok, CASE WHEN INSTR( data, '\"ring_ft\":' ) > 0 THEN SUBSTR( data, INSTR( data, '\"ring_ft\":' ) + 10, 6 ) ELSE '' END AS ring_at";
		$rows = $wpdb->get_results( "SELECT $cols FROM " . self::t() . ( $hidden_too ? '' : " WHERE status = 'shown'" ) . ' ORDER BY analysed DESC, id DESC', ARRAY_A ); // phpcs:ignore
		return array_map( array( __CLASS__, 'row' ), (array) $rows );
	}

	public static function by_tag( $tag, $with_data = true ) {
		global $wpdb;
		if ( ! is_string( $tag ) || ! preg_match( self::TAG, $tag ) ) {
			return null;
		}
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE tag = %s', $tag ), ARRAY_A ); // phpcs:ignore
		// the database may compare without regard to capitals; YouTube IDs do differ by them
		return $r && $r['tag'] === $tag ? self::row( $r, $with_data ) : null;
	}

	/** What to offer for a ring nobody confirmed: the size last confirmed for a bout of the same event, or the one the analysis used. */
	public static function ring_guess( $b ) {
		foreach ( '' !== $b['event'] ? self::all( true ) : array() as $x ) {
			if ( $x['tag'] !== $b['tag'] && $x['event'] === $b['event'] && $x['ring']['sure'] ) {
				return array( 'ft' => $x['ring']['ft'], 'event' => true );
			}
		}
		return array( 'ft' => $b['ring']['ft'], 'event' => false );
	}

	/** Adds or refreshes a bout from the repository. An animation link typed here by hand, and the ring's size, are kept. */
	public static function put( $tag, $f, $data_json ) {
		global $wpdb;
		$old = self::by_tag( $tag, false );
		$row = array(
			'title'              => mb_substr( sanitize_text_field( $f['title'] ?? '' ), 0, 250 ),
			'event'              => mb_substr( sanitize_text_field( $f['event'] ?? '' ), 0, 250 ),
			'red'                => mb_substr( sanitize_text_field( $f['red'] ?? '' ), 0, 190 ),
			'blue'               => mb_substr( sanitize_text_field( $f['blue'] ?? '' ), 0, 190 ),
			'referee'            => mb_substr( sanitize_text_field( $f['referee'] ?? '' ), 0, 190 ),
			'result'             => mb_substr( sanitize_text_field( $f['result'] ?? '' ), 0, 190 ),
			'source_video'       => self::yt_id( $f['source_video'] ?? '' ),
			'animation_timeline' => 'rounds' === ( $f['animation_timeline'] ?? '' ) ? 'rounds' : 'source',
			'analysed'           => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $f['analysed'] ?? '' ) ) ? $f['analysed'] : '',
			'data_sha'           => mb_substr( preg_replace( '/[^A-Za-z0-9:_-]/', '', (string) ( $f['data_sha'] ?? '' ) ), 0, 80 ),
			'data'               => $data_json,
			'imported_at'        => gmdate( 'Y-m-d H:i:s' ),
		);
		$anim = self::yt_id( $f['animation_video'] ?? '' );
		if ( $anim && ( ! $old || 'manual' !== $old['animation_by'] ) ) {
			$row['animation_video'] = $anim;
			$row['animation_by']    = 'import';
		}
		if ( $old ) {
			return false !== $wpdb->update( self::t(), $row, array( 'tag' => $tag ) ) ? 'updated' : 'failed';
		}
		return $wpdb->insert( self::t(), $row + array( 'tag' => $tag, 'status' => 'shown', 'animation_video' => '', 'animation_by' => '' ) ) ? 'added' : 'failed';
	}

	/** What a manager changes on a bout: the animation's YouTube link, the size of the ring, and whether the bout shows. */
	public static function change( $tag, $in ) {
		global $wpdb;
		$old = self::by_tag( $tag, false );
		if ( ! $old ) {
			return new WP_Error( 'gone', BCAR_Text::t( 'This bout doesn’t exist.' ), array( 'status' => 404 ) );
		}
		$set = array();
		if ( isset( $in['animation'] ) ) {
			$raw = trim( (string) $in['animation'] );
			$id  = self::yt_id( $raw );
			if ( '' !== $raw && ! $id ) {
				return new WP_Error( 'link', BCAR_Text::t( 'That doesn’t look like a YouTube link. Paste the video’s address, for example https://youtu.be/abcdefghijk.' ), array( 'status' => 400 ) );
			}
			if ( $id && $id === $old['source_video'] ) {
				return new WP_Error( 'same', BCAR_Text::t( 'That is the bout video itself. Paste the link of the animation.' ), array( 'status' => 400 ) );
			}
			$set['animation_video'] = $id;
			$set['animation_by']    = $id ? 'manual' : '';
		}
		if ( isset( $in['ring_ft'] ) ) {
			$ft = BCAR_Ring::size( $in['ring_ft'] );
			if ( ! $ft ) {
				return new WP_Error( 'ring', BCAR_Text::t( 'Write the size of the ring in feet, from {a} to {b}.', array( 'a' => BCAR_Ring::MIN, 'b' => BCAR_Ring::MAX ) ), array( 'status' => 400 ) );
			}
			$set['ring_ft'] = (string) $ft;
		}
		if ( isset( $in['status'] ) ) {
			$set['status'] = 'hidden' === $in['status'] ? 'hidden' : 'shown';
		}
		if ( $set ) {
			$wpdb->update( self::t(), $set, array( 'tag' => $tag ) );
		}
		return self::by_tag( $tag, false );
	}
}
