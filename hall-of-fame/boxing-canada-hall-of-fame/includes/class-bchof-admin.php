<?php
/** The entry in the wp-admin side menu, under the other Boxing Canada plugins. The work itself happens on the website. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCHOF_Admin {

	public static function init() {
		add_action( 'admin_menu', function () {
			// '1.0x' keeps the Boxing Canada plugins together at the top: Portal, Tournaments, Committees, Calendar, Learning, Feedback, Hall of Fame
			add_menu_page( 'Boxing Canada Hall of Fame', 'Boxing Canada Hall of Fame', 'manage_options', 'bchof', array( __CLASS__, 'page' ), 'dashicons-awards', '1.07' );
		} );
		add_filter( 'plugin_action_links_' . plugin_basename( BCHOF_FILE ), function ( $links ) {
			array_unshift( $links, '<a href="' . esc_url( BCHOF_Page::url( 'manage' ) ) . '">Manage</a>' );
			return $links;
		} );
	}

	public static function page() {
		echo '<div class="wrap"><h1>Boxing Canada Hall of Fame</h1><p>Profiles, suggestions and settings are managed on the website, not here.</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( BCHOF_Page::url( 'manage' ) ) . '">Manage the Hall of Fame</a> <a class="button" href="' . esc_url( BCHOF_Page::url() ) . '">See the Hall of Fame</a></p>';
		echo '<p>In a page of this website: <code>[boxing_canada_hall_of_fame]</code>. The code for other websites is under Share.</p>';
		echo '<p>Version ' . esc_html( BCHOF_VERSION ) . '. New versions install by themselves.</p></div>';
	}
}
