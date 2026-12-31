<?php
/**
 * Bout Finder: coaches look for bouts and sparring for the boxers they coach.
 *
 * - A coach posts a request for one of their own boxers (s_boutRequests): the weights the boxer can compete at, what it
 *   is for, where they can travel and until when. Other coaches can read the open requests.
 * - The server pairs requests that fit each other (fits()) and keeps each pair as a match (s_boutMatches) that both
 *   coaches see and answer. Only when both accept does each get the contact details the other chose to share.
 * - After the bout, each coach rates how reliable the other was. A rating counts once both have rated, or RELEASE_DAYS
 *   after it was given, so nobody rates in reply to a rating. Coaches only see the totals; Boxing Canada sees who
 *   rated whom, with the notes, and can take a rating away.
 * - PTSO Administrators read the requests and ratings that involve a coach or a boxer of their province. They change nothing.
 * - Boxers under 18 are shown to other coaches without their name until both coaches have accepted.
 *
 * Nothing here travels with the portal's other records (BCP_Access refuses both collections): these requests give each
 * person only what they may see.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_Bout_Finder {

	const REQUESTS     = 's_boutRequests';
	const MATCHES      = 's_boutMatches';
	const PURPOSES     = array( 'competition', 'sparring', 'training' );
	const LEVELS       = array( 'low' => 1, 'some' => 2, 'high' => 3 );
	const REASONS      = array( 'noshow', 'weight', 'late', 'cancelled', 'other' );
	const PROVINCES    = array( 'AB', 'BC', 'MB', 'NB', 'NL', 'NS', 'NT', 'NU', 'ON', 'PE', 'QC', 'SK', 'YT' );
	const MIN_KG       = 25;
	const MAX_KG       = 200;
	const MAX_DAYS     = 180;   // how far ahead a request can stay open
	const MAX_OPEN     = 40;    // open requests of one coach
	const RELEASE_DAYS = 14;

	public static function init() {
		add_action(
			'rest_api_init',
			function () {
				$r = function ( $path, $methods, $cb ) {
					register_rest_route( 'bcp/v1', '/bout-finder' . $path, array( 'methods' => $methods, 'callback' => array( __CLASS__, $cb ), 'permission_callback' => '__return_true' ) );
				};
				$r( '', 'GET', 'rest_state' );
				$r( '/request', 'POST', 'rest_save' );
				$r( '/request/(?P<id>[a-z0-9-]+)/status', 'POST', 'rest_status' );
				$r( '/request/(?P<id>[a-z0-9-]+)/record', 'GET', 'rest_record' );
				$r( '/match/(?P<id>[a-z0-9-]+)/answer', 'POST', 'rest_answer' );
				$r( '/match/(?P<id>[a-z0-9-]+)/date', 'POST', 'rest_date' );
				$r( '/match/(?P<id>[a-z0-9-]+)/rate', 'POST', 'rest_rate' );
				$r( '/match/(?P<id>[a-z0-9-]+)/remove-rating', 'POST', 'rest_remove_rating' );
			}
		);
		add_action( 'bcp_daily', array( __CLASS__, 'remind' ) );
		add_action( 'bcp_after_write', array( __CLASS__, 'follow_merge' ), 10, 4 );
	}

	/* ------------------------------------------------------------------ Who */

	private static function err( $msg, $status = 400 ) {
		return new WP_Error( 'bcp_bout_finder', $msg, array( 'status' => $status ) );
	}

	/** The person asking, or an error: NSO Administrators, and coaches and PTSO Administrators whose section is on (Sections by type of access). */
	private static function who( $coach_only = false ) {
		$c = BCP_Access::context();
		if ( 'nsoadmin' === $c['role'] && ! $coach_only ) {
			return $c;
		}
		$hidden = BCP_REST::hidden_tabs();
		if ( 'ptso' === $c['role'] && ! $coach_only && $c['province'] && ! in_array( 'BOUTS', $hidden['ptso'], true ) ) {
			return $c;
		}
		if ( 'coach' !== $c['role'] || in_array( 'BOUTS', $hidden['coach'], true ) ) {
			return self::err( 'The Bout Finder is for coaches.', 403 );
		}
		return $c;
	}

	/** Does a request, or one side of a match, involve this PTSO: its coach or its boxer is from the province? */
	private static function involves( $side, $province ) {
		foreach ( array( 'coachId', 'boxerId' ) as $k ) {
			$u = self::person( $side[ $k ] );
			if ( is_array( $u ) && isset( $u['province'] ) && $u['province'] === $province ) {
				return true;
			}
		}
		return false;
	}

	private static $people = array();

	private static function person( $id ) {
		$sid = BCP_Store::safe_id( $id );
		if ( ! array_key_exists( $sid, self::$people ) ) {
			self::$people[ $sid ] = BCP_Store::get( 's_users', $sid );
		}
		return self::$people[ $sid ];
	}

	private static function name( $u ) {
		return is_array( $u ) ? trim( $u['firstName'] . ' ' . $u['lastName'] ) : '';
	}

	private static function coaches( $coach_id, $boxer ) {
		return is_array( $boxer ) && BCP_Access::has_role( $boxer, 'boxer' ) && 'approved' === $boxer['status']
			&& in_array( $coach_id, (array) ( isset( $boxer['selectedCoachIds'] ) ? $boxer['selectedCoachIds'] : array() ), true );
	}

	/** Can this request still be matched? It ends by its date, when it is closed, and when the coach no longer coaches the boxer. */
	private static function live( $r ) {
		if ( ! is_array( $r ) || 'open' !== $r['status'] || $r['until'] < BCP_Plugin::ref_date() ) {
			return false;
		}
		$coach = self::person( $r['coachId'] );
		return is_array( $coach ) && 'approved' === $coach['status'] && BCP_Access::has_role( $coach, 'coach' ) && self::coaches( $r['coachId'], self::person( $r['boxerId'] ) );
	}

	/* ------------------------------------------------------------------ What fits */

	private static function dob( $u ) {
		return isset( $u['dob'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}/', (string) $u['dob'] ) ? substr( $u['dob'], 0, 10 ) : '';
	}

	/** Age in the competition year, the rule for age groups (AGE_GROUPS in portal-app.jsx). */
	private static function comp_age( $u ) {
		return (int) substr( BCP_Plugin::ref_date(), 0, 4 ) - (int) substr( self::dob( $u ), 0, 4 );
	}

	private static function age( $u ) {
		return (int) date_diff( date_create( self::dob( $u ) ), date_create( BCP_Plugin::ref_date() ) )->y;
	}

	private static function group( $u ) {
		$a = self::comp_age( $u );
		return $a < 15 ? 'U15' : ( $a < 17 ? 'U17' : ( $a < 19 ? 'U19' : ( $a <= 40 ? 'Elite' : 'Masters' ) ) );
	}

	/** Two boxers who may box each other: same gender and age group; under 15, no more than two years apart. */
	private static function same_class( $a, $b ) {
		return ! empty( $a['gender'] ) && ! empty( $b['gender'] ) && $a['gender'] === $b['gender'] && self::dob( $a ) && self::dob( $b ) && self::group( $a ) === self::group( $b )
			&& ( 'U15' !== self::group( $a ) || abs( self::comp_age( $a ) - self::comp_age( $b ) ) <= 2 );
	}

	private static function overlap( $a, $b ) {
		return array(
			'min'       => max( $a['min'], $b['min'] ),
			'max'       => min( $a['max'], $b['max'] ),
			'purposes'  => array_values( array_intersect( $a['purposes'], $b['purposes'] ) ),
			'provinces' => array_values( array_intersect( $a['provinces'], $b['provinces'] ) ),
			'from'      => max( $a['from'], $b['from'], BCP_Plugin::ref_date() ),
			'until'     => min( $a['until'], $b['until'] ),
		);
	}

	private static function fits( $a, $b ) {
		if ( $a['coachId'] === $b['coachId'] || $a['boxerId'] === $b['boxerId'] ) {
			return false;
		}
		$o = self::overlap( $a, $b );
		if ( $o['min'] > $o['max'] || ! $o['purposes'] || ! $o['provinces'] || $o['from'] > $o['until'] ) {
			return false;
		}
		$x = self::person( $a['boxerId'] );
		$y = self::person( $b['boxerId'] );
		// a boxer with two coaches: the other coach's request is no match for this one's boxer
		return self::same_class( $x, $y );
	}

	private static function match_id( $a, $b ) {
		$k = array( $a['id'], $b['id'] );
		sort( $k );
		return 'bm-' . substr( md5( implode( '|', $k ) ), 0, 16 );
	}

	/** Pair a request that was just posted or changed with the others, and tell the coaches about new pairs. */
	private static function pair( $r ) {
		if ( ! self::live( $r ) ) {
			return 0;
		}
		$new = 0;
		foreach ( BCP_Store::all( self::REQUESTS ) as $o ) {
			if ( $o['id'] === $r['id'] || ! self::live( $o ) || ! self::fits( $r, $o ) ) {
				continue;
			}
			$id = self::match_id( $r, $o );
			if ( BCP_Store::get( self::MATCHES, $id ) ) {
				continue;   // already offered: an answer given stays
			}
			BCP_Store::put(
				self::MATCHES,
				$id,
				array(
					'id'       => $id,
					'at'       => gmdate( 'c' ),
					'sides'    => array( self::side( $r ), self::side( $o ) ),
					'answers'  => new stdClass(),
					'ratings'  => new stdClass(),
				),
				BCP_View_As::writer()
			);
			BCP_REST::notify( $o['coachId'], 'New possible match for ' . self::name( self::person( $o['boxerId'] ) ) . ' in the Bout Finder.', 'BOUTS' );
			$new++;
		}
		return $new;
	}

	private static function side( $r ) {
		return array( 'requestId' => $r['id'], 'coachId' => $r['coachId'], 'boxerId' => $r['boxerId'] );
	}

	/** My side and the other coach's, or null when this match isn't mine. */
	private static function sides( $m, $me ) {
		foreach ( array( 0, 1 ) as $i ) {
			if ( $m['sides'][ $i ]['coachId'] === $me ) {
				return array( $m['sides'][ $i ], $m['sides'][ 1 - $i ] );
			}
		}
		return null;
	}

	private static function answer_of( $m, $coach_id ) {
		return isset( $m['answers'][ $coach_id ] ) ? $m['answers'][ $coach_id ]['answer'] : '';
	}

	/** open: someone still has to answer; agreed; declined; ended: a request closed before both accepted. */
	private static function state( $m, $requests ) {
		$a = self::answer_of( $m, $m['sides'][0]['coachId'] );
		$b = self::answer_of( $m, $m['sides'][1]['coachId'] );
		if ( 'yes' === $a && 'yes' === $b ) {
			return 'agreed';
		}
		if ( 'no' === $a || 'no' === $b ) {
			return 'declined';
		}
		$x = isset( $requests[ $m['sides'][0]['requestId'] ] ) ? $requests[ $m['sides'][0]['requestId'] ] : null;
		$y = isset( $requests[ $m['sides'][1]['requestId'] ] ) ? $requests[ $m['sides'][1]['requestId'] ] : null;
		return self::live( $x ) && self::live( $y ) && self::fits( $x, $y ) ? 'open' : 'ended';
	}

	/* ------------------------------------------------------------------ Reliability */

	private static function counts( $m, $rater ) {
		$r = $m['ratings'][ $rater ];
		return empty( $r['removed'] ) && ( 2 === count( $m['ratings'] ) || strtotime( $r['at'] ) < time() - self::RELEASE_DAYS * DAY_IN_SECONDS );
	}

	/** coach id => totals of the ratings that count. */
	private static function totals( $matches ) {
		$out = array();
		foreach ( $matches as $m ) {
			foreach ( array_keys( $m['ratings'] ) as $rater ) {
				if ( ! self::counts( $m, $rater ) ) {
					continue;
				}
				$s = self::sides( $m, (string) $rater );
				if ( ! $s ) {
					continue;
				}
				$of = $s[1]['coachId'];
				if ( ! isset( $out[ $of ] ) ) {
					$out[ $of ] = array( 'n' => 0, 'high' => 0, 'some' => 0, 'low' => 0 );
				}
				$out[ $of ]['n']++;
				$out[ $of ][ $m['ratings'][ $rater ]['level'] ]++;
			}
		}
		foreach ( $out as &$t ) {
			$avg        = ( 3 * $t['high'] + 2 * $t['some'] + $t['low'] ) / $t['n'];
			$t['level'] = $avg >= 2.5 ? 'high' : ( $avg >= 1.5 ? 'some' : 'low' );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ What the screens get */

	private static function record( $boxer_id, $list = false ) {
		$bouts = array();
		foreach ( BCP_Store::all( 's_events' ) as $ev ) {
			foreach ( isset( $ev['bouts'] ) ? (array) $ev['bouts'] : array() as $bt ) {
				$corner = isset( $bt['redId'] ) && $bt['redId'] === $boxer_id ? 'red' : ( isset( $bt['blueId'] ) && $bt['blueId'] === $boxer_id ? 'blue' : '' );
				if ( $corner && ! empty( $bt['winner'] ) ) {
					$bouts[] = array( 'date' => $ev['date'], 'event' => $ev['name'], 'weight' => isset( $bt['weightClass'] ) ? $bt['weightClass'] : '', 'result' => $bt['winner'] === $corner ? 'win' : 'loss' );
				}
			}
		}
		$dates = array_column( $bouts, 'date' );
		foreach ( self::book_bouts( $boxer_id ) as $b ) {
			if ( 'verified' === $b['status'] && in_array( $b['result'], array( 'win', 'loss', 'draw' ), true ) && ! in_array( $b['date'], $dates, true ) ) {
				$bouts[] = array( 'date' => $b['date'], 'event' => $b['city'], 'weight' => $b['weight'] ? $b['weight'] . ' ' . $b['unit'] : '', 'result' => $b['result'] );
			}
		}
		usort( $bouts, function ( $a, $b ) { return strcmp( $b['date'], $a['date'] ); } );
		$n   = array_count_values( array_column( $bouts, 'result' ) ) + array( 'win' => 0, 'loss' => 0, 'draw' => 0 );
		$out = array( 'wins' => $n['win'], 'losses' => $n['loss'], 'draws' => $n['draw'], 'last' => $bouts ? $bouts[0]['date'] : '' );
		return $list ? $out + array( 'bouts' => array_slice( $bouts, 0, 60 ) ) : $out;
	}

	private static $book = null;

	private static function book_bouts( $boxer_id ) {
		if ( null === self::$book ) {
			self::$book = array();
			BCP_Store::each(
				's_bookBouts',
				function ( $id, $b ) {
					self::$book[ $b['boxerId'] ][] = $b;
				}
			);
		}
		return isset( self::$book[ $boxer_id ] ) ? self::$book[ $boxer_id ] : array();
	}

	/** The boxer as shown on a request. $named: their own coach, Boxing Canada, or a coach they are matched with. */
	private static function boxer( $id, $named ) {
		$u = self::person( $id );
		if ( ! is_array( $u ) || ! self::dob( $u ) ) {
			return array( 'name' => $named && $u ? self::name( $u ) : '', 'minor' => true, 'age' => null, 'gender' => '', 'group' => '', 'class' => '', 'province' => '', 'club' => '' ) + self::record( $id );
		}
		$minor = self::age( $u ) < 18;
		$said  = isset( $u['trackie']['TOTAL NUMBER OF OLYMPIC-STYLE OR AMATEUR BOXING BOUTS'] ) ? trim( (string) $u['trackie']['TOTAL NUMBER OF OLYMPIC-STYLE OR AMATEUR BOXING BOUTS'] ) : '';
		return array(
			'name'     => $named || ! $minor ? self::name( $u ) : '',
			'minor'    => $minor,
			'age'      => self::age( $u ),
			'gender'   => isset( $u['gender'] ) ? $u['gender'] : '',
			'group'    => self::group( $u ),
			'class'    => isset( $u['classification'] ) ? $u['classification'] : 'novice',
			'province' => isset( $u['province'] ) ? $u['province'] : '',
			'club'     => isset( $u['club'] ) ? (string) $u['club'] : '',
			'declared' => ctype_digit( $said ) ? (int) $said : null,
		) + self::record( $id );
	}

	private static function coach( $id, $totals ) {
		$u = self::person( $id );
		return array(
			'name'     => self::name( $u ),
			'club'     => isset( $u['club'] ) ? (string) $u['club'] : '',
			'province' => isset( $u['province'] ) ? $u['province'] : '',
			'rating'   => isset( $totals[ $id ] ) ? $totals[ $id ] : null,
		);
	}

	private static function terms( $r ) {
		return array_intersect_key( $r, array_flip( array( 'id', 'min', 'max', 'purposes', 'provinces', 'travel', 'from', 'until', 'note', 'at' ) ) );
	}

	private static function show_match( $m, $me, $requests, $totals ) {
		list( $mine, $other ) = self::sides( $m, $me );
		$state = self::state( $m, $requests );
		$a     = isset( $requests[ $mine['requestId'] ] ) ? $requests[ $mine['requestId'] ] : null;
		$b     = isset( $requests[ $other['requestId'] ] ) ? $requests[ $other['requestId'] ] : null;
		if ( ! $a || ! $b ) {
			return null;
		}
		$agreed = 'agreed' === $state;
		$out    = array(
			'id'     => $m['id'],
			'state'  => $state,
			'at'     => $m['at'],
			'mine'   => array( 'boxer' => self::boxer( $mine['boxerId'], true ), 'request' => self::terms( $a ) ),
			'other'  => array( 'boxer' => self::boxer( $other['boxerId'], $agreed ), 'request' => self::terms( $b ), 'coach' => self::coach( $other['coachId'], $totals ) ),
			'both'   => self::overlap( $a, $b ),
			'myAnswer' => self::answer_of( $m, $me ),
		);
		if ( 'declined' === $state ) {
			// the other coach's "no" is passed on; that they said "yes" before I declined isn't
			$out['declinedBy'] = 'no' === $out['myAnswer'] ? 'me' : 'other';
		} elseif ( 'open' === $state ) {
			$out['otherAccepted'] = 'yes' === self::answer_of( $m, $other['coachId'] );
		}
		if ( $agreed ) {
			$out['contact'] = array_intersect_key( $m['answers'][ $other['coachId'] ], array_flip( array( 'email', 'phone' ) ) );
			$out['date']    = isset( $m['date'] ) ? $m['date'] : '';
			$r              = isset( $m['ratings'][ $me ] ) ? $m['ratings'][ $me ] : null;
			$out['rated']   = $r ? array_intersect_key( $r, array_flip( array( 'level', 'happened', 'reasons', 'note' ) ) ) : null;
			$out['locked']  = $r && ( ! empty( $r['removed'] ) || self::counts( $m, $me ) );
		}
		return $out;
	}

	private static function state_for( $c ) {
		$requests = BCP_Store::all( self::REQUESTS );
		$matches  = BCP_Store::all( self::MATCHES );
		$totals   = self::totals( $matches );
		$newest   = function ( $a, $b ) { return strcmp( $b['at'], $a['at'] ); };
		$me       = $c['id'];
		if ( BCP_Access::is_admin( $c ) ) {
			return self::state_for_admin( $c, $requests, $matches, $totals, $newest );
		}
		$mine  = array();
		$board = array();
		foreach ( $requests as $r ) {
			if ( $r['coachId'] === $me ) {
				$mine[] = self::terms( $r ) + array( 'boxerId' => $r['boxerId'], 'boxer' => self::boxer( $r['boxerId'], true ), 'open' => self::live( $r ), 'status' => $r['status'], 'coached' => self::coaches( $me, self::person( $r['boxerId'] ) ) );
			} elseif ( self::live( $r ) ) {
				$board[] = self::terms( $r ) + array( 'boxer' => self::boxer( $r['boxerId'], false ), 'coach' => self::coach( $r['coachId'], $totals ) );
			}
		}
		$list = array();
		foreach ( $matches as $m ) {
			if ( self::sides( $m, $me ) ) {
				$x = self::show_match( $m, $me, $requests, $totals );
				if ( $x && 'ended' !== $x['state'] ) {
					$list[] = $x;
				}
			}
		}
		usort( $mine, $newest );
		usort( $board, $newest );
		usort( $list, $newest );
		$u = $c['doc'];
		return array(
			'role'    => 'coach',
			'today'   => BCP_Plugin::ref_date(),
			'mine'    => $mine,
			'board'   => $board,
			'matches' => $list,
			'rating'  => isset( $totals[ $me ] ) ? $totals[ $me ] : null,
			'contact' => array( 'email' => BCP_Accounts::email_of( $u ), 'phone' => ! empty( $u['trackie']['PHONE NUMBER'] ) ? (string) $u['trackie']['PHONE NUMBER'] : ( isset( $u['phone'] ) ? (string) $u['phone'] : '' ) ),
		);
	}

	private static function state_for_admin( $c, $requests, $matches, $totals, $newest ) {
		$ptso  = 'nsoadmin' === $c['role'] ? '' : $c['province'];   // '' = all of Canada
		$board = array();
		foreach ( $requests as $r ) {
			if ( self::live( $r ) && ( ! $ptso || self::involves( $r, $ptso ) ) ) {
				$board[] = self::terms( $r ) + array( 'boxer' => self::boxer( $r['boxerId'], true ), 'coach' => self::coach( $r['coachId'], $totals ) );
			}
		}
		$ratings = array();
		$agreed  = 0;
		foreach ( $matches as $m ) {
			if ( $ptso && ! self::involves( $m['sides'][0], $ptso ) && ! self::involves( $m['sides'][1], $ptso ) ) {
				continue;
			}
			$agreed += 'agreed' === self::state( $m, $requests ) ? 1 : 0;
			foreach ( $m['ratings'] as $rater => $x ) {
				if ( $ptso && empty( $x['ptso'] ) ) {   // written when only Boxing Canada was to read it
					$x['note']    = '';
					$x['reasons'] = array();
				}
				$s = self::sides( $m, (string) $rater );
				if ( $s ) {
					$ratings[] = array_intersect_key( $x, array_flip( array( 'level', 'happened', 'reasons', 'note', 'at', 'removed' ) ) )
						+ array( 'match' => $m['id'], 'by' => (string) $rater, 'byName' => self::name( self::person( $rater ) ), 'of' => self::name( self::person( $s[1]['coachId'] ) ), 'total' => isset( $totals[ $s[1]['coachId'] ] ) ? $totals[ $s[1]['coachId'] ] : null, 'counts' => self::counts( $m, $rater ), 'date' => isset( $m['date'] ) ? $m['date'] : '' );
				}
			}
		}
		usort( $board, $newest );
		usort( $ratings, $newest );
		return array( 'role' => $c['role'], 'today' => BCP_Plugin::ref_date(), 'board' => $board, 'ratings' => $ratings, 'agreed' => $agreed );
	}

	private static function reply( $c, $more = array() ) {
		$res = new WP_REST_Response( $more + self::state_for( $c ) );
		$res->header( 'Cache-Control', 'no-store, private' );
		return $res;
	}

	public static function rest_state() {
		$c = self::who();
		return is_wp_error( $c ) ? $c : self::reply( $c );
	}

	/** The results behind an open request, or a match of mine: dates, events, weights and results. No opponents, nothing medical. */
	public static function rest_record( WP_REST_Request $req ) {
		$c = self::who();
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$r  = BCP_Store::get( self::REQUESTS, (string) $req->get_param( 'id' ) );
		$ok = $r && ( 'nsoadmin' === $c['role'] || $r['coachId'] === $c['id'] || ( self::live( $r ) && ( 'ptso' !== $c['role'] || self::involves( $r, $c['province'] ) ) ) );
		if ( $r && ! $ok ) {
			foreach ( BCP_Store::all( self::MATCHES ) as $m ) {
				$s = self::sides( $m, $c['id'] );
				if ( $s && $s[1]['requestId'] === $r['id'] && 'yes' === self::answer_of( $m, $c['id'] ) && 'yes' === self::answer_of( $m, $r['coachId'] ) ) {
					$ok = true;
				}
			}
		}
		return $ok ? self::record( $r['boxerId'], true ) : self::err( 'This request is no longer open.', 404 );
	}

	/* ------------------------------------------------------------------ Requests */

	private static function text( $v, $max ) {
		return trim( mb_substr( sanitize_textarea_field( is_scalar( $v ) ? (string) $v : '' ), 0, $max ) );
	}

	private static function date( $v ) {
		return is_string( $v ) && preg_match( '/^(\d{4})-(\d\d)-(\d\d)$/', $v, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $v : '';
	}

	private static function kg( $v ) {
		$n = is_scalar( $v ) ? (float) str_replace( ',', '.', (string) $v ) : 0;
		return $n >= self::MIN_KG && $n <= self::MAX_KG ? round( $n, 1 ) : 0;
	}

	public static function rest_save( WP_REST_Request $req ) {
		$c = self::who( true );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$id  = (string) $req->get_param( 'id' );
		$old = '' === $id ? null : BCP_Store::get( self::REQUESTS, BCP_Store::safe_id( $id ) );
		if ( '' !== $id && ( ! $old || $old['coachId'] !== $c['id'] ) ) {
			return self::err( 'You can only change your own requests.', 403 );
		}
		$boxer_id = $old ? $old['boxerId'] : (string) $req->get_param( 'boxerId' );
		$boxer    = self::person( $boxer_id );
		if ( ! self::coaches( $c['id'], $boxer ) ) {
			return self::err( 'Choose one of the boxers you coach.', 403 );
		}
		if ( ! self::dob( $boxer ) || empty( $boxer['gender'] ) ) {
			return self::err( 'This boxer’s date of birth or gender is missing, so they can’t be matched. Ask your PTSO to complete their record.' );
		}
		$min = self::kg( $req->get_param( 'min' ) );
		$max = self::kg( $req->get_param( 'max' ) );
		if ( ! $min || ! $max || $min > $max ) {
			return self::err( 'Enter the lowest and the highest weight, in kilograms.' );
		}
		$purposes = array_values( array_intersect( self::PURPOSES, array_map( 'strval', array_filter( (array) $req->get_param( 'purposes' ), 'is_scalar' ) ) ) );
		if ( ! $purposes ) {
			return self::err( 'Choose what you are looking for.' );
		}
		$provinces = array_values( array_intersect( self::PROVINCES, array_map( 'strval', array_filter( (array) $req->get_param( 'provinces' ), 'is_scalar' ) ) ) );
		if ( ! $provinces ) {
			return self::err( 'Choose at least one province or territory.' );
		}
		$today = BCP_Plugin::ref_date();
		$from  = self::date( $req->get_param( 'from' ) );
		$until = self::date( $req->get_param( 'until' ) );
		if ( ! $from || ! $until || $until < $today || $from > $until ) {
			return self::err( 'Check the dates: the last one can’t be in the past or before the first.' );
		}
		if ( $until > gmdate( 'Y-m-d', strtotime( $today . 'T12:00:00Z +' . self::MAX_DAYS . ' days' ) ) ) {
			return self::err( 'A request can stay open for up to six months.' );
		}
		$open = 0;
		foreach ( BCP_Store::all( self::REQUESTS ) as $r ) {
			if ( $r['coachId'] !== $c['id'] || ( $old && $r['id'] === $old['id'] ) || ! self::live( $r ) ) {
				continue;
			}
			$open++;
			if ( $r['boxerId'] === $boxer_id ) {
				return self::err( 'You already have an open request for this boxer. Change that one instead.' );
			}
		}
		if ( $open >= self::MAX_OPEN ) {
			return self::err( 'You have too many open requests. Close some first.' );
		}
		$r = array(
			'id'        => $old ? $old['id'] : 'br-' . strtolower( wp_generate_password( 14, false ) ),
			'coachId'   => $c['id'],
			'boxerId'   => $boxer_id,
			'min'       => $min,
			'max'       => $max,
			'purposes'  => $purposes,
			'provinces' => $provinces,
			'travel'    => self::text( $req->get_param( 'travel' ), 300 ),
			'from'      => $from,
			'until'     => $until,
			'note'      => self::text( $req->get_param( 'note' ), 600 ),
			'status'    => 'open',
			'at'        => $old ? $old['at'] : gmdate( 'c' ),
			'updatedAt' => gmdate( 'c' ),
		);
		BCP_Store::put( self::REQUESTS, $r['id'], $r, BCP_View_As::writer() );
		return self::reply( $c, array( 'found' => self::pair( $r ) ) );
	}

	/** Close a request (its coach, or Boxing Canada), or open it again (its coach). */
	public static function rest_status( WP_REST_Request $req ) {
		$c = self::who();
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$r    = BCP_Store::get( self::REQUESTS, (string) $req->get_param( 'id' ) );
		$open = 'open' === $req->get_param( 'status' );
		if ( ! $r || ( $r['coachId'] !== $c['id'] && ( 'nsoadmin' !== $c['role'] || $open ) ) ) {
			return self::err( 'You can only change your own requests.', 403 );
		}
		if ( $open ) {   // checked again like a new one
			foreach ( $r as $k => $v ) {
				$req->set_param( $k, $v );
			}
			return self::rest_save( $req );
		}
		$r['status']    = 'closed';
		$r['updatedAt'] = gmdate( 'c' );
		BCP_Store::put( self::REQUESTS, $r['id'], $r, BCP_View_As::writer() );
		if ( $r['coachId'] !== $c['id'] ) {
			BCP_REST::notify( $r['coachId'], 'Boxing Canada closed your Bout Finder request for ' . self::name( self::person( $r['boxerId'] ) ) . '.', 'BOUTS' );
		}
		return self::reply( $c );
	}

	/* ------------------------------------------------------------------ Matches */

	/** @return array|WP_Error [ context, match, my side, other side, state ] */
	private static function mine( $req ) {
		$c = self::who( true );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$m = BCP_Store::get( self::MATCHES, (string) $req->get_param( 'id' ) );
		$s = $m ? self::sides( $m, $c['id'] ) : null;
		if ( ! $s ) {
			return self::err( 'This match isn’t yours.', 403 );
		}
		return array( $c, $m, $s[0], $s[1], self::state( $m, BCP_Store::all( self::REQUESTS ) ) );
	}

	/** Keep empty answers and ratings as objects, so the stored record has one shape. */
	private static function save_match( $m ) {
		foreach ( array( 'answers', 'ratings' ) as $k ) {
			$m[ $k ] = (object) $m[ $k ];
		}
		BCP_Store::put( self::MATCHES, $m['id'], $m, BCP_View_As::writer() );
	}

	public static function rest_answer( WP_REST_Request $req ) {
		$x = self::mine( $req );
		if ( is_wp_error( $x ) ) {
			return $x;
		}
		list( $c, $m, $mine, $other, $state ) = $x;
		$yes = 'yes' === $req->get_param( 'answer' );
		if ( 'open' !== $state ) {
			return self::err( 'This match can’t be answered any more.', 409 );
		}
		$a = array( 'answer' => $yes ? 'yes' : 'no', 'at' => gmdate( 'c' ) );
		if ( $yes ) {
			$email = trim( (string) $req->get_param( 'email' ) );
			$phone = trim( (string) $req->get_param( 'phone' ) );
			if ( '' !== $email && ! is_email( $email ) ) {
				return self::err( 'Check the email address.' );
			}
			if ( '' !== $phone && ! preg_match( '/^[0-9+() .\-x#]{7,30}$/i', $phone ) ) {
				return self::err( 'Check the phone number.' );
			}
			if ( '' === $email && '' === $phone ) {
				return self::err( 'Share your email address, your phone number or both, so the other coach can reach you.' );
			}
			$a += array( 'email' => $email, 'phone' => $phone );
		}
		$theirs                   = self::answer_of( $m, $other['coachId'] );
		$m['answers'][ $c['id'] ] = $a;
		if ( $yes && 'yes' === $theirs ) {
			$m['agreedOn'] = BCP_Plugin::ref_date();
		}
		self::save_match( $m );
		$their_boxer = self::name( self::person( $other['boxerId'] ) );
		$me          = self::name( $c['doc'] );
		if ( $yes && 'yes' === $theirs ) {
			BCP_REST::notify( $other['coachId'], $me . ' accepted the match for ' . $their_boxer . '. Their contact details are in the Bout Finder.', 'BOUTS' );
		} elseif ( $yes ) {
			BCP_REST::notify( $other['coachId'], $me . ' would like a match with ' . $their_boxer . '. Accept or decline it in the Bout Finder.', 'BOUTS' );
		} elseif ( 'yes' === $theirs ) {
			BCP_REST::notify( $other['coachId'], $me . ' declined the match for ' . $their_boxer . '.', 'BOUTS' );
		}
		return self::reply( $c );
	}

	/** The day the coaches settled on. Either can set it, until someone has rated. */
	public static function rest_date( WP_REST_Request $req ) {
		$x = self::mine( $req );
		if ( is_wp_error( $x ) ) {
			return $x;
		}
		list( $c, $m, $mine, $other, $state ) = $x;
		$d = self::date( $req->get_param( 'date' ) );
		if ( 'agreed' !== $state || $m['ratings'] ) {
			return self::err( 'The date can’t be changed any more.', 409 );
		}
		if ( ! $d || $d < $m['agreedOn'] ) {
			return self::err( 'Choose a date on or after the day you both accepted.' );
		}
		$m['date'] = $d;
		unset( $m['reminded'] );
		self::save_match( $m );
		BCP_REST::notify( $other['coachId'], self::name( $c['doc'] ) . ' set the date for ' . self::name( self::person( $other['boxerId'] ) ) . ' to ' . $d . ' in the Bout Finder.', 'BOUTS' );
		return self::reply( $c );
	}

	public static function rest_rate( WP_REST_Request $req ) {
		$x = self::mine( $req );
		if ( is_wp_error( $x ) ) {
			return $x;
		}
		list( $c, $m, $mine, $other, $state ) = $x;
		$had = isset( $m['ratings'][ $c['id'] ] ) ? $m['ratings'][ $c['id'] ] : null;
		if ( 'agreed' !== $state ) {
			return self::err( 'You can rate a coach once you have both accepted the match.', 409 );
		}
		if ( $had && ( ! empty( $had['removed'] ) || self::counts( $m, $c['id'] ) ) ) {
			return self::err( 'This rating can’t be changed any more.', 409 );
		}
		$level    = (string) $req->get_param( 'level' );
		$happened = (bool) $req->get_param( 'happened' );
		if ( ! isset( self::LEVELS[ $level ] ) ) {
			return self::err( 'Choose how reliable the other coach was.' );
		}
		if ( $happened ) {   // it took place: on a day that has come
			$d = self::date( $req->get_param( 'date' ) );
			if ( ! $m['ratings'] && $d ) {
				$m['date'] = $d;
			}
			if ( empty( $m['date'] ) || $m['date'] < $m['agreedOn'] || $m['date'] > BCP_Plugin::ref_date() ) {
				return self::err( 'Enter the day it took place: after you both accepted, and not in the future.' );
			}
		}
		$m['ratings'][ $c['id'] ] = array(
			'level'    => $level,
			'happened' => $happened,
			'reasons'  => 'high' === $level ? array() : array_values( array_intersect( self::REASONS, array_map( 'strval', array_filter( (array) $req->get_param( 'reasons' ), 'is_scalar' ) ) ) ),
			'note'     => self::text( $req->get_param( 'note' ), 600 ),
			'at'       => gmdate( 'c' ),
			'ptso'     => true,   // the coach was told that the PTSOs involved read it too
		);
		self::save_match( $m );
		if ( ! $had && ! isset( $m['ratings'][ $other['coachId'] ] ) ) {
			BCP_REST::notify( $other['coachId'], self::name( $c['doc'] ) . ' rated your match for ' . self::name( self::person( $other['boxerId'] ) ) . '. Rate them too in the Bout Finder.', 'BOUTS' );
		}
		return self::reply( $c );
	}

	/** Boxing Canada takes an unfair rating out of the totals. It stays on file, marked. */
	public static function rest_remove_rating( WP_REST_Request $req ) {
		$c = self::who();
		if ( is_wp_error( $c ) || 'nsoadmin' !== $c['role'] ) {
			return self::err( 'Only Boxing Canada can remove a rating.', 403 );
		}
		$m  = BCP_Store::get( self::MATCHES, (string) $req->get_param( 'id' ) );
		$by = (string) $req->get_param( 'by' );
		if ( ! $m || ! isset( $m['ratings'][ $by ] ) ) {
			return self::err( 'That rating isn’t there any more.', 404 );
		}
		$m['ratings'][ $by ]['removed'] = array( 'at' => gmdate( 'c' ), 'by' => $c['id'] );
		self::save_match( $m );
		return self::reply( $c );
	}

	/* ------------------------------------------------------------------ Upkeep */

	/** Daily: the day after it was to take place, remind each coach once to rate the other. */
	public static function remind() {
		foreach ( BCP_Store::all( self::MATCHES ) as $m ) {
			if ( empty( $m['date'] ) || ! empty( $m['reminded'] ) || $m['date'] >= BCP_Plugin::ref_date() ) {
				continue;
			}
			foreach ( array( 0, 1 ) as $i ) {
				$to = $m['sides'][ $i ]['coachId'];
				if ( ! isset( $m['ratings'][ $to ] ) ) {
					BCP_REST::notify( $to, 'How reliable was ' . self::name( self::person( $m['sides'][ 1 - $i ]['coachId'] ) ) . '? Rate them in the Bout Finder.', 'BOUTS' );
				}
			}
			$m['reminded'] = true;
			self::save_match( $m );
		}
	}

	/** Two records of the same person were merged: their requests, matches and ratings go with the one that stays. */
	public static function follow_merge( $coll, $id, $old, $new ) {
		if ( 's_users' !== $coll || empty( $new['mergeLog'] ) ) {
			return;
		}
		foreach ( array_slice( (array) $new['mergeLog'], isset( $old['mergeLog'] ) ? count( $old['mergeLog'] ) : 0 ) as $e ) {
			if ( empty( $e['from'] ) ) {
				continue;
			}
			$to = function ( $v ) use ( $e, $new ) { return $v === $e['from'] ? $new['id'] : $v; };
			foreach ( BCP_Store::all( self::REQUESTS ) as $r ) {
				if ( in_array( $e['from'], array( $r['coachId'], $r['boxerId'] ), true ) ) {
					$r['coachId'] = $to( $r['coachId'] );
					$r['boxerId'] = $to( $r['boxerId'] );
					BCP_Store::put( self::REQUESTS, $r['id'], $r );
				}
			}
			foreach ( BCP_Store::all( self::MATCHES ) as $m ) {
				$was = wp_json_encode( $m );
				foreach ( $m['sides'] as &$s ) {
					$s['coachId'] = $to( $s['coachId'] );
					$s['boxerId'] = $to( $s['boxerId'] );
				}
				unset( $s );
				foreach ( array( 'answers', 'ratings' ) as $k ) {
					$m[ $k ] = $m[ $k ] ? array_combine( array_map( $to, array_map( 'strval', array_keys( $m[ $k ] ) ) ), array_values( $m[ $k ] ) ) : array();
				}
				if ( wp_json_encode( $m ) !== $was ) {
					self::save_match( $m );
				}
			}
		}
	}
}
