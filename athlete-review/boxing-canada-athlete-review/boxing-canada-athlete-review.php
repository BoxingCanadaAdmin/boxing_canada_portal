<?php
/**
 * Plugin Name:       Boxing Canada Athlete Review
 * Description:       Bout reviews for coaches and boxers in English and French: the bout video and its ring-map animation side by side, played from one set of controls, with punch, distance and referee statistics. The bouts come from the bout-analysis repository.
 * Version:           0.10.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Boxing Canada
 * Plugin URI:        https://github.com/BoxingCanadaAdmin/boxing_canada_portal
 * Update URI:        https://github.com/BoxingCanadaAdmin/boxing_canada_portal/athlete-review
 * License:           GPL-2.0-or-later
 * Text Domain:       boxing-canada-athlete-review
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BCAR_VERSION', '0.10.0' );
define( 'BCAR_DB_VERSION', '5' );
define( 'BCAR_FILE', __FILE__ );
define( 'BCAR_DIR', plugin_dir_path( __FILE__ ) );
define( 'BCAR_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'text', 'ring', 'store', 'tags', 'referee', 'access', 'source', 'judging', 'view', 'page', 'rest', 'admin', 'updater' ) as $bcar_part ) {
	require_once BCAR_DIR . 'includes/class-bcar-' . $bcar_part . '.php';
}

register_activation_hook( __FILE__, array( 'BCAR_Store', 'install' ) );
register_deactivation_hook( __FILE__, array( 'BCAR_Source', 'unschedule' ) );

add_action( 'plugins_loaded', function () {
	BCAR_Store::maybe_upgrade();
	BCAR_Source::init();
	BCAR_Page::init();
	BCAR_REST::init();
	BCAR_Updater::init();
	if ( is_admin() ) {
		BCAR_Admin::init();
	}
} );
