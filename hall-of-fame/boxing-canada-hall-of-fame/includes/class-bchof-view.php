<?php
/**
 * Draws the public Hall of Fame: the list, a profile and the suggestion form. The same HTML is used on /hall-of-fame/,
 * by the shortcode and inside other websites. Everything is readable without JavaScript.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCHOF_View {

	/** @var callable makes the address of a screen: ( slug or '', extra arguments ) */
	private static $link;

	/**
	 * @param array $o { slug, suggest, link: callable, only: { cat, year }, lang_link: callable|null, footer: bool }
	 * @return array { html, title, status, member, desc }
	 */
	public static function draw( $o ) {
		self::$link = $o['link'];
		$slug       = $o['slug'] ?? '';
		$m          = '' !== $slug ? BCHOF_Store::by_slug( $slug ) : null;
		$m          = $m && ( 'shown' === $m['status'] || BCHOF_Access::manages() ) ? $m : null;
		$status     = 200;
		$title      = BCHOF_Text::t( 'Hall of Fame' );
		$desc       = '';
		if ( isset( BCHOF_Champions::PAGES[ $slug ] ) && BCHOF_Champions::may_see( BCHOF_Champions::PAGES[ $slug ] ) ) {
			$title = BCHOF_Champions::title( $slug );
			$desc  = BCHOF_Text::t( 'The Canadian boxing champions of every year, by weight class.' );
			$body  = BCHOF_Champions::html( $slug, function ( $s ) {
				return self::url( $s );
			}, ! isset( $o['heading'] ) || $o['heading'], $o['manage'] ?? '' );
		} elseif ( BCHOF_Awards::PAGE === $slug ) {
			$title = BCHOF_Text::t( 'Awards' );
			$desc  = BCHOF_Text::t( 'The annual awards of Boxing Canada and everyone who won them.' );
			$body  = BCHOF_Awards::html( function ( $s ) {
				return self::url( $s );
			}, ! isset( $o['heading'] ) || $o['heading'], $o['manage'] ?? '' );
		} elseif ( '' !== $slug && ! $m ) {
			$status = 404;
			$body   = '<p class="bchof-none">' . esc_html( BCHOF_Text::t( isset( BCHOF_Champions::PAGES[ $slug ] ) ? 'This page doesn’t exist.' : 'This profile doesn’t exist.' ) ) . '</p><p><a class="bchof-btn" href="' . self::url() . '">' . esc_html( BCHOF_Text::t( 'All members' ) ) . '</a></p>';
		} elseif ( $m ) {
			$form  = ! empty( $o['suggest'] ) && BCHOF_Store::settings()['suggest'] && 'shown' === $m['status'];
			$title = BCHOF_Member::name( $m['doc'] );
			$body  = $form ? self::form( $m ) : self::profile( $m );
		} else {
			$body = self::listing( (array) ( $o['only'] ?? array() ), ! empty( $o['heading'] ) );
		}
		$lang = BCHOF_Text::lang();
		$top  = '';
		if ( ! empty( $o['lang_link'] ) ) {
			$other = 'fr' === $lang ? 'en' : 'fr';
			$top   = '<p class="bchof-lang"><a href="' . esc_url( call_user_func( $o['lang_link'], $other ) ) . '" lang="' . $other . '" hreflang="' . $other . '">' . ( 'fr' === $other ? 'Français' : 'English' ) . '</a></p>';
		}
		$foot = empty( $o['footer'] ) ? '' : '<p class="bchof-from"><a href="' . esc_url( BCHOF_Page::url( $slug, array( 'lang' => $lang ) ) ) . '" target="_blank" rel="noopener">' . esc_html( BCHOF_Text::t( 'From Boxing Canada' ) ) . '</a></p>';
		return array( 'html' => '<div class="bchof" lang="' . $lang . '">' . $top . $body . $foot . '</div>', 'title' => $title, 'status' => $status, 'member' => $m, 'desc' => $desc );
	}

	private static function url( $slug = '', $args = array() ) {
		return esc_url( call_user_func( self::$link, $slug, $args ) );
	}

	private static function img( $photo, $alt, $class, $lazy = true ) {
		return '<img class="' . $class . '" src="' . esc_url( BCHOF_Photos::url( $photo['file'] ) ) . '" alt="' . esc_attr( $alt ) . '" style="object-position:' . esc_attr( $photo['pos'] ) . '"' . ( $lazy ? ' loading="lazy"' : '' ) . ' decoding="async">';
	}

	private static function initials( $d ) {
		$first = preg_replace( '/^(Rev\. Father|Dr\.)\s+/u', '', $d['first'] );
		return '<span class="bchof-initials" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $first, 0, 1 ) . mb_substr( $d['last'], 0, 1 ) ) ) . '</span>';
	}

	private static function cats( $cats ) {
		return implode( ' · ', array_map( array( 'BCHOF_Text', 'cat' ), $cats ) );
	}

	/** Lines of text as paragraphs; lines that start with * or - as a list. */
	public static function lines( $text ) {
		$out  = '';
		$list = false;
		foreach ( explode( "\n", $text ) as $l ) {
			$l = trim( $l );
			if ( '' === $l ) {
				continue;
			}
			$item = preg_match( '/^[*•-]\s+(.+)$/u', $l, $x );
			$out .= $item && ! $list ? '<ul>' : ( ! $item && $list ? '</ul>' : '' );
			$list = (bool) $item;
			$out .= $item ? '<li>' . esc_html( $x[1] ) . '</li>' : '<p>' . esc_html( $l ) . '</p>';
		}
		return $out . ( $list ? '</ul>' : '' );
	}

	/* ------------------------------------------------ the list */

	private static function listing( $only, $heading ) {
		$fr   = 'fr' === BCHOF_Text::lang();
		$s    = BCHOF_Store::settings();
		$all  = array_values( array_filter( BCHOF_Store::all(), function ( $m ) use ( $only ) {
			return ( empty( $only['cat'] ) || in_array( $only['cat'], $m['card']['cats'], true ) ) && ( empty( $only['year'] ) || (int) $only['year'] === $m['card']['year'] );
		} ) );
		$years = array();
		$cats  = array();
		foreach ( $all as $m ) {
			$years[ $m['card']['year'] ][] = $m;
			$cats += array_flip( $m['card']['cats'] );
		}
		$intro = $fr && $s['intro_fr'] ? $s['intro_fr'] : $s['intro'];
		$tabs  = array_filter( $only ) ? '' : BCHOF_Champions::tabs( '', function ( $s ) {
			return self::url( $s );
		} );
		$out   = $tabs . '<div class="bchof-top">' . ( $heading ? '<h1 data-bcu="hide">' . esc_html( BCHOF_Text::t( 'Boxing Canada Hall of Fame' ) ) . '</h1>' : '' ) . ( $intro ? '<div class="bchof-intro">' . self::lines( $intro ) . '</div>' : '' ) . '</div>';
		// filters work in the browser; hof.js shows them
		$n    = count( $all );
		$out .= '<form class="bchof-find" role="search" hidden><label class="bchof-q" data-bcu="open" data-bcu-label="' . esc_attr( BCHOF_Text::t( 'Search by name' ) ) . '"><span>' . esc_html( BCHOF_Text::t( 'Search by name' ) ) . '</span><input type="search" name="q" autocomplete="off"></label>';
		if ( count( $cats ) > 1 ) {
			$out .= '<label data-bcu="choice" data-bcu-label="' . esc_attr( BCHOF_Text::t( 'Category' ) ) . '"><span>' . esc_html( BCHOF_Text::t( 'Category' ) ) . '</span><select name="cat"><option value="">' . esc_html( BCHOF_Text::t( 'All categories' ) ) . '</option>';
			foreach ( array_intersect_key( BCHOF_Text::CATS, $cats ) as $k => $x ) {
				$out .= '<option value="' . $k . '">' . esc_html( $x[ $fr ? 1 : 0 ] ) . '</option>';
			}
			$out .= '</select></label>';
		}
		if ( count( $years ) > 1 ) {
			$out .= '<label data-bcu="choice" data-bcu-label="' . esc_attr( BCHOF_Text::t( 'Inducted' ) ) . '"><span>' . esc_html( BCHOF_Text::t( 'Inducted' ) ) . '</span><select name="year"><option value="">' . esc_html( BCHOF_Text::t( 'Any year' ) ) . '</option>';
			foreach ( array_filter( array_keys( $years ) ) as $y ) {
				$out .= '<option>' . (int) $y . '</option>';
			}
			$out .= '</select></label><label data-bcu="choice" data-bcu-label="' . esc_attr( BCHOF_Text::t( 'Order' ) ) . '"><span>' . esc_html( BCHOF_Text::t( 'Order' ) ) . '</span><select name="order"><option value="">' . esc_html( BCHOF_Text::t( 'By year' ) ) . '</option><option value="name">' . esc_html( BCHOF_Text::t( 'By name' ) ) . '</option></select></label>';
		}
		$out .= '<p class="bchof-count" role="status" data-one="' . esc_attr( BCHOF_Text::t( '1 member' ) ) . '" data-many="' . esc_attr( BCHOF_Text::t( '{n} members' ) ) . '">' . esc_html( 1 === $n ? BCHOF_Text::t( '1 member' ) : BCHOF_Text::t( '{n} members', array( 'n' => $n ) ) ) . '</p></form>';
		$i    = 0;
		foreach ( $years as $y => $list ) {
			$out .= '<section class="bchof-year">' . ( $y ? '<h2>' . esc_html( BCHOF_Text::t( 'Class of {y}', array( 'y' => $y ) ) ) . '</h2>' : '' ) . '<ul class="bchof-grid">';
			foreach ( $list as $m ) {
				$c    = $m['card'];
				$out .= '<li data-name="' . esc_attr( strtolower( remove_accents( str_replace( array( '’', "'" ), '', $c['last'] . ' ' . $c['first'] ) ) ) ) . '" data-cat="' . esc_attr( implode( ' ', $c['cats'] ) ) . '" data-year="' . (int) $y . '"><a class="bchof-card" href="' . self::url( $m['slug'] ) . '"><span class="bchof-face">' . ( $c['photo'] ? self::img( $c['photo'], '', '', $i > 7 ) : self::initials( $c ) ) . '</span><span class="bchof-who"><span class="bchof-first">' . esc_html( $c['first'] ) . '</span> <strong>' . esc_html( $c['last'] ) . '</strong><small>' . esc_html( self::cats( $c['cats'] ) ) . '<span class="bchof-y">' . ( $y ? (int) $y : '' ) . '</span></small></span></a></li>';
				++$i;
			}
			$out .= '</ul></section>';
		}
		return $out . '<div class="bchof-none"' . ( $n ? ' hidden' : '' ) . '><p>' . esc_html( BCHOF_Text::t( 'No member matches.' ) ) . '</p>' . ( $n ? '<button type="button" class="bchof-btn">' . esc_html( BCHOF_Text::t( 'Show everyone' ) ) . '</button>' : '' ) . '</div>';
	}

	/* ------------------------------------------------ a profile */

	public static function figure( $p, $name, $class ) {
		$lang = BCHOF_Text::lang();
		$cap  = BCHOF_Member::text( $p, 'caption', $lang );
		$alt  = $cap ? $cap : ( 'boxing' === $p['slot'] ? BCHOF_Text::t( 'Boxing photo of {n}', array( 'n' => $name ) ) : $name );
		$out  = '<figure class="' . $class . '"><a class="bchof-zoom" href="' . esc_url( BCHOF_Photos::url( $p['file'] ) ) . '" target="_blank" rel="noopener">' . self::img( $p, $alt, '', false ) . '</a>';
		$out .= $cap || $p['credit'] ? '<figcaption>' . esc_html( $cap ) . ( $p['credit'] ? ' <span class="bchof-credit">' . esc_html( BCHOF_Text::t( 'Photo: {c}', array( 'c' => $p['credit'] ) ) ) . '</span>' : '' ) . '</figcaption>' : '';
		return $out . '</figure>';
	}

	/** A text in the page's language, or the other language's text with a note when there is only that one. */
	private static function body( $d, $k ) {
		$lang  = BCHOF_Text::lang();
		$other = '' === $d[ 'fr' === $lang ? $k . '_fr' : $k ];
		$html  = self::lines( BCHOF_Member::text( $d, $k, $lang ) );
		if ( ! $other ) {
			return $html;
		}
		$note = 'fr' === $lang ? 'Ce texte n’est offert qu’en anglais pour le moment.' : BCHOF_Text::t( 'This text is not available in English yet.' );
		return '<p class="bchof-small">' . esc_html( $note ) . '</p><div lang="' . ( 'fr' === $lang ? 'en' : 'fr' ) . '">' . $html . '</div>';
	}

	private static function profile( $m ) {
		$d    = $m['doc'];
		$lang = BCHOF_Text::lang();
		$name = BCHOF_Member::name( $d );
		$head = BCHOF_Member::slot( $d, 'head' );
		$box  = BCHOF_Member::slot( $d, 'boxing' );
		$more = array_filter( $d['photos'], function ( $p ) {
			return 'more' === $p['slot'];
		} );
		$back = '<p class="bchof-back" data-bcu="up"><a href="' . self::url() . '">← ' . esc_html( BCHOF_Text::t( 'All members' ) ) . '</a></p>';

		$facts = array();
		if ( $d['year'] ) {
			$facts[ BCHOF_Text::t( 'Inducted' ) ] = esc_html( $d['year'] );
		}
		foreach ( array( 'born' => 'Born', 'died' => 'Died' ) as $k => $label ) {
			$v = BCHOF_Member::text( $d, $k, $lang );
			if ( '' !== $v ) {
				$facts[ BCHOF_Text::t( $label ) ] = esc_html( $v );
			}
		}
		if ( '' !== $d['clubs'] ) {
			$c = array_filter( array_map( 'trim', explode( "\n", $d['clubs'] ) ) );
			$facts[ BCHOF_Text::t( count( $c ) > 1 ? 'Boxing clubs' : 'Boxing club' ) ] = implode( '<br>', array_map( 'esc_html', $c ) );
		}
		$out  = $back . '<article class="bchof-profile"><header class="bchof-hero' . ( $box ? ' has-boxing' : '' ) . '">';
		$out .= $head ? self::figure( $head, $name, 'bchof-head' ) : ( $box ? '' : '<div class="bchof-head">' . self::initials( $d ) . '</div>' );
		$out .= '<div class="bchof-id"><p class="bchof-cats">' . esc_html( self::cats( $d['cats'] ) ) . '</p><h1><span>' . esc_html( $d['first'] ) . '</span> ' . esc_html( $d['last'] ) . '</h1>';
		if ( $facts ) {
			$out .= '<dl>';
			foreach ( $facts as $k => $v ) {
				$out .= '<div><dt>' . esc_html( $k ) . '</dt><dd>' . $v . '</dd></div>';   // values are escaped above
			}
			$out .= '</dl>';
		}
		$out .= '</div>' . ( $box ? self::figure( $box, $name, 'bchof-boxing' ) : '' ) . '</header><div class="bchof-main"><div class="bchof-text">';
		if ( '' !== $d['bio'] . $d['bio_fr'] ) {
			$out .= '<section><h2>' . esc_html( BCHOF_Text::t( 'Biography' ) ) . '</h2>' . self::body( $d, 'bio' ) . '</section>';
		} elseif ( BCHOF_Store::settings()['suggest'] ) {
			$out .= '<section><h2>' . esc_html( BCHOF_Text::t( 'Biography' ) ) . '</h2><p class="bchof-small">' . esc_html( BCHOF_Text::t( 'We don’t have a biography yet. Can you help?' ) ) . '</p></section>';
		}
		$out .= '</div><div class="bchof-side">';
		if ( '' !== $d['record'] . $d['record_fr'] ) {
			$out .= '<section class="bchof-record"><h2>' . esc_html( BCHOF_Text::t( 'Boxing record' ) ) . '</h2>' . self::body( $d, 'record' ) . '</section>';
		}
		if ( $d['links'] ) {
			$out .= '<section class="bchof-links"><h2>' . esc_html( BCHOF_Text::t( 'Links' ) ) . '</h2><ul>';
			foreach ( $d['links'] as $l ) {
				$h    = preg_replace( '/^www\./', '', (string) wp_parse_url( $l['url'], PHP_URL_HOST ) );
				$t    = BCHOF_Member::text( $l, 'title', $lang );
				$out .= '<li><a href="' . esc_url( $l['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $t ? $t : $h ) . '<span class="bchof-sr"> (' . esc_html( BCHOF_Text::t( 'opens in a new tab' ) ) . ')</span></a> <small>' . esc_html( $h ) . '</small></li>';
			}
			$out .= '</ul></section>';
		}
		if ( BCHOF_Store::settings()['suggest'] && 'shown' === $m['status'] ) {
			$out .= '<section class="bchof-ask"><p>' . esc_html( BCHOF_Text::t( 'Do you have a photo, a link or a memory to add, or see something to correct?' ) ) . '</p><p><a class="bchof-btn bchof-btn-main" rel="nofollow" href="' . self::url( $m['slug'], array( 'suggest' => 1 ) ) . '">' . esc_html( BCHOF_Text::t( 'Suggest a change or addition' ) ) . '</a></p></section>';
		}
		$out .= '</div></div>';
		if ( $more ) {
			$out .= '<section class="bchof-more"><h2>' . esc_html( BCHOF_Text::t( 'More photos' ) ) . '</h2><div>';
			foreach ( $more as $p ) {
				$out .= self::figure( $p, $name, '' );
			}
			$out .= '</div></section>';
		}
		return $out . '</article>' . self::neighbours( $m['slug'] );
	}

	/** The member before and after this one, in the order of the list. */
	private static function neighbours( $slug ) {
		$all = BCHOF_Store::all();
		$at  = array_search( $slug, array_column( $all, 'slug' ), true );
		if ( false === $at ) {
			return '';
		}
		$out = '<nav class="bchof-next" aria-label="' . esc_attr( BCHOF_Text::t( 'All members' ) ) . '">';
		foreach ( array( -1 => 'Previous', 1 => 'Next' ) as $step => $label ) {
			$x    = $all[ $at + $step ] ?? null;
			$out .= $x ? '<a href="' . self::url( $x['slug'] ) . '"><small>' . esc_html( BCHOF_Text::t( $label ) ) . '</small>' . esc_html( trim( $x['card']['first'] . ' ' . $x['card']['last'] ) ) . '</a>' : '<span></span>';
		}
		return $out . '</nav>';
	}

	/* ------------------------------------------------ the suggestion form */

	private static function form( $m ) {
		$t    = array( 'BCHOF_Text', 't' );
		$e    = function ( $s ) {
			return esc_html( BCHOF_Text::t( $s ) );
		};
		$lang = BCHOF_Text::lang();
		$name = BCHOF_Member::name( $m['doc'] );
		$cfg  = array(
			'rest'  => esc_url_raw( rest_url( BCHOF_REST::NS . '/suggest' ) ),
			'token' => BCHOF_Suggest::token(),
			'now'   => array( 'bio' => BCHOF_Member::text( $m['doc'], 'bio', $lang ), 'record' => BCHOF_Member::text( $m['doc'], 'record', $lang ), 'clubs' => $m['doc']['clubs'] ),
			'max'   => BCHOF_Suggest::PHOTOS,
			'bytes' => BCHOF_Photos::MAX,
			't'     => array(),
		);
		foreach ( array( 'Headshot', 'Boxing photo', 'Another photo', 'What is it?', 'Who is in it, where and when', 'Who took it', 'Remove', 'Sending…', 'Use a JPG, PNG or WebP picture.', 'This picture is too large.', 'Add a text, a link or a photo first.', 'Something went wrong. Check your internet and try again.', 'Write what should be added or corrected.', 'Change the text below. What you send would replace the current text.' ) as $k ) {
			$cfg['t'][ $k ] = call_user_func( $t, $k );
		}
		$back = self::url( $m['slug'] );
		$link = '<div class="bchof-pair"><label><span>' . $e( 'Web address' ) . '</span><input name="url[]" type="text" inputmode="url" maxlength="1000" placeholder="https://"></label><label><span>' . $e( 'What is it?' ) . '</span><input name="url_title[]" type="text" maxlength="200"></label></div>';
		ob_start();
		?>
<p class="bchof-back" data-bcu="up"><a href="<?php echo $back; // phpcs:ignore ?>">← <?php echo esc_html( $name ); ?></a></p>
<h1><?php echo $e( 'Suggest a change or addition' ); // phpcs:ignore ?></h1>
<p class="bchof-lead"><strong><?php echo esc_html( $name ); ?></strong> – <?php echo $e( 'Your suggestion is read by Boxing Canada before anything changes on the profile.' ); // phpcs:ignore ?></p>
<noscript><p class="bchof-err"><?php echo $e( 'Turn on JavaScript to send a suggestion.' ); // phpcs:ignore ?></p></noscript>
<form class="bchof-form" data-cfg="<?php echo esc_attr( wp_json_encode( $cfg ) ); ?>">
<input type="hidden" name="member" value="<?php echo esc_attr( $m['slug'] ); ?>"><input type="hidden" name="lang" value="<?php echo esc_attr( $lang ); ?>"><input type="hidden" name="replace" value="">
<p class="bchof-sr" aria-hidden="true"><label>Website <input name="website" type="text" tabindex="-1" autocomplete="off"></label></p>
<fieldset><legend><?php echo $e( 'Text' ); // phpcs:ignore ?></legend>
<label><span><?php echo $e( 'What is it about?' ); // phpcs:ignore ?></span><select name="part">
		<?php
		foreach ( array( 'bio' => 'Biography', 'record' => 'Boxing record', 'clubs' => 'Boxing clubs', 'dates' => 'Birth or death', 'other' => 'Something else' ) as $k => $x ) {
			echo '<option value="' . $k . '">' . $e( $x ) . '</option>'; // phpcs:ignore
		}
		?>
</select></label>
<label><span><?php echo $e( 'Your text' ); // phpcs:ignore ?></span><small class="bchof-how"><?php echo $e( 'Write what should be added or corrected.' ); // phpcs:ignore ?></small><textarea name="text" rows="7" maxlength="40000"></textarea></label>
<button type="button" class="bchof-btn bchof-start" hidden><?php echo $e( 'Start from the current text' ); // phpcs:ignore ?></button></fieldset>
<fieldset><legend><?php echo $e( 'Links' ); // phpcs:ignore ?></legend><div class="bchof-urls"><?php echo $link; // phpcs:ignore ?></div><button type="button" class="bchof-btn bchof-addurl"><?php echo $e( 'Another link' ); // phpcs:ignore ?></button></fieldset>
<fieldset><legend><?php echo $e( 'Photos' ); // phpcs:ignore ?></legend><p class="bchof-small"><?php echo $e( 'Up to 5 photos, JPG, PNG or WebP, 10 MB each.' ); // phpcs:ignore ?></p>
<label class="bchof-btn bchof-pick"><?php echo $e( 'Choose photos' ); // phpcs:ignore ?><input type="file" class="bchof-sr" accept="image/jpeg,image/png,image/webp" multiple></label><div class="bchof-photos"></div>
<label class="bchof-check bchof-rights" hidden><input type="checkbox" name="rights" value="1"> <span><?php echo $e( 'I took these photos, or I have permission to let Boxing Canada publish them.' ); // phpcs:ignore ?></span></label></fieldset>
<fieldset><legend><?php echo $e( 'About you' ); // phpcs:ignore ?></legend><div class="bchof-pair"><label><span><?php echo $e( 'Your name' ); // phpcs:ignore ?></span><input name="name" type="text" required maxlength="150" autocomplete="name"></label><label><span><?php echo $e( 'Your email' ); // phpcs:ignore ?></span><input name="email" type="email" required maxlength="190" autocomplete="email"></label></div>
<label><span><?php echo $e( 'How do you know this? (optional)' ); // phpcs:ignore ?></span><small><?php echo $e( 'For example: I am his daughter; I coached with her; it was in the newspaper.' ); // phpcs:ignore ?></small><textarea name="source" rows="2" maxlength="2000"></textarea></label>
<p class="bchof-small"><?php echo $e( 'Your name and email are only seen by the people who review suggestions, in case they have a question.' ); // phpcs:ignore ?></p></fieldset>
<p class="bchof-err" role="alert" hidden></p>
<p><button type="submit" class="bchof-btn bchof-btn-main"><?php echo $e( 'Send the suggestion' ); // phpcs:ignore ?></button></p>
</form>
<div class="bchof-thanks" tabindex="-1" hidden><h2><?php echo $e( 'Thank you! Boxing Canada will read your suggestion.' ); // phpcs:ignore ?></h2><p><a class="bchof-btn" href="<?php echo $back; // phpcs:ignore ?>"><?php echo $e( 'Back to the profile' ); // phpcs:ignore ?></a></p></div>
		<?php
		return ob_get_clean();
	}
}
