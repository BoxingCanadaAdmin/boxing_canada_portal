<?php
/**
 * The French of a text of the portal, on the server: for notifications on phones, which are written by the server and
 * can't be translated by the page. Same texts and same rules as frText() in portal-app.jsx (data/french.json is made from
 * them by `npm run build`).
 *
 * @package BCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_French {

	private static $exact    = null;
	private static $patterns = array();   // [ regular expression, French ]
	private static $more     = array();   // [ regular expression, French, number of letters, longest piece of text ]

	const PLURAL = array( 's' => 's', 'es' => 's', 'ies' => 's', 'y' => '' );

	private static function load() {
		if ( null !== self::$exact ) {
			return;
		}
		$d           = json_decode( (string) file_get_contents( BCP_DIR . 'data/french.json' ), true );
		self::$exact = isset( $d['exact'] ) ? $d['exact'] : array();
		foreach ( isset( $d['patterns'] ) ? $d['patterns'] : array() as $p ) {
			self::$patterns[] = array( '~' . str_replace( '~', '\~', $p[0] ) . '~u', $p[1] );
		}
		foreach ( isset( $d['more'] ) ? $d['more'] : array() as $en => $fr ) {
			$lits = explode( '{x}', $en );
			$re   = '';
			foreach ( $lits as $i => $l ) {
				if ( $i ) {
					$re .= preg_match( '/[A-Za-z]$/', $lits[ $i - 1 ] ) ? '([a-z]{0,3}|(?:s |[^A-Za-z]).*?)' : '(.*?)';
				}
				$re .= preg_quote( $l, '~' );
			}
			usort( $lits, function ( $a, $b ) { return strlen( $b ) - strlen( $a ); } );
			self::$more[] = array( '~^' . $re . '$~us', $fr, strlen( preg_replace( '/[^A-Za-z]/', '', implode( '', $lits ) ) ), $lits[0] );
		}
		usort( self::$more, function ( $a, $b ) { return $b[2] - $a[2]; } );   // the most specific first
	}

	/** The French, or '' when the portal has none. */
	public static function text( $t ) {
		self::load();
		$k = trim( (string) $t );
		$v = '' === $k ? null : self::lookup( $k, 0 );
		return null === $v ? '' : $v;
	}

	private static function lookup( $k, $depth ) {
		if ( isset( self::$exact[ $k ] ) ) {
			return self::$exact[ $k ];
		}
		foreach ( self::$patterns as $p ) {
			if ( @preg_match( $p[0], $k, $m ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- written for the browser
				return self::fill( $p[1], array_slice( $m, 1 ) );
			}
		}
		$v = self::match( $k, $depth, false );
		if ( null === $v && $depth < 3 ) {   // several sentences put together: each one on its own
			$parts = preg_split( '/(?<=[.!?:]) (?=[A-Z0-9“▲▼])/u', $k );
			if ( count( $parts ) > 1 ) {
				$fr = array();
				foreach ( $parts as $x ) {
					$fr[] = self::lookup( $x, 3 );
				}
				$v = in_array( null, $fr, true ) ? null : implode( ' ', $fr );
			}
		}
		return null === $v ? self::match( $k, $depth, true ) : $v;
	}

	private static function match( $k, $depth, $loose ) {
		foreach ( self::$more as $p ) {
			if ( ( '' !== $p[3] && false === strpos( $k, $p[3] ) ) || ! preg_match( $p[0], $k, $m ) ) {
				continue;
			}
			$got  = array_slice( $m, 1 );
			$vals = array();
			$sure = true;
			foreach ( $got as $v ) {
				if ( ( ! $loose && preg_match( '/[.!?] [A-Z0-9“]/u', $v ) ) || ( $p[2] < 12 && mb_strlen( $v ) > 70 ) ) {
					continue 2;
				}
				$fr     = isset( self::PLURAL[ $v ] ) ? self::PLURAL[ $v ] : self::value( $v, $depth + 1 );
				$sure   = $sure && ( '' === $v || isset( self::PLURAL[ $v ] ) || preg_match( '/^[^A-Za-z_]/', $v ) || $fr !== $v );
				$vals[] = $fr;
			}
			if ( $p[2] < 6 && ! $sure ) {   // little English to go by: it could be someone's own words
				continue;
			}
			return self::fill( $p[1], $vals );
		}
		return null;
	}

	/** A value inside a sentence is translated when it is itself one of the portal's own texts. */
	private static function value( $v, $depth ) {
		$k = trim( $v );
		if ( mb_strlen( $k ) < 3 || $depth > 3 ) {
			return $v;
		}
		$f = self::lookup( $k, $depth );
		return null === $f ? $v : str_replace( $k, $f, $v );
	}

	private static function fill( $fr, $vals ) {
		return preg_replace_callback( '/\{(\d+)\}/', function ( $m ) use ( $vals ) {
			return isset( $vals[ $m[1] - 1 ] ) ? $vals[ $m[1] - 1 ] : '';
		}, $fr );
	}
}
