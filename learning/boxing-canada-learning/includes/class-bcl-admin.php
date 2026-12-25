<?php
/** The entry in the wp-admin side menu, under the other Boxing Canada plugins. The work itself happens on the website. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCL_Admin {

	public static function init() {
		add_action( 'admin_menu', function () {
			// '1.0x' keeps the Boxing Canada plugins together at the top: Portal, Tournaments, Committees, Calendar, Learning
			add_menu_page( 'Boxing Canada Learning', 'Boxing Canada Learning', 'manage_options', 'bcl', array( __CLASS__, 'page' ), 'dashicons-welcome-learn-more', '1.05' );
		} );
		add_filter( 'plugin_action_links_' . plugin_basename( BCL_FILE ), function ( $links ) {
			array_unshift( $links, '<a href="' . esc_url( BCL_Page::url() ) . '">Open Learning</a>' );
			return $links;
		} );
	}

	public static function page() {
		echo '<div class="wrap"><h1>Boxing Canada Learning</h1><p>Courses, quizzes and live classes are made and taken on the website, not here.</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( BCL_Page::url() . '#/manage' ) . '">Manage courses</a> <a class="button" href="' . esc_url( BCL_Page::url() ) . '">Open Learning</a></p>';
		echo '<p>Version ' . esc_html( BCL_VERSION ) . '. New versions install by themselves.</p></div>';
	}
}
