<?php
/**
 * The events of the Events app (Boxing Canada Tournaments, the plugin on the same website) for the portal's
 * Competition Events and Calendar: GET /wp-json/bcp/v1/ring-events.
 *
 * Read only: nothing is ever changed in the Events app. Without that plugin the list is empty.
 *
 * @package BCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_Ring_Events {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'btm_tournament_saved', array( __CLASS__, 'saved' ) );
		add_action( 'bcp_ring_schedule', array( __CLASS__, 'notify_changes' ) );
		add_filter( 'btm_judging_marks', array( __CLASS__, 'judging_marks' ) );
	}

	/**
	 * Filter btm_judging_marks (Judging practice): the pass marks set for each judge level under Officials Programs ›
	 * Officials pathway. $marks: { L1..L4: { pass, strong, high } } in percent; a level nobody changed keeps the usual ones.
	 * Finds the levels like judgeLevelNo() in portal-app.jsx.
	 */
	public static function judging_marks( $marks ) {
		foreach ( BCP_Store::all( 's_programs' ) as $p ) {
			if ( ! isset( $p['kind'] ) || 'official' !== $p['kind'] ) {
				continue;
			}
			foreach ( isset( $p['levels'] ) ? (array) $p['levels'] : array() as $l ) {
				$n = preg_match( '/^lv-l([1-4])j$/', isset( $l['id'] ) ? $l['id'] : '', $m ) || preg_match( '/level\s*([1-4])\s*judge/i', isset( $l['name'] ) ? $l['name'] : '', $m ) ? $m[1] : 0;
				if ( $n && ! empty( $l['marks'] ) && is_array( $l['marks'] ) ) {
					$marks[ 'L' . $n ] = $l['marks'];
				}
			}
		}
		return $marks;
	}

	public static function routes() {
		register_rest_route( BCP_REST::NS, '/ring-events', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'rest' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( BCP_REST::NS, '/ring-form', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'open_form' ), 'permission_callback' => '__return_true' ) );
	}

	public static function available() {
		return class_exists( 'BTM_DB' ) && method_exists( 'BTM_DB', 'list_tournaments' );
	}

	/** The website's Events page (the page with [btm_tournaments]), or ''. */
	public static function events_url() {
		$p = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 's' => '[btm_tournaments', 'numberposts' => 1, 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ids' ) );
		return $p ? (string) get_permalink( $p[0] ) : '';
	}

	public static function rest( WP_REST_Request $req ) {
		$res = rest_ensure_response( self::data( BCP_Access::context( (string) $req->get_header( 'x_bcp_guardian' ) ) ) );
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/**
	 * Published events for everyone, signed in or not (they are public on the website; the Calendar lists them). Each
	 * says what the signed-in person does in it (`my`), and Competition Events shows participants only those. Events that
	 * aren't published are for NSO Administrators, and PTSO Administrators who can open them in the Events app or whose
	 * province's sanction request the event was made from.
	 */
	public static function data( $c ) {
		if ( ! self::available() ) {
			return array( 'available' => false, 'events' => array() );
		}
		$page  = self::events_url();
		$app   = class_exists( 'BTM_App' ) ? BTM_App::url() : '';
		$staff = class_exists( 'BTM_REST' ) && BTM_REST::can_checkin();
		$own   = class_exists( 'BTM_Organizers' ) && $c['wp'] && current_user_can( BTM_Organizers::CAP ) ? array_map( 'intval', BTM_Organizers::tournaments_of( $c['wp'] ) ) : array();

		// which sanction request each event was made from (kept by the Events app)
		$from = array();
		$map  = class_exists( 'BTM_Sanction_Link' ) ? get_option( BTM_Sanction_Link::MAP ) : array();
		foreach ( is_array( $map ) ? $map : array() as $sid => $tid ) {
			$from[ (int) $tid ] = (string) $sid;
		}
		$logos = array();
		if ( class_exists( 'BTM_REST' ) && method_exists( 'BTM_REST', 'public_list' ) ) {
			foreach ( (array) BTM_REST::public_list()->get_data() as $p ) {
				if ( ! empty( $p['logo'] ) ) {
					$logos[ (int) $p['id'] ] = (string) $p['logo'];
				}
			}
		}

		$me  = is_array( $c['doc'] ) && class_exists( 'BTM_Participant' ) ? self::identity( $c['doc'], $c['wp'], $c['coached'] ) : null;
		$out = array();
		foreach ( BTM_DB::list_tournaments() as $r ) {
			$id       = (int) $r['id'];
			$sanction = isset( $from[ $id ] ) ? BCP_Store::get( 's_sanctions', BCP_Store::safe_id( $from[ $id ] ) ) : null;
			$province = is_array( $sanction ) && isset( $sanction['type'] ) && 'NSO' !== $sanction['type'] && ! empty( $sanction['province'] ) ? (string) $sanction['province'] : '';
			$opens    = $staff || in_array( $id, $own, true );
			$public   = ! empty( $r['published'] );
			if ( ! $public && 'nsoadmin' !== $c['role'] && ! ( 'ptso' === $c['role'] && ( $opens || ( $province && $province === $c['province'] ) ) ) ) {
				continue;
			}
			$s     = is_object( $r['summary'] ) ? $r['summary'] : (object) array();
			$start = self::day( $s, 'start' );
			$out[] = array(
				'id'         => $id,
				'name'       => (string) $r['name'],
				'start'      => $start,
				'end'        => self::day( $s, 'end' ) ? self::day( $s, 'end' ) : $start,
				'venue'      => isset( $s->venue ) ? (string) $s->venue : '',
				'status'     => isset( $s->status ) ? (string) $s->status : '',
				'athletes'   => isset( $s->athletes ) ? (int) $s->athletes : 0,
				'divisions'  => isset( $s->divisions ) ? (int) $s->divisions : 0,
				'bouts'      => isset( $s->bouts ) ? (int) $s->bouts : 0,
				'results'    => isset( $s->results ) ? (int) $s->results : 0,
				'published'  => $public,
				'province'   => $province ? $province : 'national',
				'sanctionId' => isset( $from[ $id ] ) && 'public' !== $c['role'] && 'guardian' !== $c['role'] ? $from[ $id ] : '',
				'logo'       => $public && isset( $logos[ $id ] ) ? $logos[ $id ] : '',
				'url'        => $public && $page ? $page . '#t' . $id : '',
				'openUrl'    => $opens && $app ? $app . '#t' . $id : '',
				'my'         => $public && $me ? self::my_part( $id, $me ) : null,
			);
		}
		return array(
			'available' => true,
			'eventsUrl' => $page,
			'createUrl' => self::create_url( $c, $app ),
			'appUrl'    => ( $staff || $own ) && class_exists( 'BTM_Start' ) ? BTM_Start::url() : '',
			'events'    => $out,
		);
	}

	/** Administrators create events in the Competitions app: its "new event" window, or '' for anyone else. */
	private static function create_url( $c, $app ) {
		if ( ! $app || ! in_array( $c['role'], array( 'nsoadmin', 'ptso' ), true ) ) {
			return '';
		}
		$can = method_exists( 'BTM_Organizers', 'can_create' ) ? BTM_Organizers::can_create() : BTM_REST::can_manage();   // can_create: Competitions 1.321.0
		return $can ? add_query_arg( 'go', 'comp', $app ) . '#new' : '';
	}

	private static function day( $s, $k ) {
		return isset( $s->$k ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $s->$k ) ? (string) $s->$k : '';
	}

	/* ------------------------------------------------------------------ One person's part in an event */

	private static function fold( $s ) {
		return trim( preg_replace( '/[^a-z0-9]+/', ' ', strtolower( remove_accents( (string) $s ) ) ) );
	}

	/** How the Events app may know a registered participant. The email is their sign-in's, not the profile's. */
	private static function identity( $doc, $wp_id = 0, $coached = array() ) {
		$wp = $wp_id ? get_userdata( $wp_id ) : BCP_Accounts::wp_user_for( $doc );
		$my = array(
			'person'   => BCP_Accounts::trackie_person_no( $doc ),
			'name'     => self::fold( ( isset( $doc['firstName'] ) ? $doc['firstName'] : '' ) . ' ' . ( isset( $doc['lastName'] ) ? $doc['lastName'] : '' ) ),
			'province' => isset( $doc['province'] ) ? (string) $doc['province'] : '',
			'email'    => $wp ? strtolower( $wp->user_email ) : '',
			'nccp'     => BCP_Access::has_role( $doc, 'coach' ) ? preg_replace( '/\D/', '', BCP_Access::nccp_of( $doc ) ) : '',
			'coach'    => BCP_Access::has_role( $doc, 'coach' ),
			'official' => BCP_Access::has_role( $doc, 'official' ),
			'medical'  => BCP_Access::has_role( $doc, 'medical' ),
			'coached'  => array(),   // person numbers of the boxers who chose them as coach in the portal
		);
		foreach ( $my['coach'] ? $coached : array() as $id ) {
			$b = BCP_Store::get( 's_users', BCP_Store::safe_id( $id ) );
			$n = $b ? BCP_Accounts::trackie_person_no( $b ) : '';
			if ( '' !== $n ) {
				$my['coached'][] = $n;
			}
		}
		return $my;
	}

	/**
	 * What the person does in an event: { self: [boxer ids], coach: is a registered coach, boxers: [ids they coach there],
	 * official: [official ids], medical }. Null when they take no part.
	 */
	private static function relation( $e, $my ) {
		$rel = array( 'self' => array(), 'coach' => false, 'boxers' => array(), 'official' => array(), 'medical' => false );
		$is  = function ( $x ) use ( $my ) { return '' !== $my['person'] && $x === $my['person']; };
		if ( $my['coach'] ) {
			foreach ( $e['staff'] as $s ) {
				if ( $is( $s['person'] ) || ( '' !== $my['nccp'] && $s['nccp'] === $my['nccp'] ) || ( '' !== $my['email'] && $s['email'] === $my['email'] ) ) {
					$rel['coach'] = true;
				}
			}
		}
		foreach ( $e['boxers'] as $aid => $b ) {
			if ( $is( $b['person'] ) ) {
				$rel['self'][] = (string) $aid;
			} elseif ( $my['coach'] && ( ( '' !== $my['email'] && $b['coachEmail'] === $my['email'] )
				// a coach registered for the event: also the boxers who name them, or who chose them as coach in the portal
				|| ( $rel['coach'] && ( ( '' !== $my['name'] && self::fold( $b['coach'] ) === $my['name'] ) || ( '' !== $b['person'] && in_array( $b['person'], $my['coached'], true ) ) ) ) ) ) {
				$rel['boxers'][] = (string) $aid;
			}
		}
		foreach ( $e['officials'] as $oid => $o ) {
			// an official typed in by hand has no membership number: same full name and province
			if ( $is( $o['person'] ) || ( '' === $o['member'] && ( $my['official'] || $my['medical'] ) && '' !== $my['name'] && self::fold( $o['name'] ) === $my['name'] && $o['prov'] === $my['province'] ) ) {
				$rel['official'][] = (string) $oid;
			}
		}
		foreach ( $my['medical'] && '' !== $my['email'] ? $e['doctors'] : array() as $d ) {
			$rel['medical'] = $rel['medical'] || $d['email'] === $my['email'];
		}
		return $rel['self'] || $rel['coach'] || $rel['boxers'] || $rel['official'] || $rel['medical'] ? $rel : null;
	}

	/** The person's own page of an event: their roles, each boxer's days and bouts, forms to do, and officiating duties. */
	private static function my_part( $tid, $my ) {
		$e   = BTM_Participant::event( $tid );
		$rel = $e ? self::relation( $e, $my ) : null;
		if ( ! $rel ) {
			return null;
		}
		$roles = array_keys( array_filter( array( 'boxer' => $rel['self'], 'coach' => $rel['coach'] || $rel['boxers'], 'official' => $rel['official'], 'medical' => $rel['medical'] ) ) );
		$aids  = array_merge( $rel['self'], $rel['boxers'] );
		$forms = BTM_Prebout::forms_for( $tid, $aids );
		$out   = array( 'roles' => $roles, 'boxers' => array(), 'duties' => array(), 'planShown' => (bool) $e['planShown'] );
		foreach ( $aids as $aid ) {
			$b    = $e['boxers'][ $aid ];
			$self = in_array( $aid, $rel['self'], true );
			$days = array();
			foreach ( $e['bouts'] as $x ) {
				if ( $x['red'] !== $aid && $x['blue'] !== $aid ) {
					continue;
				}
				$other = $x['red'] === $aid ? $x['blue'] : $x['red'];
				if ( ! isset( $days[ $x['date'] ] ) ) {
					$days[ $x['date'] ] = array( 'date' => $x['date'], 'check' => isset( $e['checks'][ $x['date'] ] ) ? $e['checks'][ $x['date'] ] : '', 'bouts' => array() );
				}
				$days[ $x['date'] ]['bouts'][] = array(
					'num'      => (string) $x['num'],
					'time'     => $x['time'],
					'est'      => ! empty( $x['est'] ),
					'ring'     => (int) $x['ring'],
					'round'    => $x['round'],
					'corner'   => isset( $x['corners'] ) && ! $x['corners'] ? '' : ( $x['red'] === $aid ? 'red' : 'blue' ),
					'opponent' => isset( $e['boxers'][ $other ] ) ? $e['boxers'][ $other ]['name'] : '',
					'club'     => isset( $e['boxers'][ $other ] ) ? $e['boxers'][ $other ]['club'] : '',
				);
			}
			ksort( $days );
			foreach ( $days as &$d ) {
				usort( $d['bouts'], function ( $a, $b ) { return strcmp( $a['time'] . '~', $b['time'] . '~' ); } );
			}
			unset( $d );
			$withdrawn = ! empty( $b['withdrawn'] );
			$form      = null;
			if ( isset( $forms[ $aid ] ) && ! $withdrawn ) {
				$f    = $forms[ $aid ];
				$form = array( 'opens' => $f['opens'], 'closes' => $f['closes'], 'open' => $f['open'], 'done' => $self ? (bool) $f['boxer'] : (bool) $f['coach'], 'guardian' => $self && $f['minor'], 'part' => $self ? 'boxer' : 'coach' );
			}
			$out['boxers'][] = array( 'id' => $aid, 'self' => $self, 'name' => $b['name'], 'cls' => $b['cls'], 'withdrawn' => $withdrawn, 'days' => array_values( $days ), 'form' => $form );
		}
		foreach ( $e['planShown'] ? $e['bouts'] : array() as $x ) {
			foreach ( $rel['official'] as $oid ) {
				if ( isset( $e['plan'][ $x['id'] ][ $oid ] ) ) {
					$out['duties'][] = array( 'date' => $x['date'], 'time' => $x['time'], 'est' => ! empty( $x['est'] ), 'num' => (string) $x['num'], 'ring' => (int) $x['ring'], 'cls' => $x['cls'], 'seat' => $e['plan'][ $x['id'] ][ $oid ] );
				}
			}
		}
		usort( $out['duties'], function ( $a, $b ) { return strcmp( $a['date'] . $a['time'], $b['date'] . $b['time'] ); } );
		return $out;
	}

	/** The pre-bout forms open for somebody to do now, as under the bell (ringForms and ringFormText in portal-app.jsx): [ id, text, textFr ]. */
	public static function forms_due( $doc, $wpid ) {
		if ( ! self::available() || ! class_exists( 'BTM_Participant' ) || ! class_exists( 'BTM_Prebout' ) ) {
			return array();
		}
		static $events = null;
		if ( null === $events ) {
			$events = array();
			foreach ( BTM_DB::list_tournaments() as $r ) {
				$s   = is_object( $r['summary'] ) ? $r['summary'] : (object) array();
				$end = self::day( $s, 'end' ) ? self::day( $s, 'end' ) : self::day( $s, 'start' );
				if ( ! empty( $r['published'] ) && ( '' === $end || $end >= wp_date( 'Y-m-d' ) ) ) {
					$events[ (int) $r['id'] ] = (string) $r['name'];
				}
			}
		}
		$out = array();
		$me  = $events ? self::identity( $doc, $wpid, BCP_Access::has_role( $doc, 'coach' ) ? self::coached_by( $doc['id'] ) : array() ) : null;
		foreach ( $events as $tid => $name ) {
			$part = self::my_part( $tid, $me );
			foreach ( $part ? $part['boxers'] : array() as $b ) {
				$f = $b['form'];
				if ( ! $f || $f['done'] || ! $f['open'] ) {
					continue;
				}
				$at    = strtotime( substr( $f['closes'], 0, 10 ) . ' 12:00 UTC' );
				$time  = strtotime( '2000-01-01 ' . substr( $f['closes'], 11, 5 ) . ' UTC' );
				$month = array( 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juill.', 'août', 'sept.', 'oct.', 'nov.', 'déc.' );
				$by    = gmdate( 'M j', $at ) . ', ' . gmdate( 'g:i A', $time );
				$le    = gmdate( 'j', $at ) . ' ' . $month[ gmdate( 'n', $at ) - 1 ] . ', ' . gmdate( 'G', $time ) . ' h ' . gmdate( 'i', $time );
				$out[] = array( 'id' => 'ring-form-' . $tid . '-' . $b['id'] ) + ( $f['guardian']
					? array( 'text' => "Your parent or guardian needs to complete your pre-bout medical form for $name by $by. The link was emailed to them.", 'textFr' => "Votre parent ou tuteur doit remplir votre formulaire médical d’avant-combat pour $name avant le $le. Le lien lui a été envoyé par courriel." )
					: ( $b['self'] ? array( 'text' => "Complete your pre-bout medical form for $name by $by.", 'textFr' => "Remplissez votre formulaire médical d’avant-combat pour $name avant le $le." )
					: array( 'text' => "Co-sign the pre-bout medical form of {$b['name']} for $name by $by.", 'textFr' => "Cosignez le formulaire médical d’avant-combat de {$b['name']} pour $name avant le $le." ) ) );
			}
		}
		return $out;
	}

	/** Opens a pre-bout form: checks that it is this person's to do, then goes to its private page in the Events app. */
	public static function open_form( WP_REST_Request $req ) {
		$c   = BCP_Access::context();
		$tid = (int) $req->get_param( 'event' );
		$aid = (string) $req->get_param( 'boxer' );
		$e   = is_array( $c['doc'] ) && self::available() && class_exists( 'BTM_Participant' ) ? BTM_Participant::event( $tid ) : null;
		$rel = $e ? self::relation( $e, self::identity( $c['doc'], $c['wp'], $c['coached'] ) ) : null;
		$url = '';
		if ( $rel && empty( $e['boxers'][ $aid ]['withdrawn'] ) ) {
			$part = in_array( $aid, $rel['self'], true ) ? 'boxer' : ( in_array( $aid, $rel['boxers'], true ) ? 'coach' : '' );
			$url  = $part ? BTM_Prebout::link_for( $tid, $aid, $part ) : '';
		}
		nocache_headers();
		wp_safe_redirect( $url ? $url : BCP_REST::portal_url() );
		exit;
	}

	/* ------------------------------------------------------------------ Schedule changes */

	/**
	 * An event was saved. Its schedule is compared a few minutes later, so that an organizer moving bouts around sends
	 * one notification, not one per move: 5 minutes after the last save, at most 15 after the first.
	 */
	public static function saved( $tid ) {
		$tid   = (int) $tid;
		$first = (int) get_option( 'bcp_ring_pending_' . $tid );
		if ( ! $first ) {
			$first = time();
			update_option( 'bcp_ring_pending_' . $tid, $first, false );
		}
		$at   = min( time() + 5 * MINUTE_IN_SECONDS, $first + 15 * MINUTE_IN_SECONDS );
		$next = wp_next_scheduled( 'bcp_ring_schedule', array( $tid ) );
		if ( $next && $next >= $at ) {
			return;
		}
		if ( $next ) {
			wp_unschedule_event( $next, 'bcp_ring_schedule', array( $tid ) );
		}
		wp_schedule_single_event( $at, 'bcp_ring_schedule', array( $tid ) );
	}

	/** "Nov 18, 3:00 PM, ring 2" or "18 nov., 15 h 00, ring 2" for one [ number, date, time, ring ]. */
	private static function when( $b, $fr ) {
		$months = array( 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juill.', 'août', 'sept.', 'oct.', 'nov.', 'déc.' );
		$t      = strtotime( $b[1] . ' ' . ( $b[2] ? $b[2] : '12:00' ) . ' UTC' );
		$d      = $fr ? gmdate( 'j ', $t ) . $months[ (int) gmdate( 'n', $t ) - 1 ] : gmdate( 'M j', $t );
		return $d . ( $b[2] ? ', ' . gmdate( $fr ? 'G \h i' : 'g:i A', $t ) : '' ) . ( $b[3] ? ', ring ' . $b[3] : '' );
	}

	/** What the line is about: a bout, or the day's medical check and weigh-in (no number). */
	private static function what( $b, $fr ) {
		return '' === $b[0] ? ( $fr ? 'examen médical et pesée' : 'medical check and weigh-in' ) : ( $fr ? 'combat ' : 'bout ' ) . $b[0];
	}

	/** Tells each boxer, coach and official whose bouts were added, moved or taken off since the last time. */
	public static function notify_changes( $tid ) {
		$tid = (int) $tid;
		delete_option( 'bcp_ring_pending_' . $tid );
		$e = self::available() && class_exists( 'BTM_Participant' ) ? BTM_Participant::event( $tid ) : null;
		if ( ! $e ) {
			return;
		}
		$row = null;
		foreach ( BTM_DB::list_tournaments() as $r ) {
			$row = (int) $r['id'] === $tid ? $r : $row;
		}
		if ( ! $row || ! $row['published'] ) {
			return;
		}
		$today = wp_date( 'Y-m-d' );
		$now   = array();   // 'b<boxer id>' or 'o<official id>' => bout id => [ number, date, time, ring ]
		foreach ( $e['bouts'] as $x ) {
			if ( isset( $x['corners'] ) ) {
				return;   // the event hasn't been saved since the Events app began keeping each bout's ring and boxers
			}
			$b = array( (string) $x['num'], (string) $x['date'], (string) $x['time'], (int) $x['ring'] );
			foreach ( array( $x['red'], $x['blue'] ) as $aid ) {
				if ( '' !== $aid && empty( $e['boxers'][ $aid ]['withdrawn'] ) ) {
					if ( ! empty( $e['checks'][ $x['date'] ] ) ) {
						$now[ 'b' . $aid ][ 'check-' . $x['date'] ] = array( '', $b[1], substr( $e['checks'][ $x['date'] ], -5 ), 0 );
					}
					$now[ 'b' . $aid ][ $x['id'] ] = $b;
				}
			}
			foreach ( $e['planShown'] && isset( $e['plan'][ $x['id'] ] ) ? array_keys( $e['plan'][ $x['id'] ] ) : array() as $oid ) {
				$now[ 'o' . $oid ][ $x['id'] ] = $b;
			}
		}
		$old = get_option( 'bcp_ring_schedule_' . $tid );
		$old = is_array( $old ) ? $old : array();
		update_option( 'bcp_ring_schedule_' . $tid, $now, false );
		$lines = array();   // who => [ English, French ] lines
		foreach ( array_unique( array_merge( array_keys( $old ), array_keys( $now ) ) ) as $who ) {
			$a = isset( $old[ $who ] ) ? $old[ $who ] : array();
			$b = isset( $now[ $who ] ) ? $now[ $who ] : array();
			foreach ( $b as $id => $x ) {
				if ( $x[1] < $today || ( isset( $a[ $id ] ) && $a[ $id ] === $x ) ) {
					continue;
				}
				$was             = isset( $a[ $id ] ) && self::when( $a[ $id ], false ) !== self::when( $x, false ) ? $a[ $id ] : null;
				$lines[ $who ][] = array(
					self::what( $x, false ) . ', ' . self::when( $x, false ) . ( $was ? ' (was ' . self::when( $was, false ) . ')' : '' ),
					self::what( $x, true ) . ', ' . self::when( $x, true ) . ( $was ? ' (avant : ' . self::when( $was, true ) . ')' : '' ),
				);
			}
			foreach ( array_diff_key( $a, $b ) as $x ) {
				if ( $x[1] >= $today ) {
					$lines[ $who ][] = array( self::what( $x, false ) . ' (' . self::when( $x, false ) . ') is off your schedule', self::what( $x, true ) . ' (' . self::when( $x, true ) . ') retiré de l’horaire' );
				}
			}
		}
		if ( ! $lines ) {
			return;
		}
		BCP_Store::each(
			's_users',
			function ( $id, $u ) use ( $e, $lines, $tid, $row ) {
				if ( ! is_array( $u ) || empty( $u['id'] ) || 'approved' !== ( isset( $u['status'] ) ? $u['status'] : '' ) ) {
					return;
				}
				$rel = self::relation( $e, self::identity( $u, 0, BCP_Access::has_role( $u, 'coach' ) ? self::coached_by( $u['id'] ) : array() ) );
				if ( ! $rel ) {
					return;
				}
				$en = array();
				$fr = array();
				foreach ( array_merge( array_map( function ( $x ) { return array( 'b' . $x, false ); }, $rel['self'] ), array_map( function ( $x ) { return array( 'b' . $x, true ); }, $rel['boxers'] ), array_map( function ( $x ) { return array( 'o' . $x, false ); }, $rel['official'] ) ) as $w ) {
					foreach ( isset( $lines[ $w[0] ] ) ? $lines[ $w[0] ] : array() as $l ) {
						$n    = $w[1] ? $e['boxers'][ substr( $w[0], 1 ) ]['name'] . ', ' : '';
						$en[] = $n . $l[0];
						$fr[] = $n . $l[1];
					}
				}
				if ( ! $en ) {
					return;
				}
				$more = count( $en ) - 4;
				$nid  = 'nt-' . strtolower( wp_generate_password( 10, false ) );
				BCP_Store::put( 's_notifications', $nid, array(
					'id'     => $nid,
					'to'     => $u['id'],
					'text'   => $row['name'] . ', schedule update: ' . implode( '; ', array_slice( $en, 0, 4 ) ) . ( $more > 0 ? '; and ' . $more . ' more' : '' ) . '.',
					'textFr' => $row['name'] . ', mise à jour de l’horaire : ' . implode( '; ', array_slice( $fr, 0, 4 ) ) . ( $more > 0 ? '; et ' . $more . ' de plus' : '' ) . '.',
					'tab'    => 'EVENTS',
					'nav'    => array( 'focusEventId' => 'ring-' . $tid ),
					'at'     => gmdate( 'Y-m-d\TH:i:s\Z' ),
					'readBy' => array(),
					'_o'     => -time(),
				) );
			}
		);
	}

	/** The approved users who take part in an event (boxers, coaches, officials, medical staff), for other plugins. */
	public static function people( $tid ) {
		$e   = self::available() && class_exists( 'BTM_Participant' ) ? BTM_Participant::event( (int) $tid ) : null;
		$out = array();
		if ( $e ) {
			BCP_Store::each( 's_users', function ( $id, $u ) use ( $e, &$out ) {
				if ( is_array( $u ) && ! empty( $u['id'] ) && 'approved' === ( isset( $u['status'] ) ? $u['status'] : '' ) && self::relation( $e, self::identity( $u, 0, BCP_Access::has_role( $u, 'coach' ) ? self::coached_by( $u['id'] ) : array() ) ) ) {
					$out[] = $u;
				}
			} );
		}
		return $out;
	}

	/** coach id => ids of the boxers who chose them in the portal. */
	private static $coached = null;
	private static function coached_by( $coach_id ) {
		if ( null === self::$coached ) {
			self::$coached = array();
			BCP_Store::each( 's_users', function ( $id, $u ) {
				foreach ( is_array( $u ) && ! empty( $u['selectedCoachIds'] ) ? (array) $u['selectedCoachIds'] : array() as $c ) {
					self::$coached[ $c ][] = $u['id'];
				}
			} );
		}
		return isset( self::$coached[ $coach_id ] ) ? self::$coached[ $coach_id ] : array();
	}
}
