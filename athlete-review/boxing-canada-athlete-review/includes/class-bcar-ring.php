<?php
/**
 * The size of the ring a bout was boxed in. The analysis places people between the ropes, so every distance in its
 * data is a share of the ring it was told about. Rings differ by venue: someone who manages Athlete review confirms the
 * size (BCAR_Store::change), and the distances are then worked out again each time the bout is read. The data itself is
 * kept as it was imported, so a size can be corrected as often as needed.
 *
 * Not changed by the size: times, punches, step-ins, crossings, hidden views and the number of steps.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCAR_Ring {

	const USUAL = 20;   // what an analysis that doesn't say used
	const MIN   = 12;
	const MAX   = 26;
	const M     = 0.3048;   // metres in a foot

	/** A size as it was typed ("18", "19.5", "19,5"), in feet to the tenth; 0 when it can't be a ring. */
	public static function size( $v ) {
		$v = is_scalar( $v ) ? str_replace( ',', '.', trim( (string) $v ) ) : '';
		if ( ! preg_match( '/^\d{1,2}(\.\d+)?$/', $v ) ) {
			return 0;
		}
		$v = round( (float) $v, 1 );
		return $v >= self::MIN && $v <= self::MAX ? $v : 0;
	}

	/** The size the analysis used. */
	public static function of( $d ) {
		foreach ( array( $d['movement']['ring_ft'] ?? null, $d['ring_ft'] ?? null ) as $v ) {
			if ( is_numeric( $v ) && $v > 5 ) {
				return (float) $v;
			}
		}
		return (float) self::USUAL;
	}

	/** A bout's data with every distance as it is in a ring of $ft feet. */
	public static function scale( $d, $ft ) {
		$k = $ft / self::of( $d );
		if ( ! $d || abs( $k - 1 ) < 0.0001 ) {
			return $d;
		}
		$d['ring_ft'] = $ft;
		if ( isset( $d['distance']['feet_per_torso_length'] ) ) {
			$d['distance']['feet_per_torso_length'] = self::times( $d['distance']['feet_per_torso_length'], $k, 3 );
		}
		if ( isset( $d['movement'] ) && is_array( $d['movement'] ) ) {
			$d['movement']['ring_ft'] = $ft;
			foreach ( (array) ( $d['movement']['rounds'] ?? array() ) as $r => $m ) {
				foreach ( array( 'red', 'blue', 'ref' ) as $w ) {
					foreach ( array( 'x', 'y' ) as $c ) {
						if ( isset( $m[ $w ][ $c ] ) ) {
							$d['movement']['rounds'][ $r ][ $w ][ $c ] = self::times( $m[ $w ][ $c ], $k, 0 );
						}
					}
				}
			}
		}
		foreach ( array( 'distance', 'referee', 'punch_events' ) as $part ) {
			if ( isset( $d[ $part ] ) && is_array( $d[ $part ] ) ) {
				$d[ $part ] = self::feet( $d[ $part ], $k );
			}
		}
		if ( isset( $d['measures']['referee'] ) && is_array( $d['measures']['referee'] ) ) {
			$d['measures']['referee'] = self::feet( $d['measures']['referee'], $k );
		}
		foreach ( (array) ( $d['measures']['movement'] ?? array() ) as $w => $x ) {
			foreach ( is_array( $x ) ? $x : array() as $part => $v ) {
				foreach ( 'rounds' === $part ? array_keys( (array) $v ) : array( null ) as $r ) {
					$at = null === $r ? $v : $v[ $r ];
					foreach ( array( 'metres' => 1, 'per_minute' => 1, 'measured_m' => 1, 'per_punch' => 2 ) as $key => $dec ) {
						if ( is_array( $at ) && isset( $at[ $key ] ) ) {
							$at[ $key ] = self::times( $at[ $key ], $k, $dec );
						}
					}
					if ( null === $r ) {
						$d['measures']['movement'][ $w ][ $part ] = $at;
					} else {
						$d['measures']['movement'][ $w ][ $part ][ $r ] = $at;
					}
				}
			}
		}
		foreach ( (array) ( $d['distance']['series'] ?? array() ) as $r => $s ) {
			if ( isset( $s['d'] ) ) {
				$d['distance']['series'][ $r ]['d'] = self::times( $s['d'], $k, 2 );
			}
		}
		return self::tables( $d, $k );
	}

	private static function times( $v, $k, $dec ) {
		if ( is_array( $v ) ) {
			return array_map( function ( $x ) use ( $k, $dec ) {
				return self::times( $x, $k, $dec );
			}, $v );
		}
		if ( ! is_numeric( $v ) ) {
			return $v;
		}
		$v = round( $v * $k, $dec );
		return $dec ? $v : (int) $v;
	}

	/** Every "…_ft" in a part of the data, but the settings and the names of the columns. */
	private static function feet( $a, $k ) {
		foreach ( $a as $key => $v ) {
			if ( 'params' === $key || 'bins_ft' === $key || 'bands_ft' === $key ) {
				continue;
			}
			if ( is_string( $key ) && '_ft' === substr( $key, -3 ) ) {
				$a[ $key ] = self::times( $v, $k, 2 );
			} elseif ( is_array( $v ) ) {
				$a[ $key ] = self::feet( $v, $k );
			}
		}
		return $a;
	}

	/* ---- the tables by distance (so many seconds, so many punches between 4 and 4½ ft …) have to be counted again. The
	        same way as the analysis does it (distance.py): the time from the distance at each moment, the punches from
	        their own distance, and the rate only from moments when the boxer's arms were in clear view. */

	private static function tables( $d, $k ) {
		unset( $d['referee']['distance']['bout']['share_by_distance_to_midpoint'] );
		foreach ( array_keys( (array) ( $d['referee']['distance']['rounds'] ?? array() ) ) as $r ) {
			unset( $d['referee']['distance']['rounds'][ $r ]['share_by_distance_to_midpoint'] );
		}
		$D = $d['distance'] ?? null;
		if ( ! is_array( $D ) ) {
			return $d;
		}
		$S      = isset( $D['series'] ) && is_array( $D['series'] ) ? $D['series'] : array();
		$played = array();
		foreach ( (array) ( $D['time']['rounds'] ?? array() ) as $r => $x ) {
			$played[ $r ] = (float) ( $x['seconds'] ?? 0 );
		}
		if ( ! $S || ! $played ) {
			unset( $d['distance']['punch_rate'] );
			return $d;
		}
		$events = array_filter( (array) ( $d['punch_events'] ?? array() ), 'is_array' );
		$steps  = array();   // how long each moment stands for
		$total  = array_fill( 0, 17, 0.0 );
		foreach ( $S as $r => $s ) {
			$steps[ $r ] = self::lasts( $s['t'] ?? array(), $played[ $r ] ?? 0 );
			$bins        = array_fill( 0, 17, 0.0 );
			foreach ( $steps[ $r ] as $i => $sec ) {
				if ( self::firm( $s, $i ) ) {
					$bins[ self::bin( $s['d'][ $i ] ) ] += $sec;
				}
			}
			foreach ( $bins as $b => $sec ) {
				$total[ $b ] += $sec;
			}
			if ( isset( $d['distance']['time']['rounds'][ $r ]['time_by_bin_s'] ) ) {
				$d['distance']['time']['rounds'][ $r ]['time_by_bin_s'] = self::tenths( $bins );
			}
		}
		if ( isset( $d['distance']['time']['bout']['time_by_bin_s'] ) ) {
			$d['distance']['time']['bout']['time_by_bin_s'] = self::tenths( $total );
		}
		foreach ( array( 'red', 'blue' ) as $w ) {
			$mine = array_filter( $events, function ( $e ) use ( $w ) {
				return ( $e['who'] ?? '' ) === $w;
			} );
			$tally = function ( $list ) {
				$n = array( 'count_by_bin' => array_fill( 0, 17, 0 ), 'rough_by_bin' => array_fill( 0, 17, 0 ) );
				foreach ( $list as $e ) {
					if ( is_numeric( $e['dist_ft'] ?? null ) ) {
						++$n[ 'rough' === ( $e['dist_basis'] ?? '' ) ? 'rough_by_bin' : 'count_by_bin' ][ self::bin( $e['dist_ft'] ) ];
					}
				}
				return $n;
			};
			if ( isset( $d['distance']['punches'][ $w ]['bout'] ) ) {
				$d['distance']['punches'][ $w ]['bout'] = array_merge( $d['distance']['punches'][ $w ]['bout'], $tally( $mine ) );
			}
			foreach ( array_keys( (array) ( $d['distance']['punches'][ $w ]['rounds'] ?? array() ) ) as $r ) {
				$d['distance']['punches'][ $w ]['rounds'][ $r ] = array_merge( $d['distance']['punches'][ $w ]['rounds'][ $r ], $tally( array_filter( $mine, function ( $e ) use ( $r ) {
					return (string) ( $e['round'] ?? '' ) === (string) $r;
				} ) ) );
			}
			if ( isset( $d['distance']['punch_rate'][ $w ] ) && is_array( $d['distance']['punch_rate'][ $w ] ) ) {
				$sec = array_fill( 0, 17, 0.0 );
				$n   = array_fill( 0, 17, 0 );
				foreach ( $S as $r => $s ) {
					$clear = (array) ( $d['clear_view'][ $r ][ $w ] ?? array() );
					foreach ( $steps[ $r ] as $i => $x ) {
						if ( self::firm( $s, $i ) && self::within( $clear, (float) $s['t'][ $i ] ) ) {
							$sec[ self::bin( $s['d'][ $i ] ) ] += $x;
						}
					}
					foreach ( $mine as $e ) {
						if ( (string) ( $e['round'] ?? '' ) !== (string) $r || ! isset( $e['t'] ) ) {
							continue;
						}
						$i = self::nearest( $s['t'] ?? array(), (float) $e['t'] );
						if ( null !== $i && abs( $s['t'][ $i ] - $e['t'] ) <= 0.15 && self::firm( $s, $i ) ) {
							++$n[ self::bin( is_numeric( $e['dist_ft'] ?? null ) && 'rough' !== ( $e['dist_basis'] ?? '' ) ? $e['dist_ft'] : $s['d'][ $i ] ) ];
						}
					}
				}
				$bs = array();
				$bn = array();
				for ( $i = 0; $i < 16; $i += 2 ) {
					$bs[] = $sec[ $i ] + $sec[ $i + 1 ];
					$bn[] = $n[ $i ] + $n[ $i + 1 ];
				}
				$bs[] = $sec[16];
				$bn[] = $n[16];
				$d['distance']['punch_rate'][ $w ] = array_merge( $d['distance']['punch_rate'][ $w ], array(
					'seconds_by_bin'  => self::tenths( $sec ),
					'punches_by_bin'  => $n,
					'rate_by_bin'     => array_map( array( __CLASS__, 'rate' ), $sec, $n ),
					'seconds_by_band' => self::tenths( $bs ),
					'punches_by_band' => $bn,
					'rate_by_band'    => array_map( array( __CLASS__, 'rate' ), $bs, $bn ),
				) );
			}
		}
		return $d;
	}

	private static function tenths( $list ) {
		return array_map( function ( $v ) {
			return round( $v, 1 );
		}, $list );
	}

	/** Half a foot each, and the last one for 8 ft and more. */
	private static function bin( $ft ) {
		return (int) min( 16, max( 0, floor( $ft / 0.5 ) ) );
	}

	private static function firm( $s, $i ) {
		return is_numeric( $s['d'][ $i ] ?? null ) && in_array( $s['basis'][ $i ] ?? '', array( 'ring', 'pic' ), true );
	}

	private static function within( $spans, $t ) {
		foreach ( $spans as $x ) {
			if ( isset( $x[0], $x[1] ) && $t >= $x[0] && $t < $x[1] ) {
				return true;
			}
		}
		return false;
	}

	private static function nearest( $times, $t ) {
		$at = null;
		foreach ( $times as $i => $x ) {
			if ( null === $at || abs( $x - $t ) < abs( $times[ $at ] - $t ) ) {
				$at = $i;
			}
		}
		return $at;
	}

	/** The seconds each moment stands for: half way to its neighbours, adding up to the boxing time of the round. */
	private static function lasts( $t, $played ) {
		$n = count( $t );
		if ( $n < 2 ) {
			return array();
		}
		$out = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$a     = max( 0, $i - 1 );
			$b     = min( $n - 1, $i + 1 );
			$out[] = ( $t[ $b ] - $t[ $a ] ) / ( $b - $a );
		}
		$sorted = $out;
		sort( $sorted );
		$most = 2.5 * ( $n % 2 ? $sorted[ intdiv( $n, 2 ) ] : ( $sorted[ $n / 2 - 1 ] + $sorted[ $n / 2 ] ) / 2 );
		$out  = array_map( function ( $v ) use ( $most ) {
			return min( $v, $most );
		}, $out );
		$sum  = array_sum( $out );
		return $sum > 0 ? array_map( function ( $v ) use ( $sum, $played ) {
			return $v * $played / $sum;
		}, $out ) : array();
	}

	/** Punches per minute with the likely range (Gehrels 1986), or nothing for less than 6 seconds. */
	private static function rate( $sec, $n ) {
		if ( $sec < 6 ) {
			return null;
		}
		$low  = $n ? $n * pow( 1 - 1 / ( 9 * $n ) - 1 / ( 3 * sqrt( $n ) ), 3 ) : 0;
		$high = $n ? $n + sqrt( $n + 0.75 ) + 1 : 1.84;
		return array( 'per_minute' => round( 60 * $n / $sec, 1 ), 'low' => round( 60 * $low / $sec, 1 ), 'high' => round( 60 * $high / $sec, 1 ), 'thin' => $sec < 15 );
	}
}
