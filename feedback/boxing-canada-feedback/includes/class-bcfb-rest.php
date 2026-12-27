<?php
/**
 * What the browser asks for: /wp-json/bcfb/v1/... Sending in a form and reading public graphs is open to everyone; the rest
 * needs a manager, or someone who may read the form's results. Error texts are in English and translated in the browser.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCFB_REST {

	const NS     = 'bcfb/v1';
	const SIGNIN = 'Sign in to fill in this form.';
	const DONE   = 'You have already answered. Thank you!';
	const MAX_HOUR = 300;   // answers per hour from one address: a whole venue may share one

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	private static function no( $text = 'You don’t have access to this.', $status = 403, $data = array() ) {
		return new WP_Error( 'no', $text, array( 'status' => $status ) + $data );
	}

	/** @param string $need 'open' (everyone), 'staff' (managers), 'reads' (may see form {f}'s results), 'in' (reads any form). */
	private static function route( $method, $path, $need, $fn ) {
		$path = str_replace( array( '{f}', '{id}', '{slug}', '{g}' ), array( '(?P<f>\d+)', '(?P<id>\d+)', '(?P<slug>[a-z0-9-]+)', '(?P<g>[a-f0-9]{12})' ), $path );
		register_rest_route(
			self::NS,
			$path,
			array(
				'methods'             => $method,
				'permission_callback' => function () use ( $need ) {
					return 'open' === $need || is_user_logged_in() ? true : self::no( 'Sign in first.', 401 );
				},
				'callback'            => function ( $req ) use ( $need, $fn ) {
					nocache_headers();
					if ( ( 'staff' === $need && ! BCFB_Access::manages() ) || ( 'in' === $need && ! BCFB_Access::staff() ) ) {
						return self::no();
					}
					$form = $req['f'] ? BCFB_DB::form( (int) $req['f'] ) : null;
					if ( $req['f'] && ( ! $form || ! BCFB_Access::reads( $form ) ) ) {
						return self::no( 'This form no longer exists, or isn’t open to you.', 404 );
					}
					return $fn( $req, $form );
				},
			)
		);
	}

	private static function body( $req ) {
		$d = $req->get_json_params();
		return is_array( $d ) ? $d : array();
	}

	private static function str( $d, $k ) {
		return isset( $d[ $k ] ) && is_scalar( $d[ $k ] ) ? (string) $d[ $k ] : '';
	}

	public static function routes() {
		/* ---- everyone ---- */
		self::route( 'POST', '/fill/{slug}', 'open', function ( $req ) {
			return self::fill( BCFB_DB::by_slug( $req['slug'] ), self::body( $req ) );
		} );
		self::route( 'POST', '/fill/{slug}/file', 'open', function ( $req ) {
			return self::file( BCFB_DB::by_slug( $req['slug'] ), $req );
		} );
		self::route( 'GET', '/graph/{g}', 'open', function ( $req ) {
			$d = BCFB_Graphs::open( $req['g'] );
			if ( ! $d ) {
				return self::no( 'This graph isn’t public.', 404 );
			}
			if ( 'csv' === $req['format'] ) {
				header( 'Content-Type: text/csv; charset=utf-8' );
				header( 'Content-Disposition: attachment; filename="feedback-' . $req['g'] . '.csv"' );
				$out = fopen( 'php://output', 'w' ); // phpcs:ignore
				fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore
				foreach ( BCFB_Graphs::table( $d, 'fr' === $req['lang'] ? 'fr' : 'en' ) as $r ) {
					fputcsv( $out, array_map( array( __CLASS__, 'cell' ), $r ), ',', '"', '' );
				}
				exit;
			}
			$res = rest_ensure_response( $d );
			$res->header( 'Access-Control-Allow-Origin', '*' );
			$res->header( 'Cache-Control', 'public, max-age=300' );
			return $res;
		} );

		/* ---- forms ---- */
		self::route( 'GET', '/forms', 'in', function () {
			return self::listed();
		} );
		self::route( 'POST', '/forms', 'staff', function ( $req ) {
			return self::make( self::body( $req ) );
		} );
		self::route( 'GET', '/forms/{f}', 'staff', function ( $req, $f ) {
			return self::editable( $f );
		} );
		self::route( 'POST', '/forms/{f}', 'staff', function ( $req, $f ) {
			return self::save( $f, self::body( $req ) );
		} );
		self::route( 'POST', '/forms/{f}/publish', 'staff', function ( $req, $f ) {
			return self::publish( $f, ! empty( self::body( $req )['off'] ) );
		} );
		self::route( 'DELETE', '/forms/{f}', 'staff', function ( $req, $f ) {
			return self::delete( $f );
		} );
		self::route( 'POST', '/import', 'staff', function ( $req ) {
			return BCFB_Import::run( self::body( $req ) );
		} );
		self::route( 'POST', '/pictures', 'staff', function ( $req ) {
			$n = BCFB_Files::picture( $req->get_file_params()['file'] ?? null );
			return is_wp_error( $n ) ? $n : array( 'file' => $n );
		} );
		self::route( 'POST', '/translate', 'staff', function ( $req ) {
			return BCFB_Translate::many( (array) ( self::body( $req )['texts'] ?? array() ) );
		} );

		/* ---- sending ---- */
		self::route( 'GET', '/forms/{f}/send', 'staff', function ( $req, $f ) {
			return self::sending( $f );
		} );
		self::route( 'POST', '/forms/{f}/subjects', 'staff', function ( $req, $f ) {
			$d     = self::body( $req );
			$label = trim( self::str( $d, 'label' ) );
			$fr    = trim( self::str( $d, 'label_fr' ) );
			if ( '' === $label || '' === $fr ) {
				return self::no( 'Give the name in English and in French.', 400 );
			}
			BCFB_DB::subject( $f->id, sanitize_title( $label ) ? $label : BCFB_DB::token( 4 ), $label, $fr );
			return self::sending( $f );
		} );
		self::route( 'POST', '/forms/{f}/invites', 'staff', function ( $req, $f ) {
			return self::invite( $f, self::body( $req ) );
		} );
		self::route( 'POST', '/forms/{f}/remind', 'staff', function ( $req, $f ) {
			return self::remind( $f );
		} );

		/* ---- results ---- */
		self::route( 'GET', '/forms/{f}/results', 'reads', function ( $req, $f ) {
			$items = BCFB_DB::items( $f );
			$list  = BCFB_DB::responses( $f->id, self::filter( $req ) );
			return array( 'form' => self::names( $f ), 'items' => array_values( $items ), 'stats' => (object) BCFB_Stats::summary( $items, $list ), 'n' => count( $list ), 'all' => BCFB_DB::count( $f->id ), 'days' => (object) self::days( $list ), 'subjects' => (object) BCFB_DB::subjects( $f->id ) );
		} );
		self::route( 'GET', '/forms/{f}/responses', 'reads', function ( $req, $f ) {
			return BCFB_DB::responses( $f->id, self::filter( $req ) + array( 'limit' => max( 1, min( 500, (int) $req['limit'] ) ), 'offset' => max( 0, (int) $req['offset'] ) ) );
		} );
		self::route( 'DELETE', '/forms/{f}/responses/{id}', 'staff', function ( $req, $f ) {
			global $wpdb;
			$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . BCFB_DB::t( 'responses' ) . ' WHERE id = %d AND form_id = %d', $req['id'], $f->id ) ); // phpcs:ignore
			if ( $r ) {
				BCFB_Files::remove( $f->id, BCFB_DB::json( $r->answers ) );
				$wpdb->delete( BCFB_DB::t( 'responses' ), array( 'id' => $r->id ) );
			}
			return array( 'ok' => true );
		} );

		/* ---- graphs ---- */
		self::route( 'GET', '/graphs', 'in', function () {
			$out = array();
			foreach ( BCFB_Graphs::all() as $g ) {
				if ( self::graph_ok( $g->form_id ) ) {
					$out[] = self::graph( $g );
				}
			}
			return $out;
		} );
		self::route( 'POST', '/graphs/try', 'in', function ( $req ) {
			$d = self::body( $req );
			if ( ! self::graph_ok( (int) ( $d['form'] ?? 0 ) ) ) {
				return self::no();
			}
			$r = BCFB_Graphs::numbers( (int) ( $d['form'] ?? 0 ), BCFB_Graphs::clean( $d ), ! empty( $d['as_public'] ) );
			return $r ? $r : self::no( 'This form no longer exists, or isn’t open to you.', 404 );
		} );
		self::route( 'POST', '/graphs', 'staff', function ( $req ) {
			$d = self::body( $req );
			$t = self::str( $d, 'token' );
			if ( '' !== $t && ! BCFB_Graphs::get( $t ) ) {
				return self::no( 'This graph no longer exists.', 404 );
			}
			$c = BCFB_Graphs::clean( $d );
			if ( $c['public'] && ( ( '' !== $c['title'] && '' === $c['title_fr'] ) || ( '' !== $c['note'] && '' === $c['note_fr'] ) ) ) {
				return self::no( 'A public graph needs its title and note in French too.', 400 );
			}
			return self::graph( BCFB_Graphs::put( $t, 'compare' === $c['type'] ? 0 : (int) ( $d['form'] ?? 0 ), $c ) );
		} );
		self::route( 'DELETE', '/graphs/{g}', 'staff', function ( $req ) {
			global $wpdb;
			$wpdb->delete( BCFB_DB::t( 'graphs' ), array( 'token' => $req['g'] ) );
			delete_transient( 'bcfb_g_' . $req['g'] );
			return array( 'ok' => true );
		} );
	}

	/** A cell of a spreadsheet must not run as a formula. */
	public static function cell( $v ) {
		return is_string( $v ) && preg_match( '/^[=+\-@\t]/', $v ) && ! is_numeric( $v ) ? "'" . $v : $v;
	}

	/* ------------------------------------------------ filling in */

	/** Why this person can't fill in the form now ('' when they can). $i: their invitation; $about: a known subject or ''. */
	public static function refuses( $f, $i, $about ) {
		$why = BCFB_DB::closed( $f );
		if ( $why ) {
			return $why;
		}
		$s   = $f->settings;
		$uid = get_current_user_id();
		if ( $i ) {
			return $s['once'] && $i->done ? self::DONE : '';
		}
		if ( 'invited' === $s['who'] ) {
			return 'This form is only for people who were invited. Use the link you were sent.';
		}
		if ( 'signed' === $s['who'] && ! $uid ) {
			return self::SIGNIN;
		}
		if ( $s['once'] && $uid ) {
			global $wpdb;
			$doc = BCFB_Access::portal_doc( $uid );
			// answered with this account before, about the same thing (or with the invitation they got for it)
			if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . BCFB_DB::t( 'invites' ) . " WHERE form_id = %d AND done = 1 AND about = %s AND ( user_id = %d OR ( portal_id <> '' AND portal_id = %s ) ) LIMIT 1", $f->id, $about, $uid, $doc ? $doc['id'] : '' ) ) ) { // phpcs:ignore
				return self::DONE;
			}
		}
		return '';
	}

	/** Slows down one address that sends far more than people do. The address itself is not kept. */
	private static function busy( $what ) {
		$k = 'bcfb_' . $what . '_' . substr( wp_hash( ( isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '' ) . gmdate( 'YmdH' ) ), 0, 20 ); // phpcs:ignore
		$n = (int) get_transient( $k );
		set_transient( $k, $n + 1, HOUR_IN_SECONDS );
		return $n >= self::MAX_HOUR;
	}

	private static function fill( $f, $d ) {
		global $wpdb;
		if ( ! $f ) {
			return self::no( 'This form doesn’t exist. Check the link.', 404 );
		}
		$i     = BCFB_People::by_token( $d['i'] ?? '' );
		$i     = $i && (int) $i->form_id === $f->id ? $i : null;
		$about = $i ? $i->about : substr( sanitize_title( self::str( $d, 'about' ) ), 0, 60 );
		$about = isset( BCFB_DB::subjects( $f->id )[ $about ] ) ? $about : '';
		$why   = self::refuses( $f, $i, $about );
		if ( $why ) {
			return self::no( $why, 409 );
		}
		if ( '' !== self::str( $d, 'website' ) ) {
			return array( 'ok' => true );   // a field people don't see: a robot filled it in
		}
		if ( ! $i && self::busy( 'fill' ) ) {
			return self::no( 'Too many answers came from your network. Try again in an hour.', 429 );
		}
		$map = BCFB_DB::map( $f, $f->version );
		list( $keep, $bad ) = BCFB_Form::answers( $map, $d['answers'] ?? array() );
		foreach ( BCFB_Form::items( $map ) as $id => $q ) {
			foreach ( 'file' === $q['kind'] && isset( $keep[ $id ] ) ? $keep[ $id ] : array() as $x ) {
				if ( ! BCFB_Files::exists( $f->id, $x['file'] ) ) {
					$bad[ $id ] = 'The file did not arrive. Add it again.';
				}
			}
		}
		if ( $bad ) {
			// also when the form was changed while it was being filled in
			return self::no( (int) ( $d['version'] ?? 0 ) === $f->version ? 'Some answers need another look.' : 'This form was changed a moment ago. Reload the page; your answers are kept.', 422, array( 'items' => $bad ) );
		}
		if ( ! $keep ) {
			return self::no( 'Answer at least one question first.', 422 );
		}
		$anon = $f->settings['anonymous'];
		$uid  = get_current_user_id();
		$once = $f->settings['once'];
		if ( ! $i && $uid ) {
			$i = BCFB_People::invite( $f, BCFB_People::from_wp( $uid ), array( 'key' => $about, 'once' => 'self:' . $about ) + ( '' !== $about ? array( 'en' => '' ) : array() ), 'self' );
		}
		// first the mark that they answered: of two clicks at once, one gets through
		if ( $i && ! $wpdb->update( BCFB_DB::t( 'invites' ), array( 'done' => 1 ), array( 'id' => $i->id, 'done' => 0 ) ) && $once ) {
			return self::no( self::DONE, 409 );
		}
		$ok = $wpdb->insert( BCFB_DB::t( 'responses' ), array(
			'id'           => random_int( 1000000000, 9000000000000000 ),   // not in order: the order could tell who it was
			'form_id'      => $f->id,
			'version'      => $f->version,
			'about'        => $about,
			'lang'         => 'fr' === self::str( $d, 'lang' ) ? 'fr' : 'en',
			'user_id'      => $anon ? 0 : ( $i && $i->user_id ? (int) $i->user_id : $uid ),
			'name'         => $anon || ! $i ? '' : $i->name,
			'email'        => $anon || ! $i ? '' : $i->email,
			'answers'      => wp_json_encode( $keep ),
			'submitted_at' => $anon ? gmdate( 'Y-m-d 00:00:00' ) : BCFB_DB::now(),   // the time could tell who it was
		) );
		if ( ! $ok ) {
			if ( $i ) {
				$wpdb->update( BCFB_DB::t( 'invites' ), array( 'done' => 0 ), array( 'id' => $i->id ) );
			}
			return self::no( 'The website could not keep your answers. Try again.', 500 );
		}
		do_action( 'bcfb_answered', $f->id, $about );
		return array( 'ok' => true );
	}

	private static function file( $f, $req ) {
		$i = $f ? BCFB_People::by_token( (string) $req['i'] ) : null;
		$i = $i && (int) $i->form_id === $f->id ? $i : null;
		if ( ! $f || ( ! $i && ! is_user_logged_in() ) || self::refuses( $f, $i, substr( sanitize_title( (string) $req['about'] ), 0, 60 ) ) ) {
			return self::no();
		}
		$q = BCFB_Form::items( BCFB_DB::map( $f, $f->version ) )[ (string) $req['item'] ] ?? null;
		if ( ! $q || 'file' !== $q['kind'] ) {
			return self::no( 'This form was changed a moment ago. Reload the page; your answers are kept.', 409 );
		}
		if ( self::busy( 'file' ) ) {
			return self::no( 'Too many answers came from your network. Try again in an hour.', 429 );
		}
		$up = $req->get_file_params()['file'] ?? null;
		$n  = BCFB_Files::sent( $f->id, $q, $up );
		return is_wp_error( $n ) ? $n : array( 'file' => $n, 'name' => mb_substr( sanitize_text_field( $up['name'] ), 0, 200 ) );
	}

	/* ------------------------------------------------ forms */

	private static function names( $f ) {
		$s = $f->settings;
		return array( 'id' => $f->id, 'slug' => $f->slug, 'status' => $f->status, 'version' => $f->version, 'title' => $s['title'], 'title_fr' => $s['title_fr'], 'program' => $s['program'], 'anonymous' => (bool) $s['anonymous'], 'min_public' => (int) $s['min_public'], 'url' => BCFB_Page::form_url( $f ) );
	}

	private static function listed() {
		global $wpdb;
		$n = array();
		foreach ( $wpdb->get_results( 'SELECT form_id, COUNT(*) AS n, MAX(submitted_at) AS last FROM ' . BCFB_DB::t( 'responses' ) . ' GROUP BY form_id' ) as $r ) { // phpcs:ignore
			$n[ $r->form_id ] = $r;
		}
		$out = array();
		foreach ( BCFB_DB::forms() as $f ) {
			if ( BCFB_Access::reads( $f ) ) {
				$out[] = self::names( $f ) + array( 'answers' => (int) ( $n[ $f->id ]->n ?? 0 ), 'last' => BCFB_DB::iso( $n[ $f->id ]->last ?? null ), 'auto' => $f->settings['auto'], 'closed' => 'published' === $f->status && BCFB_DB::closed( $f ) );
			}
		}
		return $out;
	}

	private static function make( $d ) {
		$t  = trim( sanitize_text_field( self::str( $d, 'title' ) ) );
		$fr = trim( sanitize_text_field( self::str( $d, 'title_fr' ) ) );
		if ( '' === $t ) {
			return self::no( 'Give the form a name.', 400 );
		}
		$from = array( 'settings' => array(), 'map' => array( 'sections' => array( array( 'id' => 's' . BCFB_DB::token( 4 ), 'items' => array() ) ) ) );
		$copy = ! empty( $d['copy'] ) ? BCFB_DB::form( (int) $d['copy'] ) : null;
		$tpl  = BCFB_DB::templates()[ self::str( $d, 'template' ) ] ?? null;
		if ( $copy ) {
			$from = array( 'settings' => $copy->settings, 'map' => BCFB_DB::map( $copy, 0 ) );
		} elseif ( $tpl ) {
			$from = $tpl;
		}
		$from['settings'] = array_merge( $from['settings'], array( 'title' => mb_substr( $t, 0, 190 ), 'title_fr' => mb_substr( $fr, 0, 190 ), 'auto' => array(), 'from' => '', 'until' => '' ) );
		return array( 'id' => BCFB_DB::create( $from ) );
	}

	/** Is the draft what people already get? Ticking off a checked translation is not a change to them. */
	private static function unchanged( $a, $b ) {
		return wp_json_encode( $a['sections'] ) === wp_json_encode( $b['sections'] );
	}

	private static function editable( $f ) {
		$f     = BCFB_DB::form( $f->id );
		$draft = BCFB_DB::map( $f, 0 );
		$out   = $draft;
		$out['copied'] = (object) $out['copied'];
		return self::names( $f ) + array( 'rev' => $f->rev, 'changed' => $f->version && ! self::unchanged( $draft, BCFB_DB::map( $f, $f->version ) ), 'settings' => $f->settings, 'map' => $out, 'problems' => BCFB_Form::problems( $draft, $f->settings ), 'french' => BCFB_Form::french( $draft, $f->settings ), 'translator' => BCFB_Translate::state(), 'answers' => BCFB_DB::count( $f->id ), 'told' => BCFB_DB::count( $f->id, true ) > 0 );
	}

	private static function save( $f, $d ) {
		global $wpdb;
		$row = array( 'rev' => $f->rev + 1, 'updated_at' => BCFB_DB::now() );
		$map = isset( $d['map'] ) ? BCFB_Form::clean( $d['map'] ) : BCFB_DB::map( $f, 0 );
		$s   = $f->settings;
		$n   = isset( $d['settings'] ) && is_array( $d['settings'] ) ? $d['settings'] : array();
		foreach ( array( 'title', 'title_fr', 'mail_subject', 'mail_subject_fr' ) as $k ) {
			$s[ $k ] = BCFB_Form::text( $n[ $k ] ?? $s[ $k ], false, 190 );
		}
		foreach ( array( 'about', 'about_fr', 'thanks', 'thanks_fr', 'mail_body', 'mail_body_fr' ) as $k ) {
			$s[ $k ] = BCFB_Form::text( $n[ $k ] ?? $s[ $k ], true );
		}
		$s['title']      = '' === $s['title'] ? $f->settings['title'] : $s['title'];
		$s['program']    = in_array( $n['program'] ?? '', BCFB_DB::PROGRAMS, true ) ? $n['program'] : $s['program'];
		$s['who']        = in_array( $n['who'] ?? '', array( 'anyone', 'signed', 'invited' ), true ) ? $n['who'] : $s['who'];
		$s['wait']       = max( 0, min( 365, (int) ( $n['wait'] ?? $s['wait'] ) ) );
		$s['min_public'] = max( 3, min( 100, (int) ( $n['min_public'] ?? $s['min_public'] ) ) );
		foreach ( array( 'once', 'by_portal', 'by_email' ) as $k ) {
			$s[ $k ] = (bool) ( $n[ $k ] ?? $s[ $k ] );
		}
		$anon = (bool) ( $n['anonymous'] ?? $s['anonymous'] );
		if ( $anon !== (bool) $s['anonymous'] && BCFB_DB::count( $f->id, true ) ) {
			return self::no( 'People already answered, and were told whether their answers are anonymous. Copy the form to change this.', 409 );
		}
		$s['anonymous'] = $anon;
		foreach ( array( 'from', 'until' ) as $k ) {
			$v       = $n[ $k ] ?? $s[ $k ];
			$s[ $k ] = is_string( $v ) && preg_match( '/^\d{4}-\d\d-\d\d$/', $v ) ? $v : '';
		}
		if ( isset( $n['auto'] ) ) {
			$s['auto'] = array_values( array_intersect( array_keys( BCFB_People::triggers() ), (array) $n['auto'] ) );
		}
		if ( isset( $n['viewers'] ) && is_array( $n['viewers'] ) ) {
			$s['viewers'] = array_values( array_unique( array_filter( array_map( function ( $e ) {
				return strtolower( sanitize_email( is_string( $e ) ? $e : '' ) );
			}, $n['viewers'] ) ) ) );
		}
		// settings work at once, also on a published form: they may not make it one that couldn't be published
		if ( 'published' === $f->status ) {
			$live = BCFB_DB::map( $f, $f->version );
			if ( BCFB_Form::problems( $live, $s ) ) {
				return self::no( BCFB_Form::problems( $live, $s )[0]['text'], 409 );
			}
			foreach ( BCFB_Form::french( array( 'sections' => array(), 'copied' => array() ), $s ) as $k ) {
				if ( in_array( substr( $k, 2 ), array( 'title', 'about', 'thanks' ), true ) && '' !== $f->settings[ substr( $k, 2 ) . '_fr' ] ) {
					return self::no( 'This form is published, so its French can’t be empty.', 409 );
				}
			}
		}
		$row['draft']    = wp_json_encode( $map );
		$row['settings'] = wp_json_encode( $s );
		if ( ! $wpdb->update( BCFB_DB::t( 'forms' ), $row, array( 'id' => $f->id, 'rev' => (int) ( $d['rev'] ?? 0 ) ) ) ) {
			return self::no( 'This form was changed in another window. Reload the page to get those changes.', 409 );
		}
		return self::editable( $f );
	}

	private static function publish( $f, $off ) {
		global $wpdb;
		$t = BCFB_DB::t( 'forms' );
		if ( $off ) {
			$wpdb->update( $t, array( 'status' => 'closed' ), array( 'id' => $f->id ) );
			return self::editable( $f );
		}
		$draft = BCFB_DB::map( $f, 0 );
		$p     = BCFB_Form::problems( $draft, $f->settings );
		if ( $p ) {
			return self::no( $p[0]['text'], 409 );
		}
		if ( BCFB_Form::french( $draft, $f->settings ) ) {
			return self::no( 'The French version has to be complete before the form can be published.', 409 );
		}
		$v = $f->version;
		foreach ( BCFB_DB::maps( $f->id ) as $before ) {
			$draft = BCFB_Form::clean( BCFB_Form::renew( $draft, $before, function () { return 'q' . BCFB_DB::token( 5 ); } ) );
		}
		if ( ! $v || ! self::unchanged( $draft, BCFB_DB::map( $f, $v ) ) ) {
			++$v;
			if ( ! $wpdb->insert( BCFB_DB::t( 'versions' ), array( 'form_id' => $f->id, 'version' => $v, 'map' => wp_json_encode( $draft ), 'published_by' => get_current_user_id(), 'published_at' => BCFB_DB::now() ) ) ) {
				return self::no( 'The website could not publish the form. Try again.', 500 );
			}
		}
		$wpdb->update( $t, array( 'status' => 'published', 'version' => $v, 'draft' => wp_json_encode( $draft ), 'rev' => $f->rev + 1 ), array( 'id' => $f->id ) );
		return self::editable( $f );
	}

	private static function delete( $f ) {
		global $wpdb;
		if ( BCFB_DB::count( $f->id ) ) {
			return self::no( 'People have answered this form, so it is kept. Close it instead.', 409 );
		}
		foreach ( array( 'versions', 'subjects', 'invites', 'graphs' ) as $t ) {
			$wpdb->delete( BCFB_DB::t( $t ), array( 'form_id' => $f->id ) );
		}
		$wpdb->delete( BCFB_DB::t( 'forms' ), array( 'id' => $f->id ) );
		return array( 'ok' => true );
	}

	/* ------------------------------------------------ sending */

	private static function sending( $f ) {
		global $wpdb;
		$list = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . BCFB_DB::t( 'invites' ) . " WHERE form_id = %d AND state <> 'self' ORDER BY id DESC LIMIT 1000", $f->id ) ); // phpcs:ignore
		$sum  = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS n, SUM(done) AS done FROM ' . BCFB_DB::t( 'invites' ) . " WHERE form_id = %d AND state <> 'self'", $f->id ) ); // phpcs:ignore
		$subs = array();
		foreach ( BCFB_DB::subjects( $f->id ) as $k => $l ) {
			$subs[] = array( 'key' => $k, 'label' => $l['en'], 'label_fr' => $l['fr'], 'url' => BCFB_Page::form_url( $f, array( 'about' => $k ) ) );
		}
		return array( 'form' => self::names( $f ), 'open' => ! BCFB_DB::closed( $f ), 'who' => $f->settings['who'], 'subjects' => $subs, 'n' => (int) $sum->n, 'done' => (int) $sum->done, 'mail' => BCFB_People::mail_mode(), 'invites' => array_map( function ( $i ) {
			return array( 'name' => $i->name, 'email' => $i->email, 'about' => $i->about, 'state' => $i->state, 'sent' => BCFB_DB::iso( $i->sent_at ), 'due' => BCFB_DB::iso( $i->send_after ), 'reminded' => BCFB_DB::iso( $i->reminded_at ), 'done' => (bool) $i->done );
		}, $list ) );
	}

	/** Up to 25 people per request; the browser sends the rest in turn. */
	private static function invite( $f, $d ) {
		if ( BCFB_DB::closed( $f ) ) {
			return self::no( 'Publish the form first.', 409 );
		}
		$about = self::str( $d, 'about' );
		$subs  = BCFB_DB::subjects( $f->id );
		$out   = array( 'sent' => 0, 'before' => 0, 'bad' => array() );
		foreach ( array_slice( (array) ( $d['people'] ?? array() ), 0, 25 ) as $who ) {
			$who = is_string( $who ) ? trim( sanitize_text_field( $who ) ) : '';
			$p   = null;
			$doc = '' !== $who && class_exists( 'BCP_Accounts' ) && method_exists( 'BCP_Accounts', 'find_member' ) ? BCP_Accounts::find_member( $who ) : null;
			if ( $doc ) {
				$p = BCFB_People::from_portal( $doc );
			} elseif ( is_email( $who ) ) {
				$u = get_user_by( 'email', $who );
				$p = $u ? BCFB_People::from_wp( $u->ID ) : array( 'email' => $who );
			}
			if ( ! $p ) {
				$out['bad'][] = $who;
				continue;
			}
			$i = BCFB_People::invite( $f, $p, isset( $subs[ $about ] ) ? array( 'key' => $about ) : array() );
			if ( $i && 'waiting' === $i->state ) {
				$sent = BCFB_People::send( $i );
				$out[ $sent['portal'] || $sent['email'] ? 'sent' : 'bad' ] = $sent['portal'] || $sent['email'] ? $out['sent'] + 1 : array_merge( $out['bad'], array( $who ) );
			} else {
				++$out['before'];
			}
		}
		return $out;
	}

	/** Reminds people who haven't answered, at most once every three days each, 25 per request. */
	private static function remind( $f ) {
		global $wpdb;
		if ( BCFB_DB::closed( $f ) ) {
			return self::no( 'Publish the form first.', 409 );
		}
		$ago  = gmdate( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS );
		$list = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . BCFB_DB::t( 'invites' ) . " WHERE form_id = %d AND done = 0 AND state = 'sent' AND sent_at < %s AND ( reminded_at IS NULL OR reminded_at < %s ) ORDER BY id LIMIT 25", $f->id, $ago, $ago ) ); // phpcs:ignore
		foreach ( $list as $i ) {
			BCFB_People::send( $i, true );
		}
		return array( 'sent' => count( $list ), 'more' => 25 === count( $list ) );
	}

	/* ------------------------------------------------ results and graphs */

	private static function filter( $req ) {
		$out = array();
		foreach ( array( 'about', 'from', 'to', 'lang' ) as $k ) {
			$out[ $k ] = is_string( $req[ $k ] ) ? sanitize_text_field( $req[ $k ] ) : '';
		}
		return $out;
	}

	private static function days( $list ) {
		$out = array();
		foreach ( $list as $r ) {
			$d         = substr( $r['at'], 0, 10 );
			$out[ $d ] = ( $out[ $d ] ?? 0 ) + 1;
		}
		ksort( $out );
		return $out;
	}

	/** May the person see this form's graphs? 0: a graph over several forms, for managers. */
	private static function graph_ok( $form_id ) {
		$f = $form_id ? BCFB_DB::form( $form_id ) : null;
		return $f ? BCFB_Access::reads( $f ) : BCFB_Access::manages();
	}

	private static function graph( $g ) {
		return array( 'token' => $g->token, 'form' => $g->form_id, 'json' => BCFB_Graphs::url( $g->token ), 'page' => add_query_arg( 'graph', $g->token, BCFB_Page::url() ) ) + $g->settings + array( 'data' => BCFB_Graphs::numbers( $g->form_id, $g->settings, $g->settings['public'] ) );
	}
}
