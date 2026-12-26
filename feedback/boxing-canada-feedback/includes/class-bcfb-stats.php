<?php
/**
 * Counting answers: the summary staff see, and the numbers behind a graph. Pure PHP (tests/feedback_logic_test.php).
 * Answers are counted by option, not by words, so English and French answers add up.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCFB_Stats {

	const TEXTS = 500;   // written answers shown per question
	const OTHER = array( 'en' => 'Other', 'fr' => 'Autre' );

	/** { item id: { n, counts, avg, rows, texts, files } } over responses [ { id, answers, at } ]. */
	public static function summary( $items, $responses ) {
		$out = array();
		foreach ( $items as $id => $i ) {
			$s   = array( 'n' => 0, 'counts' => array(), 'avg' => null, 'rows' => array(), 'texts' => array(), 'files' => array() );
			$sum = 0;
			foreach ( $responses as $r ) {
				if ( ! isset( $r['answers'][ $id ] ) ) {
					continue;
				}
				$v = $r['answers'][ $id ];
				++$s['n'];
				if ( isset( $i['rows'] ) ) {
					foreach ( (array) $v as $row => $x ) {
						foreach ( (array) $x as $o ) {
							$s['rows'][ $row ][ $o ] = ( $s['rows'][ $row ][ $o ] ?? 0 ) + 1;
						}
					}
				} elseif ( isset( $i['options'] ) || isset( $i['max'] ) ) {
					foreach ( (array) $v as $o ) {
						$s['counts'][ $o ] = ( $s['counts'][ $o ] ?? 0 ) + 1;
					}
					$sum += isset( $i['max'] ) ? (int) $v : 0;
					if ( isset( $r['answers'][ $id . '~other' ] ) && count( $s['texts'] ) < self::TEXTS ) {
						$s['texts'][] = $r['answers'][ $id . '~other' ];
					}
				} elseif ( 'file' === $i['kind'] ) {
					$s['files'] = array_merge( $s['files'], $v );
				} elseif ( count( $s['texts'] ) < self::TEXTS ) {
					$s['texts'][] = $v;
				}
			}
			$s['avg']    = isset( $i['max'] ) && $s['n'] ? round( $sum / $s['n'], 2 ) : null;
			$s['counts'] = (object) $s['counts'];
			$s['rows']   = (object) $s['rows'];
			$out[ $id ]  = $s;
		}
		return $out;
	}

	private static function label( $o ) {
		return array( 'en' => $o['text'], 'fr' => '' !== $o['text_fr'] ? $o['text_fr'] : $o['text'] );
	}

	private static function same( $t ) {
		return array( 'en' => (string) $t, 'fr' => (string) $t );
	}

	/** The choices of a question in order: [ key, label ]. */
	private static function choices( $i ) {
		$out = array();
		if ( isset( $i['max'] ) ) {
			for ( $n = $i['min']; $n <= $i['max']; $n++ ) {
				$out[] = array( $n, self::same( $n ) );
			}
			return $out;
		}
		foreach ( $i['options'] ?? array() as $o ) {
			$out[] = array( $o['id'], self::label( $o ) );
		}
		if ( ! empty( $i['other'] ) ) {
			$out[] = array( '_other', self::OTHER );
		}
		return $out;
	}

	/** Which kinds of graph fit a question. */
	public static function fits( $i ) {
		if ( ! $i ) {
			return array( 'count' );
		}
		if ( isset( $i['max'] ) ) {
			return array( 'score', 'bars', 'stack' );
		}
		if ( isset( $i['rows'] ) ) {
			return array( 'stack' );
		}
		return isset( $i['options'] ) ? array( 'bars', 'stack' ) : array( 'count' );
	}

	/**
	 * The numbers of a graph.
	 *
	 * @param string     $type      bars | stack | score | count
	 * @param array|null $item      The question (from BCFB_Form::merged), or null when only answers are counted.
	 * @param array      $responses [ { answers, about, at } ]
	 * @param string     $by        '' one group; 'about' what the form was about; 'month'; or the id of another question to split by.
	 * @param array      $items     Every question of the form.
	 * @param array      $subjects  { about: { en, fr } }
	 * @param int        $min       Fewer answers than this aren't shown: a graph, or a group in it.
	 * @return array { type, unit, n, few, left_out, min, max, low, high, cols: [label], rows: [ { label, n, value, parts } ] }
	 */
	public static function graph( $type, $item, $responses, $by, $items, $subjects, $min ) {
		$fits = self::fits( $item );
		$type = in_array( $type, $fits, true ) ? $type : $fits[0];
		$out  = array( 'type' => $type, 'unit' => 'count', 'n' => 0, 'few' => false, 'left_out' => 0, 'cols' => array(), 'rows' => array() );
		if ( $item ) {
			$id        = $item['id'];
			$responses = array_values( array_filter( $responses, function ( $r ) use ( $id ) { return isset( $r['answers'][ $id ] ); } ) );
		}
		$out['n'] = count( $responses );
		if ( $item && isset( $item['max'] ) ) {
			$out += array( 'min' => $item['min'], 'max' => $item['max'], 'low' => array( 'en' => $item['low'] ?? '', 'fr' => $item['low_fr'] ?? '' ), 'high' => array( 'en' => $item['high'] ?? '', 'fr' => $item['high_fr'] ?? '' ) );
		}
		if ( $out['n'] < $min ) {
			$out['few'] = true;
			$out['n']   = 0;   // how few is not told either
			return $out;
		}

		// the groups: [ key => [ label, responses ] ] in their natural order
		$groups = array();
		if ( '' === $by || ( $item && isset( $item['rows'] ) ) ) {
			$groups[] = array( null, $responses );
		} elseif ( 'month' === $by ) {
			foreach ( $responses as $r ) {
				$groups[ substr( $r['at'], 0, 7 ) ][] = $r;
			}
			ksort( $groups );
			$groups = array_map( function ( $k, $g ) { return array( self::same( $k ), $g ); }, array_keys( $groups ), $groups );
		} elseif ( 'about' === $by ) {
			$g = array();
			foreach ( $responses as $r ) {
				$g[ $r['about'] ][] = $r;
			}
			foreach ( $subjects as $k => $label ) {
				if ( isset( $g[ $k ] ) ) {
					$groups[] = array( $label, $g[ $k ] );
					unset( $g[ $k ] );
				}
			}
			foreach ( $g as $rest ) {
				$groups[] = array( array( 'en' => 'Not specified', 'fr' => 'Non précisé' ), $rest );
			}
		} elseif ( isset( $items[ $by ] ) ) {
			foreach ( self::choices( $items[ $by ] ) as $c ) {
				$in = array_values( array_filter( $responses, function ( $r ) use ( $by, $c ) { return isset( $r['answers'][ $by ] ) && in_array( $c[0], (array) $r['answers'][ $by ], true ); } ) );
				if ( $in ) {
					$groups[] = array( $c[1], $in );
				}
			}
		}

		if ( 'count' === $type ) {
			foreach ( $groups as $g ) {
				$out['rows'][] = array( 'label' => $g[0], 'n' => count( $g[1] ), 'value' => count( $g[1] ) );
			}
		} elseif ( 'score' === $type ) {
			$out['unit'] = 'score';
			foreach ( $groups as $g ) {
				$out['rows'][] = array( 'label' => $g[0], 'n' => count( $g[1] ), 'value' => round( array_sum( array_map( function ( $r ) use ( $id ) { return (int) $r['answers'][ $id ]; }, $g[1] ) ) / count( $g[1] ), 2 ) );
			}
		} elseif ( isset( $item['rows'] ) ) {
			$out['unit'] = 'percent';
			$choices     = self::choices( $item );
			$out['cols'] = array_column( $choices, 1 );
			foreach ( $item['rows'] as $row ) {
				$n     = 0;
				$parts = array_fill( 0, count( $choices ), 0 );
				foreach ( $responses as $r ) {
					$v  = (array) ( $r['answers'][ $id ][ $row['id'] ] ?? array() );
					$n += $v ? 1 : 0;
					foreach ( $choices as $k => $c ) {
						$parts[ $k ] += in_array( $c[0], $v, true ) ? 1 : 0;
					}
				}
				$out['rows'][] = array( 'label' => self::label( $row ), 'n' => $n, 'parts' => $parts );
			}
			$out['several'] = 'gridmany' === $item['kind'];
			$out['ordered'] = true;
			$out['by_row']  = true;
		} else {
			$out['unit']    = 'percent';
			$out['several'] = 'many' === $item['kind'];
			$out['ordered'] = isset( $item['max'] );   // steps of a scale, light to dark
			$choices        = self::choices( $item );
			$count          = function ( $list, $key ) use ( $id ) {
				$n = 0;
				foreach ( $list as $r ) {
					$n += in_array( $key, (array) $r['answers'][ $id ], true ) ? 1 : 0;
				}
				return $n;
			};
			if ( '' === $by && 'bars' === $type ) {
				foreach ( $choices as $c ) {
					$x             = $count( $responses, $c[0] );
					$out['rows'][] = array( 'label' => $c[1], 'n' => $x, 'value' => round( 100 * $x / $out['n'], 1 ) );
				}
				return $out;
			}
			$out['type'] = 'stack';
			$out['cols'] = array_column( $choices, 1 );
			foreach ( $groups as $g ) {
				$out['rows'][] = array( 'label' => $g[0], 'n' => count( $g[1] ), 'parts' => array_map( function ( $c ) use ( $count, $g ) { return $count( $g[1], $c[0] ); }, $choices ) );
			}
		}
		// a small group would show what single people answered
		$all         = count( $out['rows'] );
		$out['rows'] = array_values( array_filter( $out['rows'], function ( $r ) use ( $min ) { return $r['n'] >= $min; } ) );
		$out['left_out'] = $all - count( $out['rows'] );
		// one missing group could be worked out from the total: then the total is left out too
		if ( $out['left_out'] && $min > 1 && ! isset( $item['rows'] ) ) {
			$out['n'] = array_sum( array_column( $out['rows'], 'n' ) );
		}
		$out['few']  = ! $out['rows'];
		$out['time'] = 'month' === $by;
		return $out;
	}

	/** An average on any scale as a percentage of that scale, so that different forms can be compared. */
	public static function percent( $i, $avg ) {
		return round( 100 * ( $avg - $i['min'] ) / ( $i['max'] - $i['min'] ), 1 );
	}

	/** Averages of everything that measures the same thing: [ [ label, items, responses ] ] => a graph with one row each. */
	public static function compare( $measure, $sets, $min ) {
		$out = array( 'type' => 'score', 'unit' => 'percent', 'n' => 0, 'few' => false, 'left_out' => 0, 'min' => 0, 'max' => 100, 'cols' => array(), 'rows' => array() );
		foreach ( $sets as $s ) {
			$sum = 0;
			$who = 0;
			foreach ( $s[2] as $r ) {
				$x = array();
				foreach ( $s[1] as $id => $i ) {
					if ( ( $i['measure'] ?? '' ) === $measure && isset( $i['max'], $r['answers'][ $id ] ) ) {
						$x[] = self::percent( $i, $r['answers'][ $id ] );
					}
				}
				if ( $x ) {
					$sum += array_sum( $x ) / count( $x );
					++$who;
				}
			}
			if ( $who >= max( 1, $min ) ) {
				$out['rows'][] = array( 'label' => $s[0], 'n' => $who, 'value' => round( $sum / $who, 1 ) );
				$out['n']     += $who;
			} elseif ( $who ) {
				++$out['left_out'];
			}
		}
		$out['few'] = ! $out['rows'];
		return $out;
	}
}
