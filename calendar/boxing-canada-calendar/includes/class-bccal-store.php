<?php
/**
 * The calendar's own events: courses, camps, open sparring, PTSO meetings and anything else that has no app of its own.
 * Competitions and committee meetings are never copied here: they are read live from their apps (class-bccal-sources.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCCAL_Store {

	/** Kinds of event. own: added in the calendar itself. */
	const TYPES = array(
		'show'       => array( 'en' => 'Boxing shows', 'fr' => 'Galas de boxe', 'one' => 'Boxing show', 'oneFr' => 'Gala de boxe', 'color' => '#C8102E', 'own' => false ),
		'tournament' => array( 'en' => 'Tournaments', 'fr' => 'Tournois', 'one' => 'Tournament', 'oneFr' => 'Tournoi', 'color' => '#7F1D1D', 'own' => false ),
		'coaching'   => array( 'en' => 'Coaching courses', 'fr' => 'Formations d’entraîneurs', 'one' => 'Coaching course', 'oneFr' => 'Formation d’entraîneurs', 'color' => '#1D4E89', 'own' => true ),
		'officials'  => array( 'en' => 'Officials courses', 'fr' => 'Formations d’officiels', 'one' => 'Officials course', 'oneFr' => 'Formation d’officiels', 'color' => '#7C3AED', 'own' => true ),
		'meeting'    => array( 'en' => 'Committee meetings', 'fr' => 'Réunions de comités', 'one' => 'Meeting', 'oneFr' => 'Réunion', 'color' => '#334155', 'own' => true ),
		'medical'    => array( 'en' => 'Medical courses', 'fr' => 'Formations médicales', 'one' => 'Medical course', 'oneFr' => 'Formation médicale', 'color' => '#0E7490', 'own' => true ),
		'camp'       => array( 'en' => 'Training camps', 'fr' => 'Camps d’entraînement', 'one' => 'Training camp', 'oneFr' => 'Camp d’entraînement', 'color' => '#15803D', 'own' => true ),
		'sparring'   => array( 'en' => 'Open sparring', 'fr' => 'Sparring ouvert', 'one' => 'Open sparring', 'oneFr' => 'Sparring ouvert', 'color' => '#B45309', 'own' => true ),
		'other'      => array( 'en' => 'Other', 'fr' => 'Autre', 'one' => 'Other', 'oneFr' => 'Autre', 'color' => '#6B7280', 'own' => true ),
	);

	const PROVINCES = array(
		'AB' => array( 'Alberta', 'Alberta', 'America/Edmonton' ),
		'BC' => array( 'British Columbia', 'Colombie-Britannique', 'America/Vancouver' ),
		'MB' => array( 'Manitoba', 'Manitoba', 'America/Winnipeg' ),
		'NB' => array( 'New Brunswick', 'Nouveau-Brunswick', 'America/Moncton' ),
		'NL' => array( 'Newfoundland and Labrador', 'Terre-Neuve-et-Labrador', 'America/St_Johns' ),
		'NS' => array( 'Nova Scotia', 'Nouvelle-Écosse', 'America/Halifax' ),
		'NT' => array( 'Northwest Territories', 'Territoires du Nord-Ouest', 'America/Edmonton' ),
		'NU' => array( 'Nunavut', 'Nunavut', 'America/Iqaluit' ),
		'ON' => array( 'Ontario', 'Ontario', 'America/Toronto' ),
		'PE' => array( 'Prince Edward Island', 'Île-du-Prince-Édouard', 'America/Halifax' ),
		'QC' => array( 'Québec', 'Québec', 'America/Toronto' ),
		'SK' => array( 'Saskatchewan', 'Saskatchewan', 'America/Regina' ),
		'YT' => array( 'Yukon', 'Yukon', 'America/Whitehorse' ),
	);

	/** Extra details a course can have. */
	const DETAILS = array( 'level', 'levelFr', 'instructor', 'capacity', 'capacityFr', 'cost', 'costFr', 'registerBy' );

	/** A field in the reader's language; the other language where only that one is filled in. French is kept as <field>Fr. */
	public static function text( $e, $k, $fr ) {
		$en_text = isset( $e[ $k ] ) ? (string) $e[ $k ] : '';
		$fr_text = isset( $e[ $k . 'Fr' ] ) ? (string) $e[ $k . 'Fr' ] : '';
		return $fr ? ( '' !== $fr_text ? $fr_text : $en_text ) : ( '' !== $en_text ? $en_text : $fr_text );
	}

	const PORTAL_TYPES = array( 'PTSO Meeting' => 'meeting', 'Coaching Course' => 'coaching', 'Officiating Course' => 'officials', 'Medical Course' => 'medical', 'Training Camp' => 'camp', 'Open Sparring' => 'sparring' );

	public static function init() {
		// events added in the portal's own calendar: brought over once, and any added there later (an older portal version)
		add_action( 'bcp_after_write', array( __CLASS__, 'portal_wrote' ), 20, 4 );
		if ( class_exists( 'BCP_Store' ) && ! get_option( 'bccal_portal_imported' ) ) {
			add_action( 'init', array( __CLASS__, 'import_portal' ), 30 );
		}
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'bccal_events';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::table();
		$c = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE $t (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source varchar(190) NOT NULL DEFAULT '',
				type varchar(20) NOT NULL,
				province varchar(10) NOT NULL DEFAULT '',
				start_date date NOT NULL,
				end_date date NOT NULL,
				repeat_until date NULL,
				data longtext NOT NULL,
				created_by varchar(190) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY dates (start_date,end_date),
				KEY source (source)
			) $c;"
		);
		update_option( 'bccal_db_version', BCCAL_DB_VERSION );
	}

	/* ------------------------------------------------------------------ Reading and writing */

	private static function row( $r ) {
		$d = json_decode( $r['data'], true );
		$d = is_array( $d ) ? $d : array();
		return array(
			'id'          => (int) $r['id'],
			'source'      => $r['source'],
			'type'        => $r['type'],
			'province'    => $r['province'],
			'start'       => substr( $r['start_date'], 0, 10 ),
			'end'         => substr( $r['end_date'], 0, 10 ),
			'repeatUntil' => $r['repeat_until'] ? substr( $r['repeat_until'], 0, 10 ) : '',
			'createdBy'   => $r['created_by'],
			'createdAt'   => $r['created_at'],
			'updatedAt'   => $r['updated_at'],
		) + $d;
	}

	public static function get( $id ) {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A );
		return $r ? self::row( $r ) : null;
	}

	/** Events (series included) that touch the days $from to $to. */
	public static function between( $from, $to ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE start_date <= %s AND ( end_date >= %s OR repeat_until >= %s ) ORDER BY start_date, id', $to, $from, $from ), ARRAY_A );
		return array_map( array( __CLASS__, 'row' ), $rows ? $rows : array() );
	}

	/** Everything still waiting or turned down, whatever its dates. */
	public static function unpublished() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::table() . ' ORDER BY start_date, id', ARRAY_A );
		return array_values( array_filter( array_map( array( __CLASS__, 'row' ), $rows ? $rows : array() ), function ( $e ) { return 'published' !== self::state( $e ); } ) );
	}

	/** Saves an event (id 0 = new) and returns its id. */
	public static function save( $e ) {
		global $wpdb;
		$cols = array( 'id', 'source', 'type', 'province', 'start', 'end', 'repeatUntil', 'createdBy', 'createdAt', 'updatedAt' );
		$now  = current_time( 'mysql', true );
		$row  = array(
			'source'       => isset( $e['source'] ) ? $e['source'] : '',
			'type'         => $e['type'],
			'province'     => $e['province'],
			'start_date'   => $e['start'],
			'end_date'     => $e['end'],
			'repeat_until' => ! empty( $e['repeatUntil'] ) ? $e['repeatUntil'] : null,
			'data'         => wp_json_encode( array_diff_key( $e, array_flip( $cols ) ) ),
			'created_by'   => (string) $e['createdBy'],
			'updated_at'   => $now,
		);
		if ( ! empty( $e['id'] ) ) {
			$wpdb->update( self::table(), $row, array( 'id' => (int) $e['id'] ) );
			return (int) $e['id'];
		}
		$row['created_at'] = ! empty( $e['createdAt'] ) ? $e['createdAt'] : $now;
		return $wpdb->insert( self::table(), $row ) ? (int) $wpdb->insert_id : 0;
	}

	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => (int) $id ) );
	}

	/* ------------------------------------------------------------------ Approval */

	/** published, rejected, or what it waits for: ptso, nso, both. */
	public static function state( $e ) {
		if ( ! empty( $e['rejection'] ) ) {
			return 'rejected';
		}
		$ptso = '' === $e['province'] || ! empty( $e['ptsoOk'] );
		$nso  = ! empty( $e['nsoOk'] ) || ( '' !== $e['province'] && ! BCCAL_Plugin::settings()['nso_approval'] );
		return $ptso && $nso ? 'published' : ( ! $ptso && ! $nso ? 'both' : ( $ptso ? 'nso' : 'ptso' ) );
	}

	/* ------------------------------------------------------------------ Repeating events */

	/** The first days of each time the event happens between $from and $to (one for an event that doesn't repeat). */
	public static function occurrences( $e, $from, $to ) {
		$days = (int) round( ( strtotime( $e['end'] . ' UTC' ) - strtotime( $e['start'] . ' UTC' ) ) / DAY_IN_SECONDS );
		$rule = isset( $e['repeat'] ) ? $e['repeat'] : '';
		if ( ! in_array( $rule, array( 'weekly', 'biweekly', 'monthly' ), true ) || empty( $e['repeatUntil'] ) ) {
			return $e['start'] <= $to && $e['end'] >= $from ? array( $e['start'] ) : array();
		}
		$out   = array();
		$first = new DateTimeImmutable( $e['start'], new DateTimeZone( 'UTC' ) );
		for ( $i = 0; $i < 400; $i++ ) {
			if ( 'monthly' === $rule ) {
				// the same weekday of the month (the 2nd Tuesday); a month without a 5th one is skipped
				$nth = intdiv( (int) $first->format( 'j' ) - 1, 7 );
				$m   = $first->modify( 'first day of this month' )->modify( "+$i month" );
				$d   = $m->modify( '+' . ( ( (int) $first->format( 'w' ) - (int) $m->format( 'w' ) + 7 ) % 7 + 7 * $nth ) . ' day' );
				if ( $d->format( 'Y-m' ) !== $m->format( 'Y-m' ) ) {
					if ( $m->format( 'Y-m-d' ) > $e['repeatUntil'] ) {
						break;
					}
					continue;
				}
			} else {
				$d = $first->modify( '+' . ( $i * ( 'weekly' === $rule ? 7 : 14 ) ) . ' day' );
			}
			$s = $d->format( 'Y-m-d' );
			if ( $s > $e['repeatUntil'] || $s > $to ) {
				break;
			}
			if ( $d->modify( "+$days day" )->format( 'Y-m-d' ) >= $from ) {
				$out[] = $s;
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ The portal's earlier calendar */

	private static function from_portal( $id, $d ) {
		global $wpdb;
		if ( ! is_array( $d ) || empty( $d['title'] ) || empty( $d['startDate'] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d['startDate'] ) ) {
			return 0;
		}
		// the portal's fictional demo events
		if ( preg_match( '/^cal-[1-7]$/', (string) $id ) && ( ! empty( $d['contactEmail'] ) && preg_match( '/@example\.ca$/', $d['contactEmail'] ) ) ) {
			return 0;
		}
		$source = 'portal:' . $id;
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE source = %s', $source ) ) ) {
			return 0;
		}
		$g    = function ( $k ) use ( $d ) { return isset( $d[ $k ] ) && is_scalar( $d[ $k ] ) ? (string) $d[ $k ] : ''; };
		$prov = isset( self::PROVINCES[ $g( 'province' ) ] ) ? $g( 'province' ) : '';
		$end  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $g( 'endDate' ) ) && $g( 'endDate' ) >= $d['startDate'] ? $g( 'endDate' ) : $d['startDate'];
		$link = $g( 'link' );
		$link = '' !== $link && ! preg_match( '#^https?://#i', $link ) ? 'https://' . $link : $link;
		$who  = $g( 'createdBy' ) && class_exists( 'BCP_Store' ) ? BCP_Store::get( 's_users', BCP_Store::safe_id( $g( 'createdBy' ) ) ) : null;
		return self::save( array(
			'source'       => $source,
			'type'         => isset( self::PORTAL_TYPES[ $g( 'type' ) ] ) ? self::PORTAL_TYPES[ $g( 'type' ) ] : 'other',
			'province'     => $prov,
			'start'        => $d['startDate'],
			'end'          => $end,
			'createdBy'    => $g( 'createdBy' ),
			'createdName'  => is_array( $who ) ? trim( ( isset( $who['firstName'] ) ? $who['firstName'] : '' ) . ' ' . ( isset( $who['lastName'] ) ? $who['lastName'] : '' ) ) : '',
			'createdAt'    => strtotime( $g( 'createdAt' ) ) ? gmdate( 'Y-m-d H:i:s', strtotime( $g( 'createdAt' ) ) ) : '',
			'title'        => sanitize_text_field( $g( 'title' ) ),
			'startTime'    => BCCAL_REST::time( $g( 'startTime' ) ),
			'endTime'      => BCCAL_REST::time( $g( 'endTime' ) ),
			'location'     => sanitize_text_field( $g( 'location' ) ),
			'host'         => sanitize_text_field( $g( 'hostClub' ) ),
			'link'         => esc_url_raw( $link ),
			'contactName'  => sanitize_text_field( $g( 'contactName' ) ),
			'contactEmail' => sanitize_email( $g( 'contactEmail' ) ),
			'description'  => sanitize_textarea_field( $g( 'description' ) ),
			'isPublic'     => ! empty( $d['isPublic'] ),
			'ptsoOk'       => ! empty( $d['ptsoApproval'] ) ? $d['ptsoApproval'] : null,
			'nsoOk'        => ! empty( $d['nsoApproval'] ) ? $d['nsoApproval'] : null,
			'rejection'    => ! empty( $d['rejection'] ) ? $d['rejection'] : null,
		) );
	}

	/** Copies the portal calendar's events here. The portal keeps its own copies, untouched. */
	public static function import_portal() {
		if ( get_option( 'bccal_portal_imported' ) || ! add_option( 'bccal_importing', time(), '', false ) ) {
			return;   // done, or another visit is doing it
		}
		$n = 0;
		foreach ( BCP_Store::all( 's_calendar' ) as $id => $d ) {
			$n += self::from_portal( $id, $d ) ? 1 : 0;
		}
		update_option( 'bccal_portal_imported', array( 'at' => time(), 'count' => $n ), false );
		delete_option( 'bccal_importing' );
	}

	/** An event was added in the portal's own calendar after the copy. */
	public static function portal_wrote( $coll, $id, $old, $data ) {
		if ( 's_calendar' === $coll && null === $old && $data && get_option( 'bccal_portal_imported' ) ) {
			self::from_portal( $id, $data );
		}
	}
}
