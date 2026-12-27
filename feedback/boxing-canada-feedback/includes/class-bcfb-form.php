<?php
/**
 * What a form is, and its rules: which questions exist, which sections a person sees, which answers are valid, and what
 * is still missing in French. Pure PHP: no database, no WordPress beyond text cleaning (tests/feedback_logic_test.php).
 *
 * A form (map): { sections: [ { id, title, about, next, items: [ item ] } ], mt: [keys translated by machine], copied: { key: English } }
 *   next: '' the next section, 'submit' the end of the form, or the id of a later section.
 * An item: { id, kind, text, help, required, ... }. Every text has its French beside it: text_fr, help_fr ...
 *   one, many, drop   options [ { id, text, to } ], other (people may write their own), shuffle; many: pick_min, pick_max
 *   scale             min (0 or 1), max (2 to 10), low, high (the words at both ends);  rating: max, icon
 *   grid, gridmany    rows [ { id, text } ], options (the columns), one_each (each column only once)
 *   short, para       check { type, a, b, msg };  date: with_time, with_year;  time: duration
 *   file              max_files, types
 *   note, image, video  nothing to answer
 * Answers: { item id: value }: text, an option id, a list of them, a number, { row: option } ... ; '_other' is the person's
 * own answer, with its words under "item id~other".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCFB_Form {

	const KINDS   = array( 'short', 'para', 'one', 'many', 'drop', 'scale', 'rating', 'grid', 'gridmany', 'date', 'time', 'file', 'note', 'image', 'video' );
	const SILENT  = array( 'note', 'image', 'video' );
	const CHOICES = array( 'one', 'many', 'drop', 'grid', 'gridmany' );
	const CHECKS  = array( '', 'number', 'whole', 'email', 'url', 'length', 'contains', 'lacks', 'pattern' );
	const ICONS   = array( 'star', 'heart', 'thumb' );
	const MEASURES = array( 'overall', 'value', 'content', 'communication', 'people', 'organization', 'venue', 'safety', 'ease', 'support', 'recommend' );
	const FILES   = array(
		'picture'  => array( 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'heic' => 'image/heic' ),
		'document' => array( 'pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'ppt' => 'application/vnd.ms-powerpoint', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'txt' => 'text/plain' ),
		'video'    => array( 'mp4' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm' ),
	);

	/* ------------------------------------------------ small pieces */

	private static function get( $a, $k, $d = '' ) {
		return is_array( $a ) && isset( $a[ $k ] ) ? $a[ $k ] : $d;
	}

	private static function rows( $a, $k ) {
		return array_values( array_filter( (array) self::get( $a, $k, array() ), 'is_array' ) );
	}

	public static function id( $v ) {
		return is_string( $v ) && preg_match( '/^[A-Za-z0-9-]{1,40}$/', $v ) ? $v : '';
	}

	public static function text( $v, $long = false, $max = 0 ) {
		$v = is_scalar( $v ) ? (string) $v : '';
		return mb_substr( $long ? sanitize_textarea_field( $v ) : sanitize_text_field( $v ), 0, $max ? $max : ( $long ? 10000 : 1000 ) );
	}

	private static function both( &$out, $in, $k, $long = false ) {
		$out[ $k ]         = self::text( self::get( $in, $k ), $long );
		$out[ $k . '_fr' ] = self::text( self::get( $in, $k . '_fr' ), $long );
	}

	private static function int( $v, $min, $max ) {
		return max( $min, min( $max, (int) ( is_scalar( $v ) ? $v : 0 ) ) );
	}

	private static function labels( $in, $k, $with_to = false ) {
		$out = array();
		foreach ( array_slice( self::rows( $in, $k ), 0, 200 ) as $o ) {
			$id = self::id( self::get( $o, 'id' ) );
			if ( '' === $id || isset( $out[ $id ] ) ) {
				continue;
			}
			$x = array( 'id' => $id );
			self::both( $x, $o, 'text' );
			if ( $with_to ) {
				$to      = self::get( $o, 'to' );
				$x['to'] = 'submit' === $to ? $to : self::id( $to );
			}
			$out[ $id ] = $x;
		}
		return array_values( $out );
	}

	/** YouTube or Vimeo address => the address to show in a frame, or ''. */
	public static function video_embed( $url ) {
		$url = is_string( $url ) ? trim( $url ) : '';
		if ( preg_match( '~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)|youtu\.be/|youtube-nocookie\.com/embed/)([\w-]{11})~', $url, $m ) ) {
			return 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?rel=0';
		}
		if ( preg_match( '~^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d+)(?:/([a-f0-9]+)|\?h=([a-f0-9]+))?~', $url, $m ) ) {
			$h = ! empty( $m[2] ) ? $m[2] : ( ! empty( $m[3] ) ? $m[3] : '' );
			return 'https://player.vimeo.com/video/' . $m[1] . ( $h ? '?h=' . $h : '' );
		}
		return '';
	}

	/* ------------------------------------------------ the form with only what is allowed in it, whatever was sent */

	public static function clean( $map ) {
		$secs = array();
		$seen = array();
		foreach ( array_slice( self::rows( $map, 'sections' ), 0, 60 ) as $s ) {
			$id = self::id( self::get( $s, 'id' ) );
			if ( '' === $id || isset( $secs[ $id ] ) || 'submit' === $id ) {
				continue;
			}
			$c = array( 'id' => $id );
			self::both( $c, $s, 'title' );
			self::both( $c, $s, 'about', true );
			$next       = self::get( $s, 'next' );
			$c['next']  = 'submit' === $next ? $next : self::id( $next );
			$c['items'] = array();
			foreach ( array_slice( self::rows( $s, 'items' ), 0, 200 ) as $i ) {
				$i = self::clean_item( $i );
				if ( $i && ! isset( $seen[ $i['id'] ] ) ) {
					$seen[ $i['id'] ] = true;
					$c['items'][]     = $i;
				}
			}
			$secs[ $id ] = $c;
		}
		$secs = array_values( $secs );
		// a path only leads forward, so nobody can go round in circles
		$at = array_flip( array_column( $secs, 'id' ) );
		foreach ( $secs as $n => &$s ) {
			$ok = function ( $to ) use ( $at, $n ) {
				return 'submit' === $to || ( isset( $at[ $to ] ) && $at[ $to ] > $n ) ? $to : '';
			};
			$s['next'] = $ok( $s['next'] );
			foreach ( $s['items'] as &$i ) {
				if ( in_array( $i['kind'], array( 'one', 'drop' ), true ) ) {
					foreach ( $i['options'] as &$o ) {
						$o['to'] = $ok( $o['to'] );
					}
					unset( $o );
				}
			}
			unset( $i );
		}
		unset( $s );
		$mt = array();
		foreach ( array_slice( (array) self::get( $map, 'mt', array() ), 0, 5000 ) as $k ) {
			if ( is_string( $k ) && preg_match( '/^[\w|-]{1,130}$/', $k ) ) {
				$mt[ $k ] = true;
			}
		}
		$copied = array();
		foreach ( array_slice( (array) self::get( $map, 'copied', array() ), 0, 5000, true ) as $k => $v ) {
			if ( preg_match( '/^[\w|-]{1,130}$/', (string) $k ) && is_string( $v ) && '' !== $v ) {
				$copied[ $k ] = self::text( $v, true );
			}
		}
		return array( 'sections' => $secs, 'mt' => array_map( 'strval', array_keys( $mt ) ), 'copied' => $copied );
	}

	private static function clean_item( $i ) {
		$id   = self::id( self::get( $i, 'id' ) );
		$kind = self::get( $i, 'kind' );
		if ( '' === $id || ! in_array( $kind, self::KINDS, true ) ) {
			return null;
		}
		$c = array( 'id' => $id, 'kind' => $kind );
		self::both( $c, $i, 'text', true );
		self::both( $c, $i, 'help', true );
		if ( 'image' === $kind ) {
			$f         = self::get( $i, 'file' );
			$c['file'] = is_string( $f ) && preg_match( '/^[a-f0-9]{32}\.(jpg|png|webp|gif)$/', $f ) ? $f : '';
			return $c;
		}
		if ( 'video' === $kind ) {
			$c['url']    = self::text( self::get( $i, 'url' ), false, 500 );
			$c['url_fr'] = self::text( self::get( $i, 'url_fr' ), false, 500 );
			return $c;
		}
		if ( 'note' === $kind ) {
			return $c;
		}
		$c['required'] = ! empty( $i['required'] );
		$m             = self::get( $i, 'measure' );
		$c['measure']  = in_array( $kind, array( 'scale', 'rating' ), true ) && in_array( $m, self::MEASURES, true ) ? $m : '';
		switch ( $kind ) {
			case 'short':
			case 'para':
				$k          = self::rows( array( 'x' => array( self::get( $i, 'check', array() ) ) ), 'x' );
				$k          = $k ? $k[0] : array();
				$t          = self::get( $k, 'type' );
				$c['check'] = array( 'type' => in_array( $t, self::CHECKS, true ) ? $t : '', 'a' => self::text( self::get( $k, 'a' ), false, 300 ), 'b' => self::text( self::get( $k, 'b' ), false, 300 ) );
				self::both( $c['check'], $k, 'msg' );
				break;
			case 'one':
			case 'drop':
			case 'many':
				$c['options'] = self::labels( $i, 'options', 'many' !== $kind );
				$c['other']   = 'drop' !== $kind && ! empty( $i['other'] );
				$c['shuffle'] = ! empty( $i['shuffle'] );
				if ( 'many' === $kind ) {
					$c['pick_min'] = self::int( self::get( $i, 'pick_min', 0 ), 0, 200 );
					$c['pick_max'] = self::int( self::get( $i, 'pick_max', 0 ), 0, 200 );
				}
				break;
			case 'scale':
				$c['min'] = self::int( self::get( $i, 'min', 1 ), 0, 1 );
				$c['max'] = self::int( self::get( $i, 'max', 5 ), 2, 10 );
				self::both( $c, $i, 'low' );
				self::both( $c, $i, 'high' );
				break;
			case 'rating':
				$c['min']  = 1;
				$c['max']  = self::int( self::get( $i, 'max', 5 ), 3, 10 );
				$icon      = self::get( $i, 'icon' );
				$c['icon'] = in_array( $icon, self::ICONS, true ) ? $icon : 'star';
				break;
			case 'grid':
			case 'gridmany':
				$c['rows']     = self::labels( $i, 'rows' );
				$c['options']  = self::labels( $i, 'options' );
				$c['one_each'] = ! empty( $i['one_each'] );
				break;
			case 'date':
				$c['with_time'] = ! empty( $i['with_time'] );
				$c['with_year'] = ! isset( $i['with_year'] ) || ! empty( $i['with_year'] );
				break;
			case 'time':
				$c['duration'] = ! empty( $i['duration'] );
				break;
			case 'file':
				$c['max_files'] = self::int( self::get( $i, 'max_files', 1 ), 1, 10 );
				$c['types']     = array_values( array_intersect( array_keys( self::FILES ), (array) self::get( $i, 'types', array() ) ) );
				break;
		}
		return $c;
	}

	/** What a person filling in the form gets. */
	public static function public_map( $map ) {
		$s = self::get( $map, 'sections', array() );
		foreach ( $s as &$x ) {
			foreach ( $x['items'] as &$i ) {
				unset( $i['measure'] );
				if ( 'video' === $i['kind'] ) {
					$i['embed']    = self::video_embed( $i['url'] );
					$i['embed_fr'] = self::video_embed( $i['url_fr'] );
				}
			}
			unset( $i );
		}
		unset( $x );
		return array( 'sections' => $s );
	}

	/** Every question of the form by its id. */
	public static function items( $map ) {
		$out = array();
		foreach ( self::get( $map, 'sections', array() ) as $s ) {
			foreach ( $s['items'] as $i ) {
				if ( ! in_array( $i['kind'], self::SILENT, true ) ) {
					$out[ $i['id'] ] = $i;
				}
			}
		}
		return $out;
	}

	/* ------------------------------------------------ before it can be published */

	/** What has to be finished first: [ { item, section, text } ] with English texts the browser translates. */
	public static function problems( $map, $settings ) {
		$out = array();
		$n   = 0;
		$bad = function ( $text, $item = '', $section = '' ) use ( &$out ) {
			$out[] = array( 'text' => $text, 'item' => $item, 'section' => $section );
		};
		foreach ( $map['sections'] as $s ) {
			foreach ( $s['items'] as $i ) {
				$silent = in_array( $i['kind'], self::SILENT, true );
				$n     += $silent ? 0 : 1;
				if ( '' === $i['text'] && 'image' !== $i['kind'] && 'video' !== $i['kind'] ) {
					$bad( 'Write the question.', $i['id'], $s['id'] );
				}
				if ( 'image' === $i['kind'] && '' === $i['file'] ) {
					$bad( 'Add the picture, or delete this part.', $i['id'], $s['id'] );
				}
				if ( 'video' === $i['kind'] && ( '' === self::video_embed( $i['url'] ) || ( '' !== $i['url_fr'] && '' === self::video_embed( $i['url_fr'] ) ) ) ) {
					$bad( 'Add a YouTube or Vimeo link.', $i['id'], $s['id'] );
				}
				if ( in_array( $i['kind'], self::CHOICES, true ) ) {
					$grid = isset( $i['rows'] );
					if ( count( $i['options'] ) + ( empty( $i['other'] ) ? 0 : 1 ) < ( $grid ? 2 : 1 ) || in_array( '', array_column( $i['options'], 'text' ), true ) ) {
						$bad( $grid ? 'Fill in the columns (at least two).' : 'Fill in the answers.', $i['id'], $s['id'] );
					}
					if ( $grid && ( ! $i['rows'] || in_array( '', array_column( $i['rows'], 'text' ), true ) ) ) {
						$bad( 'Fill in the rows.', $i['id'], $s['id'] );
					}
					if ( $grid && $i['one_each'] && $i['required'] && 'grid' === $i['kind'] && count( $i['rows'] ) > count( $i['options'] ) ) {
						$bad( 'There are more rows than columns, so nobody could answer with each column used only once.', $i['id'], $s['id'] );
					}
					if ( 'many' === $i['kind'] && $i['pick_max'] && $i['pick_max'] < $i['pick_min'] ) {
						$bad( 'The highest number of choices is below the lowest.', $i['id'], $s['id'] );
					}
				}
				if ( isset( $i['check'] ) && 'pattern' === $i['check']['type'] && ( '' === $i['check']['a'] || false === @preg_match( self::pattern( $i['check']['a'] ), '' ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$bad( 'This pattern is not a valid regular expression.', $i['id'], $s['id'] );
				}
				if ( 'file' === $i['kind'] && 'anyone' === $settings['who'] ) {
					$bad( 'A question that takes files needs a form for signed-in or invited people only (Settings).', $i['id'], $s['id'] );
				}
			}
		}
		if ( ! $n ) {
			$bad( 'Add at least one question.' );
		}
		return $out;
	}

	/** Every text with its French: [ [ key, English, French ] ]. The keys are the same in assets/french.js. */
	public static function texts( $map, $settings ) {
		$out = array();
		$add = function ( $key, $o, $k ) use ( &$out ) {
			$out[] = array( $key, (string) ( $o[ $k ] ?? '' ), (string) ( $o[ $k . '_fr' ] ?? '' ) );
		};
		foreach ( array( 'title', 'about', 'thanks', 'mail_subject', 'mail_body' ) as $k ) {
			$add( 'f|' . $k, $settings, $k );
		}
		foreach ( $map['sections'] as $s ) {
			$add( $s['id'] . '|title', $s, 'title' );
			$add( $s['id'] . '|about', $s, 'about' );
			foreach ( $s['items'] as $i ) {
				foreach ( array( 'text', 'help', 'low', 'high' ) as $k ) {
					$add( $i['id'] . '|' . $k, $i, $k );
				}
				foreach ( $i['options'] ?? array() as $o ) {
					$add( $i['id'] . '|o|' . $o['id'], $o, 'text' );
				}
				foreach ( $i['rows'] ?? array() as $o ) {
					$add( $i['id'] . '|r|' . $o['id'], $o, 'text' );
				}
				if ( isset( $i['check'] ) ) {
					$add( $i['id'] . '|msg', $i['check'], 'msg' );
				}
			}
		}
		return $out;
	}

	/** Keys of the texts that have no French yet, or only the English that was copied there to be translated. */
	public static function french( $map, $settings ) {
		$out = array();
		foreach ( self::texts( $map, $settings ) as $t ) {
			if ( '' !== $t[1] && ( '' === $t[2] || ( isset( $map['copied'][ $t[0] ] ) && $map['copied'][ $t[0] ] === $t[2] ) ) ) {
				$out[] = $t[0];
			}
		}
		return $out;
	}

	/** Can the answers to these two forms of a question be added together? The kind and the scale have to be the same. */
	public static function adds_up( $a, $b ) {
		$pick = array( 'one', 'drop' );
		$kind = $a['kind'] === $b['kind'] || ( in_array( $a['kind'], $pick, true ) && in_array( $b['kind'], $pick, true ) );
		return $kind && ( $a['min'] ?? 0 ) === ( $b['min'] ?? 0 ) && ( ! isset( $b['min'] ) || $a['max'] === $b['max'] );
	}

	/**
	 * A question whose kind or scale changed after people answered it is a new question: its answers can't be added to the
	 * old ones. Gives such questions a new id. $new_id makes one.
	 */
	public static function renew( $map, $before, $new_id ) {
		$old = self::items( $before );
		foreach ( $map['sections'] as &$s ) {
			foreach ( $s['items'] as &$i ) {
				$o = $old[ $i['id'] ] ?? null;
				if ( $o && ! self::adds_up( $o, $i ) ) {
					$was     = $i['id'];
					$i['id'] = $new_id();
					foreach ( $map['mt'] as &$k ) {
						$k = 0 === strpos( $k, $was . '|' ) ? $i['id'] . substr( $k, strlen( $was ) ) : $k;
					}
					unset( $k );
				}
			}
			unset( $i );
		}
		unset( $s );
		return $map;
	}

	/* ------------------------------------------------ answering */

	/** The sections a person with these answers goes through, as positions in the form. The same rules are in assets/fill.js. */
	public static function path( $map, $answers ) {
		$secs = $map['sections'];
		$at   = array_flip( array_column( $secs, 'id' ) );
		$out  = array();
		$n    = 0;
		while ( isset( $secs[ $n ] ) ) {
			$out[] = $n;
			$to    = $secs[ $n ]['next'];
			foreach ( $secs[ $n ]['items'] as $i ) {
				if ( in_array( $i['kind'], array( 'one', 'drop' ), true ) && isset( $answers[ $i['id'] ] ) ) {
					foreach ( $i['options'] as $o ) {
						if ( $o['id'] === $answers[ $i['id'] ] && '' !== $o['to'] ) {
							$to = $o['to'];
						}
					}
				}
			}
			if ( 'submit' === $to ) {
				break;
			}
			$n = '' !== $to && isset( $at[ $to ] ) && $at[ $to ] > $n ? $at[ $to ] : $n + 1;
		}
		return $out;
	}

	/** What was sent => [ the answers to keep, { item id: what is wrong } ]. Only sections on the person's path count. */
	public static function answers( $map, $raw ) {
		$raw  = is_array( $raw ) ? $raw : array();
		$keep = array();
		$bad  = array();
		foreach ( self::path( $map, $raw ) as $n ) {
			foreach ( $map['sections'][ $n ]['items'] as $i ) {
				if ( in_array( $i['kind'], self::SILENT, true ) ) {
					continue;
				}
				list( $v, $other, $why ) = self::answer( $i, $raw[ $i['id'] ] ?? null, $raw[ $i['id'] . '~other' ] ?? '' );
				if ( $why ) {
					$bad[ $i['id'] ] = $why;
				} elseif ( null !== $v ) {
					$keep[ $i['id'] ] = $v;
					if ( '' !== $other ) {
						$keep[ $i['id'] . '~other' ] = $other;
					}
				}
			}
		}
		return array( $keep, $bad );
	}

	const NEEDED = 'This question needs an answer.';
	const WRONG  = 'This answer can’t be used. Choose it again.';

	/** [ value or null, own words, what is wrong or '' ] for one question. */
	private static function answer( $i, $v, $other ) {
		$no   = array( null, '', $i['required'] ? self::NEEDED : '' );
		$ids  = array_column( $i['options'] ?? array(), 'id' );
		switch ( $i['kind'] ) {
			case 'short':
			case 'para':
				$v = self::text( $v, 'para' === $i['kind'], 'para' === $i['kind'] ? 20000 : 1000 );
				return '' === $v ? $no : array( $v, '', self::check( $i['check'], $v ) );
			case 'one':
			case 'drop':
			case 'many':
				$other = self::text( $other, false, 500 );
				$list  = array_values( array_unique( array_filter( is_array( $v ) ? $v : array( $v ), 'is_string' ) ) );
				$list  = array_values( array_diff( $list, array( '' ) ) );
				if ( ! $list ) {
					return $no;
				}
				if ( array_diff( $list, $ids, empty( $i['other'] ) ? array() : array( '_other' ) ) || ( 'many' !== $i['kind'] && count( $list ) > 1 ) ) {
					return array( null, '', self::WRONG );
				}
				$own = in_array( '_other', $list, true );
				if ( $own && '' === $other ) {
					return array( null, '', 'Write your own answer beside “Other”.' );
				}
				if ( 'many' !== $i['kind'] ) {
					return array( $list[0], $own ? $other : '', '' );
				}
				if ( count( $list ) < $i['pick_min'] ) {
					return array( null, '', 'Choose more answers.' );
				}
				if ( $i['pick_max'] && count( $list ) > $i['pick_max'] ) {
					return array( null, '', 'Choose fewer answers.' );
				}
				return array( $list, $own ? $other : '', '' );
			case 'scale':
			case 'rating':
				if ( ! is_numeric( $v ) ) {
					return $no;
				}
				$v = (int) $v;
				return $v < $i['min'] || $v > $i['max'] ? array( null, '', self::WRONG ) : array( $v, '', '' );
			case 'grid':
			case 'gridmany':
				$out  = array();
				$used = array();
				foreach ( $i['rows'] as $r ) {
					$x = is_array( $v ) ? ( $v[ $r['id'] ] ?? null ) : null;
					$x = array_values( array_unique( array_filter( is_array( $x ) ? $x : array( $x ), 'is_string' ) ) );
					$x = array_values( array_diff( $x, array( '' ) ) );
					if ( array_diff( $x, $ids ) || ( 'grid' === $i['kind'] && count( $x ) > 1 ) ) {
						return array( null, '', self::WRONG );
					}
					if ( $x ) {
						$out[ $r['id'] ] = 'grid' === $i['kind'] ? $x[0] : $x;
						$used            = array_merge( $used, $x );
					} elseif ( $i['required'] ) {
						return array( null, '', 'Every row needs an answer.' );
					}
				}
				if ( $i['one_each'] && count( $used ) !== count( array_unique( $used ) ) ) {
					return array( null, '', 'Use each column only once.' );
				}
				return $out ? array( $out, '', '' ) : $no;
			case 'date':
				$v = is_string( $v ) ? $v : '';
				if ( '' === $v ) {
					return $no;
				}
				$re = $i['with_year'] ? '/^(\d{4})-(\d\d)-(\d\d)' : '/^()(\d\d)-(\d\d)';
				$ok = preg_match( $re . ( $i['with_time'] ? 'T([01]\d|2[0-3]):[0-5]\d$/' : '$/' ), $v, $m ) && checkdate( (int) $m[2], (int) $m[3], $i['with_year'] ? max( 1, (int) $m[1] ) : 2024 );
				return $ok ? array( $v, '', '' ) : array( null, '', 'Fill in the whole date.' );
			case 'time':
				$v = is_string( $v ) ? $v : '';
				if ( '' === $v ) {
					return $no;
				}
				return preg_match( $i['duration'] ? '/^\d{1,3}:[0-5]\d:[0-5]\d$/' : '/^([01]\d|2[0-3]):[0-5]\d$/', $v ) ? array( $v, '', '' ) : array( null, '', 'Fill in the whole time.' );
			case 'file':
				$list = array();
				foreach ( is_array( $v ) ? $v : array() as $f ) {
					if ( is_array( $f ) && is_string( $f['file'] ?? null ) && preg_match( '/^[a-f0-9]{32}\.[a-z0-9]{2,4}$/', $f['file'] ) ) {
						$list[] = array( 'file' => $f['file'], 'name' => self::text( $f['name'] ?? '', false, 200 ) );
					}
				}
				if ( ! $list ) {
					return $no;
				}
				return count( $list ) > $i['max_files'] ? array( null, '', 'Choose fewer files.' ) : array( $list, '', '' );
		}
		return $no;
	}

	private static function pattern( $p ) {
		return '~' . str_replace( '~', '\~', $p ) . '~u';
	}

	/** '' when the text passes the question's own check. The question's own message is shown in place of these. */
	private static function check( $c, $v ) {
		$num = str_replace( array( ' ', ',' ), array( '', '.' ), $v );
		$out = function ( $n ) use ( $c ) {
			return ( '' !== $c['a'] && $n < (float) $c['a'] ) || ( '' !== $c['b'] && $n > (float) $c['b'] );
		};
		switch ( $c['type'] ) {
			case 'number':
				return ! is_numeric( $num ) ? 'Write a number.' : ( $out( (float) $num ) ? 'This number is too high or too low.' : '' );
			case 'whole':
				return ! preg_match( '/^-?\d{1,15}$/', $num ) ? 'Write a whole number.' : ( $out( (float) $num ) ? 'This number is too high or too low.' : '' );
			case 'email':
				return filter_var( $v, FILTER_VALIDATE_EMAIL ) ? '' : 'Write a complete email address.';
			case 'url':
				return preg_match( '~^https?://[^\s/]+\.[^\s]{2,}$~i', $v ) ? '' : 'Write a complete web address, starting with https://.';
			case 'length':
				return $out( mb_strlen( $v ) ) ? 'This answer is too short or too long.' : '';
			case 'contains':
				return '' === $c['a'] || false !== mb_stripos( $v, $c['a'] ) ? '' : 'This answer doesn’t have the expected form.';
			case 'lacks':
				return '' === $c['a'] || false === mb_stripos( $v, $c['a'] ) ? '' : 'This answer doesn’t have the expected form.';
			case 'pattern':
				return 0 === @preg_match( self::pattern( $c['a'] ), $v ) ? 'This answer doesn’t have the expected form.' : ''; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		return '';
	}

	/* ------------------------------------------------ all versions together, for the results */

	/** The questions of every published version, newest first: what was asked before stays readable. Each has 'gone' when it is no longer asked. */
	public static function merged( $maps ) {
		$out = array();
		foreach ( array_values( $maps ) as $n => $map ) {
			foreach ( self::items( $map ) as $id => $i ) {
				if ( ! isset( $out[ $id ] ) ) {
					$out[ $id ] = $i + array( 'gone' => $n > 0 );
					continue;
				}
				foreach ( array( 'options', 'rows' ) as $k ) {
					$have = array_column( $out[ $id ][ $k ] ?? array(), 'id' );
					foreach ( $i[ $k ] ?? array() as $o ) {
						if ( ! in_array( $o['id'], $have, true ) ) {
							$out[ $id ][ $k ][] = $o;
						}
					}
				}
				if ( ! empty( $i['other'] ) ) {
					$out[ $id ]['other'] = true;
				}
			}
		}
		return $out;
	}
}
