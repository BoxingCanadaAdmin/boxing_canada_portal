<?php
/**
 * Where Athlete review can be seen:
 *  - /athlete-review/ (the list), /athlete-review/bout-<YouTube video ID>/ (one bout) and /athlete-review/manage/
 *  - the same with ?for=referee: Referee review, for the people who tag the referee
 *  - in any page, with [boxing_canada_athlete_review] (and bout="bout-…" for one bout)
 * Every page asks for a sign-in first; who may see what is in class-bcar-access.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCAR_Page {

	const SLUG  = 'athlete-review';
	const FONTS = 'https://fonts.googleapis.com/css2?family=Barlow:wght@400;500;600;700&family=Barlow+Condensed:wght@600;700&display=swap';

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'show' ), 0 );
		add_shortcode( 'boxing_canada_athlete_review', array( __CLASS__, 'shortcode' ) );
		add_filter( 'bcu_apps', array( __CLASS__, 'app' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', function () {
			global $post;
			if ( $post instanceof WP_Post && has_shortcode( $post->post_content, 'boxing_canada_athlete_review' ) ) {
				self::assets();   // in the head, so the page doesn't jump
			}
		} );
	}

	/**
	 * Referee review: the same bouts, opened for the referee only, whoever opens them (?for=referee). The Member Portal
	 * links here from Officials Programs, for the people who tag the referee. Null for anyone else.
	 */
	public static function referee_link() {
		return BCAR_Access::referee() ? array( 'url' => self::url( '', array( 'for' => 'referee' ) ) ) : null;
	}

	private static function for_referee() {
		return 'referee' === self::q( 'for' ) && BCAR_Access::referee();
	}

	public static function url( $slug = '', $args = array() ) {
		$pretty = get_option( 'permalink_structure' );
		$u      = $pretty ? home_url( '/' . self::SLUG . '/' . ( '' !== $slug ? $slug . '/' : '' ) ) : add_query_arg( 'bcar', $slug, home_url( '/' ) );
		return $args ? add_query_arg( $args, $u ) : $u;
	}

	private static function q( $k ) {
		return isset( $_GET[ $k ] ) && is_string( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/** 'manage', a bout's tag, '' for the list, '?' for an address of ours that names nothing, or null when the page isn't ours. Needs no rewrite rules. */
	private static function here() {
		$name = null;
		if ( isset( $_GET['bcar'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$name = self::q( 'bcar' );
		} else {
			$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore
			$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) . self::SLUG, '/' );
			if ( $path === $home ) {
				return is_page() ? null : '';   // a page of the website with this address (which may hold the shortcode) goes first
			}
			if ( 0 !== strpos( $path, $home . '/' ) ) {
				return null;
			}
			$name = rawurldecode( substr( $path, strlen( $home ) + 1 ) );
		}
		if ( '' === $name || 'manage' === $name ) {
			return $name;
		}
		return preg_match( BCAR_Store::TAG, $name ) ? $name : '?';   // a tag keeps its capitals: YouTube IDs differ by them
	}

	/** The app in Boxing Canada's shared top bar, for the people who may open it. */
	public static function app( $apps, $lang = 'en' ) {
		if ( BCAR_Access::views() ) {
			$apps[] = array( 'key' => 'athlete-review', 'label' => 'fr' === $lang ? 'Revue des athlètes' : 'Athlete review', 'url' => self::url(), 'order' => 27 );
		}
		return $apps;
	}

	private static function ver() {
		return BCAR_VERSION . ( defined( 'WP_DEBUG' ) && WP_DEBUG ? '.' . max( array_map( 'filemtime', glob( BCAR_DIR . 'assets/*.*' ) ) ) : '' );
	}

	private static function assets() {
		wp_enqueue_style( 'bcar-fonts', self::FONTS, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_enqueue_style( 'bcar', BCAR_URL . 'assets/review.css', array(), self::ver() );
		wp_enqueue_script( 'bcar-sync', BCAR_URL . 'assets/sync.js', array(), self::ver(), true );
		wp_enqueue_script( 'bcar', BCAR_URL . 'assets/review.js', array( 'bcar-sync' ), self::ver(), true );
		wp_enqueue_script( 'bcar-ringmap', BCAR_URL . 'assets/ringmap.js', array( 'bcar' ), self::ver(), true );
		wp_enqueue_script( 'bcar-tagging', BCAR_URL . 'assets/tagging.js', array( 'bcar' ), self::ver(), true );
		wp_enqueue_script( 'bcar-referee', BCAR_URL . 'assets/referee.js', array( 'bcar' ), self::ver(), true );
	}

	/** [boxing_canada_athlete_review], with bout="bout-…" for one bout and lang="fr" when wanted. Managing stays at /athlete-review/manage/. */
	public static function shortcode( $a ) {
		$a = shortcode_atts( array( 'bout' => '', 'lang' => '' ), $a );
		self::assets();
		BCAR_Text::force( '' !== self::q( 'ar_lang' ) ? '' : $a['lang'] );
		$base = get_permalink();
		$base = $base ? $base : self::url();
		$out  = self::inside( $a['bout'] ? $a['bout'] : self::q( 'ar' ), function ( $tag ) use ( $base ) {
			return ( $tag ? add_query_arg( 'ar', $tag, $base ) : $base ) . '#athlete-review';
		}, $base, '' !== $a['bout'] );
		BCAR_Text::force( '' );
		return '<div id="athlete-review">' . $out . '</div>';
	}

	private static function inside( $tag, $link, $here, $fixed ) {
		if ( ! is_user_logged_in() ) {
			return '<div class="bcar"><p class="bcu-note bcu-note-info">' . esc_html( BCAR_Text::t( 'Sign in to see the bout reviews.' ) ) . ' <a href="' . esc_url( wp_login_url( $here ) ) . '">' . esc_html( BCAR_Text::t( 'Sign in' ) ) . '</a></p></div>';
		}
		if ( ! BCAR_Access::views() ) {
			return '<div class="bcar"><p class="bcu-note bcu-note-warn">' . esc_html( BCAR_Text::t( 'Your account can’t open the bout reviews. Ask Boxing Canada to add you.' ) ) . '</p></div>';
		}
		$manage = BCAR_Access::settings() ? self::url( 'manage' ) : '';
		if ( '' === $tag ) {
			return BCAR_View::listing( $link, $manage );
		}
		$b = BCAR_Store::by_tag( $tag );
		if ( ! $b || ( 'hidden' === $b['status'] && ! BCAR_Access::settings() ) ) {
			return '<div class="bcar"><p class="bcu-note bcu-note-warn">' . esc_html( BCAR_Text::t( 'This bout doesn’t exist.' ) ) . '</p>' . ( $fixed ? '' : '<p><a href="' . esc_url( $link( '' ) ) . '">' . esc_html( BCAR_Text::t( 'All bouts' ) ) . '</a></p>' ) . '</div>';
		}
		return BCAR_View::bout( $b, $link( '' ), self::url( $b['tag'], array( 'report' => 1 ) ), $manage );
	}

	public static function show() {
		$slug = self::here();
		if ( null === $slug ) {
			return;
		}
		status_header( 200 );   // WordPress itself found no page at this address
		nocache_headers();      // everything here depends on who is signed in
		$lang = BCAR_Text::lang();
		$keep = 'referee' === self::q( 'for' ) && 'manage' !== $slug ? array( 'for' => 'referee' ) : array();   // kept through the sign-in, the language buttons and the links
		$here = self::url( '?' === $slug ? '' : $slug, $keep );
		if ( '' !== self::q( 'lang' ) && ! headers_sent() && ! function_exists( 'btm_request_lang' ) ) {
			setcookie( 'btm_lang', $lang, time() + YEAR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), false );
		}
		if ( 'manage' === $slug && isset( $_GET['fresh'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			// a page left open overnight asks for a new nonce; only its own website can read the answer
			header( 'Content-Type: application/json' );
			echo wp_json_encode( array( 'nonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '' ) );
			exit;
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( $here ) );
			exit;
		}
		$can = 'manage' === $slug ? BCAR_Access::settings() : BCAR_Access::views();
		if ( ! $can ) {
			status_header( 403 );
			self::html( '<div class="bcar"><h1 class="bcu-title" data-bcu="title">' . esc_html( BCAR_Text::t( 'Athlete review' ) ) . '</h1><p class="bcu-note bcu-note-warn">' . esc_html( BCAR_Text::t( 'manage' === $slug ? 'Only the people who manage Athlete review can open this page.' : 'Your account can’t open the bout reviews. Ask Boxing Canada to add you.' ) ) . '</p></div>', BCAR_Text::t( 'Athlete review' ), $lang, $here, '' );
			exit;
		}
		if ( 'manage' === $slug ) {
			$cfg = array(
				'rest'  => esc_url_raw( rest_url( BCAR_REST::NS ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'page'  => self::url( 'manage' ),
				'bout'  => self::url( 'TAG' ),
				'lang'  => $lang,
				't'     => BCAR_Text::js( 'manage' ),
			);
			self::html( BCAR_View::manage( self::url() ) . '<script type="application/json" id="bcar-config">' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE ) . '</script>', BCAR_Text::t( 'Manage Athlete review' ), $lang, $here, 'manage' );
			exit;
		}
		$manage = BCAR_Access::settings() ? self::url( 'manage' ) : '';
		if ( '' === $slug ) {
			self::html( BCAR_View::listing( function ( $tag ) use ( $keep ) {
				return self::url( $tag, $keep );
			}, $manage, self::for_referee() ), '', $lang, $here, 'review' );
			exit;
		}
		$b = '?' === $slug ? null : BCAR_Store::by_tag( $slug );
		if ( ! $b || ( 'hidden' === $b['status'] && ! BCAR_Access::settings() ) ) {
			status_header( 404 );
			self::html( '<div class="bcar"><h1 class="bcu-title" data-bcu="title">' . esc_html( BCAR_Text::t( 'Athlete review' ) ) . '</h1><p class="bcu-note bcu-note-warn">' . esc_html( BCAR_Text::t( 'This bout doesn’t exist.' ) ) . '</p><p><a href="' . esc_url( self::url() ) . '">' . esc_html( BCAR_Text::t( 'All bouts' ) ) . '</a></p></div>', BCAR_Text::t( 'Athlete review' ), $lang, $here, '' );
			exit;
		}
		if ( '' !== self::q( 'report' ) && BCAR_Access::athlete() ) {   // it holds the boxers' statistics
			self::report( $b );
			exit;
		}
		$title = (string) ( $b['data']['meta']['bout_short'] ?? '' );
		self::html( BCAR_View::bout( $b, self::url( '', $keep ), self::url( $b['tag'], array( 'report' => 1 ) ), $manage, self::for_referee() ), $title ? $title : $b['title'], $lang, $here, 'review' );
		exit;
	}

	/** The PDF report, fetched from the repository for someone who may see the bout. */
	private static function report( $b ) {
		$pdf = BCAR_Source::report( $b['tag'] );
		if ( is_wp_error( $pdf ) || 0 !== strpos( $pdf, '%PDF' ) ) {
			status_header( 502 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo esc_html( BCAR_Text::t( 'The report could not be fetched just now.' ) . ( is_wp_error( $pdf ) && BCAR_Access::settings() ? ' ' . $pdf->get_error_message() : '' ) );
			return;
		}
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . $b['tag'] . '-report.pdf"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		header( 'X-Content-Type-Options: nosniff' );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function me( $lang, $here ) {
		$u = wp_get_current_user();
		return apply_filters( 'bcu_me', $u->exists() ? array( 'name' => $u->display_name, 'initials' => mb_strtoupper( mb_substr( $u->display_name, 0, 1 ) ), 'out' => html_entity_decode( wp_logout_url( home_url( '/' ) ) ) ) : array( 'in' => wp_login_url( $here ) ), $lang );
	}

	/** The dark site header, the same as in the Portal, Competitions and Governance. */
	private static function appbar( $lang, $here, $title = '' ) {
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
		$app  = BCAR_Text::t( self::for_referee() ? 'Referee review' : 'Athlete review' );
		$out  = '<div class="bcu-appbar" role="banner" data-title="' . esc_attr( $title ? $title : $app ) . '" data-parent="' . esc_attr( $title ? $app : $name ) . '" data-me="' . esc_attr( wp_json_encode( self::me( $lang, $here ) ) ) . '"><a class="bcu-site" href="' . esc_url( $home ) . '" rel="home"><img class="bcu-logo" src="' . esc_url( BCAR_URL . 'assets/boxing-canada-logo.png' ) . '" alt="" width="40" height="40"><span class="bcu-name">' . esc_html( $name ) . '</span></a>';
		$out .= '<nav class="bcu-apps" aria-label="' . ( $fr ? 'Applications de Boxe Canada' : 'Boxing Canada apps' ) . '">';
		foreach ( $list as $a ) {
			$out .= '<a href="' . esc_url( $a['url'] ) . '"' . ( 'athlete-review' === $a['key'] ? ' aria-current="page"' : '' ) . '>' . esc_html( $a['label'] ) . '</a>';
		}
		$out .= '</nav><div class="bcu-lang" role="group" aria-label="Language / Langue">';
		foreach ( array( 'en' => 'English', 'fr' => 'Français' ) as $k => $full ) {
			$args = array( 'lang' => $k );
			if ( class_exists( 'FV_UI' ) ) {
				$args['fv_lang'] = $k;   // Committees keeps its own choice too
			}
			$out .= '<a href="' . esc_url( add_query_arg( $args, $here ) ) . '" lang="' . $k . '" hreflang="' . $k . '" title="' . $full . '"' . ( $k === $lang ? ' aria-current="true"' : '' ) . '>' . strtoupper( $k ) . '</a>';
		}
		return $out . '</div></div>';
	}

	/** A whole page of ours. $scripts: 'review', 'manage' or '' for none. */
	private static function html( $body, $title, $lang, $here, $scripts ) {
		$name = BCAR_Text::t( self::for_referee() ? 'Referee review' : 'Athlete review' );
		$at   = function ( $f ) {
			return esc_url( BCAR_URL . 'assets/' . $f . '?ver=' . self::ver() );
		};
		// phpcs:disable WordPress.Security.EscapeOutput, WordPress.WP.EnqueuedResources
		?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $lang ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<meta name="referrer" content="strict-origin-when-cross-origin">
<title><?php echo esc_html( $title && $title !== $name ? $title . ' – ' . $name : $name ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( self::FONTS ); ?>">
<link rel="stylesheet" href="<?php echo $at( 'bcu.css' ); ?>">
<link rel="stylesheet" href="<?php echo $at( 'review.css' ); ?>">
</head>
<body class="bcar-page">
<?php
echo self::appbar( $lang, $here, $title && $title !== $name ? $title : '' );
echo '<script src="' . $at( 'bcu.js' ) . '"></script>';   // phones: one bar
echo '<main>' . $body . '</main>';
if ( 'review' === $scripts ) {
	echo '<script src="' . $at( 'sync.js' ) . '"></script><script src="' . $at( 'review.js' ) . '"></script><script src="' . $at( 'ringmap.js' ) . '"></script><script src="' . $at( 'tagging.js' ) . '"></script><script src="' . $at( 'referee.js' ) . '"></script>';
} elseif ( 'manage' === $scripts ) {
	echo '<script src="' . $at( 'manage.js' ) . '"></script>';
}
?>
</body>
</html>
		<?php
		// phpcs:enable
	}
}
