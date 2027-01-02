<?php
/**
 * Draws the pages: the list of bouts, one bout (the two players, the controls and the statistics) and the shell of
 * the manage page. The players and the controls come alive in assets/review.js, the tagging in assets/tagging.js
 * (the punches) and assets/referee.js (the referee);
 * everything else is plain HTML.
 * All times in a bout's data are seconds of the bout video.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCAR_View {

	private static function t( $s, $vars = array() ) {
		return BCAR_Text::t( $s, $vars );
	}

	/** 4.66 -> "4.7" ("4,7" in French). */
	private static function n( $v, $dec = 1 ) {
		if ( ! is_numeric( $v ) ) {
			return '–';
		}
		$s = number_format( (float) $v, $dec, '.', '' );
		return 'fr' === BCAR_Text::lang() ? str_replace( '.', ',', $s ) : $s;
	}

	private static function ft( $v ) {
		return is_numeric( $v ) ? self::n( $v ) . ' ' . self::t( 'ft' ) : '–';
	}

	private static function pct( $v ) {
		return is_numeric( $v ) ? round( 100 * (float) $v ) . ( 'fr' === BCAR_Text::lang() ? ' %' : '%' ) : '–';
	}

	/** 253.5 -> "4:13". */
	public static function clock( $s ) {
		$s = max( 0, (int) floor( (float) $s ) );
		return (int) floor( $s / 60 ) . ':' . str_pad( (string) ( $s % 60 ), 2, '0', STR_PAD_LEFT );
	}

	private static function get( $a, $path, $default = null ) {
		foreach ( (array) $path as $k ) {
			if ( ! is_array( $a ) || ! array_key_exists( $k, $a ) ) {
				return $default;
			}
			$a = $a[ $k ];
		}
		return $a;
	}

	/** Lower case, no accents or punctuation: what the search compares. */
	private static function plain( $s ) {
		return trim( preg_replace( '/[^a-z0-9]+/', ' ', strtolower( remove_accents( (string) $s ) ) ) );
	}

	/* ------------------------------------------------ the list */

	/** $referee: the list as Referee review, for tagging the referee only. */
	public static function listing( $link, $manage = '', $referee = false ) {
		$staff = BCAR_Access::settings();
		$bouts = BCAR_Store::all( $staff );
		$h     = '<div class="bcar"><div class="bcar-top"><h1 class="bcu-title" data-bcu="title">' . esc_html( self::t( $referee ? 'Referee review' : 'Athlete review' ) ) . '</h1>';
		if ( $manage ) {
			$h .= '<a class="bcu-btn bcu-btn-sm" data-bcu="more" href="' . esc_url( $manage ) . '">' . esc_html( self::t( 'Manage' ) ) . '</a>';
		}
		$h .= '</div><p class="bcar-lead">' . esc_html( ! $referee && BCAR_Access::athlete() ? self::t( 'Each bout video plays beside its ring map, from one set of controls, with the punch, distance and referee statistics.' ) : self::t( 'Choose a bout to watch its video beside the ring map and tag what the referee did.' ) ) . '</p>';
		if ( ! $bouts ) {
			$h .= '<p class="bcu-note bcu-note-info">' . esc_html( self::t( 'No bouts yet.' ) . ( $staff ? ' ' . self::t( 'Connect the repository under Manage, then import.' ) : '' ) ) . '</p>';
			return $h . '</div>';
		}
		if ( count( $bouts ) > 6 ) {
			$h .= '<p class="bcar-find"><input class="bcu-field" type="search" id="bcar-q" placeholder="' . esc_attr( self::t( 'Search by boxer, event or referee' ) ) . '" aria-label="' . esc_attr( self::t( 'Search by boxer, event or referee' ) ) . '"></p>';
		}
		$h .= '<ul class="bcar-list">';
		foreach ( $bouts as $b ) {
			$meta = array_filter( array( $b['result'], $b['referee'] ? self::t( 'Referee: {n}', array( 'n' => $b['referee'] ) ) : '', $b['analysed'] ? self::t( 'Analysed {d}', array( 'd' => $b['analysed'] ) ) : '' ) );
			$h   .= '<li data-find="' . esc_attr( self::plain( $b['title'] . ' ' . $b['event'] . ' ' . $b['red'] . ' ' . $b['blue'] . ' ' . $b['referee'] ) ) . '"><a class="bcar-card" href="' . esc_url( $link( $b['tag'] ) ) . '">';
			$h   .= '<span class="bcar-card-title">' . esc_html( $b['title'] ? $b['title'] : $b['tag'] ) . '</span>';
			$h   .= $b['event'] ? '<span class="bcar-card-sub">' . esc_html( $b['event'] ) . '</span>' : '';
			$h   .= $meta ? '<span class="bcar-card-meta">' . esc_html( implode( ' · ', $meta ) ) . '</span>' : '';
			if ( $staff ) {
				$h .= $b['ring']['sure'] ? '' : '<span class="bcar-flag bcar-flag-quiet">' . esc_html( self::t( 'Ring size to confirm' ) ) . '</span>';
				$h .= 'hidden' === $b['status'] ? '<span class="bcar-flag">' . esc_html( self::t( 'Hidden' ) ) . '</span>' : '';
				$h .= '' === $b['animation_video'] && ! $b['live'] ? '<span class="bcar-flag bcar-flag-quiet">' . esc_html( self::t( 'No animation link yet' ) ) . '</span>' : '';
			}
			$h .= '</a></li>';
		}
		$h .= '</ul><p class="bcar-none bcu-note bcu-note-info" hidden>' . esc_html( self::t( 'No bout matches.' ) ) . '</p>';
		return $h . '</div>';
	}

	/* ------------------------------------------------ one bout */

	/**
	 * $b: a bout with its data. $list: the address of the list. $report: the address of the PDF report, or ''.
	 * $referee: opened as Referee review, so only what is about the referee, for someone who may see the rest too.
	 * Returns the HTML; the script it needs is assets/review.js (and sync.js before it).
	 */
	public static function bout( $b, $list, $report = '', $manage = '', $referee = false ) {
		$d      = $b['data'];
		$staff  = BCAR_Access::settings();
		$ath    = ! $referee && BCAR_Access::athlete();   // the boxers' statistics and tagging the punches
		$ref    = BCAR_Access::referee();   // tagging the referee
		$rounds = array();
		foreach ( (array) self::get( $d, array( 'timeline' ), array() ) as $r ) {
			if ( is_array( $r ) && isset( $r['round'], $r['video_start_s'], $r['video_end_s'] ) ) {
				$rounds[] = array( 'round' => (int) $r['round'], 'start' => (float) $r['video_start_s'], 'end' => (float) $r['video_end_s'] );
			}
		}
		$names = array(
			'red'  => (string) self::get( $d, array( 'meta', 'red', 'name' ), $b['red'] ),
			'blue' => (string) self::get( $d, array( 'meta', 'blue', 'name' ), $b['blue'] ),
		);
		$names['red']  = '' !== $names['red'] ? $names['red'] : self::t( 'Red corner' );
		$names['blue'] = '' !== $names['blue'] ? $names['blue'] : self::t( 'Blue corner' );
		$map           = '' !== $b['source_video'] ? self::map( $d, $b, $names, $rounds, $ath ) : null;   // the ring map drawn live; an animation on YouTube only without it
		$synced        = $map || ( '' !== $b['animation_video'] && 'source' === $b['animation_timeline'] );
		$short         = (string) self::get( $d, array( 'meta', 'bout_short' ), '' );

		$h  = '<div class="bcar bcar-bout" id="bcar-review">';
		$h .= '<p class="bcu-crumbs"><a href="' . esc_url( $list ) . '" data-bcu="up">' . esc_html( self::t( $referee ? 'Referee review' : 'Athlete review' ) ) . '</a><span class="bcu-sep">›</span><span aria-current="page">' . esc_html( $short ? $short : $b['tag'] ) . '</span></p>';
		$h .= '<div class="bcar-top"><h1 class="bcu-title" data-bcu="title">' . esc_html( $b['title'] ? $b['title'] : $b['tag'] ) . '</h1>';
		if ( $manage ) {
			$h .= '<a class="bcu-btn bcu-btn-sm" data-bcu="more" href="' . esc_url( $manage ) . '">' . esc_html( self::t( 'Manage' ) ) . '</a>';
		}
		$h  .= '</div>';
		$sub = array_filter( array( $b['event'], self::result_line( $d, $b, $names ), $b['referee'] ? self::t( 'Referee: {n}', array( 'n' => $b['referee'] ) ) : '' ) );
		$h  .= $sub ? '<p class="bcar-sub">' . esc_html( implode( ' · ', $sub ) ) . '</p>' : '';
		if ( 'hidden' === $b['status'] ) {
			$h .= '<p class="bcu-note bcu-note-warn">' . esc_html( self::t( 'Hidden: only the people who manage Athlete review see this bout.' ) ) . '</p>';
		}
		$h .= self::ring( $b, $staff, (bool) $report );
		if ( '' === $b['source_video'] ) {
			$h .= '<p class="bcu-note bcu-note-bad">' . esc_html( self::t( 'This bout has no YouTube video to play.' ) ) . '</p>';
		}

		// the two players and their one set of controls
		$h .= '<div class="bcar-stage' . ( $synced ? '' : ' bcar-one' ) . '"><div class="bcar-players">';
		$h .= '<figure class="bcar-player bcar-main"><div class="bcar-frame"><div id="bcar-p1"></div></div><figcaption>' . esc_html( self::t( 'Bout video' ) ) . '</figcaption></figure>';
		if ( $synced ) {
			$h .= '<figure class="bcar-player bcar-anim"><div class="bcar-frame">' . ( $map ? '<div id="bcar-map"></div>' : '<div id="bcar-p2"></div><div class="bcar-shield" aria-hidden="true"></div>' ) . '<div class="bcar-over" hidden></div></div><figcaption>' . ( $map && $map['poses'] ? '<span class="bcar-view" role="group" aria-label="' . esc_attr( self::t( 'What to show beside the video' ) ) . '"><button type="button" data-view="map" aria-pressed="true">' . esc_html( self::t( 'Ring map' ) ) . '</button><button type="button" data-view="wire" aria-pressed="false">' . esc_html( self::t( 'Wireframe' ) ) . '</button></span><span class="bcar-view-note" role="status"></span>' : esc_html( self::t( 'Ring map' ) ) ) . ' <span class="bcar-sync" role="status"></span></figcaption></figure>';
		}
		$h .= '</div>';
		if ( ! $synced ) {
			$why = '' === $b['animation_video']
				? self::t( 'The ring-map animation of this bout is not on YouTube yet, so the bout video plays alone.' )
				: self::t( 'The animation of this bout is the older short form, which can’t be played in step with the video. A new analysis makes one that can.' );
			$h  .= '<p class="bcu-note bcu-note-info bcar-noanim">' . esc_html( $why ) . '</p>';
			if ( $staff && '' !== $b['source_video'] ) {   // the same box as beside the bout under Manage
				$h .= '<form class="bcar-addanim"><label for="bcar-anim-link">' . esc_html( self::t( 'Upload the animation to YouTube as unlisted, then paste its link here:' ) ) . '</label><div class="bcar-link"><input class="bcu-field" id="bcar-anim-link" placeholder="https://youtu.be/…" autocomplete="off" spellcheck="false"><button class="bcu-btn bcu-btn-primary">' . esc_html( self::t( 'Save' ) ) . '</button></div><p class="bcu-note bcu-note-bad" role="alert" hidden></p></form>';
			}
		}
		$h .= '<p class="bcu-note bcu-note-warn bcar-msg" role="alert" hidden></p>';
		$h .= '<div class="bcar-bar"><div class="bcar-seek" role="slider" tabindex="0" aria-label="' . esc_attr( self::t( 'Position in the bout video' ) ) . '" aria-valuemin="0" aria-valuemax="0" aria-valuenow="0" aria-valuetext="0:00"><div class="bcar-track"><div class="bcar-fill"></div><div class="bcar-knob"></div></div></div>';
		$h .= '<div class="bcar-controls">';
		$h .= '<span class="bcar-move"><button type="button" class="bcu-btn bcar-back" disabled>' . esc_html( self::t( '−5 s' ) ) . '</button>';
		$h .= '<button type="button" class="bcu-btn bcar-frame-by bcar-prev" data-by="-1" title="' . esc_attr( self::t( 'One picture back (key: ,)' ) ) . '" disabled>' . esc_html( self::t( '−1 frame' ) ) . '</button>';
		$h .= '<button type="button" class="bcu-btn bcu-btn-primary bcar-play" disabled>' . esc_html( self::t( 'Play' ) ) . '</button>';
		$h .= '<button type="button" class="bcu-btn bcar-frame-by bcar-next" data-by="1" title="' . esc_attr( self::t( 'One picture forward (key: .)' ) ) . '" disabled>' . esc_html( self::t( '+1 frame' ) ) . '</button>';
		$h .= '<button type="button" class="bcu-btn bcar-fwd" disabled>' . esc_html( self::t( '+5 s' ) ) . '</button></span>';
		$h .= '<span class="bcar-time" aria-hidden="true">0:00</span><span class="bcar-where"></span>';
		$h .= '<span class="bcar-jump" role="group" aria-label="' . esc_attr( self::t( 'Go to a round' ) ) . '">';
		foreach ( $rounds as $r ) {
			$h .= '<button type="button" class="bcu-btn bcu-btn-sm bcar-goto" data-t="' . esc_attr( (string) $r['start'] ) . '" disabled>' . esc_html( self::t( 'Round {n}', array( 'n' => $r['round'] ) ) ) . '</button>';
		}
		$h .= '</span><label class="bcar-rate-l">' . esc_html( self::t( 'Speed' ) ) . ' <select class="bcu-field bcar-rate" disabled>';
		foreach ( array( '0.25', '0.5', '1' ) as $x ) {
			$h .= '<option value="' . $x . '"' . ( '1' === $x ? ' selected' : '' ) . '>' . esc_html( self::n( $x, strlen( $x ) > 2 ? strlen( $x ) - 2 : 0 ) ) . '×</option>';
		}
		$h .= '</select></label><button type="button" class="bcu-btn bcar-full">' . esc_html( self::t( 'Full screen' ) ) . '</button>';
		// tagging: what each punch was (assets/tagging.js) and what the referee did (assets/referee.js), each for its own people
		$h .= $ref && '' !== $b['source_video'] ? '<button type="button" class="bcu-btn bcar-ref-on" aria-pressed="false" disabled>' . esc_html( self::t( 'Tag the referee' ) ) . '</button>' : '';
		$h .= $ath && '' !== $b['source_video'] ? '<button type="button" class="bcu-btn bcar-tag-on" aria-pressed="false" disabled>' . esc_html( self::t( 'Tag punches' ) ) . '</button>' : '';
		$h .= '</div>';
		$h .= '<p class="bcar-legend">' . ( $ath ? '<span class="bcar-k bcar-k-red"></span>' . esc_html( self::t( 'punch by {n}', array( 'n' => $names['red'] ) ) ) . '<span class="bcar-k bcar-k-blue"></span>' . esc_html( self::t( 'punch by {n}', array( 'n' => $names['blue'] ) ) ) : '' ) . '<span class="bcar-k bcar-k-ref"></span>' . esc_html( self::t( 'referee steps in' ) ) . '<span class="bcar-k bcar-k-round"></span>' . esc_html( self::t( 'round' ) ) . '</p>';
		$h .= '</div><div class="bcar-tagging" hidden></div><div class="bcar-tagging bcar-reftagging" hidden></div></div>';

		$jv = $ath ? BCAR_Judging::for_bout( $b ) : null;
		$h .= $jv ? self::scores( $jv, $names ) : '';
		$h .= $ath ? self::punches( $d, $names, $rounds ) . self::distance( $d, $names, $rounds ) . self::travelled( $d, $names, $rounds ) : '';
		$h .= self::referee( $d, $names, $rounds );
		if ( $report && $ath ) {
			$h .= '<p class="bcar-report"><a class="bcu-btn" href="' . esc_url( $report ) . '">' . esc_html( self::t( 'Full report (PDF): heat maps and charts' ) ) . '</a></p>';
		}

		// what the script needs
		$ev = array();
		foreach ( $ath ? (array) self::get( $d, array( 'punch_events' ), array() ) : array() as $p ) {
			if ( is_array( $p ) && isset( $p['t'], $p['who'] ) && is_numeric( $p['t'] ) ) {
				$ev[] = array( round( (float) $p['t'], 2 ), 'blue' === $p['who'] ? 'b' : 'r' );
			}
		}
		$found = BCAR_Referee::found( $d );
		$span = self::get( $d, array( 'video_span_s' ) );
		$span = is_array( $span ) && isset( $span[0], $span[1] ) && is_numeric( $span[0] ) && is_numeric( $span[1] ) && $span[1] > $span[0] ? array( (float) $span[0], (float) $span[1] ) : null;
		$cfg  = array(
			'main'     => $b['source_video'],
			'anim'     => $synced && ! $map ? $b['animation_video'] : '',
			'map'      => $map,
			'duration' => (float) self::get( $d, array( 'video_duration_s' ), 0 ),
			'fps'      => self::fps( $d ),
			// a bout inside a longer video (a day of competition): the part of the video that is this bout, and the
			// video time at which its animation starts
			'span'     => $span,
			'offset'   => (float) self::get( $d, array( 'animation_offset_s' ), 0 ),
			'names'    => array( $names['red'], $names['blue'] ),
			'panels'   => $synced && $ath ? self::panels( $d, $rounds, $jv, $span ) : array(),
			'rounds'   => $rounds,
			'punches'  => $ev,
			'stepins'  => array_column( $found, 't' ),
			'lang'     => BCAR_Text::lang(),
			'watch'    => $b['source_video'] ? 'https://www.youtube.com/watch?v=' . $b['source_video'] : '',
			// where this person's tags of the bout are read and saved, the pass for it, and where a page left open gets a new pass
			'tags'     => $ath ? self::tags( $b, '/tags' ) : null,
			// the same for the referee's tags, with the step-ins of the analysis and the words; open: nothing else to do here
			'ref'      => $ref ? self::tags( $b, '/referee-tags' ) + array(
				'found'   => array_map( function ( $i ) {
					return array( $i['t'], $i['end'] );
				}, $found ),
				'actions' => BCAR_Referee::ACTIONS,
				'reasons' => BCAR_Referee::REASONS,
				'open'    => ! $ath,
			) : null,
			// where the animation's link is saved, for the people who manage
			'save'     => $staff ? self::tags( $b, '' ) : null,   // the same address for the size of the ring
			'link'     => $staff && ! $synced ? self::tags( $b, '' ) : null,
			't'        => BCAR_Text::js(),
		);
		$h .= '<script type="application/json" id="bcar-config">' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE ) . '</script>';
		return $h . '</div>';
	}

	/** 18 -> "18", 19.5 -> "19.5" ("19,5" in French). */
	private static function size( $ft ) {
		return self::n( $ft, floor( $ft ) === (float) $ft ? 0 : 1 );
	}

	/** The size of the ring: a question for the people who manage until someone confirmed it, then a line they can change. */
	private static function ring( $b, $staff, $report ) {
		$r    = $b['ring'];
		$size = array( 'n' => self::size( $r['ft'] ) );
		$pdf  = $report && abs( $r['ft'] - $r['used'] ) > 0.01 ? ' ' . self::t( 'The PDF report still uses {n} ft.', array( 'n' => self::size( $r['used'] ) ) ) : '';
		if ( ! $staff ) {
			return '<p class="bcar-small bcar-ring-line">' . esc_html( self::t( $r['sure'] ? 'Ring: {n} ft × {n} ft.' : 'Ring: {n} ft × {n} ft assumed, not confirmed yet.', $size ) . $pdf ) . '</p>';
		}
		$guess = $r['sure'] ? array( 'ft' => $r['ft'], 'event' => false ) : BCAR_Store::ring_guess( $b );
		$form  = '<form class="bcar-ringsize"><div class="bcar-link"><label for="bcar-ring-ft">' . esc_html( self::t( 'Inside the ropes, each side:' ) ) . '</label><input class="bcu-field" id="bcar-ring-ft" inputmode="decimal" autocomplete="off" value="' . esc_attr( self::size( $guess['ft'] ) ) . '"><span>' . esc_html( self::t( 'ft' ) ) . '</span><button class="bcu-btn bcu-btn-rope">' . esc_html( self::t( $r['sure'] ? 'Save' : 'Confirm' ) ) . '</button></div><p class="bcu-note bcu-note-bad" role="alert" hidden></p></form>';
		if ( $r['sure'] ) {
			return '<details class="bcar-ring-line"><summary>' . esc_html( self::t( 'Ring: {n} ft × {n} ft, confirmed.', $size ) . $pdf ) . ' <span>' . esc_html( self::t( 'Change' ) ) . '</span></summary>' . $form . '</details>';
		}
		return '<div class="bcu-note bcu-note-warn bcar-ring-ask"><strong>' . esc_html( self::t( 'How big was the ring?' ) ) . '</strong> ' . esc_html( self::t( 'The distances below assume {n} ft × {n} ft. Confirm the size, or correct it and they are worked out again.', $size ) . ( $guess['event'] ? ' ' . self::t( 'Another bout of this event was confirmed at {n} ft.', array( 'n' => self::size( $guess['ft'] ) ) ) : '' ) ) . $form . '</div>';
	}

	private static function tags( $b, $path ) {
		return array( 'rest' => esc_url_raw( rest_url( BCAR_REST::NS . '/bouts/' . $b['tag'] . $path ) ), 'nonce' => wp_create_nonce( 'wp_rest' ), 'fresh' => BCAR_Page::url( 'manage', array( 'fresh' => 1 ) ) );
	}

	/* ---- the ring map, drawn live (assets/ringmap.js) from "movement" in the bout's data: where each person was, about six
	        times a second. Returns null when the bout has no usable positions. Punches, distances and ranges go along
	        only for someone who may see the boxers' statistics. */

	private static function map( $d, $b, $names, $rounds, $stats ) {
		$M = self::get( $d, array( 'movement' ) );
		if ( ! is_array( $M ) || empty( $M['rounds'] ) || ! is_array( $M['rounds'] ) || ! $rounds ) {
			return null;
		}
		$num  = function ( $v ) {
			return is_numeric( $v ) ? $v + 0 : null;
		};
		$time = function ( $v ) {
			return (int) round( (float) $v );
		};
		$pairs = function ( $list ) {
			$out = array();
			foreach ( is_array( $list ) ? $list : array() as $x ) {
				if ( is_array( $x ) && isset( $x[0], $x[1] ) && is_numeric( $x[0] ) && is_numeric( $x[1] ) ) {
					$out[] = array( (float) $x[0], (float) $x[1] );
				}
			}
			return $out;
		};
		$out = array();
		foreach ( $rounds as $r ) {
			$k = (string) $r['round'];
			$m = isset( $M['rounds'][ $k ] ) && is_array( $M['rounds'][ $k ] ) ? $M['rounds'][ $k ] : null;
			$n = $m && isset( $m['t'] ) && is_array( $m['t'] ) ? count( $m['t'] ) : 0;
			if ( $n < 2 ) {
				continue;
			}
			$o = $r + array( 'zero' => $num( $m['zero_s'] ?? null ), 't' => array_map( $time, array_values( $m['t'] ) ) );
			foreach ( array( 'red', 'blue', 'ref' ) as $w ) {
				$p = $m[ $w ] ?? null;
				if ( is_array( $p ) && isset( $p['x'], $p['y'], $p['m'] ) && is_array( $p['x'] ) && is_array( $p['y'] ) && count( $p['x'] ) === $n && count( $p['y'] ) === $n && is_string( $p['m'] ) && strlen( $p['m'] ) === $n ) {
					$o[ $w ] = array( 'x' => array_map( $num, array_values( $p['x'] ) ), 'y' => array_map( $num, array_values( $p['y'] ) ), 'm' => $p['m'] );
				}
			}
			if ( $stats ) {
				$s = self::get( $d, array( 'distance', 'series', $k ) );
				if ( is_array( $s ) && isset( $s['t'], $s['d'], $s['basis'] ) && is_array( $s['t'] ) && is_array( $s['d'] ) && is_array( $s['basis'] ) && count( $s['t'] ) === count( $s['d'] ) && count( $s['t'] ) === count( $s['basis'] ) ) {
					$q = array( 't' => array(), 'd' => array(), 'k' => array() );
					foreach ( $s['t'] as $i => $at ) {
						$v        = $num( $s['d'][ $i ] );
						$q['t'][] = $time( ( (float) $at - $r['start'] ) * 1000 );
						$q['d'][] = null === $v ? null : round( $v, 2 );
						$q['k'][] = null === $v ? 0 : ( in_array( $s['basis'][ $i ], array( 'ring', 'pic' ), true ) ? 1 : ( 'rough' === $s['basis'][ $i ] ? 2 : 0 ) );
					}
					$o['dist'] = $q;
				}
				$c = self::get( $d, array( 'clear_view', $k ) );
				if ( is_array( $c ) ) {
					$o['clear'] = array( 'red' => $pairs( $c['red'] ?? null ), 'blue' => $pairs( $c['blue'] ?? null ) );
				}
			}
			$out[] = $o;
		}
		if ( ! $out ) {
			return null;
		}
		$zones = array();
		$stops = array();
		foreach ( array( 'red', 'blue' ) as $w ) {
			$z = $stats ? self::get( $d, array( 'distance', 'punch_range', $w ) ) : null;
			if ( is_array( $z ) && isset( $z['longest_ft'], $z['most_frequent_ft'], $z['shortest_ft'] ) ) {
				$zones[ $w ] = array( (float) $z['longest_ft'], (float) $z['most_frequent_ft'], (float) $z['shortest_ft'] );
			}
		}
		foreach ( (array) self::get( $d, array( 'stoppages' ), array() ) as $x ) {
			if ( is_array( $x ) && isset( $x['t_start'], $x['t_end'] ) ) {
				$stops[] = array( (float) $x['t_start'], (float) $x['t_end'] );
			}
		}
		$corners = array();
		foreach ( is_array( $M['corners'] ?? null ) ? $M['corners'] : array() as $at => $w ) {
			if ( in_array( $at, array( 'FL', 'FR', 'NR', 'NL' ), true ) && in_array( $w, array( 'red', 'blue' ), true ) ) {
				$corners[ $at ] = $w;
			}
		}
		$who = array();
		foreach ( array( 'red', 'blue' ) as $w ) {
			$team  = (string) self::get( $d, array( 'meta', $w, 'team' ), '' );
			$who[] = $names[ $w ] . ( '' !== $team ? ' (' . $team . ')' : '' );
		}
		$short = (string) self::get( $d, array( 'meta', 'bout_short' ), '' );
		$ring  = (float) ( $num( $M['ring_ft'] ?? null ) ?? 20 );
		$grid  = (float) ( $num( $M['grid_ft'] ?? null ) ?? 2 );
		return array(
			'ring'    => $ring > 5 ? $ring : 20,
			'grid'    => $grid >= 0.5 ? $grid : 2,
			'near'    => (float) ( $num( $M['accuracy_ft'] ?? null ) ?? 0.5 ),   // how exact the distance between the boxers is
			'corners' => (object) $corners,
			'side'    => self::t( 'main camera side' === ( $M['camera_side'] ?? '' ) ? 'main camera side' : 'main broadcast camera side' ),
			'title'   => '' !== $short ? $short : $b['title'],
			'event'   => $b['event'],
			'who'     => $who,
			'result'  => self::result_line( $d, $b, $names ),
			'stats'   => $stats,
			'zones'   => $zones ? $zones : null,
			'hidden'  => $pairs( self::get( $d, array( 'measures', 'referee', 'hidden' ) ) ),   // while one boxer hid the other from the referee
			'poses'   => self::poses( $d ) ? self::tags( $b, '/poses' ) : null,   // where the wireframes are fetched when asked for
			'stops'   => $stops,
			'rounds'  => $out,
		);
	}

	/** The wireframes of a bout ("poses" in its data), for the page to draw: the parts that add up, or null. */
	public static function poses( $d ) {
		$P = self::get( $d, array( 'poses' ) );
		if ( ! is_array( $P ) || ! isset( $P['size'][0], $P['size'][1], $P['rounds'] ) || ! is_array( $P['rounds'] ) || ! ( (int) $P['size'][0] > 0 && (int) $P['size'][1] > 0 ) ) {
			return null;
		}
		$out = array();
		foreach ( $P['rounds'] as $k => $r ) {
			$n = is_array( $r ) && isset( $r['t'] ) && is_array( $r['t'] ) ? count( $r['t'] ) : 0;
			if ( $n < 2 || ! preg_match( '/^\d{1,2}$/', (string) $k ) ) {
				continue;
			}
			$o = array( 't' => array_map( 'intval', array_values( $r['t'] ) ), 'cut' => array_values( array_filter( array_map( 'intval', (array) ( $r['cut'] ?? array() ) ), function ( $i ) use ( $n ) {
				return $i > 0 && $i < $n;
			} ) ) );
			foreach ( array( 'red', 'blue', 'ref' ) as $w ) {
				$p = $r[ $w ] ?? null;
				// 17 points of four characters for each moment the person was found
				if ( is_array( $p ) && isset( $p['on'], $p['xy'] ) && is_string( $p['on'] ) && is_string( $p['xy'] ) && strlen( $p['on'] ) === $n && strlen( $p['xy'] ) === 68 * substr_count( $p['on'], '1' ) && ! preg_match( '/[^A-Za-z0-9_-]/', $p['xy'] ) ) {
					$o[ $w ] = array( 'on' => $p['on'], 'xy' => $p['xy'] );
				}
			}
			$out[ (string) $k ] = $o;
		}
		return $out ? array( 'size' => array( (int) $P['size'][0], (int) $P['size'][1] ), 'rounds' => (object) $out ) : null;
	}

	/* ---- between rounds: what covers the animation's window. One panel for the break after each round (that round's
	        figures, red beside blue) and one after the last round (the whole bout). */

	private static function panels( $d, $rounds, $jv, $span ) {
		$P   = self::get( $d, array( 'punches' ), array() );
		$D   = self::get( $d, array( 'distance', 'punches' ), array() );
		$out = array();
		$row = function ( $label, $r, $b, $dec = 0, $unit = '' ) {
			if ( ! is_numeric( $r ) && ! is_numeric( $b ) ) {
				return null;
			}
			$show = function ( $v ) use ( $dec, $unit ) {
				return is_numeric( $v ) ? self::n( $v, $dec ) . ( $unit ? ' ' . $unit : '' ) : '–';
			};
			return array( 'label' => $label, 'r' => is_numeric( $r ) ? (float) $r : 0, 'b' => is_numeric( $b ) ? (float) $b : 0, 'rs' => $show( $r ), 'bs' => $show( $b ) );
		};
		$T    = self::get( $d, array( 'measures', 'movement' ), array() );
		$rows = function ( $red, $blue, $dr, $db, $whole, $mr, $mb ) use ( $row ) {
			$g = function ( $a, $k ) {
				return is_array( $a ) && isset( $a[ $k ] ) ? $a[ $k ] : null;
			};
			return array_values( array_filter( array(
				$row( self::t( 'Punches counted' ), $g( $red, 'punches' ), $g( $blue, 'punches' ) ),
				$row( $whole ? self::t( 'Estimate for the whole time' ) : self::t( 'Estimate for the whole round' ), $g( $red, 'est_punches' ), $g( $blue, 'est_punches' ) ),
				$row( self::t( 'Punches per minute' ), $g( $red, 'punches_per_minute' ), $g( $blue, 'punches_per_minute' ) ),
				$row( self::t( 'Single punches' ), $g( $red, 'singles' ), $g( $blue, 'singles' ) ),
				$row( self::t( 'Combinations' ), $g( $red, 'combinations' ), $g( $blue, 'combinations' ) ),
				$row( self::t( 'Longest combination' ), $g( $red, 'longest_combination' ), $g( $blue, 'longest_combination' ) ),
				$row( self::t( 'Usual punch distance' ), self::get( $dr, array( 'percentiles_ft', 2 ) ), self::get( $db, array( 'percentiles_ft', 2 ) ), 1, self::t( 'ft' ) ),
				$row( self::t( 'Distance travelled' ), $g( $mr, 'metres' ), $g( $mb, 'metres' ), 0, 'm' ),
			) ) );
		};
		$n = count( $rounds );
		foreach ( $rounds as $i => $r ) {
			$k    = (string) $r['round'];
			$list = $rows( self::get( $P, array( 'red', 'rounds', $k ) ), self::get( $P, array( 'blue', 'rounds', $k ) ), self::get( $D, array( 'red', 'rounds', $k ) ), self::get( $D, array( 'blue', 'rounds', $k ) ), false, self::get( $T, array( 'red', 'rounds', $k ) ), self::get( $T, array( 'blue', 'rounds', $k ) ) );
			if ( $i < $n - 1 && $list ) {
				$cards = array();
				foreach ( $jv ? $jv['ref'] : array() as $x ) {
					if ( isset( $x[ $i + 1 ] ) ) {
						$cards[] = $x[ $i + 1 ]['red'] . '–' . $x[ $i + 1 ]['blue'];
					}
				}
				$out[] = array( 'from' => $r['end'], 'to' => $rounds[ $i + 1 ]['start'], 'title' => self::t( 'Round {n}', array( 'n' => $r['round'] ) ), 'rows' => $list, 'note' => $cards ? self::t( 'Judges this round: {s}', array( 's' => implode( ' · ', $cards ) ) ) : '' );
			}
		}
		if ( $n ) {
			$list = $rows( self::get( $P, array( 'red', 'bout' ) ), self::get( $P, array( 'blue', 'bout' ) ), self::get( $D, array( 'red', 'bout' ) ), self::get( $D, array( 'blue', 'bout' ) ), true, self::get( $T, array( 'red', 'bout' ) ), self::get( $T, array( 'blue', 'bout' ) ) );
			if ( $list ) {
				$cards = array();
				foreach ( $jv ? BCAR_Judging::totals( $jv ) : array() as $x ) {
					$cards[] = $x['red'] . '–' . $x['blue'];
				}
				$out[] = array( 'from' => $rounds[ $n - 1 ]['end'], 'to' => $span ? $span[1] + 3600 : 1e9, 'title' => self::t( 'Whole bout' ), 'rows' => $list, 'note' => $cards ? self::t( 'Judges’ totals: {s}', array( 's' => implode( ' · ', $cards ) ) ) : '' );
			}
		}
		return $out;
	}

	/* ---- the judges' scores, from Judging practice */

	private static function scores( $v, $names ) {
		$head = array( '' );
		foreach ( $v['rounds'] as $i => $unused ) {
			$head[] = self::t( 'R{n}', array( 'n' => $i + 1 ) );
		}
		$head[] = self::t( 'Total' );
		$tot    = BCAR_Judging::totals( $v );
		$rows   = array();
		$for    = array( 'red' => 0, 'blue' => 0 );
		foreach ( $v['ref'] as $p => $rs ) {
			$r = array( esc_html( self::t( 'Judge {n}', array( 'n' => $p ) ) ) );
			foreach ( $v['rounds'] as $i => $unused ) {
				$r[] = isset( $rs[ $i + 1 ] ) ? esc_html( $rs[ $i + 1 ]['red'] . '–' . $rs[ $i + 1 ]['blue'] ) : '–';
			}
			$r[]    = '<strong>' . esc_html( $tot[ $p ]['red'] . '–' . $tot[ $p ]['blue'] ) . '</strong>';
			$rows[] = $r;
			if ( $tot[ $p ]['red'] !== $tot[ $p ]['blue'] ) {
				++$for[ $tot[ $p ]['red'] > $tot[ $p ]['blue'] ? 'red' : 'blue' ];
			}
		}
		if ( ! $rows ) {
			return '';
		}
		$h    = self::table( $head, $rows, 'bcar-scores' );
		$note = self::t( 'Each score is red – blue: {red} – {blue}.', array( 'red' => $names['red'], 'blue' => $names['blue'] ) ) . ' ' . self::t( 'Cards for {red}: {r}. Cards for {blue}: {b}.', array( 'red' => $names['red'], 'blue' => $names['blue'], 'r' => $for['red'], 'b' => $for['blue'] ) );
		if ( $v['warnings'] ) {
			$w = array();
			foreach ( $v['warnings'] as $x ) {
				$w[] = self::t( 'round {n}, {who}', array( 'n' => $x['round'], 'who' => $names[ $x['corner'] ] ) );
			}
			$note .= ' ' . self::t( 'Warning with a point off: {list}. The totals include it.', array( 'list' => implode( '; ', $w ) ) );
		}
		$h .= '<p class="bcar-small">' . esc_html( $note . ' ' . self::t( 'From Judging practice.' ) ) . '</p>';
		return self::section( 'scores', self::t( 'Judges’ scores' ), $h );
	}

	private static function result_line( $d, $b, $names ) {
		$dec = (string) self::get( $d, array( 'officials', 'result', 'decision' ), $b['result'] );
		$win = (string) self::get( $d, array( 'officials', 'result', 'winner' ), '' );
		if ( '' === $dec ) {
			return '';
		}
		// "Win on points 5:0": the words that are known are put in the page's language, the score stays
		if ( preg_match( '/^(win on points)\b(.*)$/i', $dec, $m ) ) {
			$dec = self::t( ucfirst( strtolower( $m[1] ) ) ) . $m[2];
		}
		$low = lcfirst( $dec );
		return isset( $names[ $win ] ) ? self::t( 'Result: {n}, {d}', array( 'n' => $names[ $win ], 'd' => $low ) ) : self::t( 'Result: {d}', array( 'd' => $dec ) );
	}

	private static function section( $id, $title, $inner ) {
		return '<section class="bcar-sec bcu-card" id="bcar-' . $id . '"><h2>' . esc_html( $title ) . '</h2>' . $inner . '</section>';
	}

	private static function table( $head, $rows, $class = '' ) {
		$h = '<div class="bcar-scroll"><table class="bcar-table' . ( $class ? ' ' . $class : '' ) . '"><thead><tr>';
		foreach ( $head as $i => $c ) {
			$h .= '<th scope="col"' . ( $i ? ' class="bcar-num"' : '' ) . '>' . esc_html( $c ) . '</th>';
		}
		$h .= '</tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$h .= '<tr>';
			foreach ( $r as $i => $c ) {
				$h .= $i ? '<td class="bcar-num">' . $c . '</td>' : '<th scope="row">' . $c . '</th>';
			}
			$h .= '</tr>';
		}
		return $h . '</tbody></table></div>';
	}

	/* ---- punches: one table for each boxer, a column for each round and one for the bout */

	private static function punches( $d, $names, $rounds ) {
		$P = self::get( $d, array( 'punches' ) );
		if ( ! is_array( $P ) ) {
			return '';
		}
		$h = '<div class="bcar-two">';
		foreach ( array( 'red', 'blue' ) as $side ) {
			$cols = array();
			$head = array( '' );
			foreach ( $rounds as $r ) {
				$x = self::get( $P, array( $side, 'rounds', (string) $r['round'] ) );
				if ( is_array( $x ) ) {
					$cols[] = $x;
					$head[] = self::t( 'R{n}', array( 'n' => $r['round'] ) );
				}
			}
			$bout = self::get( $P, array( $side, 'bout' ) );
			if ( is_array( $bout ) ) {
				$cols[] = $bout;
				$head[] = self::t( 'Bout' );
			}
			if ( ! $cols ) {
				continue;
			}
			$line = function ( $label, $fn ) use ( $cols ) {
				$r = array( esc_html( $label ) );
				foreach ( $cols as $c ) {
					$r[] = esc_html( (string) $fn( $c ) );
				}
				return $r;
			};
			$int  = function ( $k ) {
				return function ( $c ) use ( $k ) {
					return isset( $c[ $k ] ) && is_numeric( $c[ $k ] ) ? (string) (int) $c[ $k ] : '–';
				};
			};
			$rows = array(
				$line( self::t( 'Punches counted' ), $int( 'punches' ) ),
				$line( self::t( 'Estimate for the whole time' ), $int( 'est_punches' ) ),
				$line( self::t( 'Arms in clear view' ), function ( $c ) {
					return self::pct( $c['clear_view_share'] ?? null );
				} ),
				$line( self::t( 'Punches per minute' ), function ( $c ) {
					return self::n( $c['punches_per_minute'] ?? null, 0 );
				} ),
				$line( self::t( 'Single punches' ), $int( 'singles' ) ),
				$line( self::t( 'Combinations' ), $int( 'combinations' ) ),
				$line( self::t( 'Punches in combinations' ), $int( 'punches_in_combinations' ) ),
				$line( self::t( 'Longest combination' ), $int( 'longest_combination' ) ),
				$line( self::t( 'Combinations of 2 / 3 / 4 or more' ), function ( $c ) {
					$s = isset( $c['combination_sizes'] ) && is_array( $c['combination_sizes'] ) ? $c['combination_sizes'] : array();
					$m = 0;
					foreach ( $s as $k => $v ) {
						$m += (int) $k >= 4 ? (int) $v : 0;
					}
					return (int) ( $s['2'] ?? 0 ) . '/' . (int) ( $s['3'] ?? 0 ) . '/' . $m;
				} ),
				$line( self::t( 'Seconds between attacks, on average' ), function ( $c ) {
					return self::n( $c['avg_time_between_sets_s'] ?? null );
				} ),
			);
			$h   .= '<div><h3 class="bcar-who bcar-who-' . $side . '">' . esc_html( $names[ $side ] ) . '</h3>' . self::table( $head, $rows ) . '</div>';
		}
		$h .= '</div><p class="bcar-small">' . esc_html( self::t( 'Punches are counted while the camera shows the arms clearly. The estimate scales that count to the whole round. An attack is a single punch or a combination.' ) ) . '</p>';
		return self::section( 'punches', self::t( 'Punches' ), $h );
	}

	/* ---- distance between the boxers */

	private static function mid( $q ) {
		return is_array( $q ) && isset( $q[1], $q[2], $q[3] ) ? self::ft( $q[2] ) . ' (' . self::n( $q[1] ) . '–' . self::n( $q[3] ) . ')' : '–';
	}

	private static function distance( $d, $names, $rounds ) {
		$D = self::get( $d, array( 'distance' ) );
		if ( ! is_array( $D ) ) {
			return '';
		}
		$head = array( '', self::t( 'Distance between the boxers' ), self::t( 'When {n} punched', array( 'n' => $names['red'] ) ), self::t( 'When {n} punched', array( 'n' => $names['blue'] ) ) );
		$rows = array();
		$one  = function ( $label, $time, $red, $blue ) {
			return array( esc_html( $label ), esc_html( self::mid( self::get( $time, array( 'percentiles_ft' ) ) ) ), esc_html( self::mid( self::get( $red, array( 'percentiles_ft' ) ) ) ), esc_html( self::mid( self::get( $blue, array( 'percentiles_ft' ) ) ) ) );
		};
		foreach ( $rounds as $r ) {
			$k      = (string) $r['round'];
			$rows[] = $one( self::t( 'Round {n}', array( 'n' => $r['round'] ) ), self::get( $D, array( 'time', 'rounds', $k ) ), self::get( $D, array( 'punches', 'red', 'rounds', $k ) ), self::get( $D, array( 'punches', 'blue', 'rounds', $k ) ) );
		}
		$rows[] = $one( self::t( 'Bout' ), self::get( $D, array( 'time', 'bout' ) ), self::get( $D, array( 'punches', 'red', 'bout' ) ), self::get( $D, array( 'punches', 'blue', 'bout' ) ) );
		$h      = self::table( $head, $rows );
		$share  = self::get( $D, array( 'time', 'bout', 'share_measured' ) );
		$h     .= '<p class="bcar-small">' . esc_html( self::t( 'Centre of one boxer to centre of the other: the usual value, and in brackets the range it stayed in for the middle half of the time.' ) . ( is_numeric( $share ) ? ' ' . self::t( 'Measured for {p} of the round time.', array( 'p' => self::pct( $share ) ) ) : '' ) ) . '</p>';

		// punches per minute at each distance
		$bands = self::get( $D, array( 'punch_rate', 'red', 'bands_ft' ) );
		if ( is_array( $bands ) ) {
			$rows = array();
			$cell = function ( $side, $i ) use ( $D ) {
				$x = self::get( $D, array( 'punch_rate', $side, 'rate_by_band', $i ) );
				if ( ! is_array( $x ) || ! isset( $x['per_minute'] ) ) {
					return '–';
				}
				$s = self::n( $x['per_minute'], 0 ) . ' (' . self::n( $x['low'] ?? null, 0 ) . '–' . self::n( $x['high'] ?? null, 0 ) . ')';
				return esc_html( $s ) . ( ! empty( $x['thin'] ) ? ' <span class="bcar-thin" title="' . esc_attr( self::t( 'Little time at this distance: a rough value' ) ) . '">*</span>' : '' );
			};
			$thin = false;
			foreach ( $bands as $i => $band ) {
				$sec = max( (float) self::get( $D, array( 'punch_rate', 'red', 'seconds_by_band', $i ), 0 ), (float) self::get( $D, array( 'punch_rate', 'blue', 'seconds_by_band', $i ), 0 ) );
				if ( $sec < 1 ) {
					continue;
				}
				$a      = $cell( 'red', $i );
				$b      = $cell( 'blue', $i );
				$thin   = $thin || false !== strpos( $a . $b, 'bcar-thin' );
				$rows[] = array( esc_html( str_replace( '-', '–', (string) $band ) . ' ' . self::t( 'ft' ) ), esc_html( self::n( $sec, 0 ) . ' s' ), $a, $b );
			}
			if ( $rows ) {
				$h .= '<h3>' . esc_html( self::t( 'Punches per minute at each distance' ) ) . '</h3>';
				$h .= self::table( array( self::t( 'Distance' ), self::t( 'Time there' ), $names['red'], $names['blue'] ), $rows );
				$h .= '<p class="bcar-small">' . esc_html( self::t( 'In brackets: the range the true rate most likely lies in.' ) . ( $thin ? ' ' . self::t( '* little time at this distance: a rough value.' ) : '' ) ) . '</p>';
			}
		}
		return self::section( 'distance', self::t( 'Distance' ), $h );
	}

	/* ---- movement: how far each boxer travelled. The referee's own is with the referee */

	/** The column headings of a table with the rounds and the bout, and a maker of its lines: $fn gets a round's figures. */
	private static function by_round( $rounds, $set ) {
		$head = array( '' );
		$cols = array();
		foreach ( $rounds as $r ) {
			$head[] = self::t( 'R{n}', array( 'n' => $r['round'] ) );
			$cols[] = self::get( $set, array( 'rounds', (string) $r['round'] ), array() );
		}
		$head[] = self::t( 'Bout' );
		$cols[] = self::get( $set, array( 'bout' ), array() );
		return array( $head, $cols );
	}

	private static function line( $label, $cols, $fn ) {
		$r = array( esc_html( $label ) );
		foreach ( $cols as $c ) {
			$r[] = esc_html( (string) $fn( $c ) );
		}
		return $r;
	}

	private static function unit( $k, $dec, $unit ) {
		return function ( $c ) use ( $k, $dec, $unit ) {
			$v = self::get( $c, $k );
			return is_numeric( $v ) ? self::n( $v, $dec ) . ( '' !== $unit ? ' ' . $unit : '' ) : '–';
		};
	}

	/** Pictures per second of the bout video, for the buttons that move one picture: 30 when the analysis didn't say. */
	private static function fps( $d ) {
		$v = self::get( $d, array( 'measures', 'video_fps' ) );
		return is_numeric( $v ) && $v >= 10 && $v <= 120 ? (float) $v : 30.0;
	}

	private static function travelled( $d, $names, $rounds ) {
		$M = self::get( $d, array( 'measures', 'movement' ) );
		if ( ! is_array( $M ) || ! isset( $M['red'], $M['blue'] ) ) {
			return '';
		}
		$S     = self::get( $d, array( 'measures', 'steps' ) );
		$S     = is_array( $S ) && isset( $S['red'], $S['blue'] ) ? $S : null;
		$tens  = function ( $k ) {   // an estimate: to the nearest ten
			return function ( $c ) use ( $k ) {
				$v = self::get( $c, $k );
				return is_numeric( $v ) ? self::n( 10 * round( $v / 10 ), 0 ) : '–';
			};
		};
		$known = $gaps = 0;
		foreach ( $S ? array( 'red', 'blue' ) : array() as $side ) {
			foreach ( $rounds as $r ) {
				is_numeric( self::get( $S[ $side ], array( 'rounds', (string) $r['round'], 'est_count' ) ) ) ? $known++ : $gaps++;
			}
		}
		$h     = '<div class="bcar-two">';
		foreach ( array( 'red', 'blue' ) as $side ) {
			list( $head, $cols ) = self::by_round( $rounds, $M[ $side ] );
			$steps = array();
			if ( $known ) {
				list( , $sc ) = self::by_round( $rounds, $S[ $side ] );
				$steps = array(
					self::line( self::t( 'Steps (estimate)' ), $sc, $tens( 'est_count' ) ),
					self::line( self::t( 'Steps toward the opponent' ), $sc, $tens( 'est_toward' ) ),
					self::line( self::t( 'Steps away from the opponent' ), $sc, $tens( 'est_away' ) ),
				);
			}
			$h .= '<div><h3 class="bcar-who bcar-who-' . $side . '">' . esc_html( $names[ $side ] ) . '</h3>' . self::table( $head, array_merge( array(
				self::line( self::t( 'Distance travelled' ), $cols, self::unit( 'metres', 0, 'm' ) ),
				self::line( self::t( 'Metres per minute' ), $cols, self::unit( 'per_minute', 0, '' ) ),
				self::line( self::t( 'Metres for each punch thrown' ), $cols, self::unit( 'per_punch', 1, '' ) ),
			), $steps ) ) . '</div>';
		}
		$h .= '</div><p class="bcar-small">' . esc_html( self::t( 'Measured from the boxers’ places on the canvas and scaled up for the moments the camera lost them. Small errors in those places add some distance, more so in a low-quality video, so compare boxers of the same bout rather than of different events. Metres for each punch uses the estimated number of punches, so it is as rough as that estimate.' ) ) . '</p>';
		if ( $S && $known ) {
			$h .= '<p class="bcar-small">' . esc_html( self::t( 'A step is one foot coming to rest at least a foot (30 cm) from where it was. Smaller steps are not counted, and quick or hidden ones can be missed. The steps that are neither toward nor away went sideways. Trust the balance of toward and away more than the totals.' ) ) . '</p>';
		}
		if ( $S && $gaps ) {
			$h .= '<p class="bcar-small bcar-steps-poor">' . esc_html( self::t( $known ? 'Where a dash stands for the steps, the video did not show the feet clearly enough to count them.' : 'This video does not show the feet clearly enough to count steps.' ) ) . '</p>';
		}
		return self::section( 'movement', self::t( 'Movement' ), $h );
	}

	/** What the referee could see, and how far the referee moved: for the people who tag the referee too. */
	private static function sight( $d, $rounds ) {
		$R = self::get( $d, array( 'measures', 'referee' ) );
		$M = self::get( $d, array( 'measures', 'movement', 'ref' ) );
		if ( ! is_array( $R ) || ! is_array( $M ) ) {
			return '';
		}
		list( $head, $cols ) = self::by_round( $rounds, $R );
		list( , $move )      = self::by_round( $rounds, $M );
		$q    = function ( $k ) {
			return function ( $c ) use ( $k ) {
				$v = self::get( $c, $k );
				return is_array( $v ) && isset( $v[1] ) ? self::ft( $v[1] ) : '–';
			};
		};
		$rows = array(
			self::line( self::t( 'Crossed the line through both boxers' ), $cols, function ( $c ) {
				$x = self::get( $c, 'crossings' );
				return is_array( $x ) ? (string) array_sum( array_map( 'intval', $x ) ) : '–';
			} ),
			self::line( self::t( 'Times one boxer hid the other' ), $cols, self::unit( 'hidden_times', 0, '' ) ),
			self::line( self::t( 'Share of the time' ), $cols, function ( $c ) {
				return self::pct( self::get( $c, 'hidden_share' ) );
			} ),
			self::line( self::t( 'Usual distance to the red boxer' ), $cols, $q( 'to_red_ft' ) ),
			self::line( self::t( 'Usual distance to the blue boxer' ), $cols, $q( 'to_blue_ft' ) ),
			self::line( self::t( 'Distance travelled' ), $move, self::unit( 'metres', 0, 'm' ) ),
			self::line( self::t( 'Metres per minute' ), $move, self::unit( 'per_minute', 0, '' ) ),
		);
		$h    = '<h3>' . esc_html( self::t( 'View and movement' ) ) . '</h3>' . self::table( $head, $rows, 'bcar-sightings' );
		$at   = '';
		foreach ( (array) self::get( $R, 'crossings', array() ) as $c ) {
			if ( is_array( $c ) && isset( $c['t'] ) && is_numeric( $c['t'] ) ) {
				$at .= ' <button type="button" class="bcar-at" data-t="' . esc_attr( (string) max( 0, $c['t'] - 2 ) ) . '">' . esc_html( self::t( 'R{n}', array( 'n' => (int) ( $c['round'] ?? 0 ) ) ) . ' ' . self::clock( $c['clock'] ?? 0 ) ) . '</button>';
			}
		}
		$h   .= $at ? '<p class="bcar-crossings">' . esc_html( self::t( 'Play the crossings:' ) ) . $at . '</p>' : '';
		$sec  = self::get( $R, array( 'bout', 'seconds_measured' ) );
		$all  = array_sum( array_map( function ( $r ) {
			return $r['end'] - $r['start'];
		}, $rounds ) );
		foreach ( (array) self::get( $d, array( 'stoppages' ), array() ) as $x ) {
			$all -= is_array( $x ) && isset( $x['t_start'], $x['t_end'] ) ? $x['t_end'] - $x['t_start'] : 0;
		}
		$h   .= '<p class="bcar-small">' . esc_html( self::t( 'The referee crosses the line when they end up on the other side of it, whether they moved or the boxers turned. One boxer hides the other while standing in the referee’s line of sight. Boxers in a clinch, and moments when the camera did not show all three, are left out, so the true numbers are higher.' ) . ( is_numeric( $sec ) && $all > 0 ? ' ' . self::t( 'All three were measured for {p} of the round time.', array( 'p' => self::pct( min( 1, $sec / $all ) ) ) ) : '' ) ) . '</p>';
		return $h;
	}

	/* ---- referee */

	private static function referee( $d, $names, $rounds ) {
		$R = self::get( $d, array( 'referee' ) );
		if ( ! is_array( $R ) ) {
			return '';
		}
		$list = array_values( array_filter( (array) self::get( $R, array( 'interventions' ), array() ), 'is_array' ) );
		$by   = (array) self::get( $R, array( 'summary', 'by_target' ), array() );
		$h    = '<p>' . esc_html( self::t( 'The referee stepped in {n} times: {r} at {red}, {b} at {blue}, {o} at both.', array( 'n' => count( $list ), 'r' => (int) ( $by['red'] ?? 0 ), 'b' => (int) ( $by['blue'] ?? 0 ), 'o' => (int) ( $by['both'] ?? 0 ), 'red' => $names['red'], 'blue' => $names['blue'] ) ) );
		$mid  = self::get( $R, array( 'distance', 'bout', 'to_midpoint_ft' ) );
		if ( is_array( $mid ) && isset( $mid[2] ) ) {
			$h .= ' ' . esc_html( self::t( 'Usual distance from the referee to the point between the boxers: {d}.', array( 'd' => self::ft( $mid[2] ) ) ) );
		}
		$h .= '</p>';
		$h .= self::sight( $d, $rounds );
		if ( $list ) {
			$h   .= self::get( $d, array( 'measures', 'referee' ) ) ? '<h3>' . esc_html( self::t( 'Step-ins' ) ) . '</h3>' : '';
			$rows = array();
			$who  = array( 'red' => $names['red'], 'blue' => $names['blue'], 'both' => self::t( 'Both boxers' ) );
			foreach ( $list as $i ) {
				$t      = (float) ( $i['t_start'] ?? 0 );
				$rows[] = array(
					'<button type="button" class="bcar-at" data-t="' . esc_attr( (string) max( 0, $t - 3 ) ) . '">' . esc_html( self::clock( $t ) ) . '</button>',
					esc_html( self::t( 'R{n}', array( 'n' => (int) ( $i['round'] ?? 0 ) ) ) . ( isset( $i['clock'] ) && is_numeric( $i['clock'] ) ? ' · ' . self::clock( $i['clock'] ) : '' ) ),
					esc_html( $who[ $i['directed_at'] ?? '' ] ?? '–' ),
					esc_html( self::t( (string) ( $i['kind'] ?? '' ) ) ),
					esc_html( (string) ( $i['note'] ?? '' ) ),
				);
			}
			$h .= self::table( array( self::t( 'Video time' ), self::t( 'Round and clock' ), self::t( 'Directed at' ), self::t( 'What' ), self::t( 'Note' ) ), $rows, 'bcar-left' );
			$h .= '<p class="bcar-small">' . esc_html( self::t( 'Press a time to play from three seconds before it. Step-ins filmed in close-up can be missing.' ) ) . '</p>';
		}
		return self::section( 'referee', self::t( 'Referee' ), $h );
	}

	/* ------------------------------------------------ manage: the shell that assets/manage.js fills */

	public static function manage( $list ) {
		$h  = '<div class="bcar bcar-manage"><p class="bcu-crumbs"><a href="' . esc_url( $list ) . '" data-bcu="up">' . esc_html( self::t( 'Athlete review' ) ) . '</a><span class="bcu-sep">›</span><span aria-current="page">' . esc_html( self::t( 'Manage' ) ) . '</span></p>';
		$h .= '<h1 class="bcu-title" data-bcu="title">' . esc_html( self::t( 'Manage Athlete review' ) ) . '</h1>';
		$h .= '<div id="bcar-manage"><p>' . esc_html( self::t( 'Loading…' ) ) . '</p></div></div>';
		return $h;
	}
}
