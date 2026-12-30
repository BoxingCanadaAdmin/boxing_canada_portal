<?php
/** The server side: bchof/v1. Reading and suggesting are open to everyone; the rest is for managers. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCHOF_REST {

	const NS = 'bchof/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	private static function add( $method, $path, $fn, $who = 'manages' ) {
		register_rest_route( self::NS, $path, array(
			'methods'             => $method,
			'callback'            => $fn,
			'permission_callback' => 'all' === $who ? '__return_true' : array( 'BCHOF_Access', $who ),
		) );
	}

	private static function by() {
		return wp_get_current_user()->display_name;
	}

	private static function gone() {
		return new WP_Error( 'gone', 'This profile doesn’t exist.', array( 'status' => 404 ) );
	}

	/** A member for other websites and plugins: no notes, no earlier versions. */
	private static function open( $m ) {
		$d = $m['doc'];
		unset( $d['notes'] );
		foreach ( $d['photos'] as $i => $p ) {
			$d['photos'][ $i ] = array( 'url' => BCHOF_Photos::url( $p['file'] ), 'place' => array( 'head' => 'headshot', 'boxing' => 'boxing', 'more' => 'more' )[ $p['slot'] ] ) + array_intersect_key( $p, array_flip( array( 'caption', 'caption_fr', 'credit' ) ) );
		}
		return array( 'slug' => $m['slug'], 'url' => BCHOF_Page::url( $m['slug'] ) ) + $d;
	}

	public static function routes() {
		self::add( 'GET', '/members', function () {
			return array_map( function ( $m ) {
				$c = $m['card'];
				return array( 'slug' => $m['slug'], 'url' => BCHOF_Page::url( $m['slug'] ), 'first' => $c['first'], 'last' => $c['last'], 'year' => $c['year'], 'cats' => $c['cats'], 'photo' => $c['photo'] ? BCHOF_Photos::url( $c['photo']['file'] ) : '' );
			}, BCHOF_Store::all() );
		}, 'all' );
		self::add( 'GET', '/members/(?P<slug>[a-z0-9-]+)', function ( $r ) {
			$m = BCHOF_Store::by_slug( $r['slug'] );
			return $m && 'shown' === $m['status'] ? self::open( $m ) : self::gone();
		}, 'all' );
		self::add( 'GET', '/champions', array( 'BCHOF_Champions', 'open' ), 'all' );
		self::add( 'GET', '/awards', array( 'BCHOF_Awards', 'open' ), 'all' );
		self::add( 'POST', '/suggest', function ( $r ) {
			$x = BCHOF_Suggest::receive( $r->get_body_params(), $r->get_file_params() );
			if ( is_wp_error( $x ) ) {   // in the language of the form
				BCHOF_Text::force( 'fr' === $r['lang'] ? 'fr' : 'en' );
				return new WP_Error( $x->get_error_code(), BCHOF_Text::t( $x->get_error_message() ), $x->get_error_data() );
			}
			return array( 'ok' => true );
		}, 'all' );

		self::add( 'GET', '/manage', function () {
			return array( 'members' => BCHOF_Store::all( true ), 'waiting' => BCHOF_Suggest::waiting(), 'settings' => BCHOF_Store::settings(), 'champions' => BCHOF_Champions::summary(), 'awards' => BCHOF_Awards::summary() );
		} );
		self::add( 'GET', '/member/(?P<id>\d+)', function ( $r ) {
			$m = BCHOF_Store::by_id( $r['id'] );
			return $m ? $m + array( 'versions' => BCHOF_Store::versions( $m['id'] ), 'missing' => BCHOF_Member::missing( $m['doc'] ) ) : self::gone();
		} );
		self::add( 'POST', '/member', function ( $r ) {
			$doc = (array) $r['doc'];
			if ( '' === BCHOF_Member::name( BCHOF_Member::clean( $doc ) ) ) {
				return new WP_Error( 'name', 'Write the member’s name.', array( 'status' => 400 ) );
			}
			unset( $doc['slug'] );
			return BCHOF_Store::add( $doc, self::by(), 'hidden' );   // shown once it's ready
		} );
		self::add( 'POST', '/member/(?P<id>\d+)', function ( $r ) {
			return BCHOF_Store::save( (int) $r['id'], (array) $r['doc'], (int) $r['rev'], self::by(), $r['status'] );
		} );
		self::add( 'DELETE', '/member/(?P<id>\d+)', function ( $r ) {
			$m = BCHOF_Store::by_id( $r['id'] );
			if ( ! $m ) {
				return self::gone();
			}
			if ( 'hidden' !== $m['status'] ) {
				return new WP_Error( 'shown', 'Hide the profile first.', array( 'status' => 409 ) );
			}
			BCHOF_Store::remove( $m );
			return array( 'ok' => true );
		}, 'settings' );
		self::add( 'GET', '/member/(?P<id>\d+)/version/(?P<v>\d+)', function ( $r ) {
			$d = BCHOF_Store::version( (int) $r['id'], (int) $r['v'] );
			return $d ? array( 'doc' => BCHOF_Member::clean( $d ) ) : self::gone();
		} );
		self::add( 'GET', '/champions/(?P<id>\d+)', function ( $r ) {
			$e = BCHOF_Champions::by_id( $r['id'] );
			return $e ? $e : new WP_Error( 'gone', 'This year isn’t in the list any more.', array( 'status' => 404 ) );
		} );
		self::add( 'POST', '/champions/(?P<id>\d+)', function ( $r ) {   // id 0 adds a year
			return BCHOF_Champions::save( (int) $r['id'], (array) $r['doc'], (int) $r['rev'], self::by() );
		} );
		self::add( 'POST', '/champions/details', function ( $r ) {   // clubs and provinces from a file
			return BCHOF_Champions::details( $r['list'], self::by() );
		} );
		self::add( 'DELETE', '/champions/(?P<id>\d+)', function ( $r ) {
			BCHOF_Champions::remove( $r['id'] );
			return array( 'ok' => true );
		}, 'settings' );
		$no_award = new WP_Error( 'gone', 'This award isn’t in the list any more.', array( 'status' => 404 ) );
		self::add( 'GET', '/awards/(?P<id>\d+)', function ( $r ) use ( $no_award ) {
			$a = BCHOF_Awards::by_id( $r['id'] );
			return $a ? $a : $no_award;
		} );
		self::add( 'POST', '/awards/(?P<id>\d+)', function ( $r ) {   // id 0 adds an award
			return BCHOF_Awards::save( (int) $r['id'], (array) $r['doc'], (int) $r['rev'], self::by(), $r['status'] );
		} );
		self::add( 'POST', '/awards/order', function ( $r ) {
			BCHOF_Awards::order( (array) $r['ids'] );
			return array( 'ok' => true );
		} );
		self::add( 'DELETE', '/awards/(?P<id>\d+)', function ( $r ) use ( $no_award ) {
			$a = BCHOF_Awards::by_id( $r['id'] );
			if ( ! $a ) {
				return $no_award;
			}
			BCHOF_Awards::remove( $a );
			return array( 'ok' => true );
		}, 'settings' );
		self::add( 'POST', '/photo', function ( $r ) {
			$f = BCHOF_Photos::take( $r->get_file_params()['photo'] ?? null );
			return is_wp_error( $f ) ? $f : array( 'file' => $f );
		} );
		self::add( 'GET', '/suggestions', function ( $r ) {
			return BCHOF_Suggest::all( 'done' === $r['state'] ? 'done' : 'waiting' );
		} );
		self::add( 'POST', '/suggestions/load', function ( $r ) {
			return BCHOF_Suggest::load( $r->get_json_params() );
		} );
		self::add( 'POST', '/suggestion/(?P<id>\d+)', function ( $r ) {
			$s = BCHOF_Suggest::by_id( $r['id'] );
			return $s ? BCHOF_Suggest::decide( $s, (int) $r['item'], (bool) $r['yes'], $r->get_json_params(), self::by() ) : self::gone();
		} );
		self::add( 'DELETE', '/suggestion/(?P<id>\d+)', function ( $r ) {
			$s = BCHOF_Suggest::by_id( $r['id'] );
			if ( ! $s ) {
				return self::gone();
			}
			BCHOF_Suggest::remove( $s );
			return array( 'ok' => true );
		} );
		self::add( 'POST', '/translate', function ( $r ) {
			return BCHOF_Translate::many( (array) $r['texts'] );
		} );
		self::add( 'POST', '/settings', function ( $r ) {
			return BCHOF_Store::save_settings( (array) $r->get_json_params() );
		}, 'settings' );
	}
}
