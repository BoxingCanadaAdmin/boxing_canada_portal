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
	}

	public static function routes() {
		register_rest_route( BCP_REST::NS, '/ring-events', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'rest' ), 'permission_callback' => '__return_true' ) );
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
	 * Published events for everyone, signed in or not (they are public on the website). Events that aren't published
	 * only for people who can open them in the Events app, NSO Administrators, and the PTSO Administrators of the
	 * province whose sanction request the event was made from.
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

		$out = array();
		foreach ( BTM_DB::list_tournaments() as $r ) {
			$id       = (int) $r['id'];
			$sanction = isset( $from[ $id ] ) ? BCP_Store::get( 's_sanctions', BCP_Store::safe_id( $from[ $id ] ) ) : null;
			$province = is_array( $sanction ) && isset( $sanction['type'] ) && 'NSO' !== $sanction['type'] && ! empty( $sanction['province'] ) ? (string) $sanction['province'] : '';
			$opens    = $staff || in_array( $id, $own, true );
			$public   = ! empty( $r['published'] );
			if ( ! $public && ! $opens && 'nsoadmin' !== $c['role'] && ! ( 'ptso' === $c['role'] && $province && $province === $c['province'] ) ) {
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
				'mine'       => $public && self::takes_part( $id, (string) $r['updated'], $c ),
			);
		}
		return array(
			'available' => true,
			'eventsUrl' => $page,
			'appUrl'    => ( $staff || $own ) && class_exists( 'BTM_Start' ) ? BTM_Start::url() : '',
			'events'    => $out,
		);
	}

	private static function day( $s, $k ) {
		return isset( $s->$k ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $s->$k ) ? (string) $s->$k : '';
	}

	/** The signed-in boxer is entered in the event, or the official is on its published officials list. */
	private static function takes_part( $tid, $updated, $c ) {
		if ( ! in_array( $c['role'], array( 'boxer', 'official' ), true ) || ! is_array( $c['doc'] ) ) {
			return false;
		}
		$full = isset( $c['doc']['trackie']['MEMBER #'] ) ? trim( (string) $c['doc']['trackie']['MEMBER #'] ) : '';
		if ( '' === $full ) {
			return false;
		}
		$people = self::people( $tid, $updated );
		$key    = self::person_key( $full );
		return in_array( $key, $people[ 'boxer' === $c['role'] ? 'boxers' : 'officials' ], true );
	}

	/** The person behind a membership number: it stays the same from season to season, the full number doesn't. */
	private static function person_key( $number ) {
		$p = BCP_Accounts::trackie_person_no( array( 'trackie' => array( 'MEMBER #' => $number ) ) );
		return '' !== $p ? 'p' . $p : 'n' . strtoupper( trim( (string) $number ) );
	}

	/** Who takes part in an event, by membership number; worked out again only when the event changes. */
	private static function people( $tid, $updated ) {
		$ck  = 'bcp_ring_people_' . (int) $tid;
		$hit = get_transient( $ck );
		if ( is_array( $hit ) && isset( $hit['v'] ) && $hit['v'] === $updated ) {
			return $hit;
		}
		$out = array( 'v' => $updated, 'boxers' => array(), 'officials' => array() );
		$row = BTM_DB::get( $tid );
		$t   = $row && is_object( $row['data'] ) ? $row['data'] : (object) array();
		foreach ( isset( $t->athletes ) ? (array) $t->athletes : array() as $a ) {
			if ( is_object( $a ) && empty( $a->removed ) && ! empty( $a->membership ) ) {
				$out['boxers'][] = self::person_key( (string) $a->membership );
			}
		}
		if ( ! empty( $t->settings->publishOfficials ) ) {   // assignments the organizer hasn't published stay private
			foreach ( isset( $t->officials ) ? (array) $t->officials : array() as $o ) {
				if ( is_object( $o ) && empty( $o->removed ) && ! empty( $o->member ) ) {
					$out['officials'][] = self::person_key( (string) $o->member );
				}
			}
		}
		set_transient( $ck, $out, 30 * DAY_IN_SECONDS );
		return $out;
	}
}
