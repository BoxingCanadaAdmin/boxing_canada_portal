<?php
/** The entry in the wp-admin side menu, under the other Boxing Canada plugins. The work itself happens on the website. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCAR_Admin {

	public static function init() {
		add_action( 'admin_menu', function () {
			// '1.0x' keeps the Boxing Canada plugins together at the top: Portal, Tournaments, Committees, Calendar, Learning, Feedback, Hall of Fame, Athlete review
			add_menu_page( 'Boxing Canada Athlete Review', 'Boxing Canada Athlete Review', 'manage_options', 'bcar', array( __CLASS__, 'page' ), 'dashicons-video-alt3', '1.08' );
		} );
		add_filter( 'plugin_action_links_' . plugin_basename( BCAR_FILE ), function ( $links ) {
			array_unshift( $links, '<a href="' . esc_url( BCAR_Page::url( 'manage' ) ) . '">Manage</a>' );
			return $links;
		} );
	}

	public static function page() {
		echo '<div class="wrap"><h1>Boxing Canada Athlete Review</h1><p>The connection to the bout-analysis repository, who may see the reviews and the bouts themselves are managed on the website, not here.</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( BCAR_Page::url( 'manage' ) ) . '">Manage Athlete review</a> <a class="button" href="' . esc_url( BCAR_Page::url() ) . '">See the bouts</a></p>';
		echo '<p>In a page of this website: <code>[boxing_canada_athlete_review]</code>.</p>';
		echo '<p>Version ' . esc_html( BCAR_VERSION ) . '. New versions install by themselves.</p></div>';
	}
}
