<?php
/**
 * Plugin Name:       Boxing Canada Feedback
 * Description:       Feedback forms in English and French for courses, evaluations, events, camps, tours, governance and the Member Portal, sent by link, email or portal message, with graphs that can be shown on any website.
 * Version:           0.4.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Boxing Canada
 * Plugin URI:        https://github.com/BoxingCanadaAdmin/boxing_canada_portal
 * Update URI:        https://github.com/BoxingCanadaAdmin/boxing_canada_portal/feedback
 * License:           GPL-2.0-or-later
 * Text Domain:       boxing-canada-feedback
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BCFB_VERSION', '0.4.0' );
define( 'BCFB_DB_VERSION', '1' );
define( 'BCFB_FILE', __FILE__ );
define( 'BCFB_DIR', plugin_dir_path( __FILE__ ) );
define( 'BCFB_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'form', 'stats', 'db', 'access', 'files', 'translate', 'people', 'graphs', 'import', 'rest', 'page', 'admin', 'updater' ) as $bcfb_part ) {
	require_once BCFB_DIR . 'includes/class-bcfb-' . $bcfb_part . '.php';
}
require_once BCFB_DIR . 'includes/functions.php';

register_activation_hook( __FILE__, array( 'BCFB_DB', 'install' ) );
register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'bcfb_hourly' );
} );

add_action( 'plugins_loaded', function () {
	BCFB_DB::maybe_upgrade();
	BCFB_People::init();
	BCFB_Graphs::init();
	BCFB_REST::init();
	BCFB_Page::init();
	BCFB_Updater::init();
	if ( is_admin() ) {
		BCFB_Admin::init();
	}
} );
