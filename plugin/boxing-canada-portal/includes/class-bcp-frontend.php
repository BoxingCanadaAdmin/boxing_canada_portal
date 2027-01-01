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
		add_filter( 'bcu_apps', array( __CLASS__, 'bcu_app' ), 10, 2 );   // Boxing Canada's shared top bar
		add_filter( 'bcu_me', array( __CLASS__, 'bcu_me' ), 10, 2 );   // and who is signed in, for its bar on phones
		add_action( 'template_redirect', array( __CLASS__, 'standalone' ), 1 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'admin_bar' ) );
		add_action( 'admin_init', array( __CLASS__, 'keep_members_out_of_dashboard' ) );
		// "Forgot your password?" from the portal: back to the portal, signed in, once the new password is set
		add_action( 'lostpassword_post', array( __CLASS__, 'remember_reset_from_portal' ), 10, 2 );
		add_action( 'after_password_reset', array( __CLASS__, 'back_to_portal_after_reset' ), 99, 1 );
		// members who sign in on a WordPress page with nowhere particular to go end up in the portal
		add_filter( 'login_redirect', array( __CLASS__, 'members_to_portal' ), 99, 3 );
		// Sign-in on this website goes through the portal, not WordPress's login page:
		add_filter( 'lostpassword_url', array( __CLASS__, 'lost_password_in_portal' ), 99, 2 );   // every "Forgot your password?" link
		add_action( 'wp_login_failed', array( __CLASS__, 'failed_login_to_portal' ), 99, 1 );    // a wrong password in another plugin's sign-in box
		add_action( 'login_init', array( __CLASS__, 'login_page_to_portal' ), 1 );               // links to the login page on the way to a page of the site
		add_filter( 'login_form_top', array( __CLASS__, 'login_form_to_portal_button' ), 99, 2 ); // other plugins' sign-in boxes become one portal button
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

	/** The portal's sign-in, coming back to $return afterwards. */
	public static function portal_signin_url( $return = '', $extra = array() ) {
		$args = $extra;
		$ret  = BCP_REST::return_url( $return );
		if ( $ret && untrailingslashit( strtok( $ret, '?#' ) ) !== untrailingslashit( strtok( BCP_REST::portal_url(), '?#' ) ) ) {
			$args['return'] = rawurlencode( $ret );
		}
		return add_query_arg( $args, BCP_REST::portal_url() );
	}

	/**
	 * Sign-in boxes made with wp_login_form() (the Ring's pages, the Committees site) become one
	 * "Sign in with Boxing Canada" button that opens the portal sign-in and comes back afterwards.
	 * The form's own fields are hidden, not removed, so nothing else on the page breaks.
	 */
	public static function login_form_to_portal_button( $content, $args ) {
		if ( is_admin() || ! apply_filters( 'bcp_replace_login_forms', true, $args ) ) {
			return $content;
		}
		$redirect = isset( $args['redirect'] ) ? (string) $args['redirect'] : '';
		if ( self::for_admin( $redirect ) ) {
			return $content;
		}
		$form_id = isset( $args['form_id'] ) && $args['form_id'] ? (string) $args['form_id'] : 'loginform';
		$fr      = function_exists( 'btm_request_lang' ) ? 'fr' === btm_request_lang() : 0 === strpos( (string) determine_locale(), 'fr' ); // the Ring's EN/FR switch
		$url     = self::portal_signin_url( $redirect ? $redirect : home_url( add_query_arg( array() ) ) );
		$css     = '#' . $form_id . '>*:not(.bcp-sso){display:none!important}'
			. '#' . $form_id . ' .bcp-sso{margin:8px 0 4px}'
			. '#' . $form_id . ' .bcp-sso a{display:block;box-sizing:border-box;width:100%;padding:13px 18px;border-radius:10px;background:#d6001c;color:#fff!important;text-align:center;text-decoration:none!important;font-weight:700;font-size:16px;line-height:1.3}'
			. '#' . $form_id . ' .bcp-sso a:hover,#' . $form_id . ' .bcp-sso a:focus{background:#a80016}'
			. '#' . $form_id . ' .bcp-sso small{display:block;margin-top:8px;opacity:.75;font-size:13px;text-align:center}';
		return $content . '<style>' . $css . '</style><div class="bcp-sso"><a href="' . esc_url( $url ) . '">'
			. esc_html( $fr ? 'Se connecter avec Boxe Canada' : 'Sign in with Boxing Canada' ) . '</a><small>'
			. esc_html( $fr ? 'Avec votre courriel, votre numéro de participant ou votre carte de participant.' : 'With your email, participant ID or participant card.' )
			. '</small></div>';
	}

	/** Is this redirect meant for WordPress's own administration screens (where WordPress's login stays)? */
	private static function for_admin( $to ) {
		$to = (string) $to;
		return false !== strpos( $to, '/wp-admin' ) || false !== strpos( $to, 'interim-login' );
	}

	public static function lost_password_in_portal( $url, $redirect = '' ) {
		if ( self::for_admin( $redirect ) ) {
			return $url;
		}
		return self::portal_signin_url( $redirect, array( 'forgot' => '1' ) );
	}

	public static function failed_login_to_portal( $username ) {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] || 'wp-login.php' !== basename( (string) ( isset( $_SERVER['SCRIPT_NAME'] ) ? $_SERVER['SCRIPT_NAME'] : '' ) ) ) {
			return; // only the classic login form posting to wp-login.php
		}
		$to = isset( $_REQUEST['redirect_to'] ) ? wp_unslash( (string) $_REQUEST['redirect_to'] ) : ''; // phpcs:ignore WordPress.Security
		if ( '' === $to || self::for_admin( $to ) ) {
			return; // signing in to the WordPress dashboard: WordPress shows its own error
		}
		wp_safe_redirect( self::portal_signin_url( $to, array( 'signin' => 'failed', 'login' => rawurlencode( (string) $username ) ) ) );
		exit;
	}

	public static function login_page_to_portal() {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login'; // phpcs:ignore WordPress.Security
		if ( 'GET' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) || ! in_array( $action, array( 'login', 'lostpassword', 'retrievepassword' ), true ) || isset( $_GET['interim-login'] ) ) {
			return;
		}
		$to = isset( $_GET['redirect_to'] ) ? wp_unslash( (string) $_GET['redirect_to'] ) : ''; // phpcs:ignore WordPress.Security
		if ( 'login' === $action && ( '' === $to || self::for_admin( $to ) ) ) {
			return; // the plain login page and the dashboard keep WordPress's login (site administrators)
		}
		if ( 'login' !== $action && self::for_admin( $to ) ) {
			return;
		}
		if ( is_user_logged_in() && 'login' === $action && empty( $_GET['reauth'] ) && BCP_REST::return_url( $to ) ) {
			wp_safe_redirect( BCP_REST::return_url( $to ) );
			exit;
		}
		wp_safe_redirect( self::portal_signin_url( $to, 'login' === $action ? array() : array( 'forgot' => '1' ) ) );
		exit;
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
		// admin-post.php isn't the dashboard: Governance's forms are sent to it, and each checks its own permissions. Without
		// this, a committee chair whose only account is the portal's could open a meeting but not save it.
		$form = isset( $GLOBALS['pagenow'] ) && 'admin-post.php' === $GLOBALS['pagenow'];
		if ( self::is_member_only() && ! wp_doing_ajax() && ! $form ) {
			wp_safe_redirect( BCP_REST::portal_url() );
			exit;
		}
	}

	/** Configuration handed to the portal's browser code. */
	/** The language chosen on the website (?lang=, or the site's cookie), when the site tells: 'en', 'fr' or ''. */
	public static function site_lang() {
		$l = (string) apply_filters( 'bcp_site_lang', '' );
		if ( ! $l ) {   // no app told: the address, then the choice shared by all the Boxing Canada apps
			$l = isset( $_GET['lang'] ) ? $_GET['lang'] : ( isset( $_COOKIE['btm_lang'] ) ? $_COOKIE['btm_lang'] : '' ); // phpcs:ignore WordPress.Security
			$l = is_string( $l ) ? sanitize_key( wp_unslash( $l ) ) : '';
		}
		return in_array( $l, array( 'en', 'fr' ), true ) ? $l : '';
	}

	public static function config() {
		$s    = BCP_Plugin::settings();
		$wpid = get_current_user_id();
		$view = BCP_View_As::for_page();   // opened as another person by an NSO Administrator
		$doc  = $view ? $view['doc'] : BCP_Accounts::portal_user_for_wp( $wpid );
		$wpu  = $wpid ? wp_get_current_user() : null;
		$as   = $view ? $view['wp'] : $wpid;
		return array(
			'rest'         => esc_url_raw( rest_url( BCP_REST::NS . '/' ) ),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			// changes at every sign-in: dismissed warning banners come back at the next sign-in
			'signIn'       => $wpid ? substr( wp_hash( (string) wp_get_session_token() ), 0, 12 ) : '',
			'passkeys'     => $view ? array( 'on' => false, 'count' => 0, 'recent' => false ) : BCP_Passkeys::config( $wpid ),
			'push'         => $view ? array( 'on' => false ) : BCP_Push::config( $wpid ),
			'portalUserId' => $doc && 'approved' === $doc['status'] ? $doc['id'] : null,
			'activeRole'   => $view ? $view['role'] : ( $doc && 'approved' === $doc['status'] ? BCP_Access::active_role( $doc, $wpid ) : null ),
			'canViewAs'    => ! $view && BCP_View_As::allowed( $wpid ),
			'viewAs'       => $view ? array( 'id' => $doc['id'], 'role' => $view['role'], 'changes' => $view['changes'], 'activated' => (bool) $view['wp'], 'by' => $wpu->display_name ) : null,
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
			'links'        => BCP_View_As::run_as( $view, function () use ( $as, $doc, $view ) { return self::member_links( $as, $doc, $view ); } ),
			'apps'         => BCP_View_As::run_as( $view, function () { return self::bcu_apps(); } ),
			'myCommittees' => BCP_View_As::run_as( $view, function () { return BCP_REST::my_committees(); } ),
			// Referee review (the Athlete Review plugin), under Officials Programs: only for the people on its list, null for everyone else
			'refereeReview' => BCP_View_As::run_as( $view, function () { return class_exists( 'BCAR_Page' ) && method_exists( 'BCAR_Page', 'referee_link' ) ? BCAR_Page::referee_link() : null; } ),
			// the Boxing Canada Calendar plugin, if active: the portal's calendar sections open it
			'calendar'     => function_exists( 'bccal_url' ) ? BCP_View_As::run_as( $view, function () { return array( 'url' => bccal_url(), 'pending' => bccal_pending() ); } ) : null,
			'home'         => home_url( '/' ),
			'emailMode'    => BCP_Mail_Guard::mode(),
			'hiddenTabs'   => BCP_REST::hidden_tabs(),
			// on the website the portal's header is Boxing Canada's dark site header (logo, site name, apps, English / Français),
			// the same as in Tournaments and Committees: the portal leaves out its own brand bar
			'siteHeader'   => true,
			'siteLogo'     => BCP_URL . 'assets/img/boxing-canada-logo.png',
			'siteLang'     => self::site_lang(),
			'cardAssets'   => array(
				'qrcode'  => BCP_URL . 'assets/js/vendor/qrcode.js?ver=1.4.4',
				'jsqr'    => BCP_URL . 'assets/js/vendor/jsQR.js?ver=1.4.0',
				'scanner' => BCP_URL . 'assets/js/card-scanner.js?ver=' . BCP_VERSION,
				'bookCamera' => BCP_URL . 'assets/js/book-camera.js?ver=' . BCP_VERSION,
				'bookUpload' => BCP_URL . 'assets/js/book-upload.js?ver=' . BCP_VERSION,
				'heic'    => BCP_URL . 'assets/js/vendor/heic-to.js?ver=1.6.7',
				'logo'    => BCP_URL . 'assets/img/icon.png',
				'flags'   => BCP_URL . 'assets/img/flags/',
				'fonts'   => BCP_URL . 'assets/fonts/',
				'leaflet' => BCP_URL . 'assets/vendor/leaflet/',
			),
		);
	}

	/** bcu_me: the account menu and the notifications in the other apps' bar on phones (bcu.js); each opens in the Portal (?open=). */
	public static function bcu_me( $me, $lang = 'en' ) {
		$doc = BCP_Accounts::portal_user_for_wp( get_current_user_id() );
		if ( ! $doc || 'approved' !== ( $doc['status'] ?? '' ) ) {
			return $me;
		}
		$fr   = 'fr' === $lang;
		$open = function ( $what ) {
			return add_query_arg( 'open', $what, BCP_REST::portal_url() );
		};
		$name = trim( ( $doc['firstName'] ?? '' ) . ' ' . ( $doc['lastName'] ?? '' ) );
		return array(
			'id'       => $doc['id'],
			'name'     => $name ? $name : $me['name'],
			'initials' => mb_strtoupper( mb_substr( (string) ( $doc['firstName'] ?? '' ), 0, 1 ) . mb_substr( (string) ( $doc['lastName'] ?? '' ), 0, 1 ) ),
			'line'     => empty( $doc['membershipId'] ) ? '' : 'ID ' . $doc['membershipId'],
			'bellUrl'  => $open( 'alerts' ),
			'items'    => array(
				array( 'label' => $fr ? 'Ma carte' : 'My card', 'href' => $open( 'card' ) ),
				array( 'label' => $fr ? 'Mon profil' : 'My profile', 'href' => $open( 'profile' ) ),
			),
		) + $me;
	}

	/** bcu_apps: the Member Portal, for everyone (signed out, it opens on the sign-in). */
	public static function bcu_app( $apps, $lang = 'en' ) {
		$apps[] = array( 'key' => 'portal', 'label' => 'fr' === $lang ? 'Portail des membres' : 'Member Portal', 'url' => BCP_REST::portal_url(), 'order' => 10 );
		return $apps;
	}

	/**
	 * Boxing Canada's shared top bar (also in Tournaments and Committees): the Boxing Canada apps on this website that the
	 * person can use, in order, each with its English and French label. Shown in the dark site header on every portal screen.
	 * Each app adds itself with the bcu_apps filter: ( array $apps, string $lang ), each app key, label, url, order.
	 */
	private static function bcu_apps() {
		$en = (array) apply_filters( 'bcu_apps', array(), 'en' );
		$fr = array();
		foreach ( (array) apply_filters( 'bcu_apps', array(), 'fr' ) as $a ) {
			if ( is_array( $a ) && ! empty( $a['key'] ) ) {
				$fr[ $a['key'] ] = (string) ( $a['label'] ?? '' );
			}
		}
		$out = array();
		foreach ( $en as $a ) {
			if ( ! is_array( $a ) || empty( $a['key'] ) || empty( $a['url'] ) || isset( $out[ $a['key'] ] ) ) {
				continue;
			}
			$k         = sanitize_key( $a['key'] );
			$out[ $k ] = array( 'key' => $k, 'label' => sanitize_text_field( (string) ( $a['label'] ?? $k ) ), 'labelFr' => sanitize_text_field( $fr[ $a['key'] ] ?? '' ), 'url' => esc_url_raw( (string) $a['url'] ), 'order' => (int) ( $a['order'] ?? 50 ) );
		}
		uasort( $out, function ( $a, $b ) {
			return $a['order'] <=> $b['order'];
		} );
		return array_values( $out );
	}

	/**
	 * Extra sections other plugins add to the signed-in member's menu, as links to their own pages
	 * (for example the Tournament App's Judging practice, for judges). Filter: bcp_member_links, given
	 * ( array $links, int $wp_user_id, array|null $portal_user ). Each link: key, label, labelFr (optional), url.
	 */
	private static function member_links( $wpid, $doc, $view = null ) {
		if ( ! $doc || 'approved' !== $doc['status'] ) {
			return array();
		}
		// someone viewed before they activated has no website account to ask the other plugins about
		$links = $wpid ? (array) apply_filters( 'bcp_member_links', array(), $wpid, $doc ) : array();
		// Judging practice follows Sections by type of access
		$own   = (bool) wp_list_filter( $links, array( 'key' => 'judging-practice' ) );
		$links = wp_list_filter( $links, array( 'key' => 'judging-practice' ), 'NOT' );
		if ( class_exists( 'BTM_Remote' ) && ( $wpid || method_exists( 'BTM_Remote', 'viewed' ) ) && BCP_REST::shows_judging( $doc, $own ) ) {
			$url     = BTM_Remote::url();
			$links[] = array( 'key' => 'judging-practice', 'label' => 'Judging practice', 'labelFr' => 'Pratique du jugement', 'url' => $view ? add_query_arg( 'view_as', rawurlencode( $doc['id'] ), $url ) : $url );
		}
		// the Hall of Fame too; its page is public, so the grid only decides who has it in the menu
		if ( class_exists( 'BCHOF_Page' ) && method_exists( 'BCHOF_Page', 'portal_link' ) && BCP_REST::grid_gives( $doc, 'HOF' ) ) {
			$links[] = BCHOF_Page::portal_link( $view ? $doc['id'] : '' );
		}
		if ( class_exists( 'BCHOF_Page' ) && method_exists( 'BCHOF_Page', 'champions_link' ) && BCP_REST::grid_gives( $doc, 'CHAMPS' ) ) {
			$links[] = BCHOF_Page::champions_link( $view ? $doc['id'] : '' );
		}
		if ( class_exists( 'BCHOF_Page' ) && method_exists( 'BCHOF_Page', 'awards_link' ) && BCP_REST::grid_gives( $doc, 'AWARDS' ) ) {
			$links[] = BCHOF_Page::awards_link( $view ? $doc['id'] : '' );
		}
		$out = array();
		foreach ( $links as $l ) {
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
