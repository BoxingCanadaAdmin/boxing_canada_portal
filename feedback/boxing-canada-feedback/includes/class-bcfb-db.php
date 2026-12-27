<?php
/**
 * Tables:
 *  forms      one row per form: its settings, and the draft of its questions (draft, JSON)
 *  versions   what was published, one row each time; an answer belongs to the version it was given to. Below zero: brought in
 *  subjects   what a form can be about (an event, a course, a level): each has its own link and can be shown apart
 *  invites    a person who was asked, with their own link. On an anonymous form it only says that they answered
 *  responses  the answers (JSON). On an anonymous form nothing says whose they are, and only the day is kept
 *  graphs     saved graphs, each with a key for use on websites and in other plugins
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCFB_DB {

	const DEFAULTS = array(
		'title'           => '',
		'title_fr'        => '',
		'about'           => '',
		'about_fr'        => '',
		'thanks'          => '',
		'thanks_fr'       => '',
		'program'         => 'other',
		'who'             => 'anyone',   // anyone | signed | invited
		'anonymous'       => true,
		'once'            => true,       // one answer per person (and per thing it is about)
		'from'            => '',         // open from and until these days
		'until'           => '',
		'auto'            => array(),    // when it is sent by itself: keys of BCFB_People::triggers()
		'wait'            => 0,          // days after that moment
		'by_portal'       => true,       // a message in the Member Portal
		'by_email'        => true,
		'mail_subject'    => '',
		'mail_subject_fr' => '',
		'mail_body'       => '',
		'mail_body_fr'    => '',
		'min_public'      => 5,          // graphs for the public show nothing with fewer answers than this
		'viewers'         => array(),    // email addresses: may see the results
	);

	const PROGRAMS = array( 'events', 'coaching', 'officials', 'learning', 'camps', 'tours', 'portal', 'governance', 'other' );

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'bcfb_' . $name;
	}

	public static function maybe_upgrade() {
		if ( get_option( 'bcfb_db_version' ) !== BCFB_DB_VERSION ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$t = array();
		$t[] = 'CREATE TABLE ' . self::t( 'forms' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			slug varchar(100) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'draft',
			settings longtext NOT NULL,
			draft longtext NOT NULL,
			rev int(11) NOT NULL DEFAULT 1,
			version int(11) NOT NULL DEFAULT 0,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug)
		) $c;";
		$t[] = 'CREATE TABLE ' . self::t( 'versions' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL,
			version int(11) NOT NULL,
			map longtext NOT NULL,
			published_by bigint(20) unsigned NOT NULL DEFAULT 0,
			published_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY form_version (form_id,version)
		) $c;";
		$t[] = 'CREATE TABLE ' . self::t( 'subjects' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL,
			akey varchar(60) NOT NULL,
			label varchar(250) NOT NULL DEFAULT '',
			label_fr varchar(250) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			UNIQUE KEY form_key (form_id,akey)
		) $c;";
		$t[] = 'CREATE TABLE ' . self::t( 'invites' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL,
			token varchar(40) NOT NULL,
			dedupe varchar(150) NOT NULL,
			name varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			lang varchar(5) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			portal_id varchar(80) NOT NULL DEFAULT '',
			about varchar(60) NOT NULL DEFAULT '',
			source varchar(40) NOT NULL DEFAULT '',
			state varchar(20) NOT NULL DEFAULT 'waiting',
			send_after datetime NOT NULL,
			sent_at datetime DEFAULT NULL,
			mailed tinyint(1) NOT NULL DEFAULT 0,
			reminded_at datetime DEFAULT NULL,
			done tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			UNIQUE KEY form_dedupe (form_id,dedupe),
			KEY state (state,send_after),
			KEY user_id (user_id)
		) $c;";
		$t[] = 'CREATE TABLE ' . self::t( 'responses' ) . " (
			id bigint(20) unsigned NOT NULL,
			form_id bigint(20) unsigned NOT NULL,
			version int(11) NOT NULL DEFAULT 0,
			about varchar(60) NOT NULL DEFAULT '',
			lang varchar(5) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			answers longtext NOT NULL,
			submitted_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY form_id (form_id,submitted_at)
		) $c;";
		$t[] = 'CREATE TABLE ' . self::t( 'graphs' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			token varchar(40) NOT NULL,
			form_id bigint(20) unsigned NOT NULL DEFAULT 0,
			settings longtext NOT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token (token)
		) $c;";
		foreach ( $t as $sql ) {
			dbDelta( $sql );
		}
		update_option( 'bcfb_db_version', BCFB_DB_VERSION );
		// the forms for Boxing Canada's programs, once, as drafts to look over and publish
		if ( ! get_option( 'bcfb_started' ) && add_option( 'bcfb_started', gmdate( 'c' ), '', false ) ) {
			foreach ( array_reverse( self::templates() ) as $x ) {
				self::create( $x );
			}
		}
	}

	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	public static function iso( $d ) {
		return $d ? str_replace( ' ', 'T', $d ) . 'Z' : null;
	}

	public static function json( $s ) {
		$v = json_decode( (string) $s, true );
		return is_array( $v ) ? $v : array();
	}

	public static function token( $bytes = 10 ) {
		return bin2hex( random_bytes( $bytes ) );
	}

	/* ------------------------------------------------ starter forms */

	/** data/templates.json: [ { key, settings, map } ], with short lists for answers used in many places. */
	public static function templates() {
		$out = array();
		foreach ( self::json( file_get_contents( BCFB_DIR . 'data/templates.json' ) ) as $x ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			$out[ $x['key'] ] = $x;
		}
		return $out;
	}

	/** Makes a form from { settings, map }. Its address comes from its English name. */
	public static function create( $x ) {
		global $wpdb;
		$s    = array_merge( self::DEFAULTS, array_intersect_key( $x['settings'], self::DEFAULTS ) );
		$slug = trim( substr( sanitize_title( $s['title'] ), 0, 60 ), '-' );
		$slug = '' === $slug || is_numeric( $slug ) ? 'form-' . self::token( 3 ) : $slug;
		$base = $slug;
		for ( $n = 2; $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'forms' ) . ' WHERE slug = %s', $slug ) ); $n++ ) { // phpcs:ignore
			$slug = $base . '-' . $n;
		}
		$wpdb->insert( self::t( 'forms' ), array( 'slug' => $slug, 'settings' => wp_json_encode( $s ), 'draft' => wp_json_encode( BCFB_Form::clean( $x['map'] ) ), 'created_by' => get_current_user_id(), 'created_at' => self::now(), 'updated_at' => self::now() ) );
		return (int) $wpdb->insert_id;
	}

	/* ------------------------------------------------ forms */

	private static function row( $r ) {
		foreach ( array( 'id', 'rev', 'version' ) as $k ) {
			$r->$k = (int) $r->$k;
		}
		$r->settings = array_merge( self::DEFAULTS, self::json( $r->settings ) );
		return $r;
	}

	public static function form( $id ) {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'forms' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore
		return $r ? self::row( $r ) : null;
	}

	public static function by_slug( $slug ) {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'forms' ) . ' WHERE slug = %s', (string) $slug ) ); // phpcs:ignore
		return $r ? self::row( $r ) : null;
	}

	/** Every form, newest first, without the (large) draft. */
	public static function forms() {
		global $wpdb;
		return array_map(
			function ( $r ) {
				return self::row( $r );
			},
			$wpdb->get_results( 'SELECT id, slug, status, settings, rev, version, created_at, updated_at FROM ' . self::t( 'forms' ) . ' ORDER BY id DESC' ) // phpcs:ignore
		);
	}

	/** The questions as published, or the draft (0). */
	public static function map( $form, $version ) {
		global $wpdb;
		if ( ! $version ) {
			return BCFB_Form::clean( self::json( isset( $form->draft ) ? $form->draft : self::form( $form->id )->draft ) );
		}
		return BCFB_Form::clean( self::json( $wpdb->get_var( $wpdb->prepare( 'SELECT map FROM ' . self::t( 'versions' ) . ' WHERE form_id = %d AND version = %d', $form->id, $version ) ) ) ); // phpcs:ignore
	}

	/** The questions of every version, newest first; versions below zero hold the questions of earlier answers (BCFB_Import). */
	public static function maps( $form_id, $asked = false ) {
		global $wpdb;
		return array_map( function ( $m ) {
			return BCFB_Form::clean( self::json( $m ) );
		}, $wpdb->get_col( $wpdb->prepare( 'SELECT map FROM ' . self::t( 'versions' ) . ' WHERE form_id = %d AND version > %d ORDER BY version DESC', $form_id, $asked ? 0 : -1000000 ) ) ); // phpcs:ignore
	}

	/** Every question ever published in the form, and those of earlier answers. */
	public static function items( $form ) {
		return BCFB_Form::merged( self::maps( $form->id ) );
	}

	/** Can it be answered now? '' or why not, in English (translated in the browser). */
	public static function closed( $form ) {
		$today = wp_date( 'Y-m-d' );
		$s     = $form->settings;
		if ( 'published' !== $form->status || ! $form->version || ( $s['until'] && $s['until'] < $today ) ) {
			return 'This form is closed. Thank you for your interest.';
		}
		return $s['from'] && $s['from'] > $today ? 'This form is not open yet.' : '';
	}

	/* ------------------------------------------------ what a form is about */

	/** { key: { en, fr } } */
	public static function subjects( $form_id ) {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT akey, label, label_fr FROM ' . self::t( 'subjects' ) . ' WHERE form_id = %d ORDER BY id', $form_id ) ) as $r ) { // phpcs:ignore
			$out[ $r->akey ] = array( 'en' => $r->label, 'fr' => '' !== $r->label_fr ? $r->label_fr : $r->label );
		}
		return $out;
	}

	/** Adds one (or keeps the one that is there) and gives its key. */
	public static function subject( $form_id, $key, $label, $label_fr = '' ) {
		global $wpdb;
		$key = substr( sanitize_title( $key ), 0, 60 );
		if ( '' === $key ) {
			return '';
		}
		$have = self::subjects( $form_id );
		if ( ! isset( $have[ $key ] ) ) {
			$wpdb->insert( self::t( 'subjects' ), array( 'form_id' => $form_id, 'akey' => $key, 'label' => mb_substr( sanitize_text_field( $label ), 0, 250 ), 'label_fr' => mb_substr( sanitize_text_field( $label_fr ), 0, 250 ) ) );
		}
		return $key;
	}

	/* ------------------------------------------------ answers */

	/** Answers of a form, newest first: [ { id, version, about, lang, name, email, answers, at } ]. $f: about, from, to, lang, id, limit, offset. */
	public static function responses( $form_id, $f = array() ) {
		global $wpdb;
		$sql = 'SELECT * FROM ' . self::t( 'responses' ) . ' WHERE form_id = %d';
		$arg = array( $form_id );
		foreach ( array( 'about' => 'about = %s', 'from' => 'submitted_at >= %s', 'to' => 'submitted_at <= %s', 'lang' => 'lang = %s' ) as $k => $w ) {
			if ( ! empty( $f[ $k ] ) && is_string( $f[ $k ] ) ) {
				$sql  .= ' AND ' . $w;
				$arg[] = 'to' === $k ? substr( $f[ $k ], 0, 10 ) . ' 23:59:59' : $f[ $k ];
			}
		}
		$sql .= ' ORDER BY submitted_at DESC, id DESC';
		if ( ! empty( $f['limit'] ) ) {
			$sql  .= ' LIMIT %d OFFSET %d';
			$arg[] = $f['limit'];
			$arg[] = $f['offset'] ?? 0;
		}
		return array_map(
			function ( $r ) {
				return array( 'id' => (int) $r->id, 'version' => (int) $r->version, 'about' => $r->about, 'lang' => $r->lang, 'name' => $r->name, 'email' => $r->email, 'answers' => self::json( $r->answers ), 'at' => $r->submitted_at );
			},
			$wpdb->get_results( $wpdb->prepare( $sql, $arg ) ) // phpcs:ignore
		);
	}

	/** $asked: only answers given to this form, without earlier ones that were brought in. */
	public static function count( $form_id, $asked = false ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'responses' ) . ' WHERE form_id = %d AND version > %d', $form_id, $asked ? 0 : -1000000 ) ); // phpcs:ignore
	}
}
