<?php
/**
 * The calendar in Outlook, Apple Calendar and Google Calendar (iCalendar).
 *   /?bccal_ics=1                         the public calendar; &ptso=ON (that PTSO and national events), &type=coaching,officials, &lang=fr
 *   /?bccal_ics=1&event=<id>              one event, to add to a calendar
 *   /?bccal_ics=1&u=<user>&k=<key>        a person's own link: everything they can see; &mine=1 for only what they take part in
 * The key is private to the person and can be replaced (the old link then stops working).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCCAL_Ics {

	const KEY = 'bccal_feed_key';

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'serve' ), 0 );
		add_action( 'rest_api_init', function () {
			register_rest_route( BCCAL_REST::NS, '/feed-key', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'new_key' ), 'permission_callback' => 'is_user_logged_in' ) );
		} );
	}

	/** The signed-in person's own link ('' for visitors). */
	public static function my_url() {
		$id = get_current_user_id();
		if ( ! $id ) {
			return '';
		}
		$k = (string) get_user_meta( $id, self::KEY, true );
		if ( '' === $k ) {
			$k = self::make_key( $id );
		}
		return add_query_arg( array( 'bccal_ics' => 1, 'u' => $id, 'k' => $k ), home_url( '/' ) );
	}

	private static function make_key( $id ) {
		$k = bin2hex( random_bytes( 20 ) );
		update_user_meta( $id, self::KEY, $k );
		return $k;
	}

	public static function new_key() {
		self::make_key( get_current_user_id() );
		return rest_ensure_response( array( 'url' => self::my_url() ) );
	}

	private static function arg( $k ) {
		return isset( $_GET[ $k ] ) && is_scalar( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	public static function serve() {
		if ( '' === self::arg( 'bccal_ics' ) ) {
			return;
		}
		$fr   = 'fr' === self::arg( 'lang' );
		$from = gmdate( 'Y-m-d', time() - 90 * DAY_IN_SECONDS );
		$to   = gmdate( 'Y-m-d', time() + 550 * DAY_IN_SECONDS );
		nocache_headers();
		if ( '' !== self::arg( 'event' ) ) {
			$me  = BCCAL_People::me();
			$req = new WP_REST_Request( 'GET' );
			$req->set_url_params( array( 'key' => self::arg( 'event' ) ) );
			$e = BCCAL_REST::one( $req );
			if ( is_wp_error( $e ) ) {
				status_header( 404 );
				exit;
			}
			$e = $e->get_data();
			self::send( array( $e ), sanitize_title( BCCAL_Store::text( $e, 'title', $fr ) ) . '.ics', '', $fr );
		}
		$own = '' !== self::arg( 'u' );
		if ( $own ) {
			$id  = absint( self::arg( 'u' ) );
			$key = $id ? (string) get_user_meta( $id, self::KEY, true ) : '';
			if ( '' === $key || ! hash_equals( $key, self::arg( 'k' ) ) ) {
				status_header( 404 );
				exit;
			}
			wp_set_current_user( $id );   // reads the calendar as this person; nothing else happens on this address
		} else {
			wp_set_current_user( 0 );     // the public calendar, also when opened by someone signed in
		}
		if ( class_exists( 'BCP_Access' ) ) {
			BCP_Access::reset_context();
		}
		BCCAL_People::reset();
		$list = self::filter( BCCAL_Sources::events( $from, $to, BCCAL_People::me() ), self::arg( 'ptso' ), self::arg( 'type' ), $own && '' !== self::arg( 'mine' ) );
		$list = array_filter( $list, function ( $e ) use ( $own ) { return $own || 'published' === $e['state']; } );
		self::send( $list, 'boxing-canada.ics', $fr ? 'Boxe Canada' : 'Boxing Canada', $fr );
	}

	/** A PTSO's calendar is its own events and the national ones. */
	public static function filter( $list, $ptso, $types, $mine = false ) {
		$ptso  = strtoupper( $ptso );
		$types = array_filter( explode( ',', $types ) );
		return array_filter( $list, function ( $e ) use ( $ptso, $types, $mine ) {
			return ( ! isset( BCCAL_Store::PROVINCES[ $ptso ] ) || '' === $e['province'] || $e['province'] === $ptso ) && ( ! $types || in_array( $e['type'], $types, true ) ) && ( ! $mine || $e['mine'] );
		} );
	}

	/* ------------------------------------------------------------------ Writing iCalendar */

	private static function esc( $s ) {
		return str_replace( array( '\\', ';', ',', "\r\n", "\r", "\n" ), array( '\\\\', '\\;', '\\,', '\n', '\n', '\n' ), (string) $s );
	}

	/** Lines of at most 75 bytes, never cutting a character in two. */
	private static function fold( $line ) {
		$out   = '';
		$limit = 75;
		while ( strlen( $line ) > $limit ) {
			$cut = $limit;
			while ( $cut > 0 && 0x80 === ( ord( $line[ $cut ] ) & 0xC0 ) ) {
				$cut--;
			}
			$out  .= substr( $line, 0, $cut ) . "\r\n ";
			$line  = substr( $line, $cut );
			$limit = 74;
		}
		return $out . $line . "\r\n";
	}

	private static function utc( $date, $time, $tz ) {
		$d = new DateTimeImmutable( $date . ' ' . $time, new DateTimeZone( $tz ) );
		return $d->setTimezone( new DateTimeZone( 'UTC' ) );
	}

	/** [ start line, end line, id suffix ] for each block of time: one per day when the days have times, else the whole days. */
	private static function blocks( $e ) {
		$days = array();
		if ( ! empty( $e['async'] ) && $e['startTime'] && $e['endTime'] ) {   // open from one moment to another
			return array( array( self::utc( $e['start'], $e['startTime'], $e['tz'] ), self::utc( $e['end'], $e['endTime'], $e['tz'] ), '' ) );
		}
		if ( $e['days'] ) {
			$days = array_values( array_filter( $e['days'], function ( $d ) { return '' !== $d['start']; } ) );
		} elseif ( $e['startTime'] ) {
			for ( $t = strtotime( $e['start'] . ' UTC' ), $i = 0; gmdate( 'Y-m-d', $t ) <= $e['end'] && $i < 31; $t += DAY_IN_SECONDS, $i++ ) {
				$days[] = array( 'date' => gmdate( 'Y-m-d', $t ), 'start' => $e['startTime'], 'end' => $e['endTime'] );
			}
		}
		$out = array();
		foreach ( $days as $i => $d ) {
			$a     = self::utc( $d['date'], $d['start'], $e['tz'] );
			$b     = '' !== $d['end'] && $d['end'] > $d['start'] ? self::utc( $d['date'], $d['end'], $e['tz'] ) : $a->modify( '+2 hours' );
			$out[] = array( $a, $b, $i ? '-' . $d['date'] : '' );
		}
		return $out;
	}

	private static function send( $list, $file, $name, $fr ) {
		$host  = wp_parse_url( home_url(), PHP_URL_HOST );
		$lines = array( 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Boxing Canada//Calendar//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH' );
		if ( '' !== $name ) {
			$lines[] = 'X-WR-CALNAME:' . self::esc( $name );
			$lines[] = 'REFRESH-INTERVAL;VALUE=DURATION:PT6H';
			$lines[] = 'X-PUBLISHED-TTL:PT6H';
		}
		foreach ( $list as $e ) {
			$t     = BCCAL_Store::TYPES[ $e['type'] ];
			$title = BCCAL_Store::text( $e, 'title', $fr );
			if ( 'cancelled' === $e['status'] ) {
				$title = ( $fr ? 'ANNULÉ : ' : 'CANCELLED: ' ) . $title;
			} elseif ( 'postponed' === $e['status'] ) {
				$title = ( $fr ? 'REPORTÉ : ' : 'POSTPONED: ' ) . $title;
			} elseif ( 'published' !== $e['state'] && 'members' !== $e['state'] ) {
				$title = ( $fr ? '(À confirmer) ' : '(Not confirmed) ' ) . $title;
			}
			$host_name = BCCAL_Store::text( $e, 'host', $fr );
			$place     = BCCAL_Store::text( $e, 'location', $fr );
			$url  = BCCAL_Page::url( array( 'event' => $e['id'] ) );
			$desc = implode( "\n", array_filter( array( $t[ $fr ? 'oneFr' : 'one' ] . ( $host_name ? ', ' . $host_name : '' ), BCCAL_Store::text( $e, 'description', $fr ), BCCAL_Store::text( $e, 'link', $fr ), $url ) ) );
			$tail = array( 'SUMMARY:' . self::esc( $title ), 'DESCRIPTION:' . self::esc( $desc ), 'CATEGORIES:' . self::esc( $t[ $fr ? 'fr' : 'en' ] ), 'URL:' . $url );
			if ( $place ) {
				$tail[] = 'LOCATION:' . self::esc( $place );
			}
			$tail[] = 'STATUS:' . ( 'cancelled' === $e['status'] ? 'CANCELLED' : ( 'published' === $e['state'] || 'members' === $e['state'] ? 'CONFIRMED' : 'TENTATIVE' ) );
			$blocks = self::blocks( $e );
			$uid    = 'UID:bccal-' . $e['id'];
			$stamp  = 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' );
			if ( ! $blocks ) {
				$lines = array_merge( $lines, array( 'BEGIN:VEVENT', $uid . '@' . $host, $stamp, 'DTSTART;VALUE=DATE:' . str_replace( '-', '', $e['start'] ), 'DTEND;VALUE=DATE:' . gmdate( 'Ymd', strtotime( $e['end'] . ' UTC' ) + DAY_IN_SECONDS ) ), $tail, array( 'END:VEVENT' ) );
			}
			foreach ( $blocks as $b ) {
				$lines = array_merge( $lines, array( 'BEGIN:VEVENT', $uid . $b[2] . '@' . $host, $stamp, 'DTSTART:' . $b[0]->format( 'Ymd\THis\Z' ), 'DTEND:' . $b[1]->format( 'Ymd\THis\Z' ) ), $tail, array( 'END:VEVENT' ) );
			}
		}
		$lines[] = 'END:VCALENDAR';
		status_header( 200 );
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		header( 'Content-Disposition: ' . ( '' === $name ? 'attachment' : 'inline' ) . '; filename="' . sanitize_file_name( $file ) . '"' );
		echo implode( '', array_map( array( __CLASS__, 'fold' ), $lines ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar text, escaped above.
		exit;
	}
}
