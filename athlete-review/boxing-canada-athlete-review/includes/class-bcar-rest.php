<?php
/**
 * The server side: bcar/v1. Reading the bouts, and tagging them, is for the people who may see the reviews;
 * everything else is for the people who manage Athlete review. The GitHub token goes in and never comes out.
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
		unset( $b['data_sha'], $b['animation_by'], $b['data']['poses'] );   // the wireframes have an address of their own
		if ( isset( $b['data'] ) && ! BCAR_Access::athlete() ) {
			unset( $b['data']['punches'], $b['data']['punch_events'], $b['data']['distance'], $b['data']['measures']['movement']['red'], $b['data']['measures']['movement']['blue'], $b['data']['measures']['steps'] );   // only here for the referee
		}
		return $b + array( 'url' => BCAR_Page::url( $b['tag'] ) );
	}

	/** The bout, for someone who may see it; otherwise the same answer as for a bout that doesn't exist. */
	private static function seen( $tag ) {
		$b = BCAR_Store::by_tag( $tag );
		if ( ! $b || ( 'hidden' === $b['status'] && ! BCAR_Access::settings() ) ) {
			return new WP_Error( 'gone', BCAR_Text::t( 'This bout doesn’t exist.' ), array( 'status' => 404 ) );
		}
		return $b;
	}

	/** Everything the manage page shows. */
	private static function state( $extra = array() ) {
		$s    = BCAR_Store::settings();
		$next = wp_next_scheduled( BCAR_Source::HOOK );
		return $extra + array(
			'settings' => array( 'repo' => $s['repo'], 'has_token' => '' !== $s['token'], 'auto' => $s['auto'], 'open_to' => $s['open_to'], 'viewers' => $s['viewers'], 'referees' => $s['referees'] ),
			'log'      => array_reverse( BCAR_Store::log() ),
			'last'     => get_option( 'bcar_last_import' ) ? get_option( 'bcar_last_import' ) : null,
			'next'     => $next ? gmdate( 'Y-m-d\TH:i:s\Z', $next ) : null,
			'bouts'    => array_map( function ( $b ) {
				return $b + array( 'ring_guess' => $b['ring']['sure'] ? null : BCAR_Store::ring_guess( $b ) );
			}, BCAR_Store::all( true ) ),
			'judging'  => BCAR_Judging::listing(),   // null when the Competitions plugin isn't here
			'tags'     => BCAR_Tags::totals(),
			'ref_tags' => BCAR_Referee::totals(),
			'version'  => BCAR_VERSION,
		);
	}

	/** One kind of tags: a person's own on a bout (read, save, remove), and everyone's as one file. */
	private static function tags( $path, $class, $who, $fields ) {
		self::add( 'GET', '/bouts/' . self::TAG . $path, function ( $r ) use ( $class ) {
			$b = self::seen( $r['tag'] );
			return is_wp_error( $b ) ? $b : array( 'tags' => $class::mine( $b['tag'], get_current_user_id() ) );
		}, $who );

		self::add( 'POST', '/bouts/' . self::TAG . $path, function ( $r ) use ( $class, $fields ) {
			$b = self::seen( $r['tag'] );
			if ( is_wp_error( $b ) ) {
				return $b;
			}
			$in = (array) $r->get_json_params();
			if ( isset( $in['remove'] ) ) {
				$gone = $class::remove( $b['tag'], get_current_user_id(), $in['remove'] );
				return is_wp_error( $gone ) ? $gone : array( 'removed' => true );
			}
			$saved = $class::save( $b, get_current_user_id(), array_intersect_key( $in, array_flip( $fields ) ) );
			return is_wp_error( $saved ) ? $saved : array( 'saved' => $saved );
		}, $who );

		// what the analysis learns from: for the people who manage (and for the analysis itself, signed in as one of them
		// with an application password)
		self::add( 'GET', $path . '/export', function ( $r ) use ( $class ) {
			$only = is_string( $r['bout'] ) && preg_match( BCAR_Store::TAG, $r['bout'] ) ? $r['bout'] : '';
			return $class::export( $only );
		}, 'export' );
	}

	public static function routes() {
		self::add( 'GET', '/bouts', function () {
			return array_map( array( __CLASS__, 'open' ), BCAR_Store::all( BCAR_Access::settings() ) );
		}, 'views' );

		self::add( 'GET', '/bouts/' . self::TAG, function ( $r ) {
			$b = self::seen( $r['tag'] );
			return is_wp_error( $b ) ? $b : self::open( $b );
		}, 'views' );

		// the wireframes, which the page fetches only when someone asks to see them
		self::add( 'GET', '/bouts/' . self::TAG . '/poses', function ( $r ) {
			$b = self::seen( $r['tag'] );
			if ( is_wp_error( $b ) ) {
				return $b;
			}
			$p = BCAR_View::poses( $b['data'] );
			return $p ? $p : new WP_Error( 'none', BCAR_Text::t( 'This bout has no wireframes.' ), array( 'status' => 404 ) );
		}, 'views' );

		// tagging: each person reads and changes their own tags only. The punches and the referee are tagged by different
		// people, and each has its own part of the server
		self::tags( '/tags', 'BCAR_Tags', 'athlete', array( 'kind', 'who', 't', 'end', 'verdict', 'landed', 'type' ) );
		self::tags( '/referee-tags', 'BCAR_Referee', 'referee', array( 't', 'verdict', 'action', 'to', 'reason', 'start', 'end' ) );

		self::add( 'GET', '/state', function () {
			return self::state();
		} );

		self::add( 'POST', '/settings', function ( $r ) {
			$in = (array) $r->get_json_params();
			$s  = BCAR_Store::save_settings( array_intersect_key( $in, array_flip( array( 'repo', 'token', 'clear_token', 'auto', 'open_to', 'viewers', 'referees' ) ) ) );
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
			$b  = BCAR_Store::change( $r['tag'], array_intersect_key( $in, array_flip( array( 'animation', 'status', 'ring_ft' ) ) ) );
			return is_wp_error( $b ) ? $b : self::state();
		} );
	}
}
