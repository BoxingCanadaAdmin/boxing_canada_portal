<?php
/**
 * Tables:
 *  members      one row per member: the whole profile (doc, JSON) and what the list needs (card, JSON)
 *  versions     every earlier version of a profile, to go back to
 *  suggestions  what people sent in, with the state of each part of it
 *  champions    the national champions of one year (class-bchof-champions.php)
 *  awards       an annual award with its winners (class-bchof-awards.php)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCHOF_Store {

	const SETTINGS = array(
		'intro'     => 'The Boxing Canada Hall of Fame honours the athletes who achieved exceptional results in the ring, and the coaches, officials and builders who made an outstanding contribution to boxing in Canada.',
		'intro_fr'  => 'Le Panthéon de Boxe Canada rend hommage aux athlètes qui ont obtenu des résultats exceptionnels dans le ring, ainsi qu’aux entraîneurs, aux officiels et aux bâtisseurs qui ont apporté une contribution remarquable à la boxe au Canada.',
		'suggest'   => true,       // people may send suggestions
		'embed'     => true,       // other websites may show the Hall of Fame
		'hidden_levels' => array( 'u23', 'u19', 'u17' ),   // national champions that visitors don't see until they are verified
		'reviewers' => array(),    // email addresses: may manage the Hall of Fame too
		'notify'    => array(),    // email addresses told about each new suggestion; nobody to start with
	);

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'bchof_' . $name;
	}

	public static function maybe_upgrade() {
		if ( get_option( 'bchof_db_version' ) !== BCHOF_DB_VERSION ) {
			self::install();
		}
	}

	public static function install() {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		global $wpdb;
		$c = $wpdb->get_charset_collate();
		dbDelta( array(
			'CREATE TABLE ' . self::t( 'members' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			slug varchar(150) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'shown',
			year int(11) NOT NULL DEFAULT 0,
			sort_name varchar(190) NOT NULL DEFAULT '',
			card longtext NOT NULL,
			doc longtext NOT NULL,
			rev int(11) NOT NULL DEFAULT 1,
			updated_by varchar(190) NOT NULL DEFAULT '',
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug)
		) $c;",
			'CREATE TABLE ' . self::t( 'versions' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			member_id bigint(20) unsigned NOT NULL,
			doc longtext NOT NULL,
			saved_by varchar(190) NOT NULL DEFAULT '',
			saved_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY member_id (member_id)
		) $c;",
			'CREATE TABLE ' . self::t( 'suggestions' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			member_id bigint(20) unsigned NOT NULL,
			state varchar(20) NOT NULL DEFAULT 'waiting',
			items longtext NOT NULL,
			name varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			source text NOT NULL,
			lang varchar(5) NOT NULL DEFAULT 'en',
			sent_at datetime NOT NULL,
			done_by varchar(190) NOT NULL DEFAULT '',
			done_at datetime NULL,
			PRIMARY KEY  (id),
			KEY state (state)
		) $c;",
			BCHOF_Champions::table(),
			BCHOF_Awards::table(),
		) );
		update_option( 'bchof_db_version', BCHOF_DB_VERSION );
		self::load_starting_content();
		BCHOF_Champions::load_starting_list();
		BCHOF_Champions::add_u23();
		BCHOF_Champions::correct_starting_list();
		BCHOF_Champions::add_details();
		BCHOF_Champions::add_results();
		BCHOF_Awards::load_starting_list();
	}

	/** The first time only: fills an empty Hall of Fame from data/members.php and data/photos, when the zip has them.
	 * members.php is a line that stops PHP and then JSON, so nobody can read the private notes through its web address. */
	private static function load_starting_content() {
		global $wpdb;
		$file = BCHOF_DIR . 'data/members.php';
		// add_option is false when another request is already doing this
		if ( ! is_readable( $file ) || $wpdb->get_var( 'SELECT id FROM ' . self::t( 'members' ) . ' LIMIT 1' ) || ! add_option( 'bchof_loaded', current_time( 'mysql', true ), '', false ) ) { // phpcs:ignore
			return;
		}
		foreach ( (array) json_decode( (string) preg_replace( '/^.*\n/', '', (string) file_get_contents( $file ), 1 ), true ) as $m ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			foreach ( (array) ( $m['photos'] ?? array() ) as $p ) {
				BCHOF_Photos::from_data( (string) ( $p['file'] ?? '' ) );
			}
			self::add( $m, 'Hall of Fame file' );
		}
	}

	public static function settings() {
		$s = get_option( 'bchof_settings' );
		return array_merge( self::SETTINGS, is_array( $s ) ? $s : array() );
	}

	public static function save_settings( $in ) {
		$s = self::settings();
		foreach ( array( 'intro', 'intro_fr' ) as $k ) {
			if ( isset( $in[ $k ] ) && is_string( $in[ $k ] ) ) {
				$s[ $k ] = mb_substr( trim( sanitize_textarea_field( $in[ $k ] ) ), 0, 3000 );
			}
		}
		foreach ( array( 'suggest', 'embed' ) as $k ) {
			$s[ $k ] = isset( $in[ $k ] ) ? (bool) $in[ $k ] : $s[ $k ];
		}
		if ( isset( $in['hidden_levels'] ) && is_array( $in['hidden_levels'] ) ) {
			$s['hidden_levels'] = array_values( array_intersect( array_keys( BCHOF_Champions::LEVELS ), $in['hidden_levels'] ) );
		}
		foreach ( array( 'reviewers', 'notify' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$list    = is_array( $in[ $k ] ) ? $in[ $k ] : preg_split( '/[\s,;]+/', (string) $in[ $k ] );
				$s[ $k ] = array_slice( array_values( array_unique( array_filter( array_map( 'strtolower', array_map( 'sanitize_email', $list ) ) ) ) ), 0, 50 );
			}
		}
		update_option( 'bchof_settings', $s, false );
		return $s;
	}

	/* ------------------------------------------------ members */

	private static function row( $r, $full = true ) {
		if ( ! $r ) {
			return null;
		}
		$m = array( 'id' => (int) $r->id, 'slug' => $r->slug, 'status' => $r->status, 'rev' => (int) $r->rev, 'updated_by' => $r->updated_by, 'updated_at' => $r->updated_at . 'Z', 'card' => json_decode( $r->card, true ) );
		if ( $full ) {
			$m['doc'] = array_merge( BCHOF_Member::blank(), (array) json_decode( $r->doc, true ) );
		}
		return $m;
	}

	public static function by_id( $id ) {
		global $wpdb;
		return self::row( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'members' ) . ' WHERE id = %d', $id ) ) ); // phpcs:ignore
	}

	public static function by_slug( $slug ) {
		global $wpdb;
		return self::row( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'members' ) . ' WHERE slug = %s', $slug ) ) ); // phpcs:ignore
	}

	/** Everyone, without the long texts. Newest inductions first, then by name. */
	public static function all( $hidden = false ) {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT id, slug, status, rev, updated_by, updated_at, card FROM ' . self::t( 'members' ) . ( $hidden ? '' : " WHERE status = 'shown'" ) . ' ORDER BY year DESC, sort_name' ); // phpcs:ignore
		return array_map( function ( $r ) {
			return self::row( $r, false );
		}, (array) $rows );
	}

	private static function columns( $doc, $by ) {
		return array( 'year' => $doc['year'], 'sort_name' => BCHOF_Member::sort_name( $doc ), 'card' => wp_json_encode( BCHOF_Member::card( $doc ) ), 'doc' => wp_json_encode( $doc ), 'updated_by' => $by, 'updated_at' => current_time( 'mysql', true ) );
	}

	/** A new member. The address of the profile comes from the name and then never changes, so links keep working. */
	public static function add( $in, $by, $status = 'shown' ) {
		global $wpdb;
		$doc  = BCHOF_Member::clean( $in );
		$base = sanitize_title( ! empty( $in['slug'] ) ? $in['slug'] : str_replace( array( '’', "'" ), '', BCHOF_Member::name( $doc ) ) );
		$base = substr( $base ? $base : 'member', 0, 120 );
		$slug = $base;
		for ( $n = 2; in_array( $slug, array( 'manage', BCHOF_Awards::PAGE ), true ) || isset( BCHOF_Champions::PAGES[ $slug ] ) || self::by_slug( $slug ); $n++ ) {
			$slug = $base . '-' . $n;
		}
		$wpdb->insert( self::t( 'members' ), array( 'slug' => $slug, 'status' => 'hidden' === $status ? 'hidden' : 'shown', 'rev' => 1 ) + self::columns( $doc, $by ) );
		$m = self::by_id( $wpdb->insert_id );
		if ( $m ) {
			BCHOF_Photos::arrange( null, $m );
		}
		return $m;
	}

	/** Saves a profile and keeps the version before it. Refuses when someone else saved in the meantime. */
	public static function save( $id, $in, $rev, $by, $status = null ) {
		global $wpdb;
		$old = self::by_id( $id );
		if ( ! $old ) {
			return new WP_Error( 'gone', 'This profile doesn’t exist.', array( 'status' => 404 ) );
		}
		$late = new WP_Error( 'late', 'Someone else changed this profile in the meantime. Reload the page to see their version.', array( 'status' => 409 ) );
		if ( (int) $rev !== $old['rev'] ) {
			return $late;
		}
		$doc    = BCHOF_Member::clean( $in, $old['doc'] );
		$status = in_array( $status, array( 'shown', 'hidden' ), true ) ? $status : $old['status'];
		if ( '' === BCHOF_Member::name( $doc ) ) {
			return new WP_Error( 'name', 'Write the member’s name.', array( 'status' => 400 ) );
		}
		if ( $doc === $old['doc'] && $status === $old['status'] ) {
			return $old;
		}
		if ( ! $wpdb->update( self::t( 'members' ), array( 'status' => $status, 'rev' => $old['rev'] + 1 ) + self::columns( $doc, $by ), array( 'id' => $id, 'rev' => $old['rev'] ) ) ) {
			return $late;
		}
		if ( $doc !== $old['doc'] ) {
			$wpdb->insert( self::t( 'versions' ), array( 'member_id' => $id, 'doc' => wp_json_encode( $old['doc'] ), 'saved_by' => $old['updated_by'], 'saved_at' => rtrim( $old['updated_at'], 'Z' ) ) );
		}
		$new = self::by_id( $id );
		BCHOF_Photos::arrange( $old, $new );
		return $new;
	}

	public static function versions( $id ) {
		global $wpdb;
		return array_map( function ( $r ) {
			return array( 'id' => (int) $r->id, 'by' => $r->saved_by, 'at' => $r->saved_at . 'Z' );
		}, (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, saved_by, saved_at FROM ' . self::t( 'versions' ) . ' WHERE member_id = %d ORDER BY id DESC LIMIT 100', $id ) ) ); // phpcs:ignore
	}

	public static function version( $member_id, $id ) {
		global $wpdb;
		$d = $wpdb->get_var( $wpdb->prepare( 'SELECT doc FROM ' . self::t( 'versions' ) . ' WHERE id = %d AND member_id = %d', $id, $member_id ) ); // phpcs:ignore
		return $d ? json_decode( $d, true ) : null;
	}

	/** Removes a member for good, with the photos, earlier versions and suggestions. */
	public static function remove( $m ) {
		global $wpdb;
		$files = array_column( $m['doc']['photos'], 'file' );
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT doc FROM ' . self::t( 'versions' ) . ' WHERE member_id = %d', $m['id'] ) ) as $d ) { // phpcs:ignore
			$files = array_merge( $files, array_column( (array) ( json_decode( $d, true )['photos'] ?? array() ), 'file' ) );
		}
		foreach ( BCHOF_Suggest::for_member( $m['id'] ) as $s ) {
			$files = array_merge( $files, array_column( $s['items'], 'file' ) );
		}
		BCHOF_Photos::delete( array_unique( $files ) );
		$wpdb->delete( self::t( 'versions' ), array( 'member_id' => $m['id'] ) );
		$wpdb->delete( self::t( 'suggestions' ), array( 'member_id' => $m['id'] ) );
		$wpdb->delete( self::t( 'members' ), array( 'id' => $m['id'] ) );
	}
}
