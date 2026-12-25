<?php
/**
 * Plugin Name:       Boxing Canada Calendar
 * Plugin URI:        https://github.com/BoxingCanadaAdmin/boxing_canada_portal
 * Description:       One calendar for Boxing Canada and every PTSO: boxing shows, tournaments, coaching courses, officials courses and committee meetings. Competitions and committee meetings come live from the Boxing Canada Tournaments and Boxing Canada Committees plugins; courses and other events are added here. Works with the Boxing Canada Portal's sign-in. Shortcode: [boxing_canada_calendar].
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Boxing Canada
 * License:           GPL-2.0-or-later
 * Text Domain:       boxing-canada-calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BCCAL_VERSION', '1.0.0' );
define( 'BCCAL_DB_VERSION', '1' );
define( 'BCCAL_FILE', __FILE__ );
define( 'BCCAL_DIR', plugin_dir_path( __FILE__ ) );
define( 'BCCAL_URL', plugin_dir_url( __FILE__ ) );

require_once BCCAL_DIR . 'includes/class-bccal-store.php';
require_once BCCAL_DIR . 'includes/class-bccal-people.php';
require_once BCCAL_DIR . 'includes/class-bccal-sources.php';
require_once BCCAL_DIR . 'includes/class-bccal-rest.php';
require_once BCCAL_DIR . 'includes/class-bccal-ics.php';
require_once BCCAL_DIR . 'includes/class-bccal-page.php';
require_once BCCAL_DIR . 'includes/class-bccal-admin.php';
require_once BCCAL_DIR . 'includes/class-bccal-updater.php';

register_activation_hook( __FILE__, array( 'BCCAL_Plugin', 'activate' ) );

class BCCAL_Plugin {

	public static function activate() {
		BCCAL_Store::install();
		BCCAL_Page::ensure_page();
	}

	public static function init() {
		if ( get_option( 'bccal_db_version' ) !== BCCAL_DB_VERSION ) {
			BCCAL_Store::install();
		}
		BCCAL_Store::init();
		BCCAL_REST::init();
		BCCAL_Ics::init();
		BCCAL_Page::init();
		BCCAL_Admin::init();
		BCCAL_Updater::init();
	}

	/** Settings with their defaults. */
	public static function settings() {
		return wp_parse_args(
			(array) get_option( 'bccal_settings', array() ),
			array(
				'page_id'      => 0,
				'nso_approval' => 1,   // events a PTSO approves also need Boxing Canada's approval (the portal calendar's rule)
			)
		);
	}

	public static function update_settings( $changes ) {
		update_option( 'bccal_settings', array_merge( self::settings(), $changes ) );
	}
}

/**
 * The calendar's address, for the other Boxing Canada plugins: '' when the calendar page doesn't exist.
 * $args: ptso, type, view, event, new… (the calendar opens with them).
 */
function bccal_url( $args = array() ) {
	return BCCAL_Page::url( $args );
}

add_action( 'plugins_loaded', array( 'BCCAL_Plugin', 'init' ), 20 );   // after the portal, Tournaments and Committees

/** How many events wait for the current user's approval (the count on the portal's Calendar tab). */
function bccal_pending() {
	BCCAL_People::reset();   // the portal asks while showing someone else's view
	$me    = BCCAL_People::me();
	$inbox = $me['signed'] ? BCCAL_Sources::inbox( $me ) : array( 'approve' => array() );
	BCCAL_People::reset();
	return count( $inbox['approve'] );
}
