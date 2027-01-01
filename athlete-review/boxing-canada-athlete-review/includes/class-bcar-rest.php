<?php
/**
 * The server side: bcar/v1. Reading the bouts is for the people who may see the reviews; everything else is for
 * the people who manage Athlete review. The GitHub token goes in and never comes out.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCAR_REST {

	const NS  = 'bcar/v1';
	const TAG = '(?P<tag>bout-[A-Za-z0-9_-]{5,40})';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	private static function add( $method, $path, $fn, $who = 'settings' ) {
		register_rest_route( self::NS, $path, array(
			'methods'             => $method,
			'callback'            => $fn,
			'permission_callback' => array( 'BCAR_Access', $who ),
		) );
	}

	private static function open( $b ) {
		unset( $b['data_sha'], $b['animation_by'] );
		return $b + array( 'url' => BCAR_Page::url( $b['tag'] ) );
	}

	/** Everything the manage page shows. */
	private static function state( $extra = array() ) {
		$s    = BCAR_Store::settings();
		$next = wp_next_scheduled( BCAR_Source::HOOK );
		return $extra + array(
			'settings' => array( 'repo' => $s['repo'], 'has_token' => '' !== $s['token'], 'auto' => $s['auto'], 'open_to' => $s['open_to'], 'viewers' => $s['viewers'] ),
			'log'      => array_reverse( BCAR_Store::log() ),
			'last'     => get_option( 'bcar_last_import' ) ? get_option( 'bcar_last_import' ) : null,
			'next'     => $next ? gmdate( 'Y-m-d\TH:i:s\Z', $next ) : null,
			'bouts'    => BCAR_Store::all( true ),
			'judging'  => BCAR_Judging::listing(),   // null when the Competitions plugin isn't here
			'version'  => BCAR_VERSION,
		);
	}

	public static function routes() {
		self::add( 'GET', '/bouts', function () {
			return array_map( array( __CLASS__, 'open' ), BCAR_Store::all( BCAR_Access::settings() ) );
		}, 'views' );

		self::add( 'GET', '/bouts/' . self::TAG, function ( $r ) {
			$b = BCAR_Store::by_tag( $r['tag'] );
			if ( ! $b || ( 'hidden' === $b['status'] && ! BCAR_Access::settings() ) ) {
				return new WP_Error( 'gone', BCAR_Text::t( 'This bout doesn’t exist.' ), array( 'status' => 404 ) );
			}
			return self::open( $b );
		}, 'views' );

		self::add( 'GET', '/state', function () {
			return self::state();
		} );

		self::add( 'POST', '/settings', function ( $r ) {
			$in = (array) $r->get_json_params();
			$s  = BCAR_Store::save_settings( array_intersect_key( $in, array_flip( array( 'repo', 'token', 'clear_token', 'auto', 'open_to', 'viewers' ) ) ) );
			return is_wp_error( $s ) ? $s : self::state();
		} );

		self::add( 'POST', '/import', function ( $r ) {
			$in = (array) $r->get_json_params();
			return self::state( array( 'import' => BCAR_Source::import( ! empty( $in['again'] ) ) ) );
		} );

		self::add( 'POST', '/judging/(?P<id>\d+)/request', function ( $r ) {
			$v = BCAR_Judging::request( (int) $r['id'] );
			return is_wp_error( $v ) ? $v : self::state();
		} );

		self::add( 'POST', '/bouts/' . self::TAG, function ( $r ) {
			$in = (array) $r->get_json_params();
			$b  = BCAR_Store::change( $r['tag'], array_intersect_key( $in, array_flip( array( 'animation', 'status' ) ) ) );
			return is_wp_error( $b ) ? $b : self::state();
		} );
	}
}
