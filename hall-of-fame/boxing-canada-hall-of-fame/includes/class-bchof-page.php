<?php
/**
 * Where the Hall of Fame can be seen:
 *  - /hall-of-fame/ and /hall-of-fame/name-of-a-member/ on this website, and /hall-of-fame/manage/ for the people who run it
 *  - /hall-of-fame/champions/, champions-u23/, champions-u19/ and champions-u17/: the national champions, everywhere the profiles show too
 *  - /hall-of-fame/awards/: the annual awards, the same way
 *  - in the Member Portal, as a section (portal_link(); ?portal=1 on the same addresses, without the site header)
 *  - in any page, with [boxing_canada_hall_of_fame]
 *  - on other websites: ?embed=1 on the same addresses, put there by assets/embed.js or in an iframe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCHOF_Page {

	const SLUG  = 'hall-of-fame';
	const FONTS = 'https://fonts.googleapis.com/css2?family=Barlow:wght@400;500;600;700&family=Barlow+Condensed:wght@600;700&display=swap';

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'show' ), 0 );
		add_shortcode( 'boxing_canada_hall_of_fame', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', function () {
			global $post;
			if ( $post instanceof WP_Post && has_shortcode( $post->post_content, 'boxing_canada_hall_of_fame' ) ) {
				self::assets();   // in the head, so the page doesn't jump
			}
		} );
	}

	public static function url( $slug = '', $args = array() ) {
		$pretty = get_option( 'permalink_structure' );
		$u      = $pretty ? home_url( '/' . self::SLUG . '/' . ( '' !== $slug ? $slug . '/' : '' ) ) : add_query_arg( 'bchof', $slug, home_url( '/' ) );
		return $args ? add_query_arg( $args, $u ) : $u;
	}

	private static function q( $k ) {
		return isset( $_GET[ $k ] ) && is_string( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/** The member named in the address, 'manage', '' for the list, or null when this isn't one of our pages. Needs no rewrite rules. */
	private static function here() {
		if ( isset( $_GET['bchof'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return sanitize_title( self::q( 'bchof' ) );
		}
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore
		$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) . self::SLUG, '/' );
		if ( $path === $home ) {
			// a page of the website with this address (which may hold the shortcode) goes first
			return is_page() && ! self::q( 'embed' ) ? null : '';
		}
		return 0 === strpos( $path, $home . '/' ) ? sanitize_title( substr( $path, strlen( $home ) + 1 ) ) : null;
	}

	/** The section of the Member Portal. The Portal calls this, and decides who sees it (Sections by type of access). */
	public static function portal_link( $view_as = '' ) {
		return array( 'key' => 'hall-of-fame', 'label' => 'Hall of Fame', 'labelFr' => 'Panthéon', 'url' => self::url( '', array( 'portal' => 1 ) + ( $view_as ? array( 'view_as' => rawurlencode( $view_as ) ) : array() ) ) );
	}

	/** The national champions are a section of their own there, next to the Hall of Fame. */
	public static function champions_link( $view_as = '' ) {
		return array( 'key' => 'national-champions', 'label' => 'National champions', 'labelFr' => 'Champions nationaux', 'url' => self::url( 'champions', array( 'portal' => 1 ) + ( $view_as ? array( 'view_as' => rawurlencode( $view_as ) ) : array() ) ) );
	}

	/** And so are the awards. */
	public static function awards_link( $view_as = '' ) {
		return array( 'key' => 'awards', 'label' => 'Awards', 'labelFr' => 'Prix', 'url' => self::url( BCHOF_Awards::PAGE, array( 'portal' => 1 ) + ( $view_as ? array( 'view_as' => rawurlencode( $view_as ) ) : array() ) ) );
	}

	/** Is this page in a Portal that has that section (CHAMPS or AWARDS)? In an older Portal the Hall of Fame holds it. */
	public static function apart( $section ) {
		return '' !== self::q( 'portal' ) && class_exists( 'BCP_REST' ) && defined( 'BCP_REST::TAB_NAMES' ) && isset( BCP_REST::TAB_NAMES[ $section ] );
	}

	private static function ver() {
		return BCHOF_VERSION . ( defined( 'WP_DEBUG' ) && WP_DEBUG ? '.' . max( array_map( 'filemtime', glob( BCHOF_DIR . 'assets/*.*' ) ) ) : '' );
	}

	private static function assets() {
		wp_enqueue_style( 'bchof-fonts', self::FONTS, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_enqueue_style( 'bchof', BCHOF_URL . 'assets/hof.css', array(), self::ver() );
		wp_enqueue_script( 'bchof', BCHOF_URL . 'assets/hof.js', array(), self::ver(), true );
	}

	/** [boxing_canada_hall_of_fame], with category="coach", year="2023", member="lennox-lewis" or lang="fr" when wanted. */
	public static function shortcode( $a ) {
		$a = shortcode_atts( array( 'category' => '', 'year' => '', 'member' => '', 'lang' => '' ), $a );
		self::assets();
		$base  = get_permalink();
		$base  = $base ? $base : self::url();
		$fixed = '' !== self::q( 'hof_lang' ) ? '' : $a['lang'];
		BCHOF_Text::force( $fixed );
		$lang = BCHOF_Text::lang();
		$keep = '' !== self::q( 'hof_lang' ) ? array( 'hof_lang' => $lang ) : array();
		$slug = sanitize_title( self::q( 'hof' ) );
		$slug = $slug ? $slug : sanitize_title( $a['member'] );
		$link = function ( $slug, $args = array() ) use ( $base, $keep ) {
			$q = array_filter( array( 'hof' => $slug ) ) + ( isset( $args['suggest'] ) ? array( 'hof_suggest' => 1 ) : array() ) + $keep;
			return ( $q ? add_query_arg( $q, $base ) : $base ) . '#hall-of-fame';
		};
		$r = BCHOF_View::draw( array(
			'slug'      => $slug,
			'suggest'   => '' !== self::q( 'hof_suggest' ),
			'link'      => $link,
			'only'      => array( 'cat' => sanitize_key( $a['category'] ), 'year' => (int) $a['year'] ),
			'lang_link' => function ( $l ) use ( $base, $slug ) {
				return add_query_arg( array_filter( array( 'hof' => $slug, 'hof_lang' => $l ) ), $base ) . '#hall-of-fame';
			},
		) );
		BCHOF_Text::force( '' );
		return '<div id="hall-of-fame">' . $r['html'] . '</div>';
	}

	public static function show() {
		$slug = self::here();
		if ( null === $slug ) {
			return;
		}
		if ( '' !== self::q( 'photo' ) ) {   // for managers: also photos that aren't public
			if ( ! BCHOF_Access::manages() ) {
				status_header( 403 );
				exit;
			}
			BCHOF_Photos::serve( self::q( 'photo' ) );
		}
		if ( 'manage' === $slug ) {
			self::manage();
			exit;
		}
		$portal = '' !== self::q( 'portal' );
		$embed  = ! $portal && '' !== self::q( 'embed' );   // the Portal's frame adds embed=1 too
		$lang  = BCHOF_Text::lang();
		if ( ! $embed && ! $portal && '' !== self::q( 'lang' ) && ! headers_sent() && ! function_exists( 'btm_request_lang' ) ) {
			setcookie( 'btm_lang', $lang, time() + YEAR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), false );
		}
		if ( $embed && ! BCHOF_Store::settings()['embed'] ) {
			status_header( 403 );
			exit;
		}
		// inside another website there are no cookies of ours: the language travels in the address
		$keep = $embed ? array_filter( array( 'embed' => 1, 'lang' => $lang, 'cat' => sanitize_key( self::q( 'cat' ) ), 'year' => (int) self::q( 'year' ) ) ) : ( $portal ? self::portal_args( $lang ) : array() );
		$champs = BCHOF_Champions::PAGES[ $slug ] ?? '';
		$manage = '';   // the champions and the awards have their own button
		if ( ( $champs || BCHOF_Awards::PAGE === $slug ) && self::staff( $embed ) ) {
			$part   = $champs ? 'champions' : 'awards';
			$manage = self::url( 'manage', ( $portal ? self::portal_args( $lang ) : array() ) + ( self::apart( $champs ? 'CHAMPS' : 'AWARDS' ) ? array( 'part' => $part ) : array() ) ) . '#' . $part . ( $champs ? '/' . $champs : '' );
		}
		$r    = BCHOF_View::draw( array(
			'slug'      => $slug,
			'suggest'   => '' !== self::q( 'suggest' ),
			'heading'   => ! $portal,   // the Portal names the section itself
			'footer'    => $embed,
			'manage'    => $manage,
			'link'      => function ( $slug, $args = array() ) use ( $keep ) {
				return self::url( $slug, $args + $keep );
			},
			'only'      => $embed ? array( 'cat' => $keep['cat'] ?? '', 'year' => $keep['year'] ?? 0 ) : array(),
			'lang_link' => $embed ? function ( $l ) use ( $slug, $keep ) {
				return self::url( $slug, array( 'lang' => $l ) + $keep );
			} : null,
		) );
		status_header( $r['status'] );
		if ( $embed ) {
			header_remove( 'X-Frame-Options' );
			header( 'Content-Security-Policy: frame-ancestors *' );
		} else {
			nocache_headers();   // the language comes from a cookie
		}
		self::html( $r, $slug, $lang, $embed, $portal );
		exit;
	}

	/** What the addresses carry while someone moves around inside the Portal's frame. */
	private static function portal_args( $lang ) {
		return array_filter( array( 'portal' => 1, 'lang' => $lang, 'view_as' => rawurlencode( self::q( 'view_as' ) ) ) );
	}

	/** Whether the page offers its management. An NSO Administrator who views the Portal as someone else sees what that person sees. */
	private static function staff( $embed ) {
		return ! $embed && '' === self::q( 'view_as' ) && BCHOF_Access::manages();
	}

	private static function html( $r, $slug, $lang, $embed, $portal ) {
		$champs = BCHOF_Champions::PAGES[ $slug ] ?? '';
		$name = 'fr' === $lang ? 'Panthéon de Boxe Canada' : 'Boxing Canada Hall of Fame';
		$m    = $r['member'];
		$s    = BCHOF_Store::settings();
		$desc = $m ? BCHOF_Member::text( $m['doc'], 'bio', $lang ) : ( 'fr' === $lang && $s['intro_fr'] ? $s['intro_fr'] : $s['intro'] );
		$desc = $r['desc'] ? $r['desc'] : $desc;
		$desc = wp_html_excerpt( preg_replace( '/\s+/', ' ', $desc ), 180, '…' );
		$here = self::url( $slug );
		$pic  = $m ? BCHOF_Member::card( $m['doc'] )['photo'] : null;
		$form = '' !== self::q( 'suggest' );
		$at   = function ( $f ) {
			return esc_url( BCHOF_URL . 'assets/' . $f . '?ver=' . self::ver() );
		};
		// phpcs:disable WordPress.Security.EscapeOutput, WordPress.WP.EnqueuedResources
		?><!DOCTYPE html>
<html lang="<?php echo $lang; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $slug ? $r['title'] . ' – ' . $name : $name ); ?></title>
<?php if ( $embed || $portal || $form || 200 !== $r['status'] || ( $m && 'shown' !== $m['status'] ) || ( $champs && BCHOF_Champions::hidden( $champs ) ) ) : ?>
<meta name="robots" content="noindex">
<?php endif; ?>
<link rel="canonical" href="<?php echo esc_url( $here ); ?>">
<?php foreach ( array( 'en', 'fr' ) as $l ) : ?>
<link rel="alternate" hreflang="<?php echo $l; ?>" href="<?php echo esc_url( add_query_arg( 'lang', $l, $here ) ); ?>">
<?php endforeach; ?>
<meta name="description" content="<?php echo esc_attr( $desc ); ?>">
<meta property="og:title" content="<?php echo esc_attr( $slug ? $r['title'] . ' – ' . $name : $name ); ?>">
<meta property="og:description" content="<?php echo esc_attr( $desc ); ?>">
<meta property="og:url" content="<?php echo esc_url( $here ); ?>">
<?php if ( $pic && 'shown' === $m['status'] ) : ?>
<meta property="og:image" content="<?php echo esc_url( BCHOF_Photos::url( $pic['file'] ) ); ?>">
<?php endif; ?>
<link rel="stylesheet" href="<?php echo esc_url( self::FONTS ); ?>">
<link rel="stylesheet" href="<?php echo $at( 'bcu.css' ); ?>">
<link rel="stylesheet" href="<?php echo $at( 'hof.css' ); ?>">
</head>
<body class="bchof-page<?php echo $embed ? ' is-embed' : ''; ?>">
<?php
echo $embed || $portal ? '' : self::appbar( $lang, self::url( $slug, $form ? array( 'suggest' => 1 ) : array() ), $m || $champs || BCHOF_Awards::PAGE === $slug ? ( $champs ? BCHOF_Text::t( 'National champions' ) : $r['title'] ) : '' );
echo $embed ? '' : '<script src="' . $at( 'bcu.js' ) . '"></script>';   // phones: one bar, or the Portal's
if ( ! $champs && BCHOF_Awards::PAGE !== $slug && self::staff( $embed ) ) {
	echo '<p class="bchof-staff" data-bcu="more"><a class="bcu-btn bcu-btn-sm" href="' . esc_url( self::url( 'manage', $portal ? self::portal_args( $lang ) : array() ) . ( $m ? '#member/' . $m['id'] : '' ) ) . '">' . esc_html( BCHOF_Text::t( $m ? 'Edit this profile' : 'Manage the Hall of Fame' ) ) . '</a></p>';
}
echo '<main>' . $r['html'] . '</main>';
?>
<script src="<?php echo $at( 'hof.js' ); ?>"></script>
</body>
</html>
		<?php
		// phpcs:enable
	}

	/* ------------------------------------------------ for the people who run it */

	private static function manage() {
		$lang = BCHOF_Text::lang();
		nocache_headers();
		if ( isset( $_GET['fresh'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			// a page left open overnight asks for a new nonce; only its own website can read the answer
			header( 'Content-Type: application/json' );
			echo wp_json_encode( array( 'nonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '' ) );
			return;
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::url( 'manage' ) ) );
			return;
		}
		$ok = BCHOF_Access::manages();
		status_header( $ok ? 200 : 403 );
		$cats = array();
		foreach ( BCHOF_Text::CATS as $k => $x ) {
			$cats[] = array( $k, $x[ 'fr' === $lang ? 1 : 0 ] );
		}
		$portal = '' !== self::q( 'portal' );
		$away   = array_keys( array_filter( array( 'champions' => self::apart( 'CHAMPS' ), 'awards' => self::apart( 'AWARDS' ) ) ) );   // what has a section of its own in the Portal
		$part   = $away ? ( in_array( self::q( 'part' ), $away, true ) ? self::q( 'part' ) : 'members' ) : '';   // which section this is
		$cfg    = array(
			'part'      => $part,
			'away'      => $away,
			'rest'      => esc_url_raw( rest_url( BCHOF_REST::NS ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'page'      => self::url( 'manage' ),
			'public'    => self::url(),
			'portal'    => $portal ? self::url( 'members' === $part ? '' : $part, self::portal_args( $lang ) ) : '',
			'photo'     => self::url( 'manage', array( 'photo' => 'FILE' ) ),
			'profile'   => self::url( 'member-name' ),
			'embed'     => self::url( '', array( 'embed' => 1 ) ),
			'script'    => BCHOF_URL . 'assets/embed.js',
			'lang'      => $lang,
			'cats'      => $cats,
			'levels'    => array_map( null, array_keys( BCHOF_Champions::LEVELS ), array_map( array( 'BCHOF_Text', 't' ), array_values( BCHOF_Champions::LEVELS ) ), array_keys( BCHOF_Champions::PAGES ) ),
			'provinces' => array_keys( BCHOF_Champions::PROV ),
			'settings'  => BCHOF_Access::settings(),
			'translate' => 'on' === BCHOF_Translate::state(),
		);
		$at = function ( $f ) {
			return esc_url( BCHOF_URL . 'assets/' . $f . '?ver=' . self::ver() );
		};
		// phpcs:disable WordPress.Security.EscapeOutput, WordPress.WP.EnqueuedResources
		?><!DOCTYPE html>
<html lang="<?php echo $lang; ?>">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?php echo esc_html( BCHOF_Text::t( 'Manage the Hall of Fame' ) ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( self::FONTS ); ?>"><link rel="stylesheet" href="<?php echo $at( 'bcu.css' ); ?>"><link rel="stylesheet" href="<?php echo $at( 'manage.css' ); ?>"></head>
<body>
<?php echo $portal ? '' : self::appbar( $lang, self::url( 'manage' ), BCHOF_Text::t( 'Manage the Hall of Fame' ) ); ?>
<script src="<?php echo $at( 'bcu.js' ); ?>"></script>
<?php if ( $ok ) : ?>
<div id="bchof-app"></div>
<script>window.BCHOF_CFG=<?php echo wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP ); ?>;</script>
<script src="<?php echo $at( 'manage-fr.js' ); ?>"></script><script src="<?php echo $at( 'manage.js' ); ?>"></script>
<?php else : ?>
<p style="padding:24px;font:16px/1.5 var(--bcu-font)"><?php echo 'fr' === $lang ? 'Cette page est réservée aux personnes qui gèrent le Panthéon.' : 'This page is for the people who run the Hall of Fame.'; ?> <a href="<?php echo esc_url( self::url() ); ?>"><?php echo esc_html( BCHOF_Text::t( 'Boxing Canada Hall of Fame' ) ); ?></a></p>
<?php endif; ?>
</body>
</html>
		<?php
		// phpcs:enable
	}

	/** Who is signed in, for the bar on phones (bcu.js). The Member Portal adds the card, the profile and the notifications. */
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
		$out  = '<div class="bcu-appbar" role="banner" data-title="' . esc_attr( $title ? $title : BCHOF_Text::t( 'Hall of Fame' ) ) . '" data-parent="' . esc_attr( $title ? BCHOF_Text::t( 'Hall of Fame' ) : $name ) . '" data-me="' . esc_attr( wp_json_encode( self::me( $lang, $here ) ) ) . '"><a class="bcu-site" href="' . esc_url( $home ) . '" rel="home"><img class="bcu-logo" src="' . esc_url( BCHOF_URL . 'assets/boxing-canada-logo.png' ) . '" alt="" width="40" height="40"><span class="bcu-name">' . esc_html( $name ) . '</span></a>';
		$out .= '<nav class="bcu-apps" aria-label="' . ( $fr ? 'Applications de Boxe Canada' : 'Boxing Canada apps' ) . '">';
		foreach ( $list as $a ) {
			$out .= '<a href="' . esc_url( $a['url'] ) . '">' . esc_html( $a['label'] ) . '</a>';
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
