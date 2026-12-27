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
	const COLOURS = 8;   // as many series as the graph has colours for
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
			return array( 'score', 'line', 'bars', 'stack' );
		}
		if ( isset( $i['rows'] ) ) {
			return array( 'stack' );
		}
		return isset( $i['options'] ) ? array( 'bars', 'stack' ) : array( 'count' );
	}

	/** Answers in groups, in their natural order: [ [ label, responses ] ]. $by as in graph(). */
	private static function groups( $responses, $by, $items, $subjects ) {
		if ( '' === $by ) {
			return array( array( null, $responses ) );
		}
		$groups = array();
		if ( 'month' === $by || 'year' === $by ) {
			foreach ( $responses as $r ) {
				$groups[ substr( $r['at'], 0, 'month' === $by ? 7 : 4 ) ][] = $r;
			}
			ksort( $groups );
			return array_map( function ( $k, $g ) { return array( self::same( $k ), $g ); }, array_keys( $groups ), $groups );
		}
		if ( 'about' === $by ) {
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
		return $groups;
	}

	/** Can two questions be in one graph? Averages of any scale can; shares only when the choices are the same. */
	public static function together( $a, $b, $type ) {
		if ( in_array( $type, array( 'score', 'line' ), true ) ) {
			return isset( $a['max'], $b['max'] );
		}
		$words = function ( $i ) { return array_map( function ( $c ) { return mb_strtolower( $c[1]['en'] ); }, self::choices( $i ) ); };
		return ! isset( $a['rows'] ) && ! isset( $b['rows'] ) && isset( $a['max'] ) === isset( $b['max'] ) && ( 'many' === $a['kind'] ) === ( 'many' === $b['kind'] ) && $words( $a ) && $words( $a ) === $words( $b );
	}

	/**
	 * Several questions in one graph, or one question with the groups side by side (year over year).
	 * When there is one series the numbers have the shape of graph(); otherwise type is 'multi':
	 * { series: [label], view: bars | line, rows: [ { label, cells: [ { n, value } or null, one per series ] } ] }.
	 *
	 * @param array $list Questions that go together(); the rest is as in graph().
	 * @param bool  $swap Colours for the questions instead of the groups.
	 */
	public static function multi( $type, $list, $responses, $by, $items, $subjects, $min, $swap = false ) {
		$has       = function ( $r, $i ) { return isset( $r['answers'][ $i['id'] ] ); };
		$responses = array_values( array_filter( $responses, function ( $r ) use ( $list, $has ) {
			foreach ( $list as $i ) {
				if ( $has( $r, $i ) ) {
					return true;
				}
			}
			return false;
		} ) );
		$i0  = $list[0];
		$by  = 'line' === $type && 'month' !== $by ? 'year' : $by;
		$out = array( 'type' => 'multi', 'unit' => 'percent', 'n' => count( $responses ), 'few' => false, 'left_out' => 0, 'cols' => array(), 'rows' => array() );
		$one = true;   // is every scale the same?
		foreach ( $list as $i ) {
			$one = $one && isset( $i['max'] ) && $i['min'] === $i0['min'] && $i['max'] === $i0['max'];
		}
		if ( $one ) {
			$ends = function ( $k ) use ( $list ) {
				$x = array_unique( array_map( function ( $i ) use ( $k ) { return ( $i[ $k ] ?? '' ) . '|' . ( $i[ $k . '_fr' ] ?? '' ); }, $list ) );
				return 1 === count( $x ) ? array( 'en' => $list[0][ $k ] ?? '', 'fr' => $list[0][ $k . '_fr' ] ?? '' ) : self::same( '' );
			};
			$out += array( 'min' => $i0['min'], 'max' => $i0['max'], 'low' => $ends( 'low' ), 'high' => $ends( 'high' ) );
		}
		$groups = self::groups( $responses, $by, $items, $subjects );
		$those  = function ( $g, $i ) use ( $has ) { return array_values( array_filter( $g, function ( $r ) use ( $i, $has ) { return $has( $r, $i ); } ) ); };
		$count  = function ( $g, $i, $key ) {
			return count( array_filter( $g, function ( $r ) use ( $i, $key ) { return in_array( $key, (array) $r['answers'][ $i['id'] ], true ); } ) );
		};
		$cell   = function ( $n, $value ) use ( $min, &$out ) {
			if ( $n && $n < $min ) {
				++$out['left_out'];
			}
			return $n && $n >= $min ? array( 'n' => $n, 'value' => $value ) : null;
		};

		if ( 'stack' === $type ) {   // one bar for each question, or for each group in it
			$out['type']    = 'stack';
			$out['several'] = 'many' === $i0['kind'];
			$out['ordered'] = isset( $i0['max'] );
			$out['cols']    = array_column( self::choices( $i0 ), 1 );
			foreach ( $list as $i ) {
				foreach ( $groups as $g ) {
					$in = $those( $g[1], $i );
					if ( $cell( count( $in ), 0 ) ) {
						$out['rows'][] = ( $g[0] ? array( 'group' => self::label( $i ), 'label' => $g[0] ) : array( 'label' => self::label( $i ) ) ) + array( 'n' => count( $in ), 'parts' => array_map( function ( $c ) use ( $count, $in, $i ) { return $count( $in, $i, $c[0] ); }, self::choices( $i ) ) );
					}
				}
			}
			return self::closed( $out, $min );
		}

		if ( 'bars' === $type ) {   // the choices, with a bar for each question or each group
			$out['several'] = 'many' === $i0['kind'];
			$out['steps']   = isset( $i0['max'] );
			$out['ordered'] = 'year' === $by;
			$sets           = array();
			foreach ( $list as $i ) {
				foreach ( $groups as $g ) {
					$in = $those( $g[1], $i );
					if ( $cell( count( $in ), 0 ) ) {
						$sets[] = array( $g[0] ? $g[0] : self::label( $i ), $in, $i );
					}
				}
			}
			$out['series'] = array_column( $sets, 0 );
			foreach ( self::choices( $i0 ) as $k => $c ) {
				$out['rows'][] = array( 'label' => $c[1], 'cells' => array_map( function ( $s ) use ( $k, $count ) {
					$n = $count( $s[1], $s[2], self::choices( $s[2] )[ $k ][0] );
					return array( 'n' => $n, 'of' => count( $s[1] ), 'value' => round( 100 * $n / count( $s[1] ), 1 ) );
				}, $sets ) );
			}
			$out['rows'] = $sets ? $out['rows'] : array();
			$out['view'] = 'bars';
			return self::closed( $out, $min );
		}

		// averages
		$out['scored'] = true;
		$out['unit']   = $one ? 'score' : 'percent';
		$table         = array();   // a row for each question, a cell for each group
		foreach ( $list as $i ) {
			$cells = array();
			foreach ( $groups as $g ) {
				$in      = $those( $g[1], $i );
				$avg     = $in ? array_sum( array_map( function ( $r ) use ( $i ) { return (int) $r['answers'][ $i['id'] ]; }, $in ) ) / count( $in ) : 0;
				$cells[] = $cell( count( $in ), $one ? round( $avg, 2 ) : self::percent( $i, $avg ) );
			}
			$table[] = array( 'label' => self::label( $i ), 'cells' => $cells );
		}
		return self::closed( self::sides( $out, $table, array_column( $groups, 0 ), 'line' === $type || 'month' === $by, 'line' === $type || 'month' === $by || $swap, 'year' === $by ), $min );
	}

	/** Rows and series from a table: turned around when asked, or when there would be more colours than can be told apart. */
	private static function sides( $out, $table, $series, $line, $swap, $ordered ) {
		if ( array( null ) === $series ) {   // no groups: one bar for each row
			$out['type'] = 'score';
			foreach ( $table as $r ) {
				if ( $r['cells'][0] ) {
					$out['rows'][] = array( 'label' => $r['label'] ) + $r['cells'][0];
				}
			}
			return $out;
		}
		// what has nothing to show stays out
		$table = array_values( array_filter( $table, function ( $r ) { return array_filter( $r['cells'] ); } ) );
		foreach ( $series as $k => $label ) {
			if ( ! array_filter( array_map( function ( $r ) use ( $k ) { return $r['cells'][ $k ]; }, $table ) ) ) {
				unset( $series[ $k ] );
			}
		}
		$table = array_map( function ( $r ) use ( $series ) { return array( 'label' => $r['label'], 'cells' => array_values( array_intersect_key( $r['cells'], $series ) ) ); }, $table );
		$series = array_values( $series );
		if ( $swap || ( count( $series ) > self::COLOURS && count( $table ) <= self::COLOURS ) ) {
			$rows = array();
			foreach ( $series as $k => $label ) {
				$rows[] = array( 'label' => $label, 'cells' => array_map( function ( $r ) use ( $k ) { return $r['cells'][ $k ]; }, $table ) );
			}
			$series  = array_column( $table, 'label' );
			$table   = $rows;
			$ordered = false;
		}
		$out['rows']    = $table;
		$out['series']  = $series;
		$out['ordered'] = $ordered;
		$out['view']    = $line ? 'line' : 'bars';
		return $out;
	}

	/** What is told when groups were too small: not the total, because the missing group could be worked out from it. */
	private static function closed( $out, $min ) {
		$out['few'] = ! $out['rows'];
		$out['n']   = $out['few'] ? 0 : ( $out['left_out'] && $min > 1 ? null : $out['n'] );
		return $out;
	}

	/**
	 * The numbers of a graph.
	 *
	 * @param string     $type      bars | stack | score | line (averages over time) | count
	 * @param array|null $item      The question (from BCFB_Form::merged), or null when only answers are counted.
	 * @param array      $responses [ { answers, about, at } ]
	 * @param string     $by        '' one group; 'about' what the form was about; 'year'; 'month'; or the id of another question to split by.
	 * @param array      $items     Every question of the form.
	 * @param array      $subjects  { about: { en, fr } }
	 * @param int        $min       Fewer answers than this aren't shown: a graph, or a group in it.
	 * @return array { type, unit, n, few, left_out, min, max, low, high, cols: [label], rows: [ { label, n, value, parts } ] }
	 */
	public static function graph( $type, $item, $responses, $by, $items, $subjects, $min ) {
		$fits = self::fits( $item );
		$type = in_array( $type, $fits, true ) ? $type : $fits[0];
		$line = 'month' === $by || 'line' === $type;
		if ( 'line' === $type ) {
			$type = 'score';
			$by   = 'month' === $by ? $by : 'year';
		}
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

		$groups = self::groups( $responses, $by, $items, $subjects );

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
				foreach ( $groups as $g ) {
					$n     = 0;
					$parts = array_fill( 0, count( $choices ), 0 );
					foreach ( $g[1] as $r ) {
						$v  = (array) ( $r['answers'][ $id ][ $row['id'] ] ?? array() );
						$n += $v ? 1 : 0;
						foreach ( $choices as $k => $c ) {
							$parts[ $k ] += in_array( $c[0], $v, true ) ? 1 : 0;
						}
					}
					if ( $n || ! $g[0] ) {
						$out['rows'][] = ( $g[0] ? array( 'group' => self::label( $row ), 'label' => $g[0] ) : array( 'label' => self::label( $row ) ) ) + array( 'n' => $n, 'parts' => $parts );
					}
				}
			}
			$out['several'] = 'gridmany' === $item['kind'];
			$out['ordered'] = true;
			$out['by_row']  = '' === $by;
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
		} elseif ( $out['left_out'] && $min > 1 && '' !== $by ) {
			$out['n'] = null;
		}
		$out['few']  = ! $out['rows'];
		$out['time'] = $line;
		return $out;
	}

	/** An average on any scale as a percentage of that scale, so that different forms can be compared. */
	public static function percent( $i, $avg ) {
		return round( 100 * ( $avg - $i['min'] ) / ( $i['max'] - $i['min'] ), 1 );
	}

	/** Averages of everything that measures the same thing: [ [ label, items, responses ] ] => a graph with one row each; $years: with a bar for each year. */
	public static function compare( $measure, $sets, $min, $years = false ) {
		$out = array( 'type' => 'score', 'unit' => 'percent', 'n' => 0, 'few' => false, 'left_out' => 0, 'min' => 0, 'max' => 100, 'cols' => array(), 'rows' => array() );
		$found = array();   // per form: { year or '': [ sum, people ] }
		foreach ( $sets as $k => $s ) {
			foreach ( $s[2] as $r ) {
				$x = array();
				foreach ( $s[1] as $id => $i ) {
					if ( ( $i['measure'] ?? '' ) === $measure && isset( $i['max'], $r['answers'][ $id ] ) ) {
						$x[] = self::percent( $i, $r['answers'][ $id ] );
					}
				}
				if ( $x ) {
					$y                       = $years ? substr( $r['at'], 0, 4 ) : '';
					$found[ $k ][ $y ]       = $found[ $k ][ $y ] ?? array( 0, 0 );
					$found[ $k ][ $y ][0] += array_sum( $x ) / count( $x );
					++$found[ $k ][ $y ][1];
				}
			}
		}
		if ( $years ) {
			$all = array();
			foreach ( $found as $f ) {
				$all += $f;
			}
			ksort( $all );
			$table = array();
			foreach ( $found as $k => $f ) {
				$cells = array();
				foreach ( array_keys( $all ) as $y ) {
					list( $sum, $who ) = $f[ $y ] ?? array( 0, 0 );
					$out['n']         += $who;
					$out['left_out']  += $who && $who < $min ? 1 : 0;
					$cells[]           = $who && $who >= $min ? array( 'n' => $who, 'value' => round( $sum / $who, 1 ) ) : null;
				}
				$table[] = array( 'label' => $sets[ $k ][0], 'cells' => $cells );
			}
			$out['type']   = 'multi';
			$out['scored'] = true;
			return self::closed( self::sides( $out, $table, array_map( array( __CLASS__, 'same' ), array_keys( $all ) ), false, false, true ), $min );
		}
		foreach ( $sets as $k => $s ) {
			list( $sum, $who ) = $found[ $k ][''] ?? array( 0, 0 );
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
