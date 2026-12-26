<?php
/**
 * Plugin Name:       Boxing Canada Learning
 * Description:       Online courses for coaches, judges and officials: PowerPoint or Google Slides, quizzes between slides, branching between slide sets, pass or fail, and live classes with video beside the slides.
 * Version:           0.3.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Boxing Canada
 * Plugin URI:        https://github.com/BoxingCanadaAdmin/boxing_canada_portal
 * Update URI:        https://github.com/BoxingCanadaAdmin/boxing_canada_portal/learning
 * License:           GPL-2.0-or-later
 * Text Domain:       boxing-canada-learning
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BCL_VERSION', '0.3.0' );
define( 'BCL_DB_VERSION', '1' );
define( 'BCL_FILE', __FILE__ );
define( 'BCL_DIR', plugin_dir_path( __FILE__ ) );
define( 'BCL_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'db', 'course', 'access', 'files', 'translate', 'learners', 'live', 'rest', 'page', 'admin', 'updater' ) as $bcl_part ) {
	require_once BCL_DIR . 'includes/class-bcl-' . $bcl_part . '.php';
}

register_activation_hook( __FILE__, array( 'BCL_DB', 'install' ) );

add_action( 'plugins_loaded', function () {
	BCL_DB::maybe_upgrade();
	BCL_REST::init();
	BCL_Page::init();
	BCL_Updater::init();
	if ( is_admin() ) {
		BCL_Admin::init();
	}
} );
