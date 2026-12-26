<?php
/**
 * What the browser asks for: /wp-json/bcl/v1/... Everything needs a signed-in person; each route then checks what
 * that person may do with the course. Error texts are in English and translated in the browser (assets/i18n.js).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCL_REST {

	const NS = 'bcl/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	private static function no( $text = 'You don’t have access to this.', $status = 403 ) {
		return new WP_Error( 'no', $text, array( 'status' => $status ) );
	}

	/**
	 * @param string $need Who the route is for: 'in' (signed in), 'sees', 'teaches' or 'manages' the course {c}, 'staff' (manages courses in general).
	 */
	private static function route( $method, $path, $need, $fn ) {
		$path = str_replace( array( '{c}', '{a}', '{s}' ), array( '(?P<c>\d+)', '(?P<a>\d+)', '(?P<s>\d+)' ), $path );
		register_rest_route(
			self::NS,
			$path,
			array(
				'methods'             => $method,
				'permission_callback' => function () {
					return is_user_logged_in() ? true : self::no( 'Sign in first.', 401 );
				},
				'callback'            => function ( $req ) use ( $need, $fn ) {
					nocache_headers();
					if ( 'staff' === $need && ! BCL_Access::manages() ) {
						return self::no();
					}
					$course = null;
					$s      = null;
					if ( $req['s'] ) {
						$s = BCL_Live::get( (int) $req['s'] );
						if ( ! $s ) {
							return self::no( 'This class no longer exists.', 404 );
						}
					}
					if ( $req['c'] || $s ) {
						$course = BCL_DB::course( (int) ( $s ? $s->course_id : $req['c'] ) );
						$ok     = $course && ( 'manages' === $need ? BCL_Access::manages() : ( 'teaches' === $need ? BCL_Access::instructs( $course ) : BCL_Access::sees( $course ) ) );
						if ( ! $ok ) {
							return self::no( 'This course isn’t open to you.', 404 );
						}
					}
					return $fn( $req, $course, $s );
				},
			)
		);
	}

	private static function body( $req ) {
		$d = $req->get_json_params();
		return is_array( $d ) ? $d : array();
	}

	public static function routes() {
		/* ---- learners ---- */
		self::route( 'GET', '/courses', 'in', function () {
			return self::catalogue();
		} );
		self::route( 'POST', '/courses/{c}/enrol', 'sees', function ( $req, $c ) {
			BCL_Access::enrol( $c );
			return self::card( $c );
		} );
		self::route( 'POST', '/courses/{c}/start', 'sees', function ( $req, $c ) {
			$preview = ! empty( self::body( $req )['preview'] );
			if ( $preview ) {
				if ( ! BCL_Access::manages() ) {
					return self::no();
				}
				$p = BCL_Course::problems( BCL_DB::map( $c, 0 ) );
				if ( $p ) {
					return self::no( $p[0]['text'], 409 );
				}
			} else {
				$e = BCL_Access::enrol( $c );
				if ( ! $e || 'active' !== $e->status ) {
					return self::no( 'This course has to be paid for first.', 402 );
				}
				if ( 'published' !== $c->status || ! $c->version || ! $c->settings['self_paced'] ) {
					return self::no( 'This course is only given as a live class.', 409 );
				}
			}
			$id = BCL_Learners::start( $c, $preview );
			return is_wp_error( $id ) ? $id : array( 'attempt' => $id );
		} );
		self::route( 'GET', '/attempts/{a}', 'in', function ( $req ) {
			return self::step( $req, null );
		} );
		self::route( 'POST', '/attempts/{a}/go', 'in', function ( $req ) {
			return self::step( $req, function ( $map, $state, $d ) {
				return BCL_Course::go( $map, $state, (int) ( $d['to'] ?? 0 ) );
			} );
		} );
		self::route( 'POST', '/attempts/{a}/quiz', 'in', function ( $req ) {
			return self::step( $req, function ( $map, $state, $d ) {
				return BCL_Course::answer( $map, $state, (string) ( $d['item'] ?? '' ), $d['answers'] ?? array() );
			} );
		} );
		self::route( 'POST', '/attempts/{a}/choose', 'in', function ( $req ) {
			return self::step( $req, function ( $map, $state, $d ) {
				return BCL_Course::choose( $map, $state, (string) ( $d['option'] ?? '' ) );
			} );
		} );

		/* ---- live classes ---- */
		self::route( 'GET', '/live/{s}', 'sees', function ( $req, $c, $s ) {
			$host = BCL_Access::instructs( $c );
			if ( ! $host ) {
				$e = BCL_Access::enrol( $c );
				if ( ! $e || 'active' !== $e->status ) {
					return self::no( 'This course has to be paid for first.', 402 );
				}
			}
			$map = null;
			if ( $host && $c->version ) {
				$map = BCL_DB::map( $c, $s->version ? (int) $s->version : $c->version );
				foreach ( $map['sets'] as &$set ) {
					foreach ( $set['items'] as &$i ) {
						$i = BCL_Course::public_item( $i, true, true );
					}
					unset( $i );
				}
				unset( $set );
			}
			return array( 'session' => BCL_Live::summary( $s ), 'course' => self::names( $c ), 'files' => $c->version ? self::files( $c, $c->version ) : array(), 'host' => $host, 'map' => $map, 'state' => BCL_Live::state( $s, $c, $host ) );
		} );
		self::route( 'GET', '/live/{s}/state', 'sees', function ( $req, $c, $s ) {
			return BCL_Access::opens( $c ) ? BCL_Live::state( $s, $c, BCL_Access::instructs( $c ) ) : self::no();
		} );
		self::route( 'POST', '/live/{s}/control', 'teaches', function ( $req, $c, $s ) {
			$s = BCL_Live::control( $s, $c, self::body( $req ) );
			return is_wp_error( $s ) ? $s : BCL_Live::state( $s, $c, true );
		} );
		self::route( 'POST', '/live/{s}/answer', 'sees', function ( $req, $c, $s ) {
			if ( ! BCL_Access::opens( $c ) ) {
				return self::no();
			}
			$d = self::body( $req );
			$r = BCL_Live::answer( $s, $c, (string) ( $d['item'] ?? '' ), $d['answers'] ?? array() );
			return is_wp_error( $r ) ? $r : BCL_Live::state( $s, $c, BCL_Access::instructs( $c ) );
		} );
		self::route( 'GET', '/live/{s}/video', 'sees', function ( $req, $c, $s ) {
			return BCL_Access::opens( $c ) ? BCL_Live::video( $s, BCL_Access::instructs( $c ), (string) $req['lang'] ) : self::no();
		} );
		self::route( 'GET', '/live/{s}/report', 'teaches', function ( $req, $c, $s ) {
			return BCL_Live::report( $s );
		} );
		self::route( 'POST', '/courses/{c}/live', 'teaches', function ( $req, $c ) {
			$d  = self::body( $req );
			$id = (int) ( $d['id'] ?? 0 );
			$r  = BCL_Live::put( $c, $id, $d );
			return is_wp_error( $r ) ? $r : self::sessions( $c );
		} );
		self::route( 'DELETE', '/live/{s}', 'teaches', function ( $req, $c, $s ) {
			BCL_Live::remove( (int) $s->id );
			return self::sessions( $c );
		} );

		/* ---- running courses ---- */
		self::route( 'GET', '/manage/courses', 'in', function () {
			return self::managed();
		} );
		self::route( 'POST', '/manage/courses', 'staff', function ( $req ) {
			global $wpdb;
			$title = mb_substr( sanitize_text_field( self::body( $req )['title'] ?? '' ), 0, 190 );
			$fr    = mb_substr( sanitize_text_field( self::body( $req )['title_fr'] ?? '' ), 0, 190 );
			if ( '' === $title ) {
				return self::no( 'Give the course a name.', 400 );
			}
			$wpdb->insert( BCL_DB::t( 'courses' ), array( 'settings' => wp_json_encode( array_merge( BCL_DB::DEFAULTS, array( 'title' => $title, 'title_fr' => $fr ) ) ), 'draft' => wp_json_encode( array( 'start' => '', 'sets' => array() ) ), 'created_by' => get_current_user_id(), 'created_at' => BCL_DB::now(), 'updated_at' => BCL_DB::now() ) );
			return array( 'id' => (int) $wpdb->insert_id );
		} );
		self::route( 'GET', '/manage/courses/{c}', 'teaches', function ( $req, $c ) {
			return self::editable( $c );
		} );
		self::route( 'POST', '/manage/courses/{c}', 'manages', function ( $req, $c ) {
			return self::save_course( $c, self::body( $req ) );
		} );
		self::route( 'DELETE', '/manage/courses/{c}', 'manages', function ( $req, $c ) {
			return self::delete_course( $c );
		} );
		self::route( 'POST', '/manage/courses/{c}/publish', 'manages', function ( $req, $c ) {
			return self::publish( $c, ! empty( self::body( $req )['off'] ) );
		} );
		self::route( 'POST', '/manage/courses/{c}/files', 'manages', function ( $req, $c ) {
			$files = $req->get_file_params();
			$name  = BCL_Files::keep( $c->id, $files['file'] ?? null );
			return is_wp_error( $name ) ? $name : array( 'file' => $name );
		} );
		self::route( 'POST', '/manage/courses/{c}/deck', 'manages', function ( $req, $c ) {
			return BCL_Files::deck( $c->id, (string) $req['id'], (int) $req['at'], $req->get_body(), ! empty( $req['last'] ) );
		} );
		self::route( 'POST', '/manage/courses/{c}/attach', 'manages', function ( $req, $c ) {
			return BCL_Files::attach( $c->id, (string) $req['id'], (int) $req['at'], $req->get_body(), ! empty( $req['last'] ), (string) $req['name'] );
		} );
		self::route( 'POST', '/manage/translate', 'staff', function ( $req ) {
			$texts = self::body( $req )['texts'] ?? array();
			return BCL_Translate::many( is_array( $texts ) ? $texts : array() );
		} );
		self::route( 'GET', '/manage/google', 'staff', function ( $req ) {
			return BCL_Files::google( (string) $req['url'], (string) $req['as'] );
		} );
		self::route( 'GET', '/manage/courses/{c}/learners', 'teaches', function ( $req, $c ) {
			return BCL_Learners::report( $c->id );
		} );
		self::route( 'POST', '/manage/courses/{c}/learners', 'manages', function ( $req, $c ) {
			return self::change_learner( $c, self::body( $req ) );
		} );
		self::route( 'GET', '/manage/settings', 'staff', function () {
			return array( 'daily' => '' !== BCL_DB::setting( 'daily_key' ) );
		} );
		self::route( 'POST', '/manage/settings', 'staff', function ( $req ) {
			$s              = (array) get_option( 'bcl_settings', array() );
			$old            = $s['daily_key'] ?? '';
			$s['daily_key'] = trim( sanitize_text_field( self::body( $req )['daily_key'] ?? '' ) );
			update_option( 'bcl_settings', $s, false );
			if ( '' !== $s['daily_key'] && ! BCL_Live::daily_ok() ) {
				$s['daily_key'] = $old;
				update_option( 'bcl_settings', $s, false );
				return self::no( 'Daily did not accept this key. Check that all of it was copied.', 400 );
			}
			return array( 'daily' => '' !== $s['daily_key'] );
		} );
	}

	/* ------------------------------------------------------------------ learners */

	private static function names( $c ) {
		return array( 'id' => $c->id, 'title' => $c->settings['title'], 'title_fr' => $c->settings['title_fr'], 'about' => $c->settings['about'], 'about_fr' => $c->settings['about_fr'], 'pass_mark' => (int) $c->settings['pass_mark'] );
	}

	/** The files attached to a course, for whoever may have them. */
	private static function files( $c, $version ) {
		return ( $version ? BCL_Access::reads( $c ) : BCL_Access::manages() && ! empty( $c->draft ) ) ? BCL_Course::files( BCL_DB::map( $c, $version ) ) : array();
	}

	/** Is the draft what learners already have? Ticking off a checked translation is not a change to them. */
	private static function unchanged( $draft, $published ) {
		$draft['mt']     = $published['mt'] = array();
		$draft['copied'] = $published['copied'] = array();
		return wp_json_encode( BCL_Course::clean( $draft ) ) === wp_json_encode( BCL_Course::clean( $published ) );
	}

	/** A course as shown in the list, with where the signed-in person stands. */
	private static function card( $c, $sessions = null ) {
		$uid  = get_current_user_id();
		$e    = BCL_Access::enrolment( $c->id, $uid );
		$runs = BCL_Learners::attempts( $c->id );
		$max  = (int) $c->settings['max_tries'];
		$on   = $runs && 'going' === $runs[0]->status;
		$live = array();
		foreach ( null === $sessions ? BCL_Live::of_course( $c->id ) : $sessions as $s ) {
			// classes to come or on now; a class nobody ended disappears after its time
			if ( 'ended' !== $s->status && strtotime( $s->starts_at . ' UTC' ) + ( $s->minutes + 360 ) * 60 > time() ) {
				$live[] = BCL_Live::summary( $s );
			}
		}
		return self::names( $c ) + array(
			'price'      => (int) $c->settings['price_cents'],
			'currency'   => $c->settings['currency'],
			'self_paced' => (bool) $c->settings['self_paced'],
			'enrolled'   => $e ? $e->status : '',
			'pay_url'    => $e && 'unpaid' === $e->status ? esc_url_raw( (string) apply_filters( 'bcl_payment_url', '', $c, $uid ) ) : '',
			'result'     => $e ? $e->result : '',
			'score'      => $e && null !== $e->score ? (float) $e->score : null,
			'completed'  => $e ? BCL_DB::iso( $e->completed_at ) : null,
			'going'      => $on,
			'tries_left' => $max ? max( 0, $max - count( $runs ) ) : null,
			'live'       => array_reverse( $live ),
			'files'      => $c->version ? self::files( $c, $c->version ) : array(),
		);
	}

	private static function catalogue() {
		$out = array();
		foreach ( BCL_DB::courses() as $c ) {
			if ( 'published' === $c->status && $c->version && BCL_Access::sees( $c ) ) {
				$out[] = self::card( $c );
			}
		}
		return $out;
	}

	/** Load the signed-in person's run, apply one step to it (or none), and send back what to show. */
	private static function step( $req, $fn ) {
		$a = BCL_Learners::attempt( (int) $req['a'] );
		$c = $a ? BCL_DB::course( (int) $a->course_id ) : null;
		if ( ! $c || ( 'preview' === $a->status ? ! BCL_Access::manages() : ! BCL_Access::opens( $c ) ) ) {
			return self::no( 'This course isn’t open to you.', 404 );
		}
		$map = BCL_DB::map( $c, (int) $a->version );
		// a preview runs on the draft, which may have changed under it
		if ( ! isset( BCL_Course::sets( $map )[ end( $a->state['path'] ) ] ) ) {
			return self::no( 'The course changed. Start the preview again.', 409 );
		}
		if ( $fn ) {
			if ( $a->finished_at ) {
				return self::no( 'This run is finished.', 409 );
			}
			$state = $fn( $map, $a->state, self::body( $req ) );
			if ( is_string( $state ) ) {
				return self::no( $state, 409 );
			}
			$a = BCL_Learners::save( $c, $a, $map, $state );
			if ( is_wp_error( $a ) ) {
				return $a;
			}
		}
		$out = array( 'id' => (int) $a->id, 'preview' => 'preview' === $a->status, 'course' => self::names( $c ), 'files' => self::files( $c, 'preview' === $a->status ? 0 : $c->version ), 'view' => BCL_Course::view( $map, $a->state, $c->settings['show_notes'], 'run' . $a->id ), 'done' => null );
		if ( $a->finished_at ) {
			$r           = BCL_Course::result( $map, $a->state, (int) $c->settings['pass_mark'] );
			$out['done'] = $r + array( 'failed_quiz' => ! empty( $a->state['failed'] ), 'at' => BCL_DB::iso( $a->finished_at ), 'tries_left' => 'preview' === $a->status ? null : self::card( $c )['tries_left'] );
			// the Feedback plugin gives the person's own link to a form about this course
			$out['done']['feedback'] = 'preview' === $a->status ? '' : (string) apply_filters( 'bcl_feedback_url', '', $c, get_current_user_id() );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ running courses */

	private static function managed() {
		global $wpdb;
		$n = array();
		foreach ( $wpdb->get_results( "SELECT course_id, COUNT(*) AS n, SUM(CASE WHEN result = 'passed' THEN 1 ELSE 0 END) AS p FROM " . BCL_DB::t( 'enrolments' ) . ' GROUP BY course_id' ) as $r ) { // phpcs:ignore
			$n[ $r->course_id ] = $r;
		}
		$out = array();
		foreach ( BCL_DB::courses() as $c ) {
			if ( BCL_Access::instructs( $c ) ) {
				$out[] = array( 'id' => $c->id, 'title' => $c->settings['title'], 'title_fr' => $c->settings['title_fr'], 'status' => $c->status, 'updated' => BCL_DB::iso( $c->updated_at ), 'learners' => (int) ( $n[ $c->id ]->n ?? 0 ), 'passed' => (int) ( $n[ $c->id ]->p ?? 0 ) );
			}
		}
		return $out;
	}

	private static function sessions( $c ) {
		return array_map(
			function ( $s ) {
				return BCL_Live::summary( $s ) + array( 'video_url' => $s->video_url );
			},
			BCL_Live::of_course( $c->id )
		);
	}

	private static function editable( $c ) {
		$c       = BCL_DB::course( $c->id );
		$draft   = BCL_DB::map( $c, 0 );
		$changed = $c->version && ! self::unchanged( $draft, BCL_DB::map( $c, $c->version ) );
		return array( 'id' => $c->id, 'status' => $c->status, 'rev' => $c->rev, 'version' => $c->version, 'changed' => $changed, 'settings' => $c->settings, 'map' => $draft, 'problems' => BCL_Course::problems( $draft ), 'french' => BCL_Course::french( $draft, $c->settings ), 'translator' => BCL_Translate::state(), 'sessions' => self::sessions( $c ), 'manages' => BCL_Access::manages() );
	}

	private static function save_course( $c, $d ) {
		global $wpdb;
		$row = array( 'rev' => $c->rev + 1, 'updated_at' => BCL_DB::now() );
		if ( isset( $d['map'] ) ) {
			$row['draft'] = wp_json_encode( BCL_Course::clean( $d['map'] ) );
		}
		if ( isset( $d['settings'] ) && is_array( $d['settings'] ) ) {
			$n = $d['settings'];
			$s = $c->settings;
			foreach ( array( 'title', 'title_fr' ) as $k ) {
				$s[ $k ] = mb_substr( sanitize_text_field( $n[ $k ] ?? $s[ $k ] ), 0, 190 );
			}
			foreach ( array( 'about', 'about_fr' ) as $k ) {
				$s[ $k ] = mb_substr( sanitize_textarea_field( $n[ $k ] ?? $s[ $k ] ), 0, 5000 );
			}
			$s['title']       = '' === $s['title'] ? $c->settings['title'] : $s['title'];
			$s['pass_mark']   = max( 0, min( 100, (int) ( $n['pass_mark'] ?? $s['pass_mark'] ) ) );
			$s['max_tries']   = max( 0, min( 100, (int) ( $n['max_tries'] ?? $s['max_tries'] ) ) );
			$s['price_cents'] = max( 0, min( 10000000, (int) ( $n['price_cents'] ?? $s['price_cents'] ) ) );
			$s['open_to']     = in_array( $n['open_to'] ?? '', array( 'all', 'coach', 'official', 'invite' ), true ) ? $n['open_to'] : $s['open_to'];
			$s['self_paced']  = (bool) ( $n['self_paced'] ?? $s['self_paced'] );
			$s['show_notes']  = (bool) ( $n['show_notes'] ?? $s['show_notes'] );
			if ( isset( $n['instructors'] ) && is_array( $n['instructors'] ) ) {
				$s['instructors'] = array_values( array_unique( array_filter( array_map( function ( $e ) {
					return strtolower( sanitize_email( is_string( $e ) ? $e : '' ) );
				}, $n['instructors'] ) ) ) );
			}
			$row['settings'] = wp_json_encode( $s );
		}
		if ( ! $wpdb->update( BCL_DB::t( 'courses' ), $row, array( 'id' => $c->id, 'rev' => (int) ( $d['rev'] ?? 0 ) ) ) ) {
			return self::no( 'This course was changed in another window. Reload the page to get those changes.', 409 );
		}
		return self::editable( $c );
	}

	private static function publish( $c, $off ) {
		global $wpdb;
		$t = BCL_DB::t( 'courses' );
		if ( $off ) {
			$wpdb->update( $t, array( 'status' => 'draft' ), array( 'id' => $c->id ) );
			return self::editable( $c );
		}
		$draft = BCL_DB::map( $c, 0 );
		$p     = BCL_Course::problems( $draft );
		if ( $p ) {
			return self::no( $p[0]['text'], 409 );
		}
		if ( BCL_Course::french( $draft, $c->settings ) ) {
			return self::no( 'The French version has to be complete before the course can be published.', 409 );
		}
		$v = $c->version;
		if ( ! $v || ! self::unchanged( $draft, BCL_DB::map( $c, $v ) ) ) {
			++$v;
			$ok = $wpdb->insert( BCL_DB::t( 'versions' ), array( 'course_id' => $c->id, 'version' => $v, 'map' => wp_json_encode( $draft ), 'published_by' => get_current_user_id(), 'published_at' => BCL_DB::now() ) );
			if ( ! $ok ) {
				return self::no( 'The website could not publish the course. Try again.', 500 );
			}
		}
		$wpdb->update( $t, array( 'status' => 'published', 'version' => $v ), array( 'id' => $c->id ) );
		return self::editable( $c );
	}

	private static function delete_course( $c ) {
		global $wpdb;
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . BCL_DB::t( 'enrolments' ) . ' WHERE course_id = %d', $c->id ) ) ) { // phpcs:ignore
			return self::no( 'People have taken this course, so its results are kept. Unpublish it instead.', 409 );
		}
		foreach ( BCL_Live::of_course( $c->id ) as $s ) {
			BCL_Live::remove( (int) $s->id );
		}
		foreach ( array( 'versions', 'attempts' ) as $t ) {
			$wpdb->delete( BCL_DB::t( $t ), array( 'course_id' => $c->id ) );
		}
		$wpdb->delete( BCL_DB::t( 'courses' ), array( 'id' => $c->id ) );
		BCL_Files::remove_course( $c->id );
		return array( 'ok' => true );
	}

	/** Give someone a place (by email address or participant number), mark a payment, or take a place away. */
	private static function change_learner( $c, $d ) {
		global $wpdb;
		$do = $d['do'] ?? '';
		if ( 'add' === $do ) {
			$who = trim( sanitize_text_field( $d['who'] ?? '' ) );
			$u   = is_email( $who ) ? get_user_by( 'email', $who ) : null;
			if ( ! $u && '' !== $who && class_exists( 'BCP_Accounts' ) && method_exists( 'BCP_Accounts', 'find_member' ) ) {
				$m  = BCP_Accounts::find_member( $who );
				$us = $m ? get_users( array( 'meta_key' => 'bcp_user_id', 'meta_value' => $m['id'], 'number' => 1 ) ) : array(); // phpcs:ignore
				$u  = $us ? $us[0] : null;
			}
			if ( ! $u ) {
				return self::no( 'Nobody with a sign-in on this website has that email address or participant number.', 404 );
			}
			BCL_Learners::add( $c, $u->ID );
		} else {
			$e = BCL_Access::enrolment( $c->id, (int) ( $d['user'] ?? 0 ) );
			if ( ! $e ) {
				return self::no( 'This person isn’t on the course.', 404 );
			}
			if ( 'paid' === $do ) {
				BCL_Learners::paid( $c->id, (int) $e->user_id, (int) $e->price_cents, 'By hand: ' . wp_get_current_user()->display_name );
			} elseif ( 'remove' === $do ) {
				if ( $e->result ) {
					return self::no( 'This person has a result, so they stay on the list.', 409 );
				}
				$wpdb->delete( BCL_DB::t( 'attempts' ), array( 'course_id' => $c->id, 'user_id' => $e->user_id ) );
				$wpdb->delete( BCL_DB::t( 'enrolments' ), array( 'id' => $e->id ) );
			} elseif ( 'again' === $do ) {
				// a fresh set of tries: the runs go, the result stays
				$wpdb->delete( BCL_DB::t( 'attempts' ), array( 'course_id' => $c->id, 'user_id' => $e->user_id ) );
			}
		}
		return BCL_Learners::report( $c->id );
	}
}
