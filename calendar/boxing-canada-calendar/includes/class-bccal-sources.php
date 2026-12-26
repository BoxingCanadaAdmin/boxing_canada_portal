<?php
/**
 * Every date on the calendar, in one shape, whichever app it lives in:
 *  - Competitions (Boxing Canada Tournaments): shows and tournaments;
 *  - the Portal: competitions kept only there, and sanction requests waiting for a decision (administrators and the applicant);
 *  - Governance (Boxing Canada Committees): committee meetings;
 *  - the calendar's own events.
 * The other apps are only read. Each entry says where it is changed (edit) and what this person may see of it.
 *
 * Dates are plain days and times of day at the event's own place; tz is that place's time zone.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCCAL_Sources {

	const DATE = '/^\d{4}-\d{2}-\d{2}$/';

	/** All entries $me may see that touch the days $from to $to, soonest first. */
	public static function events( $from, $to, $me ) {
		$ring = self::ring( $me );
		$out  = array_merge( $ring, self::portal( $ring, $me ), self::sanctions( $me ), self::meetings( $from, $to, $me ), self::own( $from, $to, $me ) );
		$out  = array_values( array_filter( $out, function ( $e ) use ( $from, $to ) { return $e['start'] <= $to && $e['end'] >= $from; } ) );
		usort( $out, function ( $a, $b ) { return strcmp( $a['start'] . ( $a['startTime'] ? $a['startTime'] : '00:00' ) . $a['title'], $b['start'] . ( $b['startTime'] ? $b['startTime'] : '00:00' ) . $b['title'] ); } );
		return $out;
	}

	private static function entry( $x ) {
		return array_merge(
			array(
				'id' => '', 'src' => '', 'type' => 'other', 'title' => '', 'titleFr' => '', 'province' => '', 'start' => '', 'end' => '', 'startTime' => '', 'endTime' => '', 'tz' => '', 'days' => array(),
				'location' => '', 'host' => '', 'description' => '', 'descriptionFr' => '', 'link' => '', 'state' => 'published', 'status' => 'scheduled', 'isPublic' => true, 'mine' => array(),
				'view' => null,   // the event's page in its own app: { app, url }
				'edit' => null,   // where it is changed: { app, url }; the calendar's own events are changed here (can.edit)
			),
			$x
		);
	}

	public static function tz( $province ) {
		return isset( BCCAL_Store::PROVINCES[ $province ] ) ? BCCAL_Store::PROVINCES[ $province ][2] : self::site_tz();
	}

	/** The website's time zone by name (Toronto when it is set as a plain offset). */
	public static function site_tz() {
		$z = wp_timezone_string();
		return in_array( $z, timezone_identifiers_list(), true ) && 'UTC' !== $z ? $z : 'America/Toronto';
	}

	public static function portal_link( $tab, $id = '' ) {
		return class_exists( 'BCP_REST' ) ? BCP_REST::portal_url() . '#open-' . $tab . ( '' !== $id ? '-' . rawurlencode( $id ) : '' ) : '';
	}

	/* ------------------------------------------------------------------ Competitions */

	/**
	 * What the list of events doesn't say (start times, time zone, show or tournament, province), kept between visits:
	 * an event's file is large, so it is opened again only after it changed, and at most every five minutes.
	 */
	private static function ring_details( $rows ) {
		$cache = get_option( 'bccal_ring', array() );
		$cache = is_array( $cache ) ? $cache : array();
		$dirty = false;
		$keep  = array();
		foreach ( $rows as $r ) {
			$id  = (int) $r['id'];
			$old = isset( $cache[ $id ] ) ? $cache[ $id ] : null;
			if ( $old && ( $old['updated'] === $r['updated'] || $old['read'] > time() - 5 * MINUTE_IN_SECONDS ) ) {
				$keep[ $id ] = $old;
				continue;
			}
			$x    = array( 'updated' => $r['updated'], 'read' => time(), 'simple' => false, 'tz' => '', 'province' => '', 'host' => '', 'days' => array() );
			$full = BTM_DB::get( $id );
			$t    = $full && is_object( $full['data'] ) ? $full['data'] : null;
			$s    = $t && isset( $t->settings ) && is_object( $t->settings ) ? $t->settings : (object) array();
			$x['simple'] = ! empty( $s->simple );
			$x['tz']     = isset( $s->timezone ) && in_array( (string) $s->timezone, timezone_identifiers_list(), true ) ? (string) $s->timezone : '';
			if ( $t && isset( $t->sanction ) && is_object( $t->sanction ) ) {
				$x['host']     = isset( $t->sanction->club ) ? (string) $t->sanction->club : '';
				$x['province'] = isset( $t->sanction->province, $t->sanction->type ) && 'NSO' !== $t->sanction->type ? (string) $t->sanction->province : '';
			}
			foreach ( isset( $s->days ) ? (array) $s->days : array() as $d ) {
				if ( ! is_object( $d ) || empty( $d->date ) || ! preg_match( self::DATE, (string) $d->date ) ) {
					continue;
				}
				$from = array();
				$to   = array();
				foreach ( isset( $d->sessions ) ? (array) $d->sessions : array() as $ses ) {
					$from[] = is_object( $ses ) && isset( $ses->start ) ? BCCAL_REST::time( $ses->start ) : '';
					$to[]   = is_object( $ses ) && isset( $ses->end ) ? BCCAL_REST::time( $ses->end ) : '';
				}
				$from = array_filter( $from );
				$to   = array_filter( $to );
				$x['days'][] = array( 'date' => (string) $d->date, 'start' => $from ? min( $from ) : '', 'end' => $to ? max( $to ) : '' );
			}
			unset( $full, $t, $s );
			$keep[ $id ] = $x;
			$dirty       = true;
		}
		if ( $dirty || count( $keep ) !== count( $cache ) ) {
			update_option( 'bccal_ring', $keep, false );
		}
		return $keep;
	}

	/** A one-day event run in the simple view, or not named as a tournament, is a boxing show. */
	private static function ring_type( $name, $one_day, $simple ) {
		return $one_day && ( $simple || ! preg_match( '/tourn|championship|championnat|tournoi|national|provincial|golden glove|gants dor|gants d.or|trials|qualif|\bcup\b|\bcoupe\b/iu', $name ) ) ? 'show' : 'tournament';
	}

	private static function ring( $me ) {
		if ( ! class_exists( 'BTM_DB' ) || ! method_exists( 'BTM_DB', 'list_tournaments' ) ) {
			return array();
		}
		$rows = BTM_DB::list_tournaments();
		if ( class_exists( 'BCP_Ring_Events' ) && class_exists( 'BCP_Access' ) ) {
			$c = $me['context'] ? $me['context'] : BCP_Access::context();
			if ( $me['nso'] ) {
				$c['role'] = 'nsoadmin';   // also a website administrator without a portal profile
			}
			$data = BCP_Ring_Events::data( $c );   // who sees which event, and their part in it: the portal's own rules
			$list = $data['events'];
		} else {
			$page = class_exists( 'BTM_UI' ) ? BTM_UI::events_url() : '';
			$all  = class_exists( 'BTM_REST' ) && BTM_REST::can_manage();
			$list = array();
			foreach ( $rows as $r ) {
				$s    = is_object( $r['summary'] ) ? $r['summary'] : (object) array();
				$open = $all || ( class_exists( 'BTM_Organizers' ) && BTM_Organizers::organizes( (int) $r['id'] ) );
				if ( ! $r['published'] && ! $open ) {
					continue;
				}
				$list[] = array( 'id' => (int) $r['id'], 'name' => $r['name'], 'start' => isset( $s->start ) ? (string) $s->start : '', 'end' => ! empty( $s->end ) ? (string) $s->end : ( isset( $s->start ) ? (string) $s->start : '' ), 'venue' => isset( $s->venue ) ? (string) $s->venue : '', 'published' => (bool) $r['published'], 'province' => 'national', 'sanctionId' => '', 'url' => $r['published'] && $page ? $page . '#t' . (int) $r['id'] : '', 'openUrl' => $open && class_exists( 'BTM_App' ) ? BTM_App::url() . '#t' . (int) $r['id'] : '', 'my' => null );
			}
		}
		$more = self::ring_details( $rows );
		$out  = array();
		foreach ( $list as $r ) {
			if ( ! preg_match( self::DATE, (string) $r['start'] ) ) {
				continue;   // no date yet
			}
			$x    = isset( $more[ $r['id'] ] ) ? $more[ $r['id'] ] : array( 'simple' => false, 'tz' => '', 'province' => '', 'host' => '', 'days' => array() );
			$prov = isset( BCCAL_Store::PROVINCES[ $r['province'] ] ) ? $r['province'] : ( isset( BCCAL_Store::PROVINCES[ $x['province'] ] ) ? $x['province'] : '' );
			$end  = preg_match( self::DATE, (string) $r['end'] ) && $r['end'] >= $r['start'] ? $r['end'] : $r['start'];
			$one  = $end === $r['start'];
			$days = array_values( array_filter( $x['days'], function ( $d ) use ( $r, $end ) { return $d['date'] >= $r['start'] && $d['date'] <= $end; } ) );
			$out[] = self::entry( array(
				'id'         => 'ring-' . $r['id'],
				'src'        => 'competitions',
				'type'       => self::ring_type( $r['name'], $one, $x['simple'] ),
				'title'      => $r['name'],
				'province'   => $prov,
				'start'      => $r['start'],
				'end'        => $end,
				'startTime'  => $days && $days[0]['date'] === $r['start'] ? $days[0]['start'] : '',
				'endTime'    => $one && $days ? $days[0]['end'] : '',
				'days'       => count( $days ) > 1 ? $days : array(),
				'tz'         => $x['tz'] ? $x['tz'] : self::tz( $prov ),
				'location'   => $r['venue'],
				'host'       => $x['host'],
				'state'      => $r['published'] ? 'published' : 'private',
				'isPublic'   => (bool) $r['published'],
				'mine'       => $r['my'] ? array_values( $r['my']['roles'] ) : array(),
				'sanctionId' => $r['sanctionId'],
				'view'       => $r['url'] ? array( 'app' => 'competitions', 'url' => $r['url'] ) : null,
				'edit'       => $r['openUrl'] ? array( 'app' => 'competitions', 'url' => $r['openUrl'] ) : null,
			) );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ The portal */

	private static function key( $name, $date ) {
		return trim( preg_replace( '/[^a-z0-9]+/', ' ', strtolower( remove_accents( (string) $name ) ) ) ) . '|' . $date;
	}

	/** Competitions the portal has and the Competitions app doesn't (the same matching as in the portal). */
	private static function portal( $ring, $me ) {
		if ( ! class_exists( 'BCP_Store' ) ) {
			return array();
		}
		$sids = array();
		$keys = array();
		foreach ( $ring as $r ) {
			if ( ! empty( $r['sanctionId'] ) ) {
				$sids[ $r['sanctionId'] ] = true;
			} else {
				$keys[ self::key( $r['title'], $r['start'] ) ] = true;
			}
		}
		// visitors aren't told which sanction request an event came from: match those by name and date
		if ( ! $me['signed'] ) {
			foreach ( $ring as $r ) {
				$keys[ self::key( $r['title'], $r['start'] ) ] = true;
			}
		}
		$out = array();
		foreach ( BCP_Store::all( 's_events' ) as $ev ) {
			if ( ! is_array( $ev ) || empty( $ev['id'] ) || empty( $ev['date'] ) || ! preg_match( self::DATE, (string) $ev['date'] ) ) {
				continue;
			}
			$public = ! isset( $ev['isPublic'] ) || false !== $ev['isPublic'];
			if ( ( ! $public && ! $me['signed'] ) || ( ! empty( $ev['sanctionId'] ) && isset( $sids[ $ev['sanctionId'] ] ) ) || isset( $keys[ self::key( $ev['name'], $ev['date'] ) ] ) ) {
				continue;
			}
			$prov  = isset( $ev['province'], BCCAL_Store::PROVINCES[ $ev['province'] ] ) ? $ev['province'] : '';
			$end   = ! empty( $ev['endDate'] ) && preg_match( self::DATE, $ev['endDate'] ) && $ev['endDate'] >= $ev['date'] ? $ev['endDate'] : $ev['date'];
			$live  = ! empty( $ev['livestreamUrl'] ) && preg_match( '#^https?://#i', $ev['livestreamUrl'] ) ? esc_url_raw( $ev['livestreamUrl'] ) : '';
			$admin = $me['nso'] || '' !== $me['ptso'];
			$part  = array();
			if ( '' !== $me['id'] ) {
				if ( in_array( $me['id'], isset( $ev['registeredBoxerIds'] ) ? (array) $ev['registeredBoxerIds'] : array(), true ) ) {
					$part[] = 'boxer';
				}
				if ( in_array( $me['id'], array_column( isset( $ev['officials'] ) ? (array) $ev['officials'] : array(), 'userId' ), true ) ) {
					$part[] = 'official';
				}
				if ( in_array( $me['id'], isset( $ev['physicianIds'] ) ? (array) $ev['physicianIds'] : array(), true ) ) {
					$part[] = 'medical';
				}
			}
			$link  = $admin || $part ? array( 'app' => 'portal', 'url' => self::portal_link( 'EVENTS', $ev['id'] ) ) : null;
			$out[] = self::entry( array(
				'id'        => 'portal-' . $ev['id'],
				'src'       => 'portal',
				'type'      => self::ring_type( (string) $ev['name'], $end === $ev['date'], false ),
				'title'     => (string) $ev['name'],
				'province'  => $prov,
				'start'     => $ev['date'],
				'end'       => $end,
				'startTime' => BCCAL_REST::time( isset( $ev['firstBoutTime'] ) ? $ev['firstBoutTime'] : '' ),
				'tz'        => self::tz( $prov ),
				'location'  => isset( $ev['location'] ) ? (string) $ev['location'] : '',
				'link'      => $live,
				'isPublic'  => $public,
				'mine'      => $part,
				'view'      => $admin ? null : $link,
				'edit'      => $admin ? $link : null,
			) );
		}
		return $out;
	}

	/** Dates asked for in sanction requests that wait for a decision: administrators who decide, and the applicant. */
	private static function sanctions( $me ) {
		if ( ! $me['signed'] || ! class_exists( 'BCP_Store' ) ) {
			return array();
		}
		$out = array();
		foreach ( BCP_Store::all( 's_sanctions' ) as $s ) {
			if ( ! is_array( $s ) || 'submitted' !== ( isset( $s['status'] ) ? $s['status'] : '' ) || empty( $s['info']['date'] ) || ! preg_match( self::DATE, (string) $s['info']['date'] ) ) {
				continue;
			}
			$prov = isset( $s['province'], BCCAL_Store::PROVINCES[ $s['province'] ] ) ? $s['province'] : '';
			$mine = '' !== $me['id'] && isset( $s['requestedByUserId'] ) && $s['requestedByUserId'] === $me['id'];
			if ( ! $me['nso'] && ! $mine && ( '' === $me['ptso'] || $me['ptso'] !== $prov ) ) {
				continue;
			}
			$i     = $s['info'];
			$end   = ! empty( $i['endDate'] ) && preg_match( self::DATE, (string) $i['endDate'] ) && $i['endDate'] >= $i['date'] ? $i['endDate'] : $i['date'];
			$name  = ! empty( $i['eventName'] ) ? (string) $i['eventName'] : 'Event';
			$out[] = self::entry( array(
				'id'        => 'sanction-' . $s['id'],
				'src'       => 'portal',
				'type'      => self::ring_type( $name, $end === $i['date'], false ),
				'title'     => $name,
				'province'  => isset( $s['type'] ) && 'NSO' === $s['type'] ? '' : $prov,
				'start'     => $i['date'],
				'end'       => $end,
				'startTime' => BCCAL_REST::time( isset( $i['firstBoutTime'] ) ? $i['firstBoutTime'] : '' ),
				'tz'        => self::tz( $prov ),
				'location'  => trim( ( isset( $i['venueName'] ) ? $i['venueName'] : '' ) . ( ! empty( $i['venueAddress'] ) ? ', ' . $i['venueAddress'] : '' ), ', ' ),
				'host'      => isset( $i['club'] ) ? (string) $i['club'] : '',
				'state'     => 'sanction',
				'isPublic'  => false,
				'mine'      => $mine ? array( 'organizer' ) : array(),
				'edit'      => array( 'app' => 'portal', 'url' => self::portal_link( 'SANCTIONS', $s['id'] ) ),
			) );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Committee meetings */

	/**
	 * Members of a committee and the people who run it see all its meetings. Everyone else sees an open committee's
	 * meetings once their agenda is published, and any meeting ticked "Show on the Boxing Canada Calendar"; a meeting
	 * whose agenda they can't see gives only its name, date and time (its location may hold a private video link).
	 */
	private static function meetings( $from, $to, $me ) {
		if ( ! class_exists( 'FV_DB' ) || ! class_exists( 'FV_Perm' ) || ! class_exists( 'FV_Committees' ) ) {
			return array();
		}
		global $wpdb;
		$lo   = gmdate( 'Y-m-d H:i:s', strtotime( $from . ' UTC' ) - DAY_IN_SECONDS );
		$hi   = gmdate( 'Y-m-d H:i:s', strtotime( $to . ' UTC' ) + 2 * DAY_IN_SECONDS );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . FV_DB::t( 'meetings' ) . ' WHERE starts_at IS NOT NULL AND starts_at <= %s AND ( starts_at >= %s OR ( is_async = 1 AND async_closes_at >= %s ) ) ORDER BY starts_at', $hi, $lo, $lo ) ); // phpcs:ignore
		$com  = array();
		$out  = array();
		foreach ( $rows ? $rows : array() as $m ) {
			$cid = (int) $m->committee_id;
			if ( ! isset( $com[ $cid ] ) ) {
				$c           = $cid ? FV_Committees::get( $cid ) : null;
				$com[ $cid ] = array( 'c' => $c, 'edit' => $c ? FV_Perm::can_edit( $c->id ) : FV_Perm::is_admin(), 'in' => $c && FV_Perm::viewer_member( $c->id ) );
			}
			$c      = $com[ $cid ]['c'];
			$edit   = $com[ $cid ]['edit'];
			$agenda = FV_Perm::can_view_agenda( $m ) && ( $c || $edit || (int) $m->agenda_published );
			$public = (int) $m->calendar || ( $c && 'open' === $c->visibility && (int) $m->agenda_published );
			if ( ! $edit && ! $com[ $cid ]['in'] && ! $public && ! ( $c && $agenda ) ) {
				continue;
			}
			$async = (int) $m->is_async && $m->async_closes_at && $m->async_closes_at > $m->starts_at;
			$stop  = $async ? $m->async_closes_at : ( $m->ends_at && $m->ends_at > $m->starts_at ? $m->ends_at : '' );
			$tz    = self::site_tz();   // Committees keeps its times in the website's time zone
			$start = self::local( $m->starts_at, $tz );
			$end   = $stop ? self::local( $stop, $tz ) : array( $start[0], '' );
			$full  = $edit || $com[ $cid ]['in'] || $agenda;
			$url   = $m->vote_page_id || ( $c && $c->page_id ) ? FV_Committees::meeting_url( $m ) : '';   // a committee without a page has none
			$place = $full ? (string) $m->location : '';
			// a video link is for the committee; everyone else finds it on the meeting's page if the committee shows it there
			$video = ! $edit && ! $com[ $cid ]['in'] && preg_match( '#https?://|www\.#i', $place );
			$out[] = self::entry( array(
				'id'            => 'meeting-' . (int) $m->id,
				'src'           => 'governance',
				'type'          => 'meeting',
				'title'         => trim( $m->title ),
				'titleFr'       => trim( (string) $m->title_fr ),
				'province'      => $c && isset( BCCAL_Store::PROVINCES[ (string) $c->province ] ) ? (string) $c->province : '',
				'start'         => $start[0],
				'end'           => $end[0],
				'startTime'     => $start[1],
				'endTime'       => $end[1],
				'tz'            => $tz,
				'location'      => $video ? trim( preg_replace( '#(https?://|www\.)\S+#i', '', $place ), " \t,;:()-–|·" ) : $place,
				'delivery'      => $video ? 'online' : '',
				'host'          => $c ? (string) $c->name : '',
				'hostFr'        => $c && $c->name_fr ? (string) $c->name_fr : '',
				'async'         => (bool) $async,
				'state'         => $public ? 'published' : 'members',
				'isPublic'      => (bool) $public,
				'mine'          => $com[ $cid ]['in'] ? array( 'member' ) : array(),
				'view'          => $full && $url ? array( 'app' => 'governance', 'url' => $url ) : null,
				'edit'          => $edit ? array( 'app' => 'governance', 'url' => self::meeting_admin( $m, $c ) ) : null,
			) );
		}
		return $out;
	}

	private static function local( $utc, $tz ) {
		$d = new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) );
		$d = $d->setTimezone( new DateTimeZone( $tz ) );
		return array( $d->format( 'Y-m-d' ), $d->format( 'H:i' ) );
	}

	private static function meeting_admin( $m, $c ) {
		$args = array( 'view' => 'meeting', 'id' => (int) $m->id );
		if ( $c && $c->page_id && 'publish' === get_post_status( $c->page_id ) ) {
			return add_query_arg( array( 'fv_manage' => 1 ) + $args, get_permalink( $c->page_id ) );
		}
		$site = class_exists( 'FV_Site_Admin' ) ? FV_Site_Admin::url( $args ) : '';
		return $site ? $site : FV_Committees::meeting_url( $m );
	}

	/** Committees the person can add a meeting to, with the screen that does it. */
	public static function my_committees() {
		if ( ! is_user_logged_in() || ! class_exists( 'FV_Perm' ) ) {
			return array();
		}
		$out = array();
		foreach ( FV_Perm::editable_committees() as $c ) {
			$args = array( 'view' => 'committee', 'id' => (int) $c->id );
			$url  = $c->page_id && 'publish' === get_post_status( $c->page_id ) ? add_query_arg( array( 'fv_manage' => 1 ) + $args, get_permalink( $c->page_id ) ) : ( class_exists( 'FV_Site_Admin' ) ? FV_Site_Admin::url( $args ) : '' );
			if ( $url ) {
				$out[] = array( 'name' => (string) $c->name, 'nameFr' => $c->name_fr ? (string) $c->name_fr : '', 'province' => (string) $c->province, 'url' => $url );
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ The calendar's own events */

	/** May $me see this one at all? Published: public ones for everyone, others for signed-in people. Waiting: who decides and who added it. */
	public static function visible( $e, $me ) {
		if ( BCCAL_People::can_edit( $e, $me ) ) {
			return true;
		}
		return 'published' === BCCAL_Store::state( $e ) && ( ! empty( $e['isPublic'] ) || $me['signed'] );
	}

	/** One of the calendar's own events as an entry, on the day $start (a repeating event has several). */
	public static function own_entry( $e, $me, $start = '' ) {
		$g     = function ( $k ) use ( $e ) { return isset( $e[ $k ] ) ? $e[ $k ] : ''; };
		$start = $start ? $start : $e['start'];
		$days  = (int) round( ( strtotime( $e['end'] . ' UTC' ) - strtotime( $e['start'] . ' UTC' ) ) / DAY_IN_SECONDS );
		$edit  = BCCAL_People::can_edit( $e, $me );
		$by    = array();
		foreach ( BCCAL_Store::DETAILS as $k ) {
			if ( '' !== (string) $g( $k ) ) {
				$by[ $k ] = (string) $g( $k );
			}
		}
		$x = array(
			'id'            => 'own-' . $e['id'] . ( $start !== $e['start'] ? '@' . $start : '' ),
			'src'           => 'calendar',
			'type'          => $e['type'],
			'title'         => $g( 'title' ),
			'titleFr'       => $g( 'titleFr' ),
			'province'      => $e['province'],
			'start'         => $start,
			'end'           => gmdate( 'Y-m-d', strtotime( $start . ' UTC' ) + $days * DAY_IN_SECONDS ),
			'startTime'     => $g( 'startTime' ),
			'endTime'       => $g( 'endTime' ),
			'tz'            => $g( 'tz' ) ? $g( 'tz' ) : self::tz( $e['province'] ),
			'location'      => $g( 'location' ),
			'locationFr'    => $g( 'locationFr' ),
			'delivery'      => $g( 'delivery' ),
			'language'      => $g( 'language' ),
			'host'          => $g( 'host' ),
			'hostFr'        => $g( 'hostFr' ),
			'description'   => $g( 'description' ),
			'descriptionFr' => $g( 'descriptionFr' ),
			'link'          => $g( 'link' ),
			'linkFr'        => $g( 'linkFr' ),
			'details'       => (object) $by,
			'repeat'        => $g( 'repeat' ),
			'repeatUntil'   => $g( 'repeatUntil' ),
			'state'         => BCCAL_Store::state( $e ),
			'status'        => $g( 'status' ) ? $g( 'status' ) : 'scheduled',
			'isPublic'      => ! empty( $e['isPublic'] ),
			'mine'          => BCCAL_People::owns( $e, $me ) ? array( 'organizer' ) : array(),
			'can'           => array( 'edit' => $edit, 'approve' => BCCAL_People::can_approve( $e, $me ) ),
		);
		if ( $me['signed'] ) {   // contact details aren't shown to visitors
			$x['contactName']  = $g( 'contactName' );
			$x['contactEmail'] = $g( 'contactEmail' );
		}
		if ( $edit ) {
			$x['firstDay']  = $e['start'];
			$x['addedBy']   = $g( 'createdName' );
			$x['ptsoOk']    = self::approval( $g( 'ptsoOk' ) );
			$x['nsoOk']     = self::approval( $g( 'nsoOk' ) );
			$x['rejection'] = is_array( $g( 'rejection' ) ) ? array( 'reason' => (string) ( isset( $e['rejection']['reason'] ) ? $e['rejection']['reason'] : '' ), 'by' => self::by_name( $e['rejection'] ) ) : null;
		}
		return self::entry( $x );
	}

	private static function by_name( $a ) {
		if ( ! empty( $a['byName'] ) ) {
			return (string) $a['byName'];
		}
		$u = ! empty( $a['by'] ) && class_exists( 'BCP_Store' ) ? BCP_Store::get( 's_users', BCP_Store::safe_id( $a['by'] ) ) : null;
		return is_array( $u ) ? trim( ( isset( $u['firstName'] ) ? $u['firstName'] : '' ) . ' ' . ( isset( $u['lastName'] ) ? $u['lastName'] : '' ) ) : '';
	}

	private static function approval( $a ) {
		return is_array( $a ) ? array( 'by' => self::by_name( $a ), 'at' => isset( $a['at'] ) ? substr( (string) $a['at'], 0, 10 ) : '' ) : null;
	}

	private static function own( $from, $to, $me ) {
		$out = array();
		foreach ( BCCAL_Store::between( $from, $to ) as $e ) {
			if ( 'rejected' === BCCAL_Store::state( $e ) || ! self::visible( $e, $me ) ) {
				continue;   // events turned down are listed apart, for whoever added them
			}
			foreach ( BCCAL_Store::occurrences( $e, $from, $to ) as $day ) {
				$out[] = self::own_entry( $e, $me, $day );
			}
		}
		return $out;
	}

	/** Events waiting for this person's approval, and this person's own events that aren't on the calendar yet. */
	public static function inbox( $me ) {
		$out = array( 'approve' => array(), 'mine' => array() );
		if ( ! $me['signed'] ) {
			return $out;
		}
		foreach ( BCCAL_Store::unpublished() as $e ) {
			if ( BCCAL_People::can_approve( $e, $me ) ) {
				$out['approve'][] = self::own_entry( $e, $me );
			} elseif ( BCCAL_People::owns( $e, $me ) ) {
				$out['mine'][] = self::own_entry( $e, $me );
			}
		}
		return $out;
	}
}
