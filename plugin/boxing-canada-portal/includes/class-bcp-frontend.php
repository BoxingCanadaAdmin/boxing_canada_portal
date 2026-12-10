<?php
/**
 * Shows the portal: a full-screen page with its own styles, so the WordPress
 * theme and the portal never interfere with each other.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_Frontend {

	public static function init() {
		add_shortcode( 'boxing_canada_portal', array( __CLASS__, 'shortcode' ) );
		add_filter( 'template_include', array( __CLASS__, 'template' ), 99 );
		add_action( 'template_redirect', array( __CLASS__, 'standalone' ), 1 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'admin_bar' ) );
		add_action( 'admin_init', array( __CLASS__, 'keep_members_out_of_dashboard' ) );
		// "Forgot your password?" from the portal: back to the portal, signed in, once the new password is set
		add_action( 'lostpassword_post', array( __CLASS__, 'remember_reset_from_portal' ), 10, 2 );
		add_action( 'after_password_reset', array( __CLASS__, 'back_to_portal_after_reset' ), 99, 1 );
		// members who sign in on a WordPress page with nowhere particular to go end up in the portal
		add_filter( 'login_redirect', array( __CLASS__, 'members_to_portal' ), 99, 3 );
	}

	public static function members_to_portal( $to, $requested, $user ) {
		if ( ! $user instanceof WP_User || user_can( $user, 'edit_posts' ) || '' === (string) get_user_meta( $user->ID, 'bcp_user_id', true ) ) {
			return $to;
		}
		$req = (string) $requested;
		if ( '' === $req || false !== strpos( $req, '/wp-admin' ) || false !== strpos( $req, 'wp-login.php' ) ) {
			return BCP_REST::portal_url();
		}
		return $to; // they were heading somewhere specific (for example a committee meeting): let them go there
	}

	private static function from_portal( $url ) {
		$portal = BCP_REST::portal_url();
		$url    = (string) $url;
		return '' !== $url && ( 0 === strpos( $url, $portal ) || 0 === strpos( $url, untrailingslashit( $portal ) ) );
	}

	/** The portal's "Forgot your password?" link carries redirect_to = the portal: remember it for this person. */
	public static function remember_reset_from_portal( $errors, $user = null ) {
		$to = isset( $_REQUEST['redirect_to'] ) ? wp_unslash( $_REQUEST['redirect_to'] ) : ''; // phpcs:ignore WordPress.Security
		if ( $user instanceof WP_User && ( ! is_wp_error( $errors ) || ! $errors->has_errors() ) && self::from_portal( $to ) ) {
			update_user_meta( $user->ID, 'bcp_reset_return', time() );
		}
	}

	/** After setting a new password from a portal reset: sign in and go straight back to the portal. */
	public static function back_to_portal_after_reset( $user ) {
		if ( ! $user instanceof WP_User ) {
			return;
		}
		$at = (int) get_user_meta( $user->ID, 'bcp_reset_return', true );
		if ( ! $at ) {
			return; // didn't start from the portal (for example the Committees site): WordPress as usual
		}
		delete_user_meta( $user->ID, 'bcp_reset_return' );
		if ( $at < time() - 3 * DAY_IN_SECONDS ) {
			return;
		}
		wp_clear_auth_cookie();
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, true, is_ssl() );
		wp_safe_redirect( add_query_arg( 'pwreset', '1', BCP_REST::portal_url() ) );
		exit;
	}

	private static function is_portal_page() {
		$s = BCP_Plugin::settings();
		if ( $s['page_id'] && is_page( (int) $s['page_id'] ) ) {
			return true;
		}
		$post = get_queried_object();
		return $post instanceof WP_Post && has_shortcode( $post->post_content, 'boxing_canada_portal' );
	}

	public static function template( $template ) {
		if ( is_singular() && self::is_portal_page() ) {
			return BCP_DIR . 'templates/portal.php';
		}
		return $template;
	}

	/** /?bcp_portal=1 shows the portal on any site (used by the shortcode's fallback frame). */
	public static function standalone() {
		if ( isset( $_GET['bcp_portal'] ) ) {
			include BCP_DIR . 'templates/portal.php';
			exit;
		}
	}

	/** If a page builder renders the shortcode inside a theme, show the portal in a frame. */
	public static function shortcode() {
		$src = add_query_arg( 'bcp_portal', '1', home_url( '/' ) );
		return '<iframe src="' . esc_url( $src ) . '" title="Boxing Canada Portal" style="width:100%;min-height:90vh;border:0"></iframe>';
	}

	public static function admin_bar( $show ) {
		if ( self::is_member_only() ) {
			return false;
		}
		return $show;
	}

	private static function is_member_only() {
		$u = wp_get_current_user();
		return $u && $u->exists() && in_array( 'bcp_member', (array) $u->roles, true ) && ! $u->has_cap( 'edit_posts' );
	}

	public static function keep_members_out_of_dashboard() {
		if ( self::is_member_only() && ! wp_doing_ajax() ) {
			wp_safe_redirect( BCP_REST::portal_url() );
			exit;
		}
	}

	/** Configuration handed to the portal's browser code. */
	/** The language chosen on the website (?lang=, or the site's cookie), when the site tells: 'en', 'fr' or ''. */
	public static function site_lang() {
		$l = (string) apply_filters( 'bcp_site_lang', '' );
		return in_array( $l, array( 'en', 'fr' ), true ) ? $l : '';
	}

	public static function config() {
		$s    = BCP_Plugin::settings();
		$wpid = get_current_user_id();
		$doc  = BCP_Accounts::portal_user_for_wp( $wpid );
		$wpu  = $wpid ? wp_get_current_user() : null;
		return array(
			'rest'         => esc_url_raw( rest_url( BCP_REST::NS . '/' ) ),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'portalUserId' => $doc && 'approved' === $doc['status'] ? $doc['id'] : null,
			'activeRole'   => $doc && 'approved' === $doc['status'] ? BCP_Access::active_role( $doc, get_current_user_id() ) : null,
			'wpUser'       => $wpu && ! $doc ? $wpu->display_name : null,
			'testMode'     => (bool) $s['test_mode'],
			'refDate'      => BCP_Plugin::ref_date(),
			'liveClock'    => ! $s['test_mode'],
			'demoUsers'    => $s['test_mode'] ? BCP_Accounts::demo_cards() : array(),
			'coaches'      => BCP_Accounts::public_coaches(),
			'portalUrl'    => BCP_REST::portal_url(),
			'lostPassword' => wp_lostpassword_url( BCP_REST::portal_url() ),
			'version'      => BCP_VERSION,
			'maxUpload'    => (int) min( BCP_Coach_Eval::MAX_FILE, wp_max_upload_size() ),
			'links'        => self::member_links( $wpid, $doc ),
			'home'         => home_url( '/' ),
			'emailMode'    => BCP_Mail_Guard::mode(),
			// the website shows its own header (logo, menu, English / Français) above the portal: the portal leaves out its brand bar
			'siteHeader'   => (bool) has_action( 'bcp_site_header' ),
			'siteLang'     => self::site_lang(),
			'cardAssets'   => array(
				'qrcode'  => BCP_URL . 'assets/js/vendor/qrcode.js?ver=1.4.4',
				'jsqr'    => BCP_URL . 'assets/js/vendor/jsQR.js?ver=1.4.0',
				'scanner' => BCP_URL . 'assets/js/card-scanner.js?ver=' . BCP_VERSION,
				'logo'    => BCP_URL . 'assets/img/icon.png',
				'fonts'   => BCP_URL . 'assets/fonts/',
			),
		);
	}

	/**
	 * Extra sections other plugins add to the signed-in member's menu, as links to their own pages
	 * (for example the Tournament App's Judging practice, for judges). Filter: bcp_member_links, given
	 * ( array $links, int $wp_user_id, array|null $portal_user ). Each link: key, label, labelFr (optional), url.
	 */
	private static function member_links( $wpid, $doc ) {
		if ( ! $wpid || ! $doc || 'approved' !== $doc['status'] ) {
			return array();
		}
		$out = array();
		foreach ( (array) apply_filters( 'bcp_member_links', array(), $wpid, $doc ) as $l ) {
			if ( ! is_array( $l ) || empty( $l['label'] ) || empty( $l['url'] ) ) {
				continue;
			}
			$url = esc_url_raw( (string) $l['url'] );
			if ( ! $url || ! wp_validate_redirect( $url, false ) ) {   // this website's own pages only
				continue;
			}
			$out[] = array(
				'key'     => sanitize_key( isset( $l['key'] ) ? $l['key'] : 'link' . count( $out ) ),
				'label'   => sanitize_text_field( (string) $l['label'] ),
				'labelFr' => isset( $l['labelFr'] ) ? sanitize_text_field( (string) $l['labelFr'] ) : '',
				'url'     => $url,
			);
		}
		return array_slice( $out, 0, 6 );
	}
}
