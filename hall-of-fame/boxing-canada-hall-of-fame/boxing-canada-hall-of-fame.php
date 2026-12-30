<?php
/**
 * Plugin Name:       Boxing Canada Hall of Fame
 * Description:       The Boxing Canada Hall of Fame in English and French: a list of its members, a full profile for each, the national champions of every year, the annual awards, suggestions from the public that are approved first, and a version other websites can show.
 * Version:           0.11.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Boxing Canada
 * Plugin URI:        https://github.com/BoxingCanadaAdmin/boxing_canada_portal
 * Update URI:        https://github.com/BoxingCanadaAdmin/boxing_canada_portal/hall-of-fame
 * License:           GPL-2.0-or-later
 * Text Domain:       boxing-canada-hall-of-fame
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BCHOF_VERSION', '0.11.0' );
define( 'BCHOF_DB_VERSION', '7' );
define( 'BCHOF_FILE', __FILE__ );
define( 'BCHOF_DIR', plugin_dir_path( __FILE__ ) );
define( 'BCHOF_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'text', 'member', 'store', 'champions', 'awards', 'photos', 'access', 'translate', 'suggest', 'view', 'page', 'rest', 'admin', 'updater' ) as $bchof_part ) {
	require_once BCHOF_DIR . 'includes/class-bchof-' . $bchof_part . '.php';
}

register_activation_hook( __FILE__, array( 'BCHOF_Store', 'install' ) );

add_action( 'plugins_loaded', function () {
	BCHOF_Store::maybe_upgrade();
	BCHOF_Page::init();
	BCHOF_REST::init();
	BCHOF_Updater::init();
	if ( is_admin() ) {
		BCHOF_Admin::init();
	}
} );
