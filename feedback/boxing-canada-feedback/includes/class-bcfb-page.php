<?php
/**
 * The pages at /feedback/: the app for staff (/feedback/), each form (/feedback/name-of-the-form/) and a graph in a frame
 * (/feedback/?graph=key). A form can also be put in a page with [boxing_canada_feedback form="name-of-the-form"].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCFB_Page {

	const SLUG  = 'feedback';
	const FONTS = 'https://fonts.googleapis.com/css2?family=Barlow:wght@400;500;600;700&family=Barlow+Condensed:wght@600;700&display=swap';

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'show' ), 0 );
		add_filter( 'bcu_apps', array( __CLASS__, 'app' ), 10, 2 );
		add_shortcode( 'boxing_canada_feedback', array( __CLASS__, 'shortcode' ) );
	}

	public static function url() {
		return get_option( 'permalink_structure' ) ? home_url( '/' . self::SLUG . '/' ) : add_query_arg( 'bcfb', '', home_url( '/' ) );
	}

	public static function form_url( $form, $args = array() ) {
		$u = get_option( 'permalink_structure' ) ? home_url( '/' . self::SLUG . '/' . $form->slug . '/' ) : add_query_arg( 'bcfb', $form->slug, home_url( '/' ) );
		return $args ? add_query_arg( $args, $u ) : $u;
	}

	private static function q( $k ) {
		return isset( $_GET[ $k ] ) && is_string( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/** The form named in the address, '' for the app itself, or null when this isn't one of our pages. Needs no rewrite rules. */
	private static function here() {
		if ( isset( $_GET['bcfb'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return self::q( 'bcfb' );
		}
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore
		$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) . self::SLUG, '/' );
		if ( $path === $home ) {
			return '';
		}
		return 0 === strpos( $path, $home . '/' ) ? sanitize_title( substr( $path, strlen( $home ) + 1 ) ) : null;
	}

	/** In the shared header for the people who run forms or read results. */
	public static function app( $apps, $lang = 'en' ) {
		if ( BCFB_Access::staff() ) {
			$apps[] = array( 'key' => 'feedback', 'label' => 'fr' === $lang ? 'Rétroaction' : 'Feedback', 'url' => self::url(), 'order' => 28 );
		}
		return $apps;
	}

	/** The website's language: the choice shared by all the apps (btm_lang cookie), else WordPress's. */
	public static function lang() {
		$l = self::q( 'lang' );
		if ( function_exists( 'btm_request_lang' ) ) {
			return btm_request_lang();
		}
		if ( in_array( $l, array( 'en', 'fr' ), true ) ) {
			if ( ! headers_sent() ) {
				setcookie( 'btm_lang', $l, time() + YEAR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), false );
			}
			return $l;
		}
		$l = isset( $_COOKIE['btm_lang'] ) ? sanitize_key( wp_unslash( $_COOKIE['btm_lang'] ) ) : '';
		return in_array( $l, array( 'en', 'fr' ), true ) ? $l : ( 0 === strpos( determine_locale(), 'fr' ) ? 'fr' : 'en' );
	}

	public static function show() {
		$slug = self::here();
		if ( null === $slug ) {
			return;
		}
		if ( '' !== self::q( 'pic' ) ) {
			BCFB_Files::serve_picture( self::q( 'pic' ) );
		}
		if ( '' !== self::q( 'sent' ) ) {
			BCFB_Files::serve_sent( self::q( 'sent' ) );
		}
		nocache_headers();
		status_header( 200 );
		if ( isset( $_GET['fresh'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			// a page left open overnight asks for a new nonce, only its own website can read the answer
			header( 'Content-Type: application/json' );
			echo wp_json_encode( array( 'nonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '' ) );
			exit;
		}
		if ( '' !== self::q( 'graph' ) ) {
			self::graph( self::q( 'graph' ) );
		} elseif ( '' !== $slug ) {
			self::form( $slug );
		} else {
			self::home();
		}
		exit;
	}

	/* ------------------------------------------------ a form to fill in */

	private static function form( $slug ) {
		$f    = BCFB_DB::by_slug( $slug );
		$lang = self::lang();
		if ( ! $f ) {
			status_header( 404 );
			self::html( array( 'lang' => $lang, 'title' => '', 'cfg' => array( 'closed' => 'This form doesn’t exist. Check the link.', 'form' => null ), 'js' => array( 'fill.js' ), 'start' => 'BCFB.fillPage()' ) );
			return;
		}
		$s       = $f->settings;
		$i       = BCFB_People::by_token( self::q( 'i' ) );
		$i       = $i && (int) $i->form_id === $f->id ? $i : null;
		$preview = isset( $_GET['preview'] ) && BCFB_Access::manages(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$about   = $i ? $i->about : substr( sanitize_title( self::q( 'about' ) ), 0, 60 );
		$subject = BCFB_DB::subjects( $f->id )[ $about ] ?? null;
		$why     = $preview ? '' : BCFB_REST::refuses( $f, $i, $subject ? $about : '' );
		$u       = wp_get_current_user();
		$who     = $i ? ( $i->name ? $i->name : $i->email ) : ( $u->exists() ? $u->display_name : '' );
		$cfg     = array(
			'closed'  => $why,
			'signin'  => BCFB_REST::SIGNIN === $why ? wp_login_url( self::form_url( $f, array_filter( array( 'about' => $about ) ) ) ) : '',
			'preview' => $preview,
			'invite'  => $i ? $i->token : '',
			'about'   => $subject ? array( 'key' => $about ) + $subject : null,
			'files'   => $i || $u->exists(),
			'form'    => array_intersect_key( $s, array_flip( array( 'title', 'title_fr', 'about', 'about_fr', 'thanks', 'thanks_fr' ) ) ) + array(
				'slug'      => $f->slug,
				'anonymous' => (bool) $s['anonymous'],
				'who'       => $s['anonymous'] ? '' : $who,
				'again'     => ! $s['once'] || ( 'anyone' === $s['who'] && ! $i && ! $u->exists() ),
			),
			'map'     => $why ? null : BCFB_Form::public_map( BCFB_DB::map( $f, $preview ? 0 : $f->version ) ),
			'version' => $f->version,
		);
		$title = 'fr' === $lang && $s['title_fr'] ? $s['title_fr'] : $s['title'];
		self::html( array( 'lang' => $lang, 'title' => $title, 'cfg' => $cfg, 'js' => array( 'fill.js' ), 'start' => 'BCFB.fillPage()', 'here' => self::form_url( $f, array_filter( array( 'i' => $cfg['invite'], 'about' => $i ? '' : $about, 'preview' => $preview ? 1 : '' ) ) ) ) );
	}

	/** [boxing_canada_feedback form="name-of-the-form" about="…"]: the form in a frame that grows with it. */
	public static function shortcode( $a ) {
		$a = shortcode_atts( array( 'form' => '', 'about' => '', 'lang' => '' ), $a );
		$f = BCFB_DB::by_slug( $a['form'] );
		if ( ! $f ) {
			return current_user_can( 'edit_posts' ) ? '<p>Boxing Canada Feedback: there is no form with this name.</p>' : '';
		}
		$l = in_array( $a['lang'], array( 'en', 'fr' ), true ) ? $a['lang'] : self::lang();
		$t = 'fr' === $l && $f->settings['title_fr'] ? $f->settings['title_fr'] : $f->settings['title'];
		wp_enqueue_script( 'bcfb-frame', BCFB_URL . 'assets/frame.js', array(), BCFB_VERSION, true );
		return '<div><iframe class="bcfb-frame" src="' . esc_url( self::form_url( $f, array_filter( array( 'about' => sanitize_title( $a['about'] ), 'lang' => $l, 'embed' => 1 ) ) ) ) . '" title="' . esc_attr( $t ) . '" style="width:100%;height:700px;border:0" loading="lazy"></iframe></div>';
	}

	/* ------------------------------------------------ a graph on its own */

	private static function graph( $token ) {
		$lang = in_array( self::q( 'lang' ), array( 'en', 'fr' ), true ) ? self::q( 'lang' ) : self::lang();
		$d    = BCFB_Graphs::open( $token );
		?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $lang ); ?>">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?php echo esc_html( $d ? $d['title'][ $lang ] : 'Boxing Canada' ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( self::FONTS ); ?>"><?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet ?>
<style>body{margin:0;padding:1px;background:#fff}</style></head>
<body>
<?php if ( $d ) : ?>
<div data-bc-feedback-graph="<?php echo esc_url( BCFB_Graphs::url( $token ) ); ?>" data-lang="<?php echo esc_attr( $lang ); ?>" data-numbers="<?php echo esc_attr( wp_json_encode( $d ) ); ?>"></div>
<script src="<?php echo esc_url( BCFB_URL . 'assets/graph.js?ver=' . BCFB_VERSION ); ?>"></script><?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript ?>
<?php else : ?>
<p style="font:16px sans-serif;padding:16px"><?php echo esc_html( 'fr' === $lang ? 'Ce graphique n’est pas public.' : 'This graph isn’t public.' ); ?></p>
<?php endif; ?>
</body></html>
		<?php
	}

	/* ------------------------------------------------ the app */

	private static function home() {
		$lang = self::lang();
		$u    = wp_get_current_user();
		if ( BCFB_Access::staff() ) {
			$tr = array();
			foreach ( BCFB_People::triggers() as $k => $x ) {
				$tr[] = array( 'key' => $k, 'text' => $x[0], 'text_fr' => $x[1], 'here' => (bool) $x[2] );
			}
			$cfg = array(
				'manages'   => BCFB_Access::manages(),
				'triggers'  => $tr,
				'mail'      => BCFB_People::mail_mode(),
				'portal'    => class_exists( 'BCP_Store' ),
				'graph_js'  => BCFB_URL . 'assets/graph.js',
				'templates' => array_values( array_map( function ( $x ) {
					return array( 'key' => $x['key'], 'title' => $x['settings']['title'], 'title_fr' => $x['settings']['title_fr'] );
				}, BCFB_DB::templates() ) ),
			);
			self::html( array( 'lang' => $lang, 'title' => 'fr' === $lang ? 'Rétroaction' : 'Feedback', 'cfg' => $cfg, 'js' => array( 'fill.js', 'graph.js', 'french.js', 'build.js', 'results.js', 'qrcode.js' ), 'start' => 'BCFB.start()' ) );
			return;
		}
		$list = array_map( function ( $x ) {
			$s = $x['form']->settings;
			return array( 'title' => $s['title'], 'title_fr' => $s['title_fr'], 'about' => BCFB_DB::subjects( $x['form']->id )[ $x['invite']->about ] ?? null, 'url' => self::form_url( $x['form'], array_filter( array( 'i' => $x['invite']->token, 'embed' => self::q( 'embed' ) ) ) ) );
		}, BCFB_People::waiting_for( get_current_user_id() ) );
		self::html( array( 'lang' => $lang, 'title' => 'fr' === $lang ? 'Rétroaction' : 'Feedback', 'cfg' => array( 'waiting' => $list, 'signin' => $u->exists() ? '' : wp_login_url( self::url() ) ), 'js' => array( 'fill.js' ), 'start' => 'BCFB.waitingPage()' ) );
	}

	/** @param array $o { lang, title, cfg, js, start, here } */
	private static function html( $o ) {
		$lang  = $o['lang'];
		$embed = '' !== self::q( 'embed' );
		$here  = isset( $o['here'] ) ? $o['here'] : self::url();
		$here  = $embed ? add_query_arg( 'embed', 1, $here ) : $here;
		$ver   = BCFB_VERSION . ( defined( 'WP_DEBUG' ) && WP_DEBUG ? '.' . max( array_map( 'filemtime', glob( BCFB_DIR . 'assets/*.*' ) ) ) : '' );
		$at    = function ( $f ) use ( $ver ) {
			return esc_url( BCFB_URL . 'assets/' . $f . '?ver=' . $ver );
		};
		$cfg   = $o['cfg'] + array( 'rest' => esc_url_raw( rest_url( BCFB_REST::NS ) ), 'nonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '', 'page' => self::url(), 'lang' => $lang, 'embed' => $embed, 'here' => $here );
		$name  = 'fr' === $lang ? 'Boxe Canada' : 'Boxing Canada';
		?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $lang ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<meta name="referrer" content="same-origin">
<title><?php echo esc_html( $o['title'] ? $o['title'] . ' – ' . $name : $name ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( self::FONTS ); ?>"><?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet ?>
<link rel="stylesheet" href="<?php echo $at( 'bcu.css' ); // phpcs:ignore ?>">
<link rel="stylesheet" href="<?php echo $at( 'app.css' ); // phpcs:ignore ?>">
</head>
<body<?php echo $embed ? ' class="is-embed"' : ''; ?>>
<?php echo $embed ? '' : self::appbar( $lang, $here ) . '<script src="' . $at( 'bcu.js' ) . '"></script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<div id="bcfb"></div>
<noscript><p style="padding:20px"><?php echo esc_html( 'fr' === $lang ? 'Activez JavaScript pour ouvrir cette page.' : 'Turn on JavaScript to open this page.' ); ?></p></noscript>
<script>window.BCFB_CFG=<?php echo wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP ); ?>;</script>
		<?php
		foreach ( array_merge( array( 'i18n.js', 'app.js' ), $o['js'] ) as $f ) {
			echo '<script src="' . $at( $f ) . "\"></script>\n"; // phpcs:ignore
		}
		echo '<script>' . $o['start'] . ";</script>\n"; // phpcs:ignore
		if ( 'BCFB.start()' === $o['start'] ) {
			do_action( 'bcu_recorder', 'feedback', 'home' );   // Usage & replay (Boxing Canada Tournaments plugin); never on a form someone fills in
		}
		echo "</body>\n</html>\n";
	}

	/** Who is signed in, for the bar on phones (bcu.js). The Member Portal adds the card, the profile and the notifications. */
	private static function me( $lang, $here ) {
		$u = wp_get_current_user();
		return apply_filters( 'bcu_me', $u->exists() ? array( 'name' => $u->display_name, 'initials' => mb_strtoupper( mb_substr( $u->display_name, 0, 1 ) ), 'out' => html_entity_decode( wp_logout_url( home_url( '/' ) ) ) ) : array( 'in' => wp_login_url( $here ) ), $lang );
	}

	/** The dark site header, the same as in the Portal, Competitions and Governance. */
	private static function appbar( $lang, $here ) {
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
		$out  = '<div class="bcu-appbar" role="banner" data-me="' . esc_attr( wp_json_encode( self::me( $lang, $here ) ) ) . '"><a class="bcu-site" href="' . esc_url( $home ) . '" rel="home"><img class="bcu-logo" src="' . esc_url( BCFB_URL . 'assets/boxing-canada-logo.png' ) . '" alt="" width="40" height="40"><span class="bcu-name">' . esc_html( $name ) . '</span></a>';
		$out .= '<nav class="bcu-apps" aria-label="' . ( $fr ? 'Applications de Boxe Canada' : 'Boxing Canada apps' ) . '">';
		foreach ( $list as $k => $a ) {
			$out .= '<a href="' . esc_url( $a['url'] ) . '"' . ( 'feedback' === $k ? ' aria-current="page"' : '' ) . '>' . esc_html( $a['label'] ) . '</a>';
		}
		return $out . '</nav>' . self::switcher( $lang, $here ) . '</div>';
	}

	private static function switcher( $lang, $here ) {
		$out = '<div class="bcu-lang" role="group" aria-label="Language / Langue">';
		foreach ( array( 'en' => 'English', 'fr' => 'Français' ) as $k => $full ) {
			$args = array( 'lang' => $k );
			if ( class_exists( 'FV_UI' ) ) {
				$args['fv_lang'] = $k;   // Committees keeps its own choice too
			}
			$out .= '<a href="' . esc_url( add_query_arg( $args, $here ) ) . '" lang="' . $k . '" hreflang="' . $k . '" title="' . $full . '"' . ( $k === $lang ? ' aria-current="true"' : '' ) . '>' . strtoupper( $k ) . '</a>';
		}
		return $out . '</div>';
	}
}
