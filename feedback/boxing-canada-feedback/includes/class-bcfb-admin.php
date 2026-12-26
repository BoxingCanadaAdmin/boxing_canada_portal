<?php
/** The entry in the wp-admin side menu, under the other Boxing Canada plugins. The work itself happens on the website. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCFB_Admin {

	public static function init() {
		add_action( 'admin_menu', function () {
			// '1.0x' keeps the Boxing Canada plugins together at the top: Portal, Tournaments, Committees, Calendar, Learning, Feedback
			add_menu_page( 'Boxing Canada Feedback', 'Boxing Canada Feedback', 'manage_options', 'bcfb', array( __CLASS__, 'page' ), 'dashicons-feedback', '1.06' );
		} );
		add_filter( 'plugin_action_links_' . plugin_basename( BCFB_FILE ), function ( $links ) {
			array_unshift( $links, '<a href="' . esc_url( BCFB_Page::url() ) . '">Open Feedback</a>' );
			return $links;
		} );
	}

	public static function page() {
		echo '<div class="wrap"><h1>Boxing Canada Feedback</h1><p>Forms, results and graphs are made and read on the website, not here.</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( BCFB_Page::url() ) . '">Open Feedback</a></p>';
		echo '<p>Graphs in a page of this website: <code>[boxing_canada_feedback_graph id="…"]</code>. A form in a page: <code>[boxing_canada_feedback form="…"]</code>. Both are ready to copy in Feedback.</p>';
		echo '<p>Version ' . esc_html( BCFB_VERSION ) . '. New versions install by themselves.</p></div>';
	}
}
