<?php
/** What a member's profile is made of, and the rules for cleaning what comes in. No database here. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCHOF_Member {

	/** Texts with a French version beside them (field, field_fr) and their longest length. */
	const PAIRS = array( 'born' => 120, 'died' => 120, 'bio' => 40000, 'record' => 20000 );
	const SLOTS = array( 'head', 'boxing', 'more' );
	const PHOTO = '/^[a-z0-9][a-z0-9-]{0,120}\.(jpg|png|webp)$/';

	public static function blank() {
		return array(
			'first' => '', 'last' => '', 'year' => 0, 'cats' => array(), 'clubs' => '',
			'born' => '', 'born_fr' => '', 'died' => '', 'died_fr' => '', 'bio' => '', 'bio_fr' => '', 'record' => '', 'record_fr' => '',
			'links' => array(), 'photos' => array(), 'notes' => '',
		);
	}

	private static function s( $v, $max, $lines = false ) {
		$v = is_scalar( $v ) ? (string) $v : '';
		$v = str_replace( array( "\r\n", "\r" ), "\n", $v );
		$v = $lines ? sanitize_textarea_field( $v ) : sanitize_text_field( $v );
		return mb_substr( trim( $v ), 0, $max );
	}

	/** An http(s) address, or ''. */
	public static function url( $u ) {
		$u = is_string( $u ) ? trim( $u ) : '';
		if ( '' !== $u && ! preg_match( '#^[a-z][a-z0-9+.-]*:#i', $u ) ) {
			$u = 'https://' . $u;
		}
		$u = mb_strlen( $u ) <= 1000 ? esc_url_raw( $u, array( 'http', 'https' ) ) : '';
		$h = $u ? (string) wp_parse_url( $u, PHP_URL_HOST ) : '';
		return strpos( $h, '.' ) ? $u : '';
	}

	/** A link, or null without a usable address. */
	public static function link( $l ) {
		$u = self::url( $l['url'] ?? '' );
		return $u ? array( 'url' => $u, 'title' => self::s( $l['title'] ?? '', 200 ), 'title_fr' => self::s( $l['title_fr'] ?? '', 200 ) ) : null;
	}

	/** A photo, or null without a usable file name. */
	public static function photo( $p ) {
		if ( ! is_array( $p ) || ! is_string( $p['file'] ?? null ) || ! preg_match( self::PHOTO, $p['file'] ) ) {
			return null;
		}
		$pos = is_string( $p['pos'] ?? null ) && preg_match( '/^(\d{1,3})% (\d{1,3})%$/', $p['pos'], $m ) && $m[1] <= 100 && $m[2] <= 100 ? $p['pos'] : '50% 25%';
		return array(
			'file'       => $p['file'],
			'slot'       => in_array( $p['slot'] ?? '', self::SLOTS, true ) ? $p['slot'] : 'more',
			'caption'    => self::s( $p['caption'] ?? '', 500 ),
			'caption_fr' => self::s( $p['caption_fr'] ?? '', 500 ),
			'credit'     => self::s( $p['credit'] ?? '', 200 ),
			'pos'        => $pos,
		);
	}

	/** A clean profile from whatever was sent; fields that weren't sent keep their value in $old. */
	public static function clean( $in, $old = array() ) {
		$in  = is_array( $in ) ? $in : array();
		$old = array_merge( self::blank(), $old );
		$d   = array_merge( $old, array_intersect_key( $in, $old ) );
		$d['first'] = self::s( $d['first'], 120 );
		$d['last']  = self::s( $d['last'], 120 );
		$d['clubs'] = self::s( $d['clubs'], 1000, true );
		$d['notes'] = self::s( $d['notes'], 20000, true );
		$y          = (int) $d['year'];
		$d['year']  = $y >= 1900 && $y <= 2200 ? $y : 0;
		$d['cats']  = array_values( array_intersect( array_keys( BCHOF_Text::CATS ), (array) $d['cats'] ) );
		foreach ( self::PAIRS as $k => $max ) {
			$d[ $k ]         = self::s( $d[ $k ], $max, true );
			$d[ $k . '_fr' ] = self::s( $d[ $k . '_fr' ], $max, true );
		}
		$d['links']  = array_slice( array_values( array_filter( array_map( array( __CLASS__, 'link' ), array_filter( (array) $d['links'], 'is_array' ) ) ) ), 0, 60 );
		$d['photos'] = self::slots( array_slice( array_values( array_filter( array_map( array( __CLASS__, 'photo' ), (array) $d['photos'] ) ) ), 0, 60 ) );
		return $d;
	}

	/** One headshot and one boxing photo: the last one given the place keeps it, an earlier one moves to "more". Each file once. */
	public static function slots( $photos ) {
		$seen = array();
		$out  = array();
		foreach ( array_reverse( $photos ) as $p ) {
			if ( isset( $seen[ $p['file'] ] ) ) {
				continue;
			}
			$seen[ $p['file'] ] = 1;
			if ( 'more' !== $p['slot'] && isset( $seen[ $p['slot'] ] ) ) {
				$p['slot'] = 'more';
			}
			$seen[ $p['slot'] ] = 1;
			$out[]              = $p;
		}
		return array_reverse( $out );
	}

	public static function slot( $doc, $slot ) {
		foreach ( $doc['photos'] as $p ) {
			if ( $p['slot'] === $slot ) {
				return $p;
			}
		}
		return null;
	}

	public static function name( $d ) {
		return trim( $d['first'] . ' ' . $d['last'] );
	}

	/** In the asked language; the other one stands in when it is missing. */
	public static function text( $d, $k, $lang ) {
		$fr = $d[ $k . '_fr' ] ?? '';
		$en = $d[ $k ] ?? '';
		return 'fr' === $lang ? ( '' !== $fr ? $fr : $en ) : ( '' !== $en ? $en : $fr );
	}

	/** Texts that exist in one language only: [ 'bio' => 'fr' ] means the French biography is missing. */
	public static function missing( $d ) {
		$out = array();
		foreach ( array_keys( self::PAIRS ) as $k ) {
			if ( ( '' === $d[ $k ] ) !== ( '' === $d[ $k . '_fr' ] ) ) {
				$out[ $k ] = '' === $d[ $k ] ? 'en' : 'fr';
			}
		}
		return $out;
	}

	/** What the list needs, kept apart so that the list doesn't read every biography. */
	public static function card( $d ) {
		$p = self::slot( $d, 'head' );
		$p = $p ? $p : self::slot( $d, 'boxing' );
		$p = $p ? $p : ( $d['photos'][0] ?? null );
		return array(
			'first'   => $d['first'],
			'last'    => $d['last'],
			'year'    => $d['year'],
			'cats'    => $d['cats'],
			'photo'   => $p ? array( 'file' => $p['file'], 'pos' => $p['pos'] ) : null,
			'bio'     => '' !== $d['bio'] . $d['bio_fr'],
			'head'    => (bool) self::slot( $d, 'head' ),
			'boxing'  => (bool) self::slot( $d, 'boxing' ),
			'missing' => self::missing( $d ),
			'notes'   => '' !== $d['notes'],
		);
	}

	/** For sorting by name: last name first, without accents. */
	public static function sort_name( $d ) {
		return mb_substr( strtolower( remove_accents( $d['last'] . ' ' . $d['first'] ) ), 0, 190 );
	}
}
