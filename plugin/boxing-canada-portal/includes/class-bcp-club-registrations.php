<?php
/**
 * My Club: a club's registrations by season and by week, for the people who run it (its manager and its named contacts).
 *
 * They don't hold the season records, so the server counts here and sends only numbers, no names. The rules are those of
 * clubSeasons() and clubWeeks() in the portal's code, which Boxing Canada and the PTSOs use: the same club however it is
 * typed (club_key), and a province's season only when it can be relied on. tests/club_registrations_test.py compares the two.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_Club_Registrations {

	const FIRST_SEASON = 2025; // earlier Trackie exports weren't imported with the club
	const WEEKS        = 53;

	/** Registered participants in each province by Boxing Canada's Membership Report (REPORT_SEASONS in the portal's code). */
	const REPORT = array(
		'AB' => array( 2025 => 1002, 2026 => 1165 ),
		'BC' => array( 2025 => 1257, 2026 => 1422 ),
		'MB' => array( 2025 => 391, 2026 => 424 ),
		'NB' => array( 2025 => 224, 2026 => 195 ),
		'NL' => array( 2025 => 91, 2026 => 62 ),
		'NS' => array( 2025 => 472, 2026 => 466 ),
		'NT' => array( 2026 => 1 ),
		'ON' => array( 2025 => 3997, 2026 => 4259 ),
		'PE' => array( 2026 => 1 ),
		'QC' => array( 2025 => 2365, 2026 => 2476 ),
		'SK' => array( 2025 => 394, 2026 => 359 ),
		'YT' => array( 2025 => 2, 2026 => 1 ),
	);

	public static function init() {
		add_action(
			'rest_api_init',
			function () {
				register_rest_route( 'bcp/v1', '/club-registrations', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_mine' ), 'permission_callback' => '__return_true' ) );
			}
		);
	}

	public static function rest_mine() {
		$c      = BCP_Access::context();
		$hidden = BCP_REST::hidden_tabs();
		$clubs  = self::clubs_of( $c );
		if ( ! $clubs || in_array( 'MYCLUB', isset( $hidden[ $c['role'] ] ) ? $hidden[ $c['role'] ] : array(), true ) ) {
			return new WP_Error( 'bcp_club_registrations', 'These numbers are for the people who run the club.', array( 'status' => 403 ) );
		}
		$day   = BCP_Plugin::ref_date();
		$cache = 'bcp_clubreg_' . md5( wp_json_encode( array( $clubs, $day, get_option( 'bcp_seasons_rev', '' ) ) ) );
		$out   = get_transient( $cache );
		if ( ! is_array( $out ) ) {
			$out = self::count( $clubs, $day );
			set_transient( $cache, $out, 15 * MINUTE_IN_SECONDS );
		}
		return array( 'clubs' => $out );
	}

	/** The clubs this person runs: [ name, province, keys ]. A manager's club counts even when it isn't in the club list. */
	private static function clubs_of( $c ) {
		$out = array();
		if ( empty( $c['doc'] ) || BCP_Access::is_admin( $c ) ) {
			return $out;
		}
		$all = BCP_Store::all( 's_clubs' );
		foreach ( $c['clubIds'] as $id ) {
			$club = isset( $all[ $id ] ) ? $all[ $id ] : array();
			if ( empty( $club['name'] ) || empty( $club['province'] ) || ! empty( $club['deleted'] ) ) {
				continue;
			}
			$aka   = isset( $club['aka'] ) && is_array( $club['aka'] ) ? $club['aka'] : array();
			$out[] = array( 'name' => (string) $club['name'], 'province' => (string) $club['province'], 'keys' => self::keys( array_merge( array( $club['name'] ), $aka ) ) );
		}
		if ( $c['club'] && $c['province'] ) {
			$k = self::club_key( $c['club'] );
			foreach ( $out as $o ) {
				if ( $o['province'] === $c['province'] && in_array( $k, $o['keys'], true ) ) {
					return $out;
				}
			}
			array_unshift( $out, array( 'name' => (string) $c['club'], 'province' => (string) $c['province'], 'keys' => self::keys( array( $c['club'] ) ) ) );
		}
		return $out;
	}

	private static function keys( $names ) {
		return array_values( array_unique( array_filter( array_map( array( __CLASS__, 'club_key' ), $names ), 'strlen' ) ) );
	}

	/** clubKey() in the portal's code. */
	public static function club_key( $n ) {
		$w = str_replace( array( '&', '’', "'", '.' ), array( ' and ', ' ', ' ', '' ), (string) $n );
		$w = strtolower( remove_accents( $w ) );
		$w = preg_replace( '/[^a-z0-9]+/', ' ', $w );
		$w = trim( preg_replace( '/\b(boxe|boxing)\b/', 'boxing', $w ) );
		$k = trim( preg_replace( '/\s+/', ' ', preg_replace( '/\b(club|the|de|du|la|le|l|d|inc|ltd|ltee)\b/', ' ', $w ) ) );
		$k = preg_replace( '/(.) boxing$|^boxing (.)/', '$1$2', $k, 1 );
		return '' !== $k ? $k : $w;
	}

	/** weekOfSeason() in the portal's code: 1 to 53, or 0 without a date. */
	public static function week_of( $year, $date ) {
		$date = substr( (string) $date, 0, 10 );
		$t    = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? strtotime( $date . 'T00:00:00Z' ) : false;
		if ( false === $t ) {
			return 0;
		}
		return min( self::WEEKS, max( 1, (int) floor( ( $t - gmmktime( 0, 0, 0, 9, 1, $year - 1 ) ) / DAY_IN_SECONDS / 7 ) + 1 ) );
	}

	/** seasonMembers() in the portal's code, for some provinces: key => [ types, province, date, club or null when it isn't known ]. */
	private static function people( $year, $provinces, $users ) {
		$out     = array();
		$entries = array();
		BCP_Store::each(
			's_seasons',
			function ( $id, $doc ) use ( &$entries, $year ) {
				if ( isset( $doc['year'] ) && (string) $doc['year'] === (string) $year && ! empty( $doc['members'] ) && is_array( $doc['members'] ) ) {
					$entries = $doc['members'];
				}
			},
			1
		);
		$covered = array();
		foreach ( $entries as $k => $v ) {
			if ( 0 === strpos( (string) $k, 'n:' ) ) {
				foreach ( explode( ' ', isset( $v[3] ) ? (string) $v[3] : '' ) as $m ) {
					$covered[ BCP_Trackie_Sync::person_no_of( $m ) ] = true;
				}
			}
		}
		unset( $covered[''] );
		foreach ( $entries as $k => $v ) {
			$k = (string) $k;
			if ( 0 !== strpos( $k, 'n:' ) && isset( $covered[ BCP_Trackie_Sync::person_no_of( $k ) ] ) ) {
				continue;
			}
			$out[ $k ] = array( isset( $v[0] ) ? $v[0] : '', isset( $v[1] ) ? $v[1] : '', isset( $v[4] ) ? $v[4] : '', count( $v ) > 5 ? (string) $v[5] : null );
		}
		foreach ( isset( $users[ $year ] ) ? $users[ $year ] : array() as $u ) {
			unset( $out[ $u['old'] ] );
			if ( ! isset( $out[ $u['key'] ] ) || $u['in'] ) {
				$out[ $u['key'] ] = $u['row'];
			}
		}
		return array_filter( $out, function ( $p ) use ( $provinces ) { return $p && in_array( $p[1], $provinces, true ); } );
	}

	private static function count( $clubs, $day ) {
		$cur   = (int) substr( $day, 0, 4 ) + ( substr( $day, 5, 5 ) >= '09-01' ? 1 : 0 );
		$provs = array_values( array_unique( wp_list_pluck( $clubs, 'province' ) ) );
		// the people whose record in the portal is for one of the seasons
		$users = array();
		BCP_Store::each(
			's_users',
			function ( $id, $u ) use ( &$users, $cur ) {
				$t = isset( $u['trackie'] ) && is_array( $u['trackie'] ) ? $u['trackie'] : array();
				$y = (int) BCP_Trackie_Sync::season_of_row( $t );
				if ( $y < self::FIRST_SEASON || $y > $cur ) {
					return;
				}
				$g     = function ( $k ) use ( $t ) { return isset( $t[ $k ] ) ? (string) $t[ $k ] : ''; };
				$types = BCP_Cards::split_types( $g( 'MEMBERSHIP TYPE' ) );
				if ( ! $types ) { // ROLE_TYPE_FALLBACK in the portal's code
					$types = array( 'boxer' => 'Athlete (type not recorded)', 'coach' => 'Coach', 'official' => 'Official', 'medical' => 'Medical Official' );
					$types = array( isset( $u['role'], $types[ $u['role'] ] ) ? $types[ $u['role'] ] : 'Other' );
				}
				$key = BCP_Trackie_Sync::season_key( $t );
				$users[ $y ][] = array(
					'key' => $key ? $key : (string) $id,
					'old' => BCP_Trackie_Sync::legacy_season_key( $t ),
					'in'  => isset( $u['status'] ) && in_array( $u['status'], array( 'approved', 'invited' ), true ),
					// administrators aren't counted, but still stand in for their entry in the season
					'row' => isset( $u['role'] ) && in_array( $u['role'], BCP_Access::ADMIN_ROLES, true ) ? false : array( $types, isset( $u['province'] ) ? $u['province'] : '', $g( 'REGISTRATION DATE' ), '' !== $g( 'CLUB NAME' ) ? $g( 'CLUB NAME' ) : ( isset( $u['club'] ) ? (string) $u['club'] : '' ) ),
				);
			}
		);
		$out = array_map( function ( $c ) { return array( 'name' => $c['name'], 'province' => $c['province'], 'seasons' => array(), 'missing' => array() ); }, $clubs );
		for ( $year = self::FIRST_SEASON; $year <= $cur; $year++ ) {
			$n     = array_fill_keys( $provs, 0 );
			$known = $n;
			$list  = array();
			foreach ( self::people( $year, $provs, $users ) as $p ) {
				$n[ $p[1] ]++;
				if ( null !== $p[3] ) {
					$known[ $p[1] ]++;
					$list[ $p[1] . '|' . self::club_key( $p[3] ) ][] = $p;
				}
			}
			foreach ( $clubs as $i => $c ) {
				$pr   = $c['province'];
				$want = isset( self::REPORT[ $pr ][ $year ] ) ? self::REPORT[ $pr ][ $year ] : 0;
				if ( ! $n[ $pr ] || $known[ $pr ] < $n[ $pr ] * 0.9 || $n[ $pr ] < $want * 0.85 ) {
					if ( $year < $cur && ( $n[ $pr ] || $want ) ) {
						$out[ $i ]['missing'][] = $year;
					}
					continue;
				}
				$row = array( 'year' => $year, 'people' => 0, 'types' => array(), 'soFar' => $year === $cur );
				foreach ( array( 'regs', 'ppl' ) as $k ) {
					$row[ $k ] = array( 'weekly' => array_fill( 0, self::WEEKS, 0 ), 'undated' => 0 );
				}
				foreach ( $c['keys'] as $k ) {
					foreach ( isset( $list[ $pr . '|' . $k ] ) ? $list[ $pr . '|' . $k ] : array() as $p ) {
						$types = is_array( $p[0] ) ? $p[0] : BCP_Cards::split_types( $p[0] );
						$types = $types ? $types : array( 'Athlete (type not recorded)' );
						$w     = self::week_of( $year, $p[2] );
						$row['people']++;
						foreach ( $types as $t ) {
							$row['types'][ $t ] = isset( $row['types'][ $t ] ) ? $row['types'][ $t ] + 1 : 1;
						}
						foreach ( array( 'regs' => count( $types ), 'ppl' => 1 ) as $kind => $x ) {
							if ( $w ) {
								$row[ $kind ]['weekly'][ $w - 1 ] += $x;
							} else {
								$row[ $kind ]['undated'] += $x;
							}
						}
					}
				}
				$row['types']           = (object) $row['types'];
				$out[ $i ]['seasons'][] = $row;
			}
		}
		return $out;
	}
}
