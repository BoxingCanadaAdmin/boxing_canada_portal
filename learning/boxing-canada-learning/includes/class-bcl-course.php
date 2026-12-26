<?php
/**
 * How a course works. No database here: everything takes the course's map and the learner's state as arrays.
 *
 * Map:   { start: setId, sets: [ { id, name, name_fr, items: [...], next: {...} } ], mt: [ keys of machine translations nobody checked yet ], files: [...],
 *          copied: { key: English put in a French field to be translated there; as long as it is unchanged, the French is missing } }
 * Files: { id, title, title_fr, about, about_fr, file, name, size (an upload) or link, the same four with _fr, same: one file serves both languages }
 * Items: { id, type: 'slide', file, file_fr, notes, notes_fr, same: one picture serves both languages,
 *          deck + n: the PowerPoint it came from and its place in it, texts: [ { en, fr } ] the words on it,
 *          auto: the French picture was drawn from those texts, fixed: has a chart or diagram whose words can't be changed }
 *        { id, type: 'video', url, url_fr, title, title_fr }
 *        { id, type: 'quiz', title, title_fr, pass, tries, must, counts, questions: [ ... ] }
 * Questions: { id, kind: one|many|short, text, text_fr, points, why, why_fr, options: [ { id, text, text_fr, ok } ], answers: [ ... ], answers_fr }
 * Next (what happens after the last item of a set):
 *        { type: 'finish' } | { type: 'set', to } | { type: 'choice', prompt, prompt_fr, options: [ { id, label, label_fr, to } ] }
 *        { type: 'score', min, pass, fail }    a destination is a set's id or 'finish'
 *
 * State: { path: [ setId, ... ], at, max, quiz: { "<visit>:<itemId>": { n, best, last, possible, passed, answers } } }
 *        A set can be visited twice (a review that leads back): each visit has its own quiz tries, the last one counts.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCL_Course {

	/** What can be attached to a course, and what the browser is told it is. Nothing here can run as part of the website. */
	const ATTACH = array(
		'pdf'  => 'application/pdf',
		'doc'  => 'application/msword',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'xls'  => 'application/vnd.ms-excel',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		'ppt'  => 'application/vnd.ms-powerpoint',
		'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
		'odt'  => 'application/vnd.oasis.opendocument.text',
		'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
		'odp'  => 'application/vnd.oasis.opendocument.presentation',
		'rtf'  => 'application/rtf',
		'txt'  => 'text/plain',
		'csv'  => 'text/csv',
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'gif'  => 'image/gif',
		'webp' => 'image/webp',
		'mp3'  => 'audio/mpeg',
		'm4a'  => 'audio/mp4',
		'wav'  => 'audio/wav',
		'mp4'  => 'video/mp4',
		'mov'  => 'video/quicktime',
		'zip'  => 'application/zip',
	);

	const MAX_VISITS = 200;

	/* ------------------------------------------------------------------ cleaning what the builder sends */

	private static function id( $v ) {
		$v = preg_replace( '/[^a-z0-9]/', '', strtolower( is_scalar( $v ) ? (string) $v : '' ) );
		return substr( $v, 0, 16 );
	}

	private static function text( $v, $long = false ) {
		// Kept as typed ("< 3 points" too): the browser only ever shows these as text, never as HTML
		$v = is_scalar( $v ) ? wp_check_invalid_utf8( (string) $v ) : '';
		$v = preg_replace( $long ? '/[\x00-\x08\x0B-\x1F\x7F]/' : '/[\x00-\x1F\x7F]+/', $long ? '' : ' ', $v );
		return trim( mb_substr( $v, 0, $long ? 10000 : 500 ) );
	}

	private static function get( $a, $k, $d = '' ) {
		return is_array( $a ) && isset( $a[ $k ] ) ? $a[ $k ] : $d;
	}

	private static function rows( $a, $k ) {
		$v = self::get( $a, $k, array() );
		return is_array( $v ) ? array_values( array_filter( $v, 'is_array' ) ) : array();
	}

	public static function file_name( $v ) {
		return is_string( $v ) && preg_match( '/^[a-f0-9]{32}\.(jpg|png)$/', $v ) ? $v : '';
	}

	/** The PowerPoint a slide came from, kept with the course's pictures. */
	public static function deck_name( $v ) {
		return is_string( $v ) && preg_match( '/^[a-f0-9]{32}\.pptx$/', $v ) ? $v : '';
	}

	/** A file attached to a course: its name on disk. */
	public static function attached_name( $v ) {
		return is_string( $v ) && preg_match( '/^f[a-f0-9]{32}\.([a-z0-9]{2,4})$/', $v, $m ) && isset( self::ATTACH[ $m[1] ] ) ? $v : '';
	}

	/** Only YouTube and Vimeo, turned into their player's address. */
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

	/** The map with only what is allowed in it, whatever was sent. */
	public static function clean( $map ) {
		$sets = array();
		foreach ( array_slice( self::rows( $map, 'sets' ), 0, 100 ) as $s ) {
			$id = self::id( self::get( $s, 'id' ) );
			if ( '' === $id || isset( $sets[ $id ] ) || 'finish' === $id ) {
				continue;
			}
			$items = array();
			foreach ( array_slice( self::rows( $s, 'items' ), 0, 500 ) as $i ) {
				$i = self::clean_item( $i );
				if ( $i && ! isset( $items[ $i['id'] ] ) ) {
					$items[ $i['id'] ] = $i;
				}
			}
			$sets[ $id ] = array(
				'id'      => $id,
				'name'    => self::text( self::get( $s, 'name' ) ),
				'name_fr' => self::text( self::get( $s, 'name_fr' ) ),
				'items'   => array_values( $items ),
				'next'    => self::clean_next( self::get( $s, 'next', array() ) ),
			);
		}
		$start = self::id( self::get( $map, 'start' ) );
		if ( ! isset( $sets[ $start ] ) ) {
			$start = $sets ? (string) array_keys( $sets )[0] : '';
		}
		$mt = array();
		foreach ( array_slice( (array) self::get( $map, 'mt', array() ), 0, 10000 ) as $k ) {
			if ( is_string( $k ) && preg_match( '/^[a-z0-9_|]{1,80}$/', $k ) ) {
				$mt[] = $k;
			}
		}
		$copied = array();
		foreach ( array_slice( (array) self::get( $map, 'copied', array() ), 0, 10000, true ) as $k => $v ) {
			if ( is_string( $k ) && preg_match( '/^[a-z0-9_|]{1,80}$/', $k ) && '' !== self::text( $v, true ) ) {
				$copied[ $k ] = self::text( $v, true );
			}
		}
		$files = array();
		foreach ( array_slice( self::rows( $map, 'files' ), 0, 100 ) as $f ) {
			$f = self::clean_attached( $f );
			if ( $f ) {
				$files[ $f['id'] ] = $f;
			}
		}
		return array( 'start' => $start, 'sets' => array_values( $sets ), 'mt' => array_values( array_unique( $mt ) ), 'files' => array_values( $files ), 'copied' => $copied );
	}

	private static function clean_attached( $f ) {
		$out = array( 'id' => self::id( self::get( $f, 'id' ) ), 'same' => (bool) self::get( $f, 'same', false ) );
		foreach ( array( '', '_fr' ) as $l ) {
			$file                 = self::attached_name( self::get( $f, 'file' . $l ) );
			$out[ 'title' . $l ]  = self::text( self::get( $f, 'title' . $l ) );
			$out[ 'about' . $l ]  = self::text( self::get( $f, 'about' . $l ), true );
			$out[ 'file' . $l ]   = $file;
			$out[ 'name' . $l ]   = $file ? self::text( self::get( $f, 'name' . $l ) ) : '';
			$out[ 'size' . $l ]   = $file ? max( 0, (int) self::get( $f, 'size' . $l, 0 ) ) : 0;
			$out[ 'link' . $l ]   = $file ? '' : esc_url_raw( self::text( self::get( $f, 'link' . $l ) ), array( 'http', 'https' ) );
		}
		return '' === $out['id'] ? null : $out;
	}

	/** The files attached to a course (a map from before version 0.3 has none). */
	public static function files( $map ) {
		return self::rows( $map, 'files' );
	}

	private static function clean_item( $i ) {
		$id   = self::id( self::get( $i, 'id' ) );
		$type = self::get( $i, 'type' );
		if ( '' === $id ) {
			return null;
		}
		if ( 'slide' === $type ) {
			$texts = array();
			foreach ( array_slice( self::rows( $i, 'texts' ), 0, 300 ) as $x ) {
				$x = array( 'en' => self::text( self::get( $x, 'en' ), true ), 'fr' => self::text( self::get( $x, 'fr' ), true ) );
				if ( '' !== $x['en'] ) {
					$texts[] = $x;
				}
			}
			return array(
				'id'       => $id,
				'type'     => 'slide',
				'file'     => self::file_name( self::get( $i, 'file' ) ),
				'file_fr'  => self::file_name( self::get( $i, 'file_fr' ) ),
				'notes'    => self::text( self::get( $i, 'notes' ), true ),
				'notes_fr' => self::text( self::get( $i, 'notes_fr' ), true ),
				'same'     => (bool) self::get( $i, 'same', false ),
				'auto'     => (bool) self::get( $i, 'auto', false ),
				'fixed'    => (bool) self::get( $i, 'fixed', false ),
				'deck'     => self::deck_name( self::get( $i, 'deck' ) ),
				'n'        => max( 0, (int) self::get( $i, 'n', 0 ) ),
				'texts'    => $texts,
			);
		}
		$out = array( 'id' => $id, 'type' => $type, 'title' => self::text( self::get( $i, 'title' ) ), 'title_fr' => self::text( self::get( $i, 'title_fr' ) ) );
		if ( 'video' === $type ) {
			foreach ( array( 'url', 'url_fr' ) as $k ) {
				$out[ $k ] = esc_url_raw( self::text( self::get( $i, $k ) ), array( 'http', 'https' ) );
			}
			return $out;
		}
		if ( 'quiz' !== $type ) {
			return null;
		}
		$out['pass']      = max( 0, min( 100, (int) self::get( $i, 'pass', 0 ) ) );
		$out['tries']     = max( 0, min( 50, (int) self::get( $i, 'tries', 0 ) ) );
		$out['must']      = (bool) self::get( $i, 'must', false ) && $out['pass'] > 0;
		$out['counts']    = (bool) self::get( $i, 'counts', true );
		$out['shuffle']   = (bool) self::get( $i, 'shuffle', false );   // answers in a random order
		$out['questions'] = array();
		foreach ( array_slice( self::rows( $i, 'questions' ), 0, 200 ) as $q ) {
			$kind = self::get( $q, 'kind' );
			$qid  = self::id( self::get( $q, 'id' ) );
			if ( '' === $qid || ! in_array( $kind, array( 'one', 'many', 'short' ), true ) ) {
				continue;
			}
			$cq = array(
				'id'      => $qid,
				'kind'    => $kind,
				'text'    => self::text( self::get( $q, 'text' ), true ),
				'text_fr' => self::text( self::get( $q, 'text_fr' ), true ),
				'why'     => self::text( self::get( $q, 'why' ), true ),
				'why_fr'  => self::text( self::get( $q, 'why_fr' ), true ),
				'points'  => max( 1, min( 100, (int) self::get( $q, 'points', 1 ) ) ),
			);
			if ( 'short' === $kind ) {
				foreach ( array( 'answers', 'answers_fr' ) as $k ) {
					$answers  = self::get( $q, $k, array() );
					$cq[ $k ] = array_values( array_filter( array_map( array( __CLASS__, 'text' ), is_array( $answers ) ? array_slice( $answers, 0, 30 ) : array() ), 'strlen' ) );
				}
			} else {
				$cq['options'] = array();
				$one           = false;
				foreach ( array_slice( self::rows( $q, 'options' ), 0, 20 ) as $o ) {
					$oid = self::id( self::get( $o, 'id' ) );
					if ( '' === $oid ) {
						continue;
					}
					$ok  = (bool) self::get( $o, 'ok', false ) && ! ( 'one' === $kind && $one );
					$one = $one || $ok;
					$cq['options'][] = array( 'id' => $oid, 'text' => self::text( self::get( $o, 'text' ) ), 'text_fr' => self::text( self::get( $o, 'text_fr' ) ), 'ok' => $ok );
				}
			}
			$out['questions'][] = $cq;
		}
		return $out;
	}

	private static function clean_next( $n ) {
		$type = self::get( $n, 'type' );
		if ( 'set' === $type ) {
			return array( 'type' => 'set', 'to' => self::id( self::get( $n, 'to' ) ) );
		}
		if ( 'score' === $type ) {
			return array( 'type' => 'score', 'min' => max( 1, min( 100, (int) self::get( $n, 'min', 70 ) ) ), 'pass' => self::id( self::get( $n, 'pass' ) ), 'fail' => self::id( self::get( $n, 'fail' ) ) );
		}
		if ( 'choice' === $type ) {
			$options = array();
			foreach ( array_slice( self::rows( $n, 'options' ), 0, 10 ) as $o ) {
				$options[] = array( 'id' => self::id( self::get( $o, 'id' ) ), 'label' => self::text( self::get( $o, 'label' ) ), 'label_fr' => self::text( self::get( $o, 'label_fr' ) ), 'to' => self::id( self::get( $o, 'to' ) ) );
			}
			return array( 'type' => 'choice', 'prompt' => self::text( self::get( $n, 'prompt' ), true ), 'prompt_fr' => self::text( self::get( $n, 'prompt_fr' ), true ), 'options' => $options );
		}
		return array( 'type' => 'finish' );
	}

	/** The destinations a set can lead to. */
	public static function destinations( $next ) {
		switch ( self::get( $next, 'type' ) ) {
			case 'set':
				return array( $next['to'] );
			case 'score':
				return array( $next['pass'], $next['fail'] );
			case 'choice':
				return array_column( $next['options'], 'to' );
		}
		return array( 'finish' );
	}

	/**
	 * What stops the course from being published. Each: { set, item, text, name } ; text is translated in the browser.
	 */
	public static function problems( $map ) {
		$out  = array();
		$sets = self::sets( $map );
		if ( ! $sets ) {
			return array( array( 'set' => '', 'item' => '', 'name' => '', 'text' => 'Add a slide set first.' ) );
		}
		$add = function ( $s, $text, $item = '' ) use ( &$out ) {
			$out[] = array( 'set' => $s['id'], 'item' => $item, 'name' => $s['name'], 'text' => $text );
		};
		foreach ( self::files( $map ) as $f ) {
			if ( '' === $f['title'] || '' === $f['file'] . $f['link'] ) {
				$out[] = array( 'set' => 'files', 'item' => '', 'name' => $f['title'], 'text' => 'An attached file needs a title, and an upload or a link.' );
			}
		}
		$to = array();
		foreach ( $sets as $id => $s ) {
			if ( ! $s['items'] ) {
				$add( $s, 'This slide set is empty.' );
			}
			$quiz = false;
			foreach ( $s['items'] as $i ) {
				if ( 'slide' === $i['type'] && '' === $i['file'] ) {
					$add( $s, 'A slide has no picture.', $i['id'] );
				} elseif ( 'video' === $i['type'] && ( ! self::video_embed( $i['url'] ) || ( '' !== ( $i['url_fr'] ?? '' ) && ! self::video_embed( $i['url_fr'] ) ) ) ) {
					$add( $s, 'A video needs a YouTube or Vimeo link.', $i['id'] );
				} elseif ( 'quiz' === $i['type'] ) {
					$quiz = true;
					if ( ! $i['questions'] ) {
						$add( $s, 'A quiz has no questions.', $i['id'] );
					}
					foreach ( $i['questions'] as $q ) {
						if ( '' === $q['text'] ) {
							$add( $s, 'A question has no text.', $i['id'] );
						}
						if ( 'short' === $q['kind'] ) {
							if ( ! $q['answers'] ) {
								$add( $s, 'A short-answer question needs at least one accepted answer.', $i['id'] );
							}
							continue;
						}
						if ( count( $q['options'] ) < 2 || in_array( '', array_column( $q['options'], 'text' ), true ) ) {
							$add( $s, 'A question needs at least two answers, all filled in.', $i['id'] );
						}
						if ( ! array_filter( array_column( $q['options'], 'ok' ) ) ) {
							$add( $s, 'A question has no correct answer marked.', $i['id'] );
						}
					}
				}
			}
			$dest = self::destinations( $s['next'] );
			foreach ( $dest as $d ) {
				if ( 'finish' !== $d && ! isset( $sets[ $d ] ) ) {
					$add( $s, 'Choose where to go after this slide set.' );
					break;
				}
			}
			if ( 'choice' === $s['next']['type'] ) {
				if ( count( $s['next']['options'] ) < 2 ) {
					$add( $s, 'A choice needs at least two paths.' );
				}
				if ( in_array( '', array_column( $s['next']['options'], 'label' ), true ) ) {
					$add( $s, 'A path has no button text.' );
				}
			}
			if ( 'score' === $s['next']['type'] && ! $quiz ) {
				$add( $s, 'A path based on the score needs a quiz in this slide set.' );
			}
			$to[ $id ] = $dest;
		}
		// every set a learner can reach must have a way to the finish
		$ends = array( 'finish' => true );
		do {
			$n = count( $ends );
			foreach ( $to as $id => $dest ) {
				if ( array_intersect_key( $ends, array_flip( array_map( 'strval', $dest ) ) ) ) {
					$ends[ $id ] = true;
				}
			}
		} while ( count( $ends ) > $n );
		foreach ( self::reachable( $map ) as $id ) {
			if ( ! isset( $ends[ $id ] ) ) {
				$add( $sets[ $id ], 'This path never reaches the end of the course.' );
			}
		}
		return $out;
	}

	/**
	 * What the French version still lacks; a course can't be published before this is empty. Same shape as problems().
	 * Texts nobody but the author sees (names of slide sets, speaker notes that aren't shown) don't hold it back.
	 */
	public static function french( $map, $settings ) {
		$out = array();
		$add = function ( $s, $item, $text ) use ( &$out ) {
			$out[] = array( 'set' => $s ? $s['id'] : '', 'item' => $item, 'name' => $s ? $s['name'] : '', 'text' => $text );
		};
		$copied = (array) self::get( $map, 'copied', array() );
		// a list of [ English, French, key ]: true when an English text has no French beside it, or only a copy of itself
		$lacks = function ( $pairs ) use ( $copied ) {
			foreach ( $pairs as $p ) {
				if ( '' !== (string) $p[0] && ( '' === (string) $p[1] || ( isset( $p[2], $copied[ $p[2] ] ) && $copied[ $p[2] ] === $p[1] ) ) ) {
					return true;
				}
			}
			return false;
		};
		if ( $lacks( array( array( $settings['title'], $settings['title_fr'] ), array( $settings['about'], $settings['about_fr'] ) ) ) ) {
			$add( null, '', 'The course’s name or description has no French.' );
		}
		foreach ( self::files( $map ) as $f ) {
			if ( $lacks( array( array( $f['title'], $f['title_fr'] ), array( $f['about'], $f['about_fr'] ), array( 'x', $f['same'] ? 'x' : $f['file_fr'] . $f['link_fr'] ) ) ) ) {
				$out[] = array( 'set' => 'files', 'item' => '', 'name' => $f['title'], 'text' => 'An attached file has no complete French version.' );
			}
		}
		foreach ( self::sets( $map ) as $s ) {
			foreach ( $s['items'] as $i ) {
				if ( 'slide' === $i['type'] ) {
					if ( '' === $i['file_fr'] && empty( $i['same'] ) ) {
						$add( $s, $i['id'], 'A slide has no French version.' );
					}
					if ( ! empty( $settings['show_notes'] ) && $lacks( array( array( $i['notes'], $i['notes_fr'] ) ) ) ) {
						$add( $s, $i['id'], 'Speaker notes that learners see have no French.' );
					}
					continue;
				}
				$pairs = array( array( $i['title'], $i['title_fr'], $i['id'] . '|title' ) );
				foreach ( 'quiz' === $i['type'] ? $i['questions'] : array() as $q ) {
					$k       = $i['id'] . '|' . $q['id'] . '|';
					$pairs[] = array( $q['text'], $q['text_fr'], $k . 'text' );
					$pairs[] = array( $q['why'], $q['why_fr'], $k . 'why' );
					foreach ( $q['options'] ?? array() as $o ) {
						$pairs[] = array( $o['text'], $o['text_fr'], $k . $o['id'] );
					}
					if ( 'short' === $q['kind'] && preg_match( '/\p{L}/u', implode( '', $q['answers'] ) ) ) {   // numbers are the same in French
						$pairs[] = array( 'x', implode( "\n", $q['answers_fr'] ?? array() ), $k . 'answers' );
					}
				}
				if ( $lacks( $pairs ) ) {
					$add( $s, $i['id'], 'quiz' === $i['type'] ? 'A quiz has texts without French.' : 'A video’s title has no French.' );
				}
			}
			$n = $s['next'];
			if ( 'choice' === $n['type'] ) {
				$pairs = array( array( $n['prompt'], $n['prompt_fr'] ) );
				foreach ( $n['options'] as $o ) {
					$pairs[] = array( $o['label'], $o['label_fr'] );
				}
				if ( $lacks( $pairs ) ) {
					$add( $s, '', 'The choice of paths has texts without French.' );
				}
			}
		}
		return $out;
	}

	/** Ids of the sets a learner can get to from the start. */
	public static function reachable( $map ) {
		$sets = self::sets( $map );
		$todo = array( $map['start'] );
		$seen = array();
		while ( $todo ) {
			$id = array_pop( $todo );
			if ( isset( $seen[ $id ] ) || ! isset( $sets[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$todo        = array_merge( $todo, self::destinations( $sets[ $id ]['next'] ) );
		}
		return array_map( 'strval', array_keys( $seen ) );
	}

	public static function sets( $map ) {
		$out = array();
		foreach ( self::rows( $map, 'sets' ) as $s ) {
			$out[ $s['id'] ] = $s;
		}
		return $out;
	}

	public static function item( $map, $set_id, $item_id ) {
		$sets = self::sets( $map );
		foreach ( isset( $sets[ $set_id ] ) ? $sets[ $set_id ]['items'] : array() as $i ) {
			if ( $i['id'] === $item_id ) {
				return $i;
			}
		}
		return null;
	}

	/* ------------------------------------------------------------------ grading */

	/** Small differences in a typed answer don't matter: capitals, accents, punctuation at the ends, spaces. */
	public static function normal( $s ) {
		$s = strtolower( remove_accents( str_replace( array( '’', '‘' ), "'", (string) $s ) ) );
		return trim( preg_replace( '/\s+/', ' ', $s ), " \t\n\r.,;:!?\"'()«»" );
	}

	/** @return array { earned, possible, right: { questionId: bool } } */
	public static function grade( $quiz, $answers ) {
		$answers = is_array( $answers ) ? $answers : array();
		$out     = array( 'earned' => 0, 'possible' => 0, 'right' => array() );
		foreach ( $quiz['questions'] as $q ) {
			$a = isset( $answers[ $q['id'] ] ) ? $answers[ $q['id'] ] : null;
			if ( 'short' === $q['kind'] ) {
				$a  = self::normal( is_scalar( $a ) ? $a : '' );
				$ok = '' !== $a && in_array( $a, array_map( array( __CLASS__, 'normal' ), array_merge( $q['answers'], $q['answers_fr'] ?? array() ) ), true );
			} else {
				$given = array_values( array_unique( array_map( 'strval', array_filter( (array) $a, 'is_scalar' ) ) ) );
				$right = array();
				foreach ( $q['options'] as $o ) {
					if ( $o['ok'] ) {
						$right[] = (string) $o['id'];
					}
				}
				sort( $given );
				sort( $right );
				$ok = $right && $given === $right;
			}
			$out['possible']         += $q['points'];
			$out['earned']           += $ok ? $q['points'] : 0;
			$out['right'][ $q['id'] ] = $ok;
		}
		return $out;
	}

	private static function pct( $earned, $possible ) {
		return $possible > 0 ? round( 100 * $earned / $possible, 1 ) : 100.0;
	}

	/** The answers given, cut to what the quiz asks (they are kept with the attempt). */
	public static function keep_answers( $quiz, $answers ) {
		$out = array();
		foreach ( $quiz['questions'] as $q ) {
			$a = is_array( $answers ) && isset( $answers[ $q['id'] ] ) ? $answers[ $q['id'] ] : null;
			if ( 'short' === $q['kind'] ) {
				$out[ $q['id'] ] = self::text( $a );
			} else {
				$out[ $q['id'] ] = array_values( array_intersect( array_column( $q['options'], 'id' ), array_map( 'strval', array_filter( (array) $a, 'is_scalar' ) ) ) );
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ a learner's run through the course */

	public static function begin( $map ) {
		return array( 'path' => array( $map['start'] ), 'at' => 0, 'max' => 0, 'quiz' => array() );
	}

	private static function set_now( $map, $state ) {
		$sets = self::sets( $map );
		return $sets[ end( $state['path'] ) ];
	}

	private static function visit( $state ) {
		return count( $state['path'] ) - 1;
	}

	private static function record( $state, $item_id ) {
		$k = self::visit( $state ) . ':' . $item_id;
		return isset( $state['quiz'][ $k ] ) ? $state['quiz'][ $k ] : null;
	}

	/** No more tries: it was passed, or they are used up. */
	private static function closed( $quiz, $rec ) {
		return $rec && ( $rec['passed'] || ( $quiz['tries'] && $rec['n'] >= $quiz['tries'] ) );
	}

	private static function may_leave( $quiz, $rec ) {
		return $rec && ( ! $quiz['must'] || $rec['passed'] );
	}

	/**
	 * Move to position $to in the current set (its number of items = past the last one).
	 * Returns the new state plus 'ended' when that finished the course, or an error text.
	 */
	public static function go( $map, $state, $to ) {
		$set = self::set_now( $map, $state );
		$n   = count( $set['items'] );
		$to  = max( 0, min( $n, (int) $to ) );
		if ( $to > $state['max'] + 1 ) {
			return 'Go through the slides in order.';
		}
		for ( $i = $state['at']; $i < $to; $i++ ) {
			$it = $set['items'][ $i ];
			if ( 'quiz' === $it['type'] && ! self::may_leave( $it, self::record( $state, $it['id'] ) ) ) {
				return 'Finish the quiz first.';
			}
		}
		$state['at']  = $to;
		$state['max'] = max( $state['max'], $to );
		if ( $to === $n ) {
			$next = $set['next'];
			if ( 'choice' !== $next['type'] ) {
				if ( 'score' === $next['type'] ) {
					$dest = self::visit_score( $set, $state ) >= $next['min'] ? $next['pass'] : $next['fail'];
				} else {
					$dest = 'set' === $next['type'] ? $next['to'] : 'finish';
				}
				return self::enter( $state, $dest );
			}
		}
		return $state;
	}

	public static function choose( $map, $state, $option ) {
		$set = self::set_now( $map, $state );
		if ( 'choice' !== $set['next']['type'] || $state['max'] < count( $set['items'] ) ) {
			return 'Go through the slides in order.';
		}
		foreach ( $set['next']['options'] as $o ) {
			if ( $o['id'] === $option ) {
				return self::enter( $state, $o['to'] );
			}
		}
		return 'Choose one of the paths.';
	}

	private static function enter( $state, $dest ) {
		if ( 'finish' === $dest || count( $state['path'] ) >= self::MAX_VISITS ) {
			$state['ended'] = true;
			return $state;
		}
		$state['path'][] = $dest;
		$state['at']     = 0;
		$state['max']    = 0;
		return $state;
	}

	/** The score, in percent, over the quizzes of the set just finished. */
	private static function visit_score( $set, $state ) {
		$e = 0;
		$p = 0;
		foreach ( $set['items'] as $i ) {
			$r = 'quiz' === $i['type'] ? self::record( $state, $i['id'] ) : null;
			if ( $r ) {
				$e += $r['best'];
				$p += $r['possible'];
			}
		}
		return self::pct( $e, $p );
	}

	/** Hand in a quiz. Returns the new state (plus 'ended' and 'failed' if a quiz that must be passed has no tries left), or an error text. */
	public static function answer( $map, $state, $item_id, $answers ) {
		$set  = self::set_now( $map, $state );
		$quiz = $state['at'] < count( $set['items'] ) ? $set['items'][ $state['at'] ] : null;
		if ( ! $quiz || 'quiz' !== $quiz['type'] || $quiz['id'] !== $item_id ) {
			return 'Go through the slides in order.';
		}
		$rec = self::record( $state, $item_id );
		if ( self::closed( $quiz, $rec ) ) {
			return 'This quiz is already finished.';
		}
		$g    = self::grade( $quiz, $answers );
		$rec  = array(
			'n'        => ( $rec ? $rec['n'] : 0 ) + 1,
			'best'     => max( $rec ? $rec['best'] : 0, $g['earned'] ),
			'last'     => $g['earned'],
			'possible' => $g['possible'],
			'passed'   => ( $rec && $rec['passed'] ) || self::pct( $g['earned'], $g['possible'] ) >= $quiz['pass'],
			'answers'  => self::keep_answers( $quiz, $answers ),
		);
		$state['quiz'][ self::visit( $state ) . ':' . $item_id ] = $rec;
		if ( $quiz['must'] && ! $rec['passed'] && self::closed( $quiz, $rec ) ) {
			$state['ended']  = true;
			$state['failed'] = true;
		}
		return $state;
	}

	/**
	 * The result over the path the learner took.
	 *
	 * @return array { score: percent or null when no quiz counted, passed: bool }
	 */
	public static function result( $map, $state, $pass_mark ) {
		$sets = self::sets( $map );
		$last = array();   // a quiz met twice counts once: the later visit
		foreach ( $state['path'] as $v => $set_id ) {
			foreach ( isset( $sets[ $set_id ] ) ? $sets[ $set_id ]['items'] : array() as $i ) {
				$k = $v . ':' . $i['id'];
				if ( 'quiz' === $i['type'] && $i['counts'] && isset( $state['quiz'][ $k ] ) ) {
					$last[ $set_id . ':' . $i['id'] ] = $state['quiz'][ $k ];
				}
			}
		}
		$score = $last ? self::pct( array_sum( array_column( $last, 'best' ) ), array_sum( array_column( $last, 'possible' ) ) ) : null;
		return array(
			'score'  => $score,
			'passed' => empty( $state['failed'] ) && ( null === $score || $score >= $pass_mark ),
		);
	}

	/* ------------------------------------------------------------------ what the browser may see */

	/** A quiz without its answers; with them ($solved) once it is over. */
	public static function public_quiz( $quiz, $solved ) {
		foreach ( $quiz['questions'] as &$q ) {
			if ( ! $solved ) {
				unset( $q['answers'], $q['answers_fr'], $q['why'], $q['why_fr'] );
				if ( isset( $q['options'] ) ) {
					foreach ( $q['options'] as &$o ) {
						unset( $o['ok'] );
					}
					unset( $o );
				}
			}
		}
		unset( $q );
		return $quiz;
	}

	/**
	 * The quiz with its answers in a random order, if it asks for that. The same $seed always gives the same order, so
	 * nothing moves when the page is loaded again. True/False stays as it is, and "All of the above" stays last.
	 */
	public static function mix( $quiz, $seed ) {
		if ( 'quiz' !== $quiz['type'] || empty( $quiz['shuffle'] ) ) {
			return $quiz;
		}
		foreach ( $quiz['questions'] as &$q ) {
			$o = $q['options'] ?? array();
			if ( ! $o || ( 2 === count( $o ) && array( 'true', 'false' ) === array_map( 'strtolower', array_column( $o, 'text' ) ) ) ) {
				continue;
			}
			$rank = array();
			foreach ( $o as $k => $x ) {
				$last       = preg_match( '/^(all|none|any|both|neither)\b.*\b(above|these|those|them)\b/i', $x['text'] ) || preg_match( '/^(toutes?|tous|aucune?)\b.*(ci-dessus|ces r(é|e)ponses|r(é|e)ponses pr(é|e)c(é|e)dentes)/iu', $x['text_fr'] );
				$rank[ $k ] = ( $last ? 'z' . sprintf( '%04d', $k ) : 'a' . md5( $seed . '|' . $quiz['id'] . '|' . $q['id'] . '|' . $x['id'] ) );
			}
			asort( $rank );
			$q['options'] = array_map(
				function ( $k ) use ( $o ) {
					return $o[ $k ];
				},
				array_keys( $rank )
			);
		}
		unset( $q );
		return $quiz;
	}

	public static function public_item( $i, $notes, $solved = false ) {
		if ( 'quiz' === $i['type'] ) {
			return self::public_quiz( $i, $solved );
		}
		if ( 'video' === $i['type'] ) {
			$i['embed']    = self::video_embed( $i['url'] );
			$i['embed_fr'] = self::video_embed( $i['url_fr'] ?? '' );
		}
		if ( 'slide' === $i['type'] ) {
			unset( $i['deck'], $i['n'], $i['texts'], $i['auto'], $i['same'], $i['fixed'] );   // only for making the course
			if ( ! $notes ) {
				unset( $i['notes'], $i['notes_fr'] );
			}
		}
		return $i;
	}

	/** The current set for the player: its items, the learner's quiz records, and the choice at the end if there is one. */
	public static function view( $map, $state, $notes, $seed = '' ) {
		$set   = self::set_now( $map, $state );
		$items = array();
		$recs  = array();
		foreach ( $set['items'] as $i ) {
			$solved = false;
			$try    = 0;
			if ( 'quiz' === $i['type'] ) {
				$rec = self::record( $state, $i['id'] );
				if ( $rec ) {
					$solved            = self::closed( $i, $rec );
					$try               = $rec['n'] - ( $solved ? 1 : 0 );   // a new order for each try; the results show the last one's
					$g                 = self::grade( $i, $rec['answers'] );
					$recs[ $i['id'] ] = array(
						'n'       => $rec['n'],
						'best'    => self::pct( $rec['best'], $rec['possible'] ),
						'last'    => self::pct( $rec['last'], $rec['possible'] ),
						'passed'  => $rec['passed'],
						'closed'  => $solved,
						'go'      => self::may_leave( $i, $rec ),
						'answers' => (object) $rec['answers'],
						'right'   => $solved ? (object) $g['right'] : null,
					);
				}
			}
			$items[] = self::mix( self::public_item( $i, $notes, $solved ), $seed . '|' . $try );
		}
		$choice = null;
		if ( 'choice' === $set['next']['type'] ) {
			$choice            = $set['next'];
			$choice['options'] = array_map(
				function ( $o ) {
					unset( $o['to'] );
					return $o;
				},
				$choice['options']
			);
		}
		return array(
			'set'    => array( 'name' => $set['name'], 'name_fr' => $set['name_fr'] ),
			'visit'  => self::visit( $state ),
			'items'  => $items,
			'quiz'   => (object) $recs,
			'choice' => $choice,
			'at'     => $state['at'],
			'max'    => $state['max'],
		);
	}
}
