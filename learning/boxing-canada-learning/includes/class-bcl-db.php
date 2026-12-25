<?php
/**
 * Tables:
 *  courses     one row per course: its settings, and the draft of its slides, quizzes and paths (draft, JSON)
 *  versions    what was published, one row each time; a learner stays on the version they started
 *  enrolments  a person on a course: access, payment, and their best result
 *  attempts    one run through a course: where the person is, the path taken, quiz scores (state, JSON)
 *  sessions    live classes; attendance and answers belong to a class
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCL_DB {

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'bcl_' . $name;
	}

	public static function maybe_upgrade() {
		if ( get_option( 'bcl_db_version' ) !== BCL_DB_VERSION ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$t = array();
		$t[] = 'CREATE TABLE ' . self::t( 'courses' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			status varchar(20) NOT NULL DEFAULT 'draft',
			settings longtext NOT NULL,
			draft longtext NOT NULL,
			rev int(11) NOT NULL DEFAULT 1,
			version int(11) NOT NULL DEFAULT 0,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id)
		) $c;";
		$t[] = 'CREATE TABLE ' . self::t( 'versions' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			course_id bigint(20) unsigned NOT NULL,
			version int(11) NOT NULL,
			map longtext NOT NULL,
			published_by bigint(20) unsigned NOT NULL DEFAULT 0,
			published_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY course_version (course_id,version)
		) $c;";
		$t[] = 'CREATE TABLE ' . self::t( 'enrolments' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			course_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			participant varchar(64) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'active',
			price_cents int(11) NOT NULL DEFAULT 0,
			paid_cents int(11) NOT NULL DEFAULT 0,
			payment_ref varchar(190) NOT NULL DEFAULT '',
			result varchar(20) NOT NULL DEFAULT '',
			score decimal(5,1) DEFAULT NULL,
			completed_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY course_user (course_id,user_id),
			KEY user_id (user_id)
		) $c;";
		$t[] = 'CREATE TABLE ' . self::t( 'attempts' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			course_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			version int(11) NOT NULL DEFAULT 0,
			state longtext NOT NULL,
			rev int(11) NOT NULL DEFAULT 1,
			status varchar(20) NOT NULL DEFAULT 'going',
			score decimal(5,1) DEFAULT NULL,
			started_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			finished_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY course_user (course_id,user_id)
		) $c;";
		$t[] = 'CREATE TABLE ' . self::t( 'sessions' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			course_id bigint(20) unsigned NOT NULL,
			title varchar(190) NOT NULL DEFAULT '',
			title_fr varchar(190) NOT NULL DEFAULT '',
			starts_at datetime NOT NULL,
			minutes int(11) NOT NULL DEFAULT 60,
			video varchar(20) NOT NULL DEFAULT 'none',
			video_url varchar(500) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'scheduled',
			version int(11) NOT NULL DEFAULT 0,
			set_id varchar(20) NOT NULL DEFAULT '',
			at int(11) NOT NULL DEFAULT 0,
			reveal tinyint(1) NOT NULL DEFAULT 0,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY course_id (course_id)
		) $c;";
		$t[] = 'CREATE TABLE ' . self::t( 'attendance' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			joined_at datetime NOT NULL,
			last_seen datetime NOT NULL,
			seconds int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY session_user (session_id,user_id)
		) $c;";
		$t[] = 'CREATE TABLE ' . self::t( 'answers' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			item_id varchar(20) NOT NULL,
			earned decimal(8,2) NOT NULL DEFAULT 0,
			possible decimal(8,2) NOT NULL DEFAULT 0,
			answers longtext NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY session_user_item (session_id,user_id,item_id)
		) $c;";
		dbDelta( $t );
		update_option( 'bcl_db_version', BCL_DB_VERSION );
	}

	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/** A database date (always UTC) as the browser wants it, or null. */
	public static function iso( $d ) {
		return $d ? str_replace( ' ', 'T', $d ) . 'Z' : null;
	}

	public static function json( $s ) {
		$v = json_decode( (string) $s, true );
		return is_array( $v ) ? $v : array();
	}

	/* ---- courses ---- */

	const DEFAULTS = array(
		'title'       => '',
		'title_fr'    => '',
		'about'       => '',
		'about_fr'    => '',
		'pass_mark'   => 80,        // percent of all counted quizzes; 0 = finishing is enough
		'max_tries'   => 0,         // times the whole course may be taken; 0 = no limit
		'price_cents' => 0,
		'currency'    => 'CAD',
		'open_to'     => 'all',     // all | coach | official | invite
		'self_paced'  => true,      // people may take it on their own (not only in live classes)
		'show_notes'  => false,     // learners see the speaker notes
		'instructors' => array(),   // email addresses: may run live classes and see results
	);

	public static function course( $id ) {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'courses' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore
		return $r ? self::with_settings( $r ) : null;
	}

	private static function with_settings( $r ) {
		$r->id       = (int) $r->id;
		$r->rev      = (int) $r->rev;
		$r->version  = (int) $r->version;
		$r->settings = array_merge( self::DEFAULTS, self::json( $r->settings ) );
		return $r;
	}

	/** Every course, newest first, without the (large) draft. */
	public static function courses() {
		global $wpdb;
		return array_map(
			function ( $r ) {
				return self::with_settings( $r );
			},
			$wpdb->get_results( 'SELECT id, status, settings, rev, version, created_by, created_at, updated_at FROM ' . self::t( 'courses' ) . ' ORDER BY id DESC' ) // phpcs:ignore
		);
	}

	/** The course as it was published ($version), or the draft (0). */
	public static function map( $course, $version ) {
		if ( ! $version ) {
			return self::json( $course->draft );
		}
		global $wpdb;
		return self::json( $wpdb->get_var( $wpdb->prepare( 'SELECT map FROM ' . self::t( 'versions' ) . ' WHERE course_id = %d AND version = %d', $course->id, $version ) ) ); // phpcs:ignore
	}

	public static function setting( $key, $default = '' ) {
		$s = (array) get_option( 'bcl_settings', array() );
		return isset( $s[ $key ] ) ? $s[ $key ] : $default;
	}
}
