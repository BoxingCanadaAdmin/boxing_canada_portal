<?php
/**
 * Plugin Name:       Boxing Canada Club Finder
 * Plugin URI:        https://github.com/BoxingCanadaAdmin/boxing_canada_portal
 * Description:       A map and search of boxing clubs for PTSO and Boxing Canada websites, live from the club list on the Boxing Canada National Portal. Add [boxing_club_finder] to a page.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Boxing Canada
 * License:           GPL-2.0-or-later
 * Text Domain:       boxing-canada-club-finder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BCCF_VERSION', '1.0.0' );
define( 'BCCF_FILE', __FILE__ );
define( 'BCCF_DIR', plugin_dir_path( __FILE__ ) );
define( 'BCCF_URL', plugin_dir_url( __FILE__ ) );

require_once BCCF_DIR . 'includes/class-bccf-plugin.php';
require_once BCCF_DIR . 'includes/class-bccf-updater.php';

BCCF_Plugin::init();
BCCF_Updater::init();
