<?php
/**
 * REST API: /wp-json/bccal/v1/
 *   GET    events?from&to       every entry the visitor may see, plus what waits for them
 *   GET    event/<id>           one entry, wherever its date is (links from notifications)
 *   POST   events, events/<id>  add or change one of the calendar's own events
 *   DELETE events/<id>
 *   POST   events/<id>/decide   { ok, reason }: approve or turn down
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCCAL_REST {

	const NS = 'bccal/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		$open = '__return_true';   // each handler checks the person
		register_rest_route( self::NS, '/events', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'list_events' ), 'permission_callback' => $open ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'save' ), 'permission_callback' => $open ),
		) );
		register_rest_route( self::NS, '/events/(?P<id>\d+)', array(
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'save' ), 'permission_callback' => $open ),
			array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'delete' ), 'permission_callback' => $open ),
		) );
		register_rest_route( self::NS, '/events/(?P<id>\d+)/decide', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'decide' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/event/(?P<key>[A-Za-z0-9_.~:@+-]+)', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'one' ), 'permission_callback' => $open ) );
	}

	private static function err( $text, $status = 422 ) {
		return new WP_Error( 'bccal', $text, array( 'status' => $status ) );
	}

	private static function out( $data ) {
		$r = rest_ensure_response( $data );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	/** "HH:MM", or '' for anything else. */
	public static function time( $v ) {
		return is_scalar( $v ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v ) ? (string) $v : '';
	}

	public static function date( $v ) {
		return is_scalar( $v ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $v, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? (string) $v : '';
	}

	public static function list_events( WP_REST_Request $req ) {
		$from = self::date( $req->get_param( 'from' ) );
		$to   = self::date( $req->get_param( 'to' ) );
		if ( ! $from || ! $to || $to < $from || strtotime( $to ) - strtotime( $from ) > 800 * DAY_IN_SECONDS ) {
			return self::err( 'Give the first and last day, at most 800 days apart.', 400 );
		}
		$me = BCCAL_People::me();
		return self::out( array( 'from' => $from, 'to' => $to, 'events' => BCCAL_Sources::events( $from, $to, $me ), 'inbox' => BCCAL_Sources::inbox( $me ) ) );
	}

	public static function one( WP_REST_Request $req ) {
		$key = rawurldecode( (string) $req['key'] );
		$me  = BCCAL_People::me();
		if ( preg_match( '/^own-(\d+)(?:@(\d{4}-\d{2}-\d{2}))?$/', $key, $m ) ) {
			$e = BCCAL_Store::get( (int) $m[1] );
			if ( $e && BCCAL_Sources::visible( $e, $me ) ) {
				$day = isset( $m[2] ) && in_array( $m[2], BCCAL_Store::occurrences( $e, $m[2], $m[2] ), true ) ? $m[2] : '';
				return self::out( BCCAL_Sources::own_entry( $e, $me, $day ) );
			}
		} else {
			foreach ( BCCAL_Sources::events( '2000-01-01', '2100-01-01', $me ) as $e ) {
				if ( $e['id'] === $key ) {
					return self::out( $e );
				}
			}
		}
		return self::err( 'This event isn’t on the calendar, or you need to sign in to see it.', 404 );
	}

	/** Checks and cleans what the form sends. Returns the fields, or a WP_Error. */
	private static function clean( $d ) {
		$s = function ( $k, $max = 250 ) use ( $d ) { return isset( $d[ $k ] ) && is_scalar( $d[ $k ] ) ? mb_substr( sanitize_text_field( (string) $d[ $k ] ), 0, $max ) : ''; };
		$l = function ( $k ) use ( $d ) { return isset( $d[ $k ] ) && is_scalar( $d[ $k ] ) ? mb_substr( sanitize_textarea_field( (string) $d[ $k ] ), 0, 6000 ) : ''; };
		$one = function ( $k, $of ) use ( $s ) { return in_array( $s( $k ), $of, true ) ? $s( $k ) : ''; };
		$type = $s( 'type' );
		if ( empty( BCCAL_Store::TYPES[ $type ]['own'] ) ) {
			return self::err( 'Choose the kind of event. Boxing shows and tournaments are added in Competitions.' );
		}
		$e = array(
			'type'          => $type,
			'province'      => isset( BCCAL_Store::PROVINCES[ $s( 'province' ) ] ) ? $s( 'province' ) : '',
			'title'         => $s( 'title' ),
			'titleFr'       => $s( 'titleFr' ),
			'start'         => self::date( $s( 'start' ) ),
			'end'           => self::date( $s( 'end' ) ),
			'startTime'     => self::time( $s( 'startTime' ) ),
			'endTime'       => self::time( $s( 'endTime' ) ),
			'tz'            => in_array( $s( 'tz' ), array_column( BCCAL_Store::PROVINCES, 2 ), true ) ? $s( 'tz' ) : '',
			'location'      => $s( 'location' ),
			'locationFr'    => $s( 'locationFr' ),
			'delivery'      => $one( 'delivery', array( 'inperson', 'online', 'hybrid' ) ),
			'language'      => $one( 'language', array( 'en', 'fr', 'both' ) ),
			'host'          => $s( 'host' ),
			'hostFr'        => $s( 'hostFr' ),
			'link'          => $s( 'link', 1000 ),
			'linkFr'        => $s( 'linkFr', 1000 ),
			'contactName'   => $s( 'contactName' ),
			'contactEmail'  => sanitize_email( $s( 'contactEmail' ) ),
			'description'   => $l( 'description' ),
			'descriptionFr' => $l( 'descriptionFr' ),
			'repeat'        => $one( 'repeat', array( 'weekly', 'biweekly', 'monthly' ) ),
			'repeatUntil'   => self::date( $s( 'repeatUntil' ) ),
			'status'        => $one( 'status', array( 'scheduled', 'postponed', 'cancelled' ) ),
			'isPublic'      => ! empty( $d['isPublic'] ),
		);
		$course = in_array( $type, array( 'coaching', 'officials', 'medical' ), true );
		foreach ( BCCAL_Store::DETAILS as $k ) {
			$e[ $k ] = $course ? ( 'registerBy' === $k ? self::date( $s( $k ) ) : $s( $k, 120 ) ) : '';
		}
		// one language is enough to save; the form says which texts the other one still misses
		if ( '' === BCCAL_Store::text( $e, 'title', false ) || '' === $e['start'] || ( '' === BCCAL_Store::text( $e, 'location', false ) && 'online' !== $e['delivery'] ) ) {
			return self::err( 'Add a title, a start date and a location.' );
		}
		$e['end'] = $e['end'] ? $e['end'] : $e['start'];
		if ( $e['end'] < $e['start'] ) {
			return self::err( 'The end date can’t be before the start date.' );
		}
		if ( strtotime( $e['end'] ) - strtotime( $e['start'] ) > 92 * DAY_IN_SECONDS ) {
			return self::err( 'An event can last three months at most. Check the dates.' );
		}
		if ( $e['startTime'] && $e['endTime'] && $e['endTime'] <= $e['startTime'] ) {
			return self::err( 'The end time must be after the start time.' );
		}
		if ( $e['endTime'] && ! $e['startTime'] ) {
			return self::err( 'Add a start time too.' );
		}
		if ( $e['repeat'] ) {
			if ( ! $e['repeatUntil'] || $e['repeatUntil'] <= $e['start'] ) {
				return self::err( 'Say until when the event repeats.' );
			}
			if ( strtotime( $e['repeatUntil'] ) - strtotime( $e['start'] ) > 2 * YEAR_IN_SECONDS ) {
				return self::err( 'An event can repeat for two years at most.' );
			}
			if ( strtotime( $e['end'] ) - strtotime( $e['start'] ) >= ( 'weekly' === $e['repeat'] ? 7 : ( 'biweekly' === $e['repeat'] ? 14 : 28 ) ) * DAY_IN_SECONDS ) {
				return self::err( 'The event is longer than the time between two dates of the series.' );
			}
		} else {
			$e['repeatUntil'] = '';
		}
		foreach ( array( 'link', 'linkFr' ) as $k ) {
			if ( '' !== $e[ $k ] ) {
				$e[ $k ] = esc_url_raw( preg_match( '#^https?://#i', $e[ $k ] ) ? $e[ $k ] : 'https://' . $e[ $k ], array( 'http', 'https' ) );
			}
		}
		return $e;
	}

	public static function save( WP_REST_Request $req ) {
		$me = BCCAL_People::me();
		if ( ! BCCAL_People::can_add( $me ) ) {
			return self::err( 'Sign in as a coach, an official, a medical official or an administrator to add events.', 403 );
		}
		$old = null;
		if ( $req['id'] ) {
			$old = BCCAL_Store::get( (int) $req['id'] );
			if ( ! $old ) {
				return self::err( 'This event is no longer on the calendar.', 404 );
			}
			if ( ! BCCAL_People::can_edit( $old, $me ) ) {
				return self::err( 'Only the organizer and administrators can change this event.', 403 );
			}
		}
		$e = self::clean( (array) $req->get_json_params() );
		if ( is_wp_error( $e ) ) {
			return $e;
		}
		$stamp = array( 'by' => $me['id'], 'byName' => $me['name'], 'at' => gmdate( 'Y-m-d\TH:i:s' ) );
		$same  = $old && $old['province'] === $e['province'] && $old['type'] === $e['type'];
		$runs  = '' !== $me['ptso'] && $me['ptso'] === $e['province'];
		// Approvals. An administrator's own save is their approval. A PTSO correcting an event of its own that Boxing Canada
		// already approved keeps that approval (same province and kind); anyone else's change is approved again.
		$e['ptsoOk'] = '' === $e['province'] ? null : ( $runs ? $stamp : ( $me['nso'] && $same && ! empty( $old['ptsoOk'] ) ? $old['ptsoOk'] : null ) );
		$e['nsoOk']  = $me['nso'] ? $stamp : ( $runs && $same && ! empty( $old['nsoOk'] ) ? $old['nsoOk'] : null );
		$e['rejection'] = null;
		$e['id']          = $old ? $old['id'] : 0;
		$e['source']      = $old ? $old['source'] : '';
		$e['createdBy']   = $old ? $old['createdBy'] : $me['id'];
		$e['createdName'] = $old ? ( isset( $old['createdName'] ) ? $old['createdName'] : '' ) : $me['name'];
		if ( '' === $e['status'] ) {
			$e['status'] = 'scheduled';
		}
		$id = BCCAL_Store::save( $e );
		if ( ! $id ) {
			return self::err( 'The event couldn’t be saved. Please try again.', 500 );
		}
		$e = BCCAL_Store::get( $id );
		if ( ! $old || BCCAL_Store::state( $old ) !== BCCAL_Store::state( $e ) ) {
			BCCAL_People::tell_approvers( $e, $me );
		}
		return self::out( BCCAL_Sources::own_entry( $e, $me ) );
	}

	public static function delete( WP_REST_Request $req ) {
		$me = BCCAL_People::me();
		$e  = BCCAL_Store::get( (int) $req['id'] );
		if ( ! $e ) {
			return self::err( 'This event is no longer on the calendar.', 404 );
		}
		if ( ! BCCAL_People::can_edit( $e, $me ) ) {
			return self::err( 'Only the organizer and administrators can remove this event.', 403 );
		}
		BCCAL_Store::delete( $e['id'] );
		return self::out( array( 'removed' => true ) );
	}

	public static function decide( WP_REST_Request $req ) {
		$me = BCCAL_People::me();
		$e  = BCCAL_Store::get( (int) $req['id'] );
		if ( ! $e ) {
			return self::err( 'This event is no longer on the calendar.', 404 );
		}
		$as = BCCAL_People::can_approve( $e, $me );
		if ( ! $as ) {
			return self::err( 'This event isn’t waiting for your approval.', 403 );
		}
		$d     = (array) $req->get_json_params();
		$stamp = array( 'by' => $me['id'], 'byName' => $me['name'], 'at' => gmdate( 'Y-m-d\TH:i:s' ) );
		if ( ! empty( $d['ok'] ) ) {
			$e[ 'ptso' === $as ? 'ptsoOk' : 'nsoOk' ] = $stamp;
		} else {
			$why = isset( $d['reason'] ) && is_scalar( $d['reason'] ) ? sanitize_textarea_field( (string) $d['reason'] ) : '';
			if ( '' === $why ) {
				return self::err( 'Give the organizer a reason.' );
			}
			$e['rejection'] = $stamp + array( 'reason' => mb_substr( $why, 0, 1000 ), 'stage' => 'ptso' === $as ? 'PTSO' : 'NSO' );
		}
		BCCAL_Store::save( $e );
		$e = BCCAL_Store::get( $e['id'] );
		BCCAL_People::tell_organizer( $e, $me );
		if ( ! empty( $d['ok'] ) && 'ptso' === $as ) {
			BCCAL_People::tell_approvers( $e, $me );   // now Boxing Canada's turn
		}
		return self::out( BCCAL_Sources::own_entry( $e, $me ) );
	}
}
