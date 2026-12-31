<?php
/**
 * The calendar on the website: its page (/calendar/, shortcode [boxing_canada_calendar]), its place in Boxing Canada's
 * top bar, and the version other websites show in a frame (/?bccal_embed=1&ptso=ON).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCCAL_Page {

	public static function init() {
		add_shortcode( 'boxing_canada_calendar', array( __CLASS__, 'shortcode' ) );
		add_filter( 'bcu_apps', array( __CLASS__, 'app' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'template_redirect', array( __CLASS__, 'embed' ), 0 );
		add_filter( 'template_include', array( __CLASS__, 'template' ), 99 );
	}

	/** The page made at activation (an existing page with the shortcode is used as it is). */
	public static function ensure_page() {
		if ( self::page_id() ) {
			return;
		}
		$p  = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 's' => '[boxing_canada_calendar', 'numberposts' => 1, 'fields' => 'ids' ) );
		$id = $p ? (int) $p[0] : wp_insert_post( array( 'post_title' => 'Calendar', 'post_name' => 'calendar', 'post_content' => '[boxing_canada_calendar]', 'post_status' => 'publish', 'post_type' => 'page', 'comment_status' => 'closed' ) );
		if ( $id && ! is_wp_error( $id ) ) {
			BCCAL_Plugin::update_settings( array( 'page_id' => (int) $id ) );
		}
	}

	public static function page_id() {
		$id = (int) BCCAL_Plugin::settings()['page_id'];
		return $id && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	public static function url( $args = array() ) {
		$id = self::page_id();
		return $id ? add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), get_permalink( $id ) ) : '';
	}

	/** bcu_apps: the calendar in the dark site header, for everyone. */
	public static function app( $apps, $lang = 'en' ) {
		$url = self::url();
		if ( $url ) {
			$apps[] = array( 'key' => 'calendar', 'label' => 'fr' === $lang ? 'Calendrier' : 'Calendar', 'url' => $url, 'order' => 40 );
		}
		return $apps;
	}

	/** The language chosen on the website (the one choice all the apps share). */
	public static function lang() {
		if ( function_exists( 'btm_request_lang' ) ) {
			return btm_request_lang();
		}
		$q = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : ( isset( $_COOKIE['btm_lang'] ) ? sanitize_key( wp_unslash( $_COOKIE['btm_lang'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return in_array( $q, array( 'en', 'fr' ), true ) ? $q : ( 0 === strpos( determine_locale(), 'fr' ) ? 'fr' : 'en' );
	}

	private static function is_page() {
		$post = is_singular() ? get_queried_object() : null;
		return $post instanceof WP_Post && has_shortcode( $post->post_content, 'boxing_canada_calendar' );
	}

	public static function assets() {
		if ( ! self::is_page() ) {
			return;
		}
		wp_enqueue_style( 'bccal-bcu', BCCAL_URL . 'assets/bcu.css', array(), BCCAL_VERSION );
		wp_enqueue_style( 'bccal', BCCAL_URL . 'assets/calendar.css', array( 'bccal-bcu' ), BCCAL_VERSION );
		wp_enqueue_script( 'bccal-bcu', BCCAL_URL . 'assets/bcu.js', array(), BCCAL_VERSION, true );   // phones: one bar (the site header draws it when it can)
		wp_enqueue_script( 'bccal', BCCAL_URL . 'assets/calendar.js', array(), BCCAL_VERSION, true );
		wp_add_inline_script( 'bccal', 'window.BCCAL = ' . wp_json_encode( self::config() ) . ';', 'before' );
	}

	/** With a classic theme the calendar gets the whole width of the page: the theme's header and footer, no page title or sidebar. */
	public static function template( $template ) {
		$classic = ! ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) && locate_template( 'header.php' ) && locate_template( 'footer.php' );
		return $classic && self::is_page() ? BCCAL_DIR . 'includes/page-template.php' : $template;
	}

	public static function shortcode() {
		return '<div id="bccal" class="bccal alignwide" data-no-tr><noscript>Please turn on JavaScript to see the calendar. / Activez JavaScript pour voir le calendrier.</noscript></div>';
	}

	/** What the page's script needs. $embed: on another website, always the public calendar. */
	private static function config( $embed = false ) {
		$me    = $embed ? array( 'signed' => false, 'nso' => false, 'ptso' => '', 'province' => '', 'role' => 'public', 'name' => '', 'email' => '' ) : BCCAL_People::me();
		$types = array();
		foreach ( BCCAL_Store::TYPES as $k => $t ) {
			$types[] = array( 'key' => $k ) + $t;
		}
		$provinces = array();
		foreach ( BCCAL_Store::PROVINCES as $k => $p ) {
			$provinces[ $k ] = array( 'en' => $p[0], 'fr' => $p[1], 'tz' => $p[2] );
		}
		$get = function ( $k ) { return isset( $_GET[ $k ] ) && is_scalar( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; }; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cfg = array(
			'rest'      => esc_url_raw( rest_url( BCCAL_REST::NS . '/' ) ),
			'nonce'     => $embed || ! $me['signed'] ? '' : wp_create_nonce( 'wp_rest' ),
			'lang'      => self::lang(),
			'today'     => wp_date( 'Y-m-d' ),
			'siteTz'    => BCCAL_Sources::site_tz(),
			'url'       => self::url(),
			'home'      => home_url( '/' ),
			'types'     => $types,
			'provinces' => $provinces,
			'embed'     => $embed,
			'nsoStep'   => (bool) BCCAL_Plugin::settings()['nso_approval'],
			'start'     => array( 'ptso' => strtoupper( $get( 'ptso' ) ), 'type' => $get( 'type' ), 'view' => $get( 'view' ), 'date' => BCCAL_REST::date( $get( 'date' ) ), 'event' => $get( 'event' ) ),
			'me'        => array( 'signed' => $me['signed'], 'nso' => $me['nso'], 'ptso' => $me['ptso'], 'province' => $me['province'], 'role' => $me['role'], 'name' => $me['name'], 'email' => $me['email'], 'canAdd' => ! $embed && BCCAL_People::can_add( $me ) ),
			'feed'      => $embed ? '' : BCCAL_Ics::my_url(),
			'signIn'    => '',
			'add'       => array( 'competition' => '', 'sanction' => '', 'committees' => array() ),
		);
		if ( ! $embed && ! $me['signed'] ) {
			$here          = self::url( array_filter( array( 'event' => $get( 'event' ) ) ) );
			$cfg['signIn'] = class_exists( 'BCP_Frontend' ) && method_exists( 'BCP_Frontend', 'portal_signin_url' ) ? BCP_Frontend::portal_signin_url( $here ) : wp_login_url( $here );
		}
		if ( ! $embed && $me['signed'] ) {
			if ( ( $me['nso'] || '' !== $me['ptso'] ) && class_exists( 'BTM_App' ) && class_exists( 'BTM_Organizers' ) && ( ! method_exists( 'BTM_Organizers', 'can_create' ) || BTM_Organizers::can_create() ) ) {
				$cfg['add']['competition'] = add_query_arg( 'go', 'comp', BTM_App::url() ) . '#new';
			} elseif ( in_array( $me['role'], array( 'coach', 'official' ), true ) ) {
				$cfg['add']['sanction'] = BCCAL_Sources::portal_link( 'SANCTIONS', 'new' );   // they ask for a sanction; the approved event is made in Competitions
			}
			$cfg['add']['committees'] = BCCAL_Sources::my_committees();
		}
		return $cfg;
	}

	/** The calendar for a PTSO's or club's own website, in a frame. Public events only, whoever is signed in here. */
	public static function embed() {
		if ( ! isset( $_GET['bccal_embed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$cfg = self::config( true );
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Cache-Control: public, max-age=300' );
		header_remove( 'X-Frame-Options' );
		header( 'Content-Security-Policy: frame-ancestors *' );
		$fr = 'fr' === $cfg['lang'];
		echo '<!doctype html><html lang="' . esc_attr( $cfg['lang'] ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . ( $fr ? 'Calendrier de Boxe Canada' : 'Boxing Canada Calendar' ) . '</title>';
		foreach ( array( 'bcu.css', 'calendar.css' ) as $f ) {
			echo '<link rel="stylesheet" href="' . esc_url( BCCAL_URL . 'assets/' . $f . '?ver=' . BCCAL_VERSION ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet
		}
		echo '<style>html,body{margin:0;background:transparent}</style></head><body><div id="bccal" class="bccal bccal-embed"></div>';
		echo '<script>window.BCCAL = ' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP ) . ';</script><script src="' . esc_url( BCCAL_URL . 'assets/calendar.js?ver=' . BCCAL_VERSION ) . '"></script></body></html>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript
		exit;
	}
}
