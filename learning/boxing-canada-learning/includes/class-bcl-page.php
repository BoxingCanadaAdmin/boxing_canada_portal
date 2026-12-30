<?php
/**
 * The Learning app's page at /learning/, under Boxing Canada's dark site header like the other apps.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCL_Page {

	const SLUG  = 'learning';
	const FONTS = 'https://fonts.googleapis.com/css2?family=Barlow:wght@400;500;600;700&family=Barlow+Condensed:wght@600;700&display=swap';

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'show' ), 0 );
		add_filter( 'bcu_apps', array( __CLASS__, 'app' ), 10, 2 );
	}

	public static function url() {
		return get_option( 'permalink_structure' ) ? home_url( '/' . self::SLUG . '/' ) : add_query_arg( 'bcl', 1, home_url( '/' ) );
	}

	/** Is this request the app's page? Told from the address, so no rewrite rules have to be saved. */
	private static function here() {
		if ( isset( $_GET['bcl'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		return trim( $path, '/' ) === trim( $home . self::SLUG, '/' );
	}

	/** In the shared header for people with something to see here: a course open to them, or courses they run. */
	public static function app( $apps, $lang = 'en' ) {
		if ( self::any() ) {
			$apps[] = array( 'key' => 'learning', 'label' => 'fr' === $lang ? 'Apprentissage' : 'Learning', 'url' => self::url(), 'order' => 25 );
		}
		return $apps;
	}

	private static function any() {
		static $any = null;
		if ( null === $any ) {
			$any = false;
			if ( is_user_logged_in() ) {
				$any = BCL_Access::manages();
				foreach ( $any ? array() : BCL_DB::courses() as $c ) {
					if ( BCL_Access::sees( $c ) ) {
						$any = true;
						break;
					}
				}
			}
		}
		return $any;
	}

	/** The website's language: the choice shared by all the apps (btm_lang cookie), else WordPress's. */
	public static function lang() {
		if ( function_exists( 'btm_request_lang' ) ) {
			return btm_request_lang();
		}
		$l = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( in_array( $l, array( 'en', 'fr' ), true ) ) {
			setcookie( 'btm_lang', $l, time() + YEAR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), false );
			return $l;
		}
		$l = isset( $_COOKIE['btm_lang'] ) ? sanitize_key( wp_unslash( $_COOKIE['btm_lang'] ) ) : '';
		return in_array( $l, array( 'en', 'fr' ), true ) ? $l : ( 0 === strpos( determine_locale(), 'fr' ) ? 'fr' : 'en' );
	}

	public static function show() {
		if ( ! self::here() ) {
			return;
		}
		if ( isset( $_GET['file'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			BCL_Files::serve_attached( sanitize_text_field( wp_unslash( $_GET['file'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( isset( $_GET['slide'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			BCL_Files::serve( sanitize_text_field( wp_unslash( $_GET['slide'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		nocache_headers();
		status_header( 200 );
		if ( isset( $_GET['fresh'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			// a page left open overnight asks for a new nonce, only its own website can read the answer
			header( 'Content-Type: application/json' );
			echo wp_json_encode( array( 'nonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '' ) );
			exit;
		}
		self::html();
		exit;
	}

	private static function html() {
		$lang = self::lang();
		$fr   = 'fr' === $lang;
		$ver  = BCL_VERSION . ( defined( 'WP_DEBUG' ) && WP_DEBUG ? '.' . filemtime( BCL_DIR . 'assets/build.js' ) . filemtime( BCL_DIR . 'assets/app.js' ) : '' );
		$js   = function ( $f ) use ( $ver ) {
			return esc_url( BCL_URL . 'assets/' . $f . '?ver=' . $ver );
		};
		$u    = wp_get_current_user();
		$cfg  = array(
			'rest'    => esc_url_raw( rest_url( BCL_REST::NS ) ),
			'nonce'   => $u->exists() ? wp_create_nonce( 'wp_rest' ) : '',
			'page'    => self::url(),
			'assets'  => BCL_URL . 'assets/',
			'ver'     => $ver,
			'lang'    => $lang,
			'manages' => BCL_Access::manages(),
			'teaches' => self::teaches(),
			'coach'   => class_exists( 'BCP_Accounts' ),
		);
		$title = $fr ? 'Apprentissage – Boxe Canada' : 'Learning – Boxing Canada';
		?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $lang ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo esc_html( $title ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( self::FONTS ); ?>"><?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet ?>
<link rel="stylesheet" href="<?php echo $js( 'bcu.css' ); // phpcs:ignore ?>">
<link rel="stylesheet" href="<?php echo $js( 'app.css' ); // phpcs:ignore ?>">
</head>
<body>
<?php echo self::appbar( $lang ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<script src="<?php echo $js( 'bcu.js' ); // phpcs:ignore ?>"></script>
<div id="bcl">
<?php if ( ! $u->exists() ) : ?>
<main class="bcl-in bcl-signin"><div class="bcu-card">
<h2><?php echo esc_html( $fr ? 'Connectez-vous pour voir vos cours' : 'Sign in to see your courses' ); ?></h2>
<p><?php echo esc_html( $fr ? 'Utilisez votre compte du Portail des membres.' : 'Use your Member Portal account.' ); ?></p>
<p><a class="bcu-btn bcu-btn-primary" href="<?php echo esc_url( wp_login_url( self::url() ) ); ?>"><?php echo esc_html( $fr ? 'Se connecter' : 'Sign in' ); ?></a></p>
</div></main>
<?php endif; ?>
</div>
<?php if ( $u->exists() ) : ?>
<script>window.BCL_CFG=<?php echo wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP ); ?>;</script>
<script src="<?php echo $js( 'i18n.js' ); // phpcs:ignore ?>"></script>
<script src="<?php echo $js( 'app.js' ); // phpcs:ignore ?>"></script>
<script src="<?php echo $js( 'learn.js' ); // phpcs:ignore ?>"></script>
<script src="<?php echo $js( 'live.js' ); // phpcs:ignore ?>"></script>
<?php if ( $cfg['manages'] || $cfg['teaches'] ) : ?>
<script src="<?php echo $js( 'import.js' ); // phpcs:ignore ?>"></script>
<script src="<?php echo $js( 'french.js' ); // phpcs:ignore ?>"></script>
<script src="<?php echo $js( 'build.js' ); // phpcs:ignore ?>"></script>
<?php endif; ?>
<script>BCL.start();</script>
<?php do_action( 'bcu_recorder', 'learning', 'home' ); // Usage & replay (Boxing Canada Tournaments plugin) ?>
<?php endif; ?>
</body>
</html>
		<?php
	}

	/** Is the person an instructor of any course? */
	private static function teaches() {
		foreach ( BCL_DB::courses() as $c ) {
			if ( BCL_Access::instructs( $c ) ) {
				return true;
			}
		}
		return false;
	}

	/** Who is signed in, for the bar on phones (bcu.js). The Member Portal adds the card, the profile and the notifications. */
	private static function me( $lang, $here ) {
		$u = wp_get_current_user();
		return apply_filters( 'bcu_me', $u->exists() ? array( 'name' => $u->display_name, 'initials' => mb_strtoupper( mb_substr( $u->display_name, 0, 1 ) ), 'out' => html_entity_decode( wp_logout_url( home_url( '/' ) ) ) ) : array( 'in' => wp_login_url( $here ) ), $lang );
	}

	/** The dark site header, the same as in the Portal, Competitions and Governance. */
	private static function appbar( $lang ) {
		$fr   = 'fr' === $lang;
		$list = array();
		foreach ( (array) apply_filters( 'bcu_apps', array(), $lang ) as $a ) {
			if ( is_array( $a ) && ! empty( $a['key'] ) && ! empty( $a['url'] ) && ! isset( $list[ $a['key'] ] ) ) {
				$list[ $a['key'] ] = $a;
			}
		}
		uasort( $list, function ( $a, $b ) {
			return ( $a['order'] ?? 50 ) <=> ( $b['order'] ?? 50 );
		} );
		$name = $fr ? 'Ring – Services en ligne de Boxe Canada' : 'Ring – Boxing Canada’s Online Services';
		$home = $fr ? add_query_arg( 'lang', 'fr', home_url( '/' ) ) : home_url( '/' );
		$out  = '<div class="bcu-appbar" role="banner" data-me="' . esc_attr( wp_json_encode( self::me( $lang, self::url() ) ) ) . '"><a class="bcu-site" href="' . esc_url( $home ) . '" rel="home"><img class="bcu-logo" src="' . esc_url( BCL_URL . 'assets/boxing-canada-logo.png' ) . '" alt="" width="40" height="40"><span class="bcu-name">' . esc_html( $name ) . '</span></a>';
		$out .= '<nav class="bcu-apps" aria-label="' . ( $fr ? 'Applications de Boxe Canada' : 'Boxing Canada apps' ) . '">';
		foreach ( $list as $k => $a ) {
			$out .= '<a href="' . esc_url( $a['url'] ) . '"' . ( 'learning' === $k ? ' aria-current="page"' : '' ) . '>' . esc_html( $a['label'] ) . '</a>';
		}
		$out .= '</nav><div class="bcu-lang" role="group" aria-label="Language / Langue">';
		foreach ( array( 'en' => 'English', 'fr' => 'Français' ) as $k => $full ) {
			$args = array( 'lang' => $k );
			if ( class_exists( 'FV_UI' ) ) {
				$args['fv_lang'] = $k;   // Committees keeps its own choice too
			}
			$out .= '<a href="' . esc_url( add_query_arg( $args, self::url() ) ) . '" lang="' . $k . '" hreflang="' . $k . '" title="' . $full . '"' . ( $k === $lang ? ' aria-current="true"' : '' ) . '>' . strtoupper( $k ) . '</a>';
		}
		return $out . '</div></div>';
	}
}
