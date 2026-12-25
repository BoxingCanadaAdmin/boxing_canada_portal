<?php
/**
 * WordPress dashboard › Boxing Canada Calendar: the calendar page, the approval rule, and each PTSO's links
 * (its calendar, its feed, and the code that shows it on the PTSO's own website).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCCAL_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_bccal_settings', array( __CLASS__, 'save' ) );
	}

	public static function menu() {
		add_menu_page( 'Boxing Canada Calendar', 'Boxing Canada Calendar', 'manage_options', 'bccal', array( __CLASS__, 'render' ), 'dashicons-calendar-alt', '1.04' );   // under the other Boxing Canada plugins
	}

	public static function embed_code( $prov ) {
		$src = add_query_arg( array_filter( array( 'bccal_embed' => 1, 'ptso' => $prov ) ), home_url( '/' ) );
		return '<iframe src="' . esc_url( $src ) . '" title="Boxing Canada Calendar" style="width:100%;height:900px;border:0"></iframe>';
	}

	public static function render() {
		$s   = BCCAL_Plugin::settings();
		$url = BCCAL_Page::url();
		$imp = get_option( 'bccal_portal_imported' );
		echo '<div class="wrap"><h1>Boxing Canada Calendar</h1>';
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success"><p>Settings saved.</p></div>';
		}
		echo $url ? '<p><a class="button button-primary" href="' . esc_url( $url ) . '">Open the calendar</a></p>' : '<div class="notice notice-error"><p>The calendar has no page. Save the settings below to create one.</p></div>';

		echo '<h2>Where the dates come from</h2><table class="widefat striped" style="max-width:900px"><tbody>';
		$rows = array(
			array( 'Competitions', class_exists( 'BTM_DB' ), 'Boxing shows and tournaments. Changed in Competitions.' ),
			array( 'Governance', class_exists( 'FV_DB' ), 'Committee meetings. Changed in Governance.' ),
			array( 'Member Portal', class_exists( 'BCP_Store' ), 'Sign-in, who may see and approve what, sanction requests.' . ( is_array( $imp ) ? ' ' . (int) $imp['count'] . ' events were brought over from the portal’s earlier calendar.' : '' ) ),
			array( 'This calendar', true, 'Courses, camps, open sparring, other meetings. Added and changed in the calendar.' ),
		);
		foreach ( $rows as $r ) {
			echo '<tr><td style="width:160px"><strong>' . esc_html( $r[0] ) . '</strong></td><td style="width:130px">' . ( $r[1] ? '<span style="color:#1C7548">Connected</span>' : '<span style="color:#8F5B00">Not installed</span>' ) . '</td><td>' . esc_html( $r[2] ) . '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<h2>Settings</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bccal_settings">';
		wp_nonce_field( 'bccal_settings' );
		echo '<table class="form-table"><tr><th>Calendar page</th><td>';
		wp_dropdown_pages( array( 'name' => 'page_id', 'selected' => (int) $s['page_id'], 'show_option_none' => 'Create a page', 'option_none_value' => 0 ) );
		echo '<p class="description">The page must contain [boxing_canada_calendar].</p></td></tr>';
		echo '<tr><th>Provincial events</th><td><label><input type="checkbox" name="nso_approval" value="1" ' . checked( $s['nso_approval'], 1, false ) . '> Boxing Canada also approves events that a PTSO approved</label><p class="description">Unticked, a provincial course or camp is on the calendar as soon as its PTSO approves it. Any waiting only for Boxing Canada then appear at once. National events always need Boxing Canada.</p></td></tr></table>';
		submit_button( 'Save' );
		echo '</form>';

		echo '<h2>Each PTSO’s calendar</h2><p>A PTSO’s calendar shows its own events and the national ones. The code shows the public calendar on the PTSO’s own website; the subscription link keeps Outlook, Google Calendar and Apple Calendar up to date.</p>';
		echo '<table class="widefat striped"><thead><tr><th>PTSO</th><th>Calendar</th><th>Subscription link</th><th>Code for its website</th></tr></thead><tbody>';
		foreach ( array( '' => array( 'All of Canada' ) ) + BCCAL_Store::PROVINCES as $k => $p ) {
			$feed = add_query_arg( array_filter( array( 'bccal_ics' => 1, 'ptso' => $k ) ), home_url( '/' ) );
			echo '<tr><td><strong>' . esc_html( $p[0] ) . '</strong></td><td>' . ( $url ? '<a href="' . esc_url( BCCAL_Page::url( array_filter( array( 'ptso' => $k ) ) ) ) . '">Open</a>' : '' ) . '</td>';
			echo '<td><input type="text" readonly class="regular-text code" onclick="this.select()" value="' . esc_attr( $feed ) . '" aria-label="Subscription link, ' . esc_attr( $p[0] ) . '"></td>';
			echo '<td><input type="text" readonly class="large-text code" onclick="this.select()" value="' . esc_attr( self::embed_code( $k ) ) . '" aria-label="Website code, ' . esc_attr( $p[0] ) . '"></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You do not have permission to do this.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'bccal_settings' );
		BCCAL_Plugin::update_settings( array( 'page_id' => absint( isset( $_POST['page_id'] ) ? $_POST['page_id'] : 0 ), 'nso_approval' => empty( $_POST['nso_approval'] ) ? 0 : 1 ) );
		BCCAL_Page::ensure_page();
		wp_safe_redirect( admin_url( 'admin.php?page=bccal&saved=1' ) );
		exit;
	}
}
