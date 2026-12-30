<?php
/**
 * Automatic Trackie import.
 *
 * The portal fetches the Trackie member export on a schedule set by NSO Administrators (Members ›
 * Automatic Trackie import) and imports it on the server, the same way as Members › Import from Trackie
 * does in the browser: same matching, same season history, same rules for fields changed in the portal,
 * and new members get an account and an activation email (the email settings apply).
 *
 * Where the export comes from: an address (URL) that returns the member export as CSV, with the same
 * columns as Trackie's export, or as JSON (a list of rows). Trackie builds such feeds for clients on request.
 * The key or password for it is stored encrypted and is never sent back to a browser.
 *
 * The import rules below are a copy of TrackieImportModal in source/portal-app.jsx: change both together.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_Trackie_Sync {

	const HOOK    = 'bcp_trackie_sync';
	const OPT     = 'bcp_trackie_sync';        // settings
	const SECRET  = 'bcp_trackie_sync_secret'; // encrypted key or password
	const LOG     = 'bcp_trackie_sync_log';    // recent runs, newest first
	const LOCK    = 'bcp_trackie_sync_lock';
	const KEEP    = 20;                        // runs kept in the log

	/** How often, as NSO Administrators choose it. */
	public static function frequencies() {
		return array(
			'off'        => array( 'Off (import by hand only)', 0 ),
			'hourly'     => array( 'Every hour', HOUR_IN_SECONDS ),
			'bcp_6h'     => array( 'Every 6 hours', 6 * HOUR_IN_SECONDS ),
			'twicedaily' => array( 'Twice a day', 12 * HOUR_IN_SECONDS ),
			'daily'      => array( 'Once a day', DAY_IN_SECONDS ),
			'weekly'     => array( 'Once a week', WEEK_IN_SECONDS ),
		);
	}

	public static function defaults() {
		return array(
			'freq'        => 'off',
			'hour'        => 3,       // daily and weekly runs: hour of day, site time zone
			'weekday'     => 1,       // weekly runs: 0 Sunday … 6 Saturday
			'url'         => '',
			'auth'        => 'header', // none | header (an API key in a request header) | basic (user name and password)
			'header_name' => 'Authorization',
			'username'    => '',
			'create_new'  => 1,       // create accounts (and send activation emails) for new members
			'updated_at'  => '',
			'updated_by'  => '',
		);
	}

	public static function settings() {
		return wp_parse_args( get_option( self::OPT, array() ), self::defaults() );
	}

	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
		add_action( self::HOOK, array( __CLASS__, 'cron' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		// Keep the schedule in step with the settings (a host restore or a cron reset can drop it).
		$s = self::settings();
		if ( 'off' !== $s['freq'] && '' !== $s['url'] && ! wp_next_scheduled( self::HOOK ) ) {
			self::reschedule( $s );
		}
	}

	public static function schedules( $s ) {
		$s['bcp_6h'] = array( 'interval' => 6 * HOUR_IN_SECONDS, 'display' => 'Every 6 hours' );
		if ( ! isset( $s['weekly'] ) ) {
			$s['weekly'] = array( 'interval' => WEEK_IN_SECONDS, 'display' => 'Once Weekly' );
		}
		return $s;
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/** The first run time for these settings: daily and weekly runs at the chosen hour (and day), site time. */
	public static function first_run( $s, $now = null ) {
		$now = null === $now ? time() : $now;
		if ( ! in_array( $s['freq'], array( 'daily', 'weekly' ), true ) ) {
			return $now + 5 * MINUTE_IN_SECONDS;
		}
		$tz = wp_timezone();
		$d  = new DateTime( '@' . $now );
		$d->setTimezone( $tz );
		$d->setTime( max( 0, min( 23, (int) $s['hour'] ) ), 0, 0 );
		if ( 'weekly' === $s['freq'] ) {
			$want = max( 0, min( 6, (int) $s['weekday'] ) );
			$add  = ( $want - (int) $d->format( 'w' ) + 7 ) % 7;
			if ( $add ) {
				$d->modify( '+' . $add . ' days' );
			}
			if ( $d->getTimestamp() <= $now ) {
				$d->modify( '+7 days' );
			}
		} elseif ( $d->getTimestamp() <= $now ) {
			$d->modify( '+1 day' );
		}
		return $d->getTimestamp();
	}

	public static function reschedule( $s ) {
		wp_clear_scheduled_hook( self::HOOK );
		if ( 'off' === $s['freq'] || '' === $s['url'] || ! isset( self::frequencies()[ $s['freq'] ] ) ) {
			return;
		}
		wp_schedule_event( self::first_run( $s ), $s['freq'], self::HOOK );
	}

	/* ------------------------------------------------------------------ The secret */

	private static function cipher_key() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|bcp-trackie-sync', true );
	}

	public static function set_secret( $plain ) {
		if ( '' === $plain ) {
			delete_option( self::SECRET );
			return;
		}
		update_option( self::SECRET, self::seal( $plain ), false );
	}

	public static function get_secret() {
		return self::unseal( (string) get_option( self::SECRET, '' ) );
	}

	/** A key or password, encrypted for the options table. */
	public static function seal( $plain ) {
		if ( function_exists( 'openssl_encrypt' ) ) {
			$iv  = random_bytes( 12 );
			$tag = '';
			$ct  = openssl_encrypt( $plain, 'aes-256-gcm', self::cipher_key(), OPENSSL_RAW_DATA, $iv, $tag );
			if ( false !== $ct ) {
				return 'g1:' . base64_encode( $iv . $tag . $ct );
			}
		}
		return 'p0:' . base64_encode( $plain ); // no OpenSSL on this server
	}

	public static function unseal( $v ) {
		if ( 0 === strpos( $v, 'g1:' ) && function_exists( 'openssl_decrypt' ) ) {
			$raw = base64_decode( substr( $v, 3 ) );
			$out = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::cipher_key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
			return false === $out ? '' : $out;
		}
		return 0 === strpos( $v, 'p0:' ) ? (string) base64_decode( substr( $v, 3 ) ) : '';
	}

	/* ------------------------------------------------------------------ Fetching the export */

	/** A full https:// address (where it points is checked again when fetching: never this website's own network). */
	public static function valid_url( $url ) {
		return '' !== (string) $url && false !== filter_var( $url, FILTER_VALIDATE_URL ) && 0 === strpos( strtolower( $url ), 'https://' ) && '' !== (string) wp_parse_url( $url, PHP_URL_HOST );
	}

	/** @return array|WP_Error Rows (column => value, blank cells left out). */
	public static function fetch( $s ) {
		if ( ! self::valid_url( $s['url'] ) ) {
			return new WP_Error( 'bcp_url', 'The Trackie export address must be a full https:// address.' );
		}
		$headers = array( 'Accept' => 'text/csv, application/json;q=0.9, */*;q=0.5' );
		$secret  = self::get_secret();
		if ( 'header' === $s['auth'] && '' !== $secret ) {
			$name             = preg_replace( '/[^A-Za-z0-9\-_]/', '', $s['header_name'] );
			$headers[ $name ? $name : 'Authorization' ] = $secret;
		} elseif ( 'basic' === $s['auth'] ) {
			$headers['Authorization'] = 'Basic ' . base64_encode( $s['username'] . ':' . $secret );
		}
		$res = wp_safe_remote_get( $s['url'], array( 'timeout' => 120, 'headers' => $headers, 'redirection' => 3, 'user-agent' => 'Boxing Canada Portal/' . BCP_VERSION ) );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'bcp_fetch', 'Couldn’t reach Trackie: ' . $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 401 === $code || 403 === $code ) {
			return new WP_Error( 'bcp_auth', 'Trackie refused the key or password (HTTP ' . $code . '). Check the sign-in details.' );
		}
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'bcp_fetch', 'Trackie answered with an error (HTTP ' . $code . ').' );
		}
		$body = (string) wp_remote_retrieve_body( $res );
		$type = strtolower( (string) wp_remote_retrieve_header( $res, 'content-type' ) );
		return self::rows_from_body( $body, $type );
	}

	/** CSV or JSON from Trackie, as rows. */
	public static function rows_from_body( $body, $type = '' ) {
		$body = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $body );
		if ( ! function_exists( 'mb_check_encoding' ) || ! mb_check_encoding( $body, 'UTF-8' ) ) {
			$body = function_exists( 'mb_convert_encoding' ) ? mb_convert_encoding( $body, 'UTF-8', 'Windows-1252' ) : utf8_encode( $body );
		}
		$t = ltrim( $body );
		if ( false !== strpos( $type, 'json' ) || ( '' !== $t && ( '[' === $t[0] || '{' === $t[0] ) ) ) {
			$j = json_decode( $t, true );
			if ( is_array( $j ) && ! isset( $j[0] ) ) {
				foreach ( array( 'data', 'members', 'rows', 'results', 'items' ) as $k ) {
					if ( isset( $j[ $k ] ) && is_array( $j[ $k ] ) ) {
						$j = $j[ $k ];
						break;
					}
				}
			}
			if ( ! is_array( $j ) || ( $j && ! isset( $j[0] ) ) ) {
				return new WP_Error( 'bcp_format', 'Trackie’s answer isn’t a participant list.' );
			}
			$rows = array();
			foreach ( $j as $r ) {
				if ( ! is_array( $r ) ) {
					continue;
				}
				$o = array();
				foreach ( $r as $k => $v ) {
					$v = is_scalar( $v ) ? trim( (string) $v ) : '';
					if ( '' !== $v ) {
						$o[ strtoupper( trim( (string) $k ) ) ] = $v;
					}
				}
				$rows[] = $o;
			}
			if ( $rows && ! self::has_member_col( array_keys( call_user_func_array( 'array_merge', $rows ) ) ) ) {
				return new WP_Error( 'bcp_format', 'This doesn’t look like a Trackie participant export: the MEMBER # column is missing.' );
			}
			return $rows;
		}
		$all = self::parse_csv( $body );
		if ( count( $all ) < 1 || ! self::has_member_col( array_map( 'trim', $all[0] ) ) ) {
			return new WP_Error( 'bcp_format', 'This doesn’t look like a Trackie participant export: the MEMBER # column is missing.' );
		}
		$head = array_map( 'trim', $all[0] );
		$rows = array();
		for ( $i = 1, $n = count( $all ); $i < $n; $i++ ) {
			$o = array();
			foreach ( $head as $j => $h ) {
				$v = isset( $all[ $i ][ $j ] ) ? trim( $all[ $i ][ $j ] ) : '';
				if ( '' !== $v ) {
					$o[ $h ] = $v;
				}
			}
			$rows[] = $o;
		}
		return $rows;
	}

	private static function has_member_col( $cols ) {
		return in_array( 'MEMBER #', $cols, true );
	}

	/** Same rules as parseCsv in the portal app. */
	public static function parse_csv( $text ) {
		$rows = array();
		$row  = array();
		$cell = '';
		$q    = false;
		$len  = strlen( $text );
		for ( $i = 0; $i < $len; $i++ ) {
			$c = $text[ $i ];
			if ( $q ) {
				if ( '"' === $c ) {
					if ( $i + 1 < $len && '"' === $text[ $i + 1 ] ) {
						$cell .= '"';
						$i++;
					} else {
						$q = false;
					}
				} else {
					$cell .= $c;
				}
			} elseif ( '"' === $c ) {
				$q = true;
			} elseif ( ',' === $c ) {
				$row[] = $cell;
				$cell  = '';
			} elseif ( "\n" === $c || "\r" === $c ) {
				if ( "\r" === $c && $i + 1 < $len && "\n" === $text[ $i + 1 ] ) {
					$i++;
				}
				$row[]  = $cell;
				$rows[] = $row;
				$row    = array();
				$cell   = '';
			} else {
				$cell .= $c;
			}
		}
		if ( '' !== $cell || $row ) {
			$row[]  = $cell;
			$rows[] = $row;
		}
		return array_values(
			array_filter(
				$rows,
				function ( $r ) {
					foreach ( $r as $x ) {
						if ( '' !== trim( $x ) ) {
							return true;
						}
					}
					return false;
				}
			)
		);
	}

	/* ------------------------------------------------------------------ Helpers (same as the portal app) */

	const PROVINCES = array(
		'AB' => 'alberta', 'BC' => 'british columbia', 'MB' => 'manitoba', 'NB' => 'new brunswick', 'NL' => 'newfoundland and labrador',
		'NS' => 'nova scotia', 'NT' => 'northwest territories', 'NU' => 'nunavut', 'ON' => 'ontario', 'PE' => 'prince edward island',
		'QC' => 'québec', 'SK' => 'saskatchewan', 'YT' => 'yukon',
	);

	public static function prov_of( $r ) {
		$p = strtoupper( isset( $r['PTSO'] ) ? (string) $r['PTSO'] : '' );
		if ( isset( self::PROVINCES[ $p ] ) ) {
			return $p;
		}
		$n = function_exists( 'mb_strtolower' ) ? mb_strtolower( isset( $r['PROVINCE/TERRITORY/STATE'] ) ? (string) $r['PROVINCE/TERRITORY/STATE'] : '' ) : strtolower( isset( $r['PROVINCE/TERRITORY/STATE'] ) ? (string) $r['PROVINCE/TERRITORY/STATE'] : '' );
		$map = array_flip( self::PROVINCES ) + array( 'quebec' => 'QC', 'newfoundland' => 'NL' );
		return isset( $map[ $n ] ) ? $map[ $n ] : '';
	}

	public static function pd_name( $s ) {
		$s = (string) $s;
		if ( class_exists( 'Normalizer' ) ) {
			$s = (string) Normalizer::normalize( $s, Normalizer::FORM_D );
			$s = preg_replace( '/[\x{0300}-\x{036f}]/u', '', $s );
		} else {
			$s = remove_accents( $s );
		}
		$s = strtolower( $s );
		return trim( preg_replace( '/[^a-z]+/', ' ', $s ) );
	}

	public static function person_no_of( $member_no ) {
		$p = explode( '-', trim( (string) $member_no ) );
		$n = count( $p ) >= 6 ? $p[ count( $p ) - 2 ] : '';
		return preg_match( '/^\d{1,6}$/', $n ) ? ltrim( $n, '0' ) : '';
	}

	private static function g( $a, $k ) {
		return isset( $a[ $k ] ) ? (string) $a[ $k ] : '';
	}

	private static function trackie_of( $u ) {
		return isset( $u['trackie'] ) && is_array( $u['trackie'] ) ? $u['trackie'] : array();
	}

	private static function dob_key( $v ) {
		return substr( (string) $v, 0, 10 );
	}

	private static function name_dob_key( $first, $last, $dob ) {
		return '' !== self::dob_key( $dob ) ? self::pd_name( $first . ' ' . $last ) . '|' . self::dob_key( $dob ) : '';
	}

	private static function first_name_key( $v ) {
		$p = explode( ' ', self::pd_name( $v ) );
		return $p[0];
	}

	public static function same_person_as( $u, $r ) {
		$full = explode( ' ', self::g( $r, 'FULL NAME' ) );
		$fn   = self::first_name_key( '' !== self::g( $r, 'FIRST NAME' ) ? self::g( $r, 'FIRST NAME' ) : $full[0] );
		$dob  = self::dob_key( self::g( $r, 'DATE OF BIRTH' ) );
		if ( '' === $fn || '' === $dob ) {
			return true;
		}
		return self::first_name_key( self::g( $u, 'firstName' ) ) === $fn || self::dob_key( self::g( $u, 'dob' ) ) === $dob;
	}

	public static function season_of_row( $r ) {
		$y = substr( trim( self::g( $r, 'SEASON YEAR' ) ), 0, 4 );
		return preg_match( '/^\d{4}$/', $y ) ? $y : '';
	}

	private static function row_email( $r ) {
		$e = '' !== self::g( $r, 'INDIVIDUAL EMAIL' ) ? self::g( $r, 'INDIVIDUAL EMAIL' ) : self::g( $r, 'EMAIL' );
		return strtolower( trim( $e ) );
	}

	public static function legacy_season_key( $r ) {
		$m = trim( self::g( $r, 'MEMBER #' ) );
		return '' !== $m ? $m : self::row_email( $r );
	}

	public static function season_key( $r ) {
		$names = '' !== self::g( $r, 'FIRST NAME' ) || '' !== self::g( $r, 'LAST NAME' );
		$dob   = substr( self::g( $r, 'DATE OF BIRTH' ), 0, 10 );
		if ( '' !== $dob && $names ) {
			return 'n:' . self::pd_name( self::g( $r, 'FIRST NAME' ) . ' ' . self::g( $r, 'LAST NAME' ) ) . '|' . $dob;
		}
		$l = self::legacy_season_key( $r );
		if ( '' !== $l ) {
			return $l;
		}
		return $names ? 'n:' . self::pd_name( self::g( $r, 'FIRST NAME' ) . ' ' . self::g( $r, 'LAST NAME' ) ) . '|' : '';
	}

	/** Membership types in Trackie's MEMBERSHIP TYPE field ("Senior  Coach"). */
	public static function split_membership_types( $raw ) {
		$pats = array(
			array( 'Non-Competitive Sparring', 'non[\s-]*competitive(?:[\s-]*sparring)?' ),
			array( 'U13 (Junior A)', '(?:\bu-?13\b[\s(]*)?junior[\s-]*a\b\)?|\bu-?13\b' ),
			array( 'U15 (Junior B)', '(?:\bu-?15\b[\s(]*)?junior[\s-]*b\b\)?|\bu-?15\b' ),
			array( 'U17 (Junior C)', '(?:\bu-?17\b[\s(]*)?junior[\s-]*c\b\)?|\bu-?17\b' ),
			array( 'Recreational', 'recreational' ),
			array( 'Masters', 'masters?\b' ),
			array( 'Lifetime', 'lifetime' ),
			array( 'Senior', 'senior' ),
			array( 'U19 (Youth)', '(?:\bu-?19\b[\s(]*)?youth\)?|\bu-?19\b' ),
			array( 'Coach', 'coach(?:es)?\b' ),
			array( 'Official', 'officials?\b' ),
		);
		$out = array();
		foreach ( preg_split( '/\s{2,}|[,;|\n\r\/]+|\s+[+&]\s+|\s+and\s+/i', (string) $raw ) as $piece ) {
			$rest = trim( $piece );
			if ( '' === $rest ) {
				continue;
			}
			foreach ( $pats as $p ) {
				$re = '/' . $p[1] . '/i';
				if ( preg_match( $re, $rest ) ) {
					$out[] = $p[0];
					$rest  = preg_replace( $re, ' ', $rest );
				}
			}
			$rest = trim( preg_replace( '/^[\s\-–:()]+|[\s\-–:()]+$/u', '', preg_replace( '/\s+/', ' ', $rest ) ) );
			if ( '' !== $rest && preg_match( '/[a-z]/i', $rest ) && ! preg_match( '/^(members?|membership|type|and|&)(\s+(members?|membership|type))*$/i', $rest ) ) {
				$out[] = $rest;
			}
		}
		return array_values( array_unique( $out ) );
	}

	public static function roles_from( $type ) {
		$types   = self::split_membership_types( $type );
		$athlete = array( 'Senior', 'U19 (Youth)', 'U17 (Junior C)', 'U15 (Junior B)', 'U13 (Junior A)', 'Masters', 'Non-Competitive Sparring', 'Recreational' );
		$r       = array();
		if ( in_array( 'Coach', $types, true ) ) {
			$r[] = 'coach';
		}
		if ( in_array( 'Official', $types, true ) ) {
			$r[] = 'official';
		}
		if ( ! $r || array_intersect( $types, $athlete ) ) {
			$r[] = 'boxer';
		}
		return $r;
	}

	private static function roles_of( $u ) {
		$r = array_merge( array( self::g( $u, 'role' ) ), isset( $u['roles'] ) && is_array( $u['roles'] ) ? $u['roles'] : array() );
		return array_values( array_unique( array_filter( $r ) ) );
	}

	/* ------------------------------------------------------------------ Matching */

	private static function index_add( &$ix, $u ) {
		$id = $u['id'];
		$t  = self::trackie_of( $u );
		$m  = trim( self::g( $t, 'MEMBER #' ) );
		$pn = self::person_no_of( $m );
		$em = strtolower( self::g( $u, 'email' ) );
		$nd = self::name_dob_key( self::g( $u, 'firstName' ), self::g( $u, 'lastName' ), self::g( $u, 'dob' ) );
		if ( '' !== $m && ! isset( $ix['m'][ $m ] ) ) {
			$ix['m'][ $m ] = $id;
		}
		$no = self::g( $u, 'membershipId' );
		if ( '' !== $no ) {
			if ( ! isset( $ix['no'][ $no ] ) ) {
				$ix['no'][ $no ] = $id;
			}
			$ix['used'][ $no ] = true;
		}
		if ( '' !== $pn && ! isset( $ix['pn'][ $pn ] ) ) {
			$ix['pn'][ $pn ] = $id;
		}
		if ( '' !== $em ) {
			$ix['em'][ $em ][] = $id;
		}
		if ( '' !== $nd ) {
			$ix['nd'][ $nd ][] = $id;
		}
	}

	private static function index( $users ) {
		$ix = array( 'm' => array(), 'no' => array(), 'pn' => array(), 'em' => array(), 'nd' => array(), 'used' => array() );
		foreach ( $users as $u ) {
			if ( is_array( $u ) && isset( $u['id'] ) ) {
				self::index_add( $ix, $u );
			}
		}
		return $ix;
	}

	/** The portal member (id) a Trackie row belongs to, or null. Same order as findTrackieMember. */
	private static function find( $users, $r, $ix ) {
		$m     = trim( self::g( $r, 'MEMBER #' ) );
		$pn    = self::person_no_of( $m );
		$em    = self::row_email( $r );
		$other = function ( $id ) use ( $users, $pn ) {
			$u  = $users[ $id ];
			$tp = self::person_no_of( self::g( self::trackie_of( $u ), 'MEMBER #' ) );
			return '' !== $pn && '' !== $tp && $tp !== $pn && ! self::same_person_as( $u, self::trackie_of( $u ) );
		};
		if ( '' !== $m && isset( $ix['m'][ $m ] ) ) {
			return $ix['m'][ $m ];
		}
		if ( '' !== $pn ) {
			if ( isset( $ix['no'][ $pn ] ) ) {
				return $ix['no'][ $pn ];
			}
			if ( isset( $ix['pn'][ $pn ] ) ) {
				return $ix['pn'][ $pn ];
			}
		}
		$em_all = '' !== $em && isset( $ix['em'][ $em ] ) ? $ix['em'][ $em ] : array();
		foreach ( $em_all as $id ) {
			if ( ! $other( $id ) && self::same_person_as( $users[ $id ], $r ) ) {
				return $id;
			}
		}
		$nd     = self::name_dob_key( self::g( $r, 'FIRST NAME' ), self::g( $r, 'LAST NAME' ), self::g( $r, 'DATE OF BIRTH' ) );
		$nd_all = '' !== $nd && isset( $ix['nd'][ $nd ] ) ? $ix['nd'][ $nd ] : array();
		$hits   = count( $nd_all ) <= 5 ? array_values( array_filter( $nd_all, function ( $id ) use ( $other ) { return ! $other( $id ); } ) ) : array();
		return 1 === count( $hits ) ? $hits[0] : null;
	}

	/* ------------------------------------------------------------------ The import */

	/**
	 * Import Trackie rows as an NSO Administrator would (every province).
	 *
	 * @param array $rows    Rows from fetch() or rows_from_body().
	 * @param array $opts    create_new (bool), preview (bool: count only, change nothing), file (label for held fields).
	 * @return array Summary.
	 */
	public static function import( $rows, $opts = array() ) {
		$create  = ! isset( $opts['create_new'] ) || $opts['create_new'];
		$preview = ! empty( $opts['preview'] );
		$file    = isset( $opts['file'] ) ? (string) $opts['file'] : 'Automatic Trackie import';
		$ref     = BCP_Plugin::ref_date();
		$now     = gmdate( 'Y-m-d\TH:i:s\Z' );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 900 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$users = array();
		foreach ( BCP_Store::all( 's_users' ) as $id => $u ) {
			if ( is_array( $u ) && isset( $u['id'] ) ) {
				$users[ $u['id'] ] = $u;
			}
		}
		$sum = array( 'rows' => count( $rows ), 'matched' => 0, 'updated' => 0, 'unchanged' => 0, 'created' => 0, 'newSkipped' => 0, 'pastOnly' => 0, 'held' => 0, 'mismatched' => array(), 'separated' => array(), 'seasons' => 0 );

		if ( $preview ) {
			$ix = self::index( $users );
			foreach ( $rows as $r ) {
				if ( null !== self::find( $users, $r, $ix ) ) {
					$sum['matched']++;
				} else {
					$sum['newSkipped']++;
				}
			}
			return $sum;
		}

		$latest = '';
		foreach ( $users as $u ) {
			$y = self::season_of_row( self::trackie_of( $u ) );
			if ( $y > $latest ) {
				$latest = $y;
			}
		}

		// Season history: who held which membership in each season.
		$seasons = array();
		$sdirty  = array();
		foreach ( BCP_Store::all( 's_seasons' ) as $sid => $doc ) {
			if ( is_array( $doc ) && isset( $doc['year'] ) ) {
				$seasons[ (string) $doc['year'] ] = array( $sid, $doc );
			}
		}
		$seen = array();
		foreach ( $rows as $r ) {
			$y = self::season_of_row( $r );
			$k = self::season_key( $r );
			if ( '' === $y || '' === $k ) {
				continue;
			}
			if ( ! isset( $seasons[ $y ] ) ) {
				$seasons[ $y ] = array( 'season-' . $y, array( 'id' => 'season-' . $y, 'year' => $y, 'members' => array() ) );
			}
			$doc =& $seasons[ $y ][1];
			if ( ! isset( $doc['members'] ) || ! is_array( $doc['members'] ) ) {
				$doc['members'] = array();
			}
			$prev = isset( $seen[ $y . $k ] ) && isset( $doc['members'][ $k ] ) ? $doc['members'][ $k ] : null;
			$seen[ $y . $k ] = true;
			$mt   = self::g( $r, 'MEMBERSHIP TYPE' );
			if ( $prev && ! empty( $prev[0] ) && ! in_array( $mt, preg_split( '/\s{2,}/', (string) $prev[0] ), true ) ) {
				$type = $prev[0] . '  ' . $mt;
			} elseif ( $prev ) {
				$type = $prev[0];
			} else {
				$type = $mt;
			}
			$old = isset( $doc['members'][ $k ] ) ? $doc['members'][ $k ] : null;
			$lk  = self::legacy_season_key( $r );
			if ( 0 === strpos( $k, 'n:' ) && '' !== $lk && isset( $doc['members'][ $lk ] ) ) {
				unset( $doc['members'][ $lk ] );
			}
			$base = $prev ? $prev : ( $old ? $old : array() );
			$ids  = array_values( array_unique( array_filter( array_merge( explode( ' ', isset( $base[3] ) ? (string) $base[3] : '' ), array( trim( self::g( $r, 'MEMBER #' ) ) ) ) ) ) );
			$regs = array_values( array_filter( array( isset( $base[4] ) ? (string) $base[4] : '', substr( self::g( $r, 'REGISTRATION DATE' ), 0, 10 ) ), function ( $x ) { return (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $x ); } ) );
			sort( $regs );
			$gen  = strtoupper( self::g( $r, 'GENDER' ) );
			// The club, for each club's registrations by season: the first one this file names, else the one already kept.
			$club = '';
			foreach ( array( $prev && isset( $prev[5] ) ? $prev[5] : '', self::g( $r, 'CLUB NAME' ), $old && isset( $old[5] ) ? $old[5] : '' ) as $x ) {
				$club = '' === $club ? trim( (string) $x ) : $club;
			}
			$val  = array( $type, self::prov_of( $r ), 0 === strpos( $gen, 'F' ) ? 'F' : ( 0 === strpos( $gen, 'N' ) ? 'X' : 'M' ), implode( ' ', $ids ), $regs ? $regs[0] : '', $club );
			if ( $old !== $val ) {
				$doc['members'][ $k ] = $val;
				$sdirty[ $y ]         = true;
			}
			unset( $doc );
		}
		foreach ( array_keys( $sdirty ) as $y ) {
			$seasons[ $y ][1]['updatedAt'] = $now;
			BCP_Store::put( 's_seasons', BCP_Store::safe_id( $seasons[ $y ][0] ), $seasons[ $y ][1] );
			$sum['seasons']++;
		}
		unset( $seasons );

		$ix      = self::index( $users );
		$dirty   = array();
		$created = array();
		$order   = count( $users );
		foreach ( $rows as $r ) {
			$id = self::find( $users, $r, $ix );
			$u  = null === $id ? null : $users[ $id ];
			$ry = self::season_of_row( $r );
			$ex = substr( self::g( $r, 'NSO EXPIRY' ), 0, 10 );
			// A row for an older season than the member's record (an old export) is kept for history only.
			if ( $u && '' !== $ry && '' !== self::season_of_row( self::trackie_of( $u ) ) && $ry < self::season_of_row( self::trackie_of( $u ) ) ) {
				$sum['pastOnly']++;
				continue;
			}
			if ( ! $u && '' !== $ex && $ex < $ref ) { // a lapsed membership: no new account
				$sum['pastOnly']++;
				continue;
			}
			if ( ! $u && '' !== $ry && '' !== $latest && $ry < $latest && ! ( '' !== $ex && $ex >= $ref ) ) {
				$sum['pastOnly']++;
				continue;
			}
			$row_name = trim( self::g( $r, 'FIRST NAME' ) . ' ' . self::g( $r, 'LAST NAME' ) );
			$row_name = '' !== $row_name ? $row_name : self::g( $r, 'FULL NAME' );
			if ( $u && ! self::same_person_as( $u, $r ) && count( $sum['mismatched'] ) < 200 ) {
				$sum['mismatched'][] = array( 'id' => $u['id'], 'name' => trim( self::g( $u, 'firstName' ) . ' ' . self::g( $u, 'lastName' ) ), 'rowName' => $row_name, 'member' => self::g( $r, 'MEMBER #' ) );
			}
			if ( $u ) {
				$sum['matched']++;
				$before = wp_json_encode( $u );
				$edits  = isset( $u['trackieEdits'] ) && is_array( $u['trackieEdits'] ) ? $u['trackieEdits'] : array();
				$held   = isset( $u['trackieHeld'] ) && is_array( $u['trackieHeld'] ) ? $u['trackieHeld'] : array();
				$t      = self::trackie_of( $u );
				foreach ( $r as $k => $v ) {
					if ( isset( $edits[ $k ] ) ) {
						if ( self::g( $t, $k ) === $v ) { // Trackie now agrees
							unset( $edits[ $k ], $held[ $k ] );
							continue;
						}
						if ( isset( $edits[ $k ]['kept'] ) && $edits[ $k ]['kept'] === $v ) {
							continue; // already reviewed: keep the portal value
						}
						if ( ! isset( $held[ $k ]['trackie'] ) || $held[ $k ]['trackie'] !== $v ) {
							$held[ $k ] = array( 'trackie' => $v, 'at' => $now, 'file' => $file );
						}
						$sum['held']++;
						continue;
					}
					$t[ $k ] = $v;
				}
				$u['trackie'] = $t;
				if ( $edits ) {
					$u['trackieEdits'] = $edits;
				} else {
					unset( $u['trackieEdits'] );
				}
				if ( $held ) {
					$u['trackieHeld'] = $held;
				} else {
					unset( $u['trackieHeld'] );
				}
				if ( '' !== self::g( $r, 'NCCP #' ) && ! isset( $edits['NCCP #'] ) ) {
					$u['nccp'] = $r['NCCP #'];
				}
				if ( in_array( self::g( $u, 'role' ), array( 'boxer', 'coach', 'official' ), true ) ) {
					$all = array_values( array_unique( array_merge( self::roles_of( $u ), self::roles_from( self::g( $r, 'MEMBERSHIP TYPE' ) ) ) ) );
					if ( count( $all ) > 1 ) {
						$u['roles'] = $all;
					}
				}
				if ( 'former' === self::g( $u, 'status' ) && '' !== $ex && $ex >= $ref ) { // added for a boxing book, and registered again: now an account
					$u['status'] = 'invited';
					unset( $u['nonMember'] );
					foreach ( array( 'email' => self::row_email( $r ), 'dob' => substr( self::g( $r, 'DATE OF BIRTH' ), 0, 10 ), 'gender' => '' === self::g( $r, 'GENDER' ) ? '' : ( 'F' === self::g( $r, 'GENDER' ) ? 'F' : 'M' ), 'club' => self::g( $r, 'CLUB NAME' ), 'province' => self::prov_of( $r ) ) as $k => $v ) {
						$u[ $k ] = '' !== $v ? $v : self::g( $u, $k );
					}
					$created[ $id ] = true; // saved with the new ones, and welcomed like them
				}
				// Only records that changed are saved, so frequent runs stay quick and browsers fetch little.
				if ( wp_json_encode( $u ) !== $before ) {
					$u['trackieSyncedAt'] = $now;
					$users[ $id ]         = $u;
					$dirty[ $id ]         = true;
				} else {
					$sum['unchanged']++;
				}
				continue;
			}
			$em = self::row_email( $r );
			if ( '' !== $em && ! empty( $ix['em'][ $em ] ) && count( $sum['separated'] ) < 200 ) {
				$w                  = $users[ $ix['em'][ $em ][0] ];
				$sum['separated'][] = array( 'rowName' => $row_name, 'member' => self::g( $r, 'MEMBER #' ), 'with' => trim( self::g( $w, 'firstName' ) . ' ' . self::g( $w, 'lastName' ) ) );
			}
			if ( ! $create ) {
				$sum['newSkipped']++;
				continue;
			}
			$roles = self::roles_from( self::g( $r, 'MEMBERSHIP TYPE' ) );
			$prov  = self::prov_of( $r );
			$full  = explode( ' ', self::g( $r, 'FULL NAME' ) );
			$first = '' !== self::g( $r, 'FIRST NAME' ) ? self::g( $r, 'FIRST NAME' ) : ( '' !== $full[0] ? $full[0] : 'Member' );
			$nid   = 'u-' . strtolower( wp_generate_password( 8, false ) );
			while ( isset( $users[ $nid ] ) ) {
				$nid = 'u-' . strtolower( wp_generate_password( 8, false ) );
			}
			$nu = array(
				'id'                => $nid,
				'firstName'         => $first,
				'lastName'          => self::g( $r, 'LAST NAME' ),
				'role'              => $roles[0],
				'gender'            => 'F' === self::g( $r, 'GENDER' ) ? 'F' : 'M',
				'dob'               => substr( '' !== self::g( $r, 'DATE OF BIRTH' ) ? self::g( $r, 'DATE OF BIRTH' ) : '2000-01-01', 0, 10 ),
				'province'          => '' !== $prov ? $prov : 'ON',
				'email'             => self::g( $r, 'INDIVIDUAL EMAIL' ),
				'membershipId'      => '',
				'status'            => 'invited',
				'selectedCoachIds'  => array(),
				'club'              => self::g( $r, 'CLUB NAME' ),
				'nccp'              => self::g( $r, 'NCCP #' ),
				'trackie'           => $r,
				'trackieSyncedAt'   => $now,
				'certs'             => array(),
				'evaluatorPrograms' => array(),
				'_o'                => $order++,
			);
			if ( count( $roles ) > 1 ) {
				$nu['roles'] = $roles;
			}
			$nu             = BCP_Accounts::ensure_member_no( $nu ); // their Trackie person number when it's free
			$users[ $nid ]  = $nu;
			$created[ $nid ] = true;
			self::index_add( $ix, $nu );
			$sum['created']++;
		}

		foreach ( array_keys( $dirty ) as $id ) {
			if ( ! isset( $created[ $id ] ) ) {
				BCP_Store::put( 's_users', BCP_Store::safe_id( $id ), $users[ $id ] );
				$sum['updated']++;
			}
		}
		$joined = array();
		foreach ( array_keys( $created ) as $id ) {
			$nu = $users[ $id ];
			if ( '' !== $nu['email'] && is_email( $nu['email'] ) ) {
				self::send_welcome( $nu ); // saves the record with its activation code
				$joined[ strtolower( $nu['email'] ) ] = true;
			} else {
				BCP_Store::put( 's_users', BCP_Store::safe_id( $id ), $nu );
			}
		}
		if ( $joined ) {
			foreach ( BCP_Store::all( 's_interests' ) as $iid => $i ) {
				if ( is_array( $i ) && isset( $i['email'] ) && isset( $joined[ strtolower( (string) $i['email'] ) ] ) && 'joined' !== self::g( $i, 'status' ) ) {
					$i['status'] = 'joined';
					BCP_Store::put( 's_interests', $iid, $i );
				}
			}
		}
		return $sum;
	}

	/** The welcome email with an activation code, as the browser import sends it. */
	private static function send_welcome( $u ) {
		$code            = BCP_Accounts::new_code();
		$u['activation'] = array( 'code' => $code, 'createdAt' => gmdate( 'c' ), 'expiresAt' => gmdate( 'c', time() + 14 * DAY_IN_SECONDS ) );
		BCP_Store::put( 's_users', BCP_Store::safe_id( $u['id'] ), $u );
		$link = BCP_REST::portal_url() . '#activate-' . $code;
		$t    = self::trackie_of( $u );
		$lang = strtolower( '' !== self::g( $t, 'LANGUAGE' ) ? self::g( $t, 'LANGUAGE' ) : self::g( $t, 'PREFERRED LANGUAGE' ) );
		$fr   = 0 === strpos( $lang, 'fr' );
		$body = $fr
			? "Bonjour {$u['firstName']},\n\nVotre inscription à Boxe Canada est confirmée. Activez votre compte du portail pour voir votre livret de boxe, vos événements et vos documents.\n\nLien d’activation : $link\nOu allez au portail, choisissez « Activer mon compte » et entrez ce code : $code\n\nLe code expire dans 14 jours.\n\nBoxe Canada"
			: "Hi {$u['firstName']},\n\nYour Boxing Canada registration is confirmed. Activate your portal account to see your Record Book, events and documents.\n\nActivation link: $link\nOr go to the portal, choose “Activate my account” and enter this code: $code\n\nThe code expires in 14 days.\n\nBoxing Canada";
		BCP_REST::queue_mail( array( 'kind' => 'activation', 'to' => $u['email'], 'userId' => $u['id'], 'code' => $code, 'subject' => $fr ? 'Bienvenue à Boxe Canada : activez votre compte du portail' : 'Welcome to Boxing Canada: activate your portal account', 'body' => $body ) );
	}

	/* ------------------------------------------------------------------ Running */

	/** Scheduled run. */
	public static function cron() {
		self::run( 'schedule' );
	}

	/**
	 * Fetch and import once. Only one run at a time.
	 *
	 * @param string $trigger schedule | manual | test
	 * @return array The log entry.
	 */
	public static function run( $trigger = 'manual', $by = '' ) {
		$s     = self::settings();
		$entry = array( 'at' => gmdate( 'Y-m-d\TH:i:s\Z' ), 'trigger' => $trigger, 'by' => $by, 'ok' => false );
		$lock  = (int) get_option( self::LOCK, 0 );
		if ( $lock && $lock > time() - 30 * MINUTE_IN_SECONDS ) {
			$entry['error'] = 'An import was already running. This one was skipped.';
			return 'test' === $trigger ? $entry : self::log( $entry );
		}
		update_option( self::LOCK, time(), false );
		$t0 = microtime( true );
		try {
			$rows = self::fetch( $s );
			if ( is_wp_error( $rows ) ) {
				$entry['error'] = $rows->get_error_message();
			} else {
				$sum           = self::import( $rows, array( 'create_new' => (bool) $s['create_new'], 'preview' => 'test' === $trigger ) );
				$entry['ok']   = true;
				$entry['sum']  = $sum;
			}
		} catch ( Throwable $e ) {
			$entry['error'] = 'The import stopped with an error: ' . $e->getMessage();
		}
		delete_option( self::LOCK );
		$entry['secs'] = round( microtime( true ) - $t0, 1 );
		if ( 'test' === $trigger ) {
			return $entry;
		}
		return self::log( $entry );
	}

	private static function log( $entry ) {
		$log  = get_option( self::LOG, array() );
		$log  = is_array( $log ) ? $log : array();
		$last = $log ? $log[0] : null;
		// Keep the lists short in the log: counts are what the screen shows.
		if ( isset( $entry['sum'] ) ) {
			$entry['sum']['mismatchedList'] = array_slice( $entry['sum']['mismatched'], 0, 20 );
			$entry['sum']['separatedList']  = array_slice( $entry['sum']['separated'], 0, 20 );
			$entry['sum']['mismatched']     = count( $entry['sum']['mismatched'] );
			$entry['sum']['separated']      = count( $entry['sum']['separated'] );
		}
		array_unshift( $log, $entry );
		update_option( self::LOG, array_slice( $log, 0, self::KEEP ), false );
		// Tell NSO Administrators when it starts failing (once, not on every run).
		if ( ! $entry['ok'] && ( ! $last || ! empty( $last['ok'] ) ) && class_exists( 'BCP_REST' ) ) {
			BCP_REST::notify( 'role:nsoadmin', 'The automatic Trackie import failed: ' . ( isset( $entry['error'] ) ? $entry['error'] : 'unknown error' ) . ' Registered Participants › Automatic Trackie import has the details.', 'USERS' );
		}
		return $entry;
	}

	/* ------------------------------------------------------------------ REST (NSO Administrators only) */

	public static function routes() {
		$ns = BCP_REST::NS;
		register_rest_route( $ns, '/trackie-sync', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_get' ), 'permission_callback' => array( __CLASS__, 'allowed' ) ) );
		register_rest_route( $ns, '/trackie-sync', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_save' ), 'permission_callback' => array( __CLASS__, 'allowed' ) ) );
		register_rest_route( $ns, '/trackie-sync/run', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_run' ), 'permission_callback' => array( __CLASS__, 'allowed' ) ) );
	}

	public static function allowed() {
		$c = BCP_Access::context();
		if ( $c && 'nsoadmin' === $c['role'] ) {
			return true;
		}
		return new WP_Error( 'bcp_forbidden', 'Only Boxing Canada administrators can set up the automatic Trackie import.', array( 'status' => 403 ) );
	}

	public static function status() {
		$s    = self::settings();
		$next = wp_next_scheduled( self::HOOK );
		$out  = $s;
		$out['hasSecret']   = '' !== (string) get_option( self::SECRET, '' );
		$out['next']        = $next ? gmdate( 'Y-m-d\TH:i:s\Z', $next ) : '';
		$out['log']         = get_option( self::LOG, array() );
		$out['running']     = (int) get_option( self::LOCK, 0 ) > time() - 30 * MINUTE_IN_SECONDS;
		$out['frequencies'] = array_map( function ( $f ) { return $f[0]; }, self::frequencies() );
		$out['timezone']    = wp_timezone_string();
		$out['cronOff']     = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		return $out;
	}

	public static function rest_get() {
		return self::status();
	}

	public static function rest_save( WP_REST_Request $req ) {
		$s   = self::settings();
		$in  = (array) $req->get_json_params();
		$c   = BCP_Access::context();
		$frq = isset( $in['freq'] ) ? (string) $in['freq'] : $s['freq'];
		if ( ! isset( self::frequencies()[ $frq ] ) ) {
			return new WP_Error( 'bcp_freq', 'Choose how often to import.', array( 'status' => 400 ) );
		}
		$url = isset( $in['url'] ) ? trim( (string) $in['url'] ) : $s['url'];
		if ( '' !== $url && ! self::valid_url( $url ) ) {
			return new WP_Error( 'bcp_url', 'Enter the full https:// address Trackie gave you for the participant export.', array( 'status' => 400 ) );
		}
		if ( 'off' !== $frq && '' === $url ) {
			return new WP_Error( 'bcp_url', 'Enter the address of the Trackie participant export before turning on the schedule.', array( 'status' => 400 ) );
		}
		$auth = isset( $in['auth'] ) && in_array( $in['auth'], array( 'none', 'header', 'basic' ), true ) ? $in['auth'] : $s['auth'];
		$new  = array(
			'freq'        => $frq,
			'hour'        => isset( $in['hour'] ) ? max( 0, min( 23, (int) $in['hour'] ) ) : $s['hour'],
			'weekday'     => isset( $in['weekday'] ) ? max( 0, min( 6, (int) $in['weekday'] ) ) : $s['weekday'],
			'url'         => esc_url_raw( $url ),
			'auth'        => $auth,
			'header_name' => isset( $in['header_name'] ) ? preg_replace( '/[^A-Za-z0-9\-_]/', '', (string) $in['header_name'] ) : $s['header_name'],
			'username'    => isset( $in['username'] ) ? sanitize_text_field( (string) $in['username'] ) : $s['username'],
			'create_new'  => isset( $in['create_new'] ) ? ( $in['create_new'] ? 1 : 0 ) : $s['create_new'],
			'updated_at'  => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'updated_by'  => $c && isset( $c['id'] ) ? $c['id'] : '',
		);
		if ( '' === $new['header_name'] ) {
			$new['header_name'] = 'Authorization';
		}
		update_option( self::OPT, $new, false );
		if ( isset( $in['secret'] ) && '' !== (string) $in['secret'] ) {
			self::set_secret( (string) $in['secret'] );
		}
		if ( ! empty( $in['clearSecret'] ) || 'none' === $auth ) {
			self::set_secret( '' );
		}
		self::reschedule( $new );
		return self::status();
	}

	public static function rest_run( WP_REST_Request $req ) {
		$c    = BCP_Access::context();
		$test = (bool) $req->get_param( 'test' );
		$e    = self::run( $test ? 'test' : 'manual', $c && isset( $c['id'] ) ? $c['id'] : '' );
		return array( 'entry' => $e, 'status' => self::status() );
	}
}
