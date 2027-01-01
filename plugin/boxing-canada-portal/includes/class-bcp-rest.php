<?php
/**
 * REST API used by the portal's browser code: /wp-json/bcp/v1/...
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_REST {

	const NS = 'bcp/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'rest_pre_serve_request', array( __CLASS__, 'serve_raw' ), 10, 4 );
	}

	public static function routes() {
		$public = array( 'permission_callback' => '__return_true' );
		$r      = function ( $path, $methods, $cb ) use ( $public ) {
			register_rest_route( self::NS, $path, array_merge( $public, array( 'methods' => $methods, 'callback' => array( __CLASS__, $cb ) ) ) );
		};
		$r( '/sync', 'GET', 'sync' );
		$r( '/write', 'POST', 'write' );
		$r( '/lock', 'POST', 'lock' );
		$r( '/login', 'POST', 'login' );
		$r( '/logout', 'POST', 'logout' );
		$r( '/me/role', 'POST', 'switch_role' );
		$r( '/me/lang', 'POST', 'my_lang' );
		$r( '/register', 'POST', 'register' );
		$r( '/activate/check', 'POST', 'activate_check' );
		$r( '/activate', 'POST', 'activate' );
		$r( '/activate/resend', 'POST', 'activate_resend' );
		$r( '/activate/send', 'POST', 'activate_send' );
		$r( '/activate/admin', 'POST', 'activate_admin' );
		$r( '/password/forgot', 'POST', 'password_forgot' );
		$r( '/password/reset', 'POST', 'password_reset' );
		$r( '/guardian/request', 'POST', 'guardian_request' );
		$r( '/admin/password', 'POST', 'admin_password' );
		$r( '/committees', 'GET', 'committees' );
		$r( '/my-committees', 'GET', 'my_committees_rest' );
	}

	/* ------------------------------------------------------------------
	 * Password reset inside the portal (no WordPress login pages).
	 * WordPress still makes the key and sends its usual reset email; the link in it opens the portal.
	 * ------------------------------------------------------------------ */
	private static $portal_reset = false;
	private static $reset_return = '';

	public static function password_forgot( WP_REST_Request $req ) {
		$login = trim( (string) $req->get_param( 'login' ) );
		$done  = array( 'ok' => true, 'message' => 'If that email or participant ID belongs to an account, we’ve sent an email with a link to choose a new password. Check your junk mail if it doesn’t arrive in a few minutes.' );
		if ( '' === $login ) {
			return self::err( 'bcp_login', 'Enter your email or participant ID.' );
		}
		if ( self::too_many_attempts( 'reset|' . $login ) ) {
			return self::err( 'bcp_login_limit', 'Too many attempts. Wait 15 minutes and try again.', 429 );
		}
		$doc = BCP_Accounts::find_member( $login );
		$wp  = $doc ? BCP_Accounts::wp_user_for( $doc ) : get_user_by( is_email( $login ) ? 'email' : 'login', $login );
		if ( ! $wp && $doc && in_array( $doc['status'], array( 'invited', 'lapsed' ), true ) && ! empty( $doc['email'] ) ) {
			self::send_activation( $doc ); // not activated yet: a new activation email is what they need
			return $done;
		}
		if ( $wp ) {
			$wp       = $doc ? BCP_Accounts::sync_wp_email( $wp, $doc ) : $wp;
			// An under-18's account that shares a parent's email has none of its own: the link goes to the one on their record.
			$to_doc   = $doc && '' === (string) $wp->user_email && is_email( BCP_Accounts::email_of( $doc ) ) ? function ( $m ) use ( $doc ) {
				$m['to'] = BCP_Accounts::email_of( $doc );
				return $m;
			} : null;
			if ( $to_doc ) {
				add_filter( 'retrieve_password_notification_email', $to_doc, 99 );
			}
			self::$portal_reset = true;
			self::$reset_return = self::return_url( (string) $req->get_param( 'return' ) );
			add_filter( 'retrieve_password_message', array( __CLASS__, 'reset_message' ), 99, 4 );
			add_filter( 'retrieve_password_title', array( __CLASS__, 'reset_title' ), 99, 3 );
			retrieve_password( $wp->user_login );
			remove_filter( 'retrieve_password_message', array( __CLASS__, 'reset_message' ), 99 );
			remove_filter( 'retrieve_password_title', array( __CLASS__, 'reset_title' ), 99 );
			if ( $to_doc ) {
				remove_filter( 'retrieve_password_notification_email', $to_doc, 99 );
			}
			self::$portal_reset = false;
		}
		return $done; // the same answer either way, so nobody can test which addresses have accounts
	}

	public static function reset_message( $message, $key, $user_login, $user ) {
		if ( ! self::$portal_reset ) {
			return $message;
		}
		$doc  = BCP_Accounts::portal_user_for_wp( $user->ID );
		$name = $doc ? $doc['firstName'] : $user->display_name;
		$args = array( 'pwkey' => rawurlencode( $key ), 'pwlogin' => rawurlencode( $user_login ) );
		if ( self::$reset_return ) {
			$args['return'] = rawurlencode( self::$reset_return );
		}
		$link = add_query_arg( $args, self::portal_url() );
		$num  = $doc && '' === (string) $user->user_email ? $doc['membershipId'] : '';
		$nfr  = '' === $num ? '' : "\n\nPour vous connecter, utilisez votre numéro de participant, {$num}, et non ce courriel.";
		$nen  = '' === $num ? '' : "\n\nTo sign in, use your participant ID, {$num}, not this email.";
		$w    = BCP_Accounts::mail_words(
			self::reset_person( $doc ),
			array( '', "Hi {$name},\n\nSomeone asked for a new password for your Boxing Canada portal account.\n\nTo choose a new password, open this link:\n{$link}{$nen}\n\nIf this wasn’t you, ignore this email: your password stays the same.\n\nBoxing Canada" ),
			array( '', "Bonjour {$name},\n\nQuelqu’un a demandé un nouveau mot de passe pour votre compte du portail de Boxe Canada.\n\nPour choisir un nouveau mot de passe, ouvrez ce lien :\n{$link}{$nfr}\n\nSi ce n’est pas vous, ignorez ce courriel : votre mot de passe ne change pas.\n\nBoxe Canada" )
		);
		return $w[1];
	}

	public static function reset_title( $title, $user_login, $user ) {
		if ( ! self::$portal_reset ) {
			return $title;
		}
		$w = BCP_Accounts::mail_words( self::reset_person( BCP_Accounts::portal_user_for_wp( $user->ID ) ), array( 'Boxing Canada: choose a new password', '' ), array( 'Boxe Canada : choisissez un nouveau mot de passe', '' ) );
		return $w[0];
	}

	/** Whose language the password email is in: the record's, else the one chosen in the browser that asked. */
	private static function reset_person( $doc ) {
		$doc = is_array( $doc ) ? $doc : array();
		return '' === BCP_Accounts::lang_known( $doc ) ? array_merge( $doc, array( 'lang' => BCP_Accounts::lang_cookie() ) ) : $doc;
	}

	public static function password_reset( WP_REST_Request $req ) {
		$key   = (string) $req->get_param( 'key' );
		$login = (string) $req->get_param( 'login' );
		$pass  = (string) $req->get_param( 'password' );
		$user  = check_password_reset_key( $key, $login );
		if ( is_wp_error( $user ) ) {
			return self::err( 'bcp_reset_key', 'This password link has expired or was already used. Ask for a new one with “Forgot your password?”.', 403 );
		}
		if ( strlen( $pass ) < 8 ) {
			return self::err( 'bcp_weak', 'Use at least 8 characters.' );
		}
		reset_password( $user, $pass );
		wp_clear_auth_cookie();
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, true, is_ssl() );
		do_action( 'wp_login', $user->user_login, $user );
		// website accounts without a portal membership go back to the website rather than the portal
		return array( 'ok' => true, 'return' => BCP_Accounts::portal_user_for_wp( $user->ID ) ? '' : home_url( '/' ) );
	}

	private static function guardian_header( $req ) {
		return (string) $req->get_header( 'x_bcp_guardian' );
	}

	private static function err( $code, $message, $status = 400 ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	/* ------------------------------------------------------------------ Data */

	public static function sync( WP_REST_Request $req ) {
		$c     = BCP_Access::context( self::guardian_header( $req ) );
		$key   = BCP_Access::scope_key( $c );
		$since = max( 0, (int) $req->get_param( 'since' ) );
		$full  = 0 === $since || (string) $req->get_param( 'scope' ) !== $key;
		// Overlap slightly so a change saved while another request was in progress isn't missed.
		$rev = BCP_Store::current_rev();
		// The answer is written record by record to a temporary stream (on disk once it grows) and sent from
		// there: building it in memory took over 450 MB for an administrator once the real data was in, and
		// PHP stopped with a fatal error ("critical error on this website").
		$out = fopen( 'php://temp/maxmemory:4194304', 'w+' );
		fwrite( $out, '{"rev":' . (int) $rev . ',"scope":' . wp_json_encode( $key ) . ',"full":' . ( $full ? 'true' : 'false' ) . ',"role":' . wp_json_encode( $c['role'] ) . ',"docs":[' );
		$first = true;
		$emit  = function ( $doc ) use ( $out, &$first ) {
			fwrite( $out, ( $first ? '' : ',' ) . wp_json_encode( $doc ) );
			$first = false;
		};
		BCP_Store::each_changed_since(
			$full ? 0 : max( 0, $since - 25 ),
			function ( $row ) use ( $full, $c, $emit ) {
				if ( (int) $row['deleted'] ) {
					if ( ! $full ) {
						$emit( array( 'c' => $row['coll'], 'id' => $row['doc_id'], 'd' => 0 ) );
					}
					return;
				}
				$data = BCP_Access::read( $row['coll'], $row['doc_id'], json_decode( $row['data'], true ), $c );
				if ( null !== $data ) {
					$emit( array( 'c' => $row['coll'], 'id' => $row['doc_id'], 'd' => 1, 'data' => $data ) );
				} elseif ( ! $full ) {
					$emit( array( 'c' => $row['coll'], 'id' => $row['doc_id'], 'd' => 0 ) );
				}
			}
		);
		fwrite( $out, ']}' );
		self::$raw = $out;
		$res = new WP_REST_Response( null );
		$res->header( 'Cache-Control', 'no-store' );
		$res->header( 'Content-Type', 'application/json; charset=' . get_option( 'blog_charset' ) );
		return $res;
	}

	/** A prepared JSON answer (see sync()) to send as it is, instead of WordPress encoding the response. */
	private static $raw = null;

	public static function serve_raw( $served, $result, $request, $server ) {
		if ( $served || null === self::$raw ) {
			return $served;
		}
		$out       = self::$raw;
		self::$raw = null;
		rewind( $out );
		fpassthru( $out );
		fclose( $out );
		return true;
	}

	/** The sync answer as an array (for tests and other PHP code): reads back the prepared JSON. */
	public static function sync_data( WP_REST_Request $req ) {
		self::sync( $req );
		$out       = self::$raw;
		self::$raw = null;
		rewind( $out );
		$json = stream_get_contents( $out );
		fclose( $out );
		return json_decode( $json, true );
	}

	public static function lock() {
		// The browser never seeds data: the server does it from the admin screen.
		return array( 'acquired' => false );
	}

	public static function write( WP_REST_Request $req ) {
		$ops = (array) $req->get_param( 'ops' );
		if ( count( $ops ) > 500 ) {
			return self::err( 'bcp_too_many', 'Too many changes at once.' );
		}
		$out   = array();
		$fresh = true;
		BCP_Access::reset_context();
		foreach ( $ops as $op ) {
			$coll = isset( $op['c'] ) ? (string) $op['c'] : '';
			$id   = isset( $op['id'] ) ? (string) $op['id'] : '';
			if ( ! preg_match( '/^[A-Za-z_]{1,40}$/', $coll ) || BCP_Store::safe_id( $id ) !== $id ) {
				$out[] = array( 'status' => 'denied', 'message' => 'Invalid record.' );
				continue;
			}
			// Who you are and what you may change only needs working out again after a change that can
			// alter it (a member, event or evaluation record). Administrators' rights never depend on those.
			if ( ! $fresh ) {
				BCP_Access::reset_context();
				$fresh = true;
			}
			$c   = BCP_Access::context( self::guardian_header( $req ) );
			$old = BCP_Store::get( $coll, $id );
			$new = isset( $op['data'] ) && is_array( $op['data'] ) ? $op['data'] : null;
			list( $verdict, $data, $why ) = BCP_Access::write( $coll, $id, $old, $new, $c );
			if ( 'skip' === $verdict ) {
				$out[] = array( 'status' => 'skip' );
				continue;
			}
			if ( 'ok' !== $verdict ) {
				$out[] = array( 'status' => 'denied', 'message' => $why );
				continue;
			}
			if ( 's_outbox' === $coll && null === $old && null !== $data ) {
				$data = BCP_Coach_Eval::prepare_mail( self::prepare_outbox( $data ) );
				// other plugins may add to an email, such as Feedback's link in the congratulations; $ops: all that is saved with it
				$data = is_array( $data ) ? apply_filters( 'bcp_outbox_mail', $data, $ops ) : $data;
			}
			BCP_Store::put( $coll, $id, $data, BCP_View_As::writer() );
			BCP_View_As::saved( $coll, $id );
			if ( 's_outbox' === $coll && null === $old && null !== $data ) {
				self::send_mail( $data );
			}
			do_action( 'bcp_after_write', $coll, $id, $old, $data, $c );
			if ( in_array( $coll, array( 's_users', 's_events', 's_evalRequests' ), true ) && ! in_array( $c['role'], array( 'nsoadmin', 'ptso', 'medical' ), true ) ) {
				$fresh = false;
			}
			$out[] = array( 'status' => 'ok', 'data' => BCP_Access::read( $coll, $id, $data, BCP_Access::context( self::guardian_header( $req ) ) ) );
		}
		BCP_Access::reset_context();
		return array( 'results' => $out, 'rev' => BCP_Store::current_rev() );
	}

	/* ------------------------------------------------------------------ Committees */

	/**
	 * The committees and their members from the Committee app (the Formal Voting plugin on the same site),
	 * for the NSO Administrator to copy onto the Boxing Canada page. Read only: nothing is changed there.
	 */
	public static function committees() {
		$c = BCP_Access::context();
		if ( 'nsoadmin' !== $c['role'] ) {
			return self::err( 'bcp_forbidden', 'Only Boxing Canada administrators can import committees.', 403 );
		}
		global $wpdb;
		$tc = $wpdb->prefix . 'fv_committees';
		$tm = $wpdb->prefix . 'fv_members';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tc ) ) !== $tc ) {
			return self::err( 'bcp_no_committees', 'The Committee app isn’t installed on this site.', 404 );
		}
		$labels = array( 'chair' => 'Chair', 'secretary' => 'Secretary', 'member' => 'Member', 'nonvoting' => 'Non-voting member' );
		$order  = array_flip( array_keys( $labels ) );
		$out    = array();
		foreach ( (array) $wpdb->get_results( "SELECT id, name, name_fr, visibility FROM $tc ORDER BY name ASC" ) as $row ) {
			$out[ (int) $row->id ] = array( 'id' => (int) $row->id, 'name' => $row->name, 'nameFr' => $row->name_fr, 'visibility' => $row->visibility, 'members' => array() );
		}
		foreach ( (array) $wpdb->get_results( "SELECT committee_id, email, name, province, role FROM $tm" ) as $m ) {
			$cid = (int) $m->committee_id;
			if ( ! isset( $out[ $cid ] ) ) {
				continue;
			}
			$out[ $cid ]['members'][] = array( 'name' => $m->name, 'email' => $m->email, 'province' => $m->province, 'role' => $m->role, 'title' => isset( $labels[ $m->role ] ) ? $labels[ $m->role ] : ucfirst( $m->role ) );
		}
		foreach ( $out as &$cm ) {
			usort(
				$cm['members'],
				function ( $a, $b ) use ( $order ) {
					$x = isset( $order[ $a['role'] ] ) ? $order[ $a['role'] ] : 9;
					$y = isset( $order[ $b['role'] ] ) ? $order[ $b['role'] ] : 9;
					return $x === $y ? strcasecmp( $a['name'] ?: $a['email'], $b['name'] ?: $b['email'] ) : $x - $y;
				}
			);
		}
		return array( 'committees' => array_values( $out ) );
	}

	/**
	 * My Committees: the committees the Committee app names the signed-in person to, with their projects and meetings
	 * (FV_Mine, Committees 4.62.0). The list decides whether the tab shows. In "View as" it is the viewed person's.
	 */
	public static function my_committees() {
		$s = BCP_Plugin::settings();   // the tab can be hidden for everyone: Settings › My Committees
		return ! empty( $s['my_committees'] ) && is_user_logged_in() && class_exists( 'FV_Mine' ) ? FV_Mine::committees( get_current_user_id() ) : array();
	}

	public static function my_committees_rest() {
		$res = rest_ensure_response( array( 'committees' => self::my_committees() ) );
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/* ------------------------------------------------------------------ Email */

	public static function portal_url() {
		$s = BCP_Plugin::settings();
		$u = $s['page_id'] ? get_permalink( $s['page_id'] ) : '';
		return $u ? $u : home_url( '/' );
	}

	/**
	 * Parent/guardian emails: the code is always made here, never by a browser,
	 * and the email always goes to the parent email on the boxer's membership.
	 */
	private static function prepare_outbox( $mail ) {
		unset( $mail['_nso'] ); // set only by the server, never by the browser
		if ( 'guardian' !== ( isset( $mail['kind'] ) ? $mail['kind'] : '' ) ) {
			return $mail;
		}
		$all = BCP_Store::all( 's_users' );
		$sid = BCP_Store::safe_id( isset( $mail['userId'] ) ? $mail['userId'] : '' );
		$b   = isset( $all[ $sid ] ) ? $all[ $sid ] : null;
		$to  = $b ? self::guardian_email( $b ) : '';
		if ( ! $b || ! $to ) {
			$mail['to']   = '';
			$mail['body'] = 'Not sent: no parent or guardian email is on this membership.';
			return $mail;
		}
		$old_code     = isset( $mail['code'] ) ? (string) $mail['code'] : '';
		$code         = self::issue_guardian_code( $b );
		$mail['to']   = $to;
		$mail['code'] = $code;
		foreach ( array( 'body', 'subject' ) as $k ) {
			if ( isset( $mail[ $k ] ) ) {
				$mail[ $k ] = $old_code ? str_replace( $old_code, $code, $mail[ $k ] ) : $mail[ $k ];
				$mail[ $k ] = preg_replace( '#https?://[^\s]*\#guardian-#', self::portal_url() . '#guardian-', $mail[ $k ] );
			}
		}
		return $mail;
	}

	private static function guardian_email( $b ) {
		return isset( $b['trackie']['PARENT/GUARDIAN EMAIL'] ) ? sanitize_email( $b['trackie']['PARENT/GUARDIAN EMAIL'] ) : '';
	}

	private static function issue_guardian_code( $b ) {
		$code = BCP_Accounts::new_code();
		BCP_Store::put(
			's_guardianCodes',
			'gc-' . strtolower( $code ),
			array(
				'id'        => 'gc-' . strtolower( $code ),
				'code'      => $code,
				'boxerId'   => $b['id'],
				'email'     => self::guardian_email( $b ),
				'createdAt' => gmdate( 'c' ),
				'expiresAt' => gmdate( 'c', time() + 7 * DAY_IN_SECONDS ),
			)
		);
		return $code;
	}

	/** Send an outbox email, only to the member it concerns or their parent/guardian. */
	public static function send_mail( $mail ) {
		$s = BCP_Plugin::settings();
		if ( empty( $mail['to'] ) ) {
			return false;
		}
		$all = BCP_Store::all( 's_users' );
		$sid = BCP_Store::safe_id( isset( $mail['userId'] ) ? $mail['userId'] : '' );
		$u   = isset( $all[ $sid ] ) ? $all[ $sid ] : null;
		$to  = strtolower( $mail['to'] );
		$kind = isset( $mail['kind'] ) ? (string) $mail['kind'] : '';
		// Course completion emails go to coaches from The Locker who may not be portal members: only an NSO
		// Administrator can send them (checked in BCP_Coach_Eval::prepare_mail, which sets _nso).
		$direct = 'coach_course' === $kind && ! empty( $mail['_nso'] ) && is_email( $mail['to'] );
		if ( ! $direct && ( ! $u || ( strtolower( (string) $u['email'] ) !== $to && strtolower( self::guardian_email( $u ) ) !== $to ) ) ) {
			return false;
		}
		$from    = is_email( $s['eval_from_email'] ) && ( 0 === strpos( $kind, 'eval_' ) || 0 === strpos( $kind, 'coach_' ) ) ? $s['eval_from_email'] : get_option( 'admin_email' );
		$name    = ! empty( $mail['fromName'] ) ? $mail['fromName'] : $s['from_name'];
		$headers = array( 'From: ' . str_replace( array( '"', "\r", "\n", '<', '>' ), '', $name ) . ' <' . $from . '>' );
		if ( ! empty( $mail['replyTo'] ) && is_email( $mail['replyTo'] ) ) {
			$headers[] = 'Reply-To: ' . $mail['replyTo'];
		}
		if ( ! empty( $mail['cc'] ) && is_email( $mail['cc'] ) ) {
			$headers[] = 'Cc: ' . $mail['cc'];
		}
		$subject = wp_strip_all_tags( isset( $mail['subject'] ) ? $mail['subject'] : 'Boxing Canada' );
		$text    = isset( $mail['body'] ) ? $mail['body'] : '';
		// Hold, redirect or send: decided by BCP_Mail_Guard (Tools › Boxing Canada Portal › Email).
		BCP_Mail_Guard::$portal = true;
		if ( empty( $mail['html'] ) ) {
			$ok = wp_mail( $mail['to'], $subject, $text, $headers );
			BCP_Mail_Guard::$portal = false;
			return $ok;
		}
		// HTML email with the plain-text version alongside, for mail apps that prefer it.
		$headers[] = 'Content-Type: text/html; charset=UTF-8';
		$alt       = function ( $phpmailer ) use ( $text ) {
			$phpmailer->AltBody = $text;
		};
		add_action( 'phpmailer_init', $alt );
		$html = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body style="margin:0;padding:0;background:#f4f4f5">' . $mail['html'] . '</body></html>';
		$ok   = wp_mail( $mail['to'], $subject, $html, $headers );
		BCP_Mail_Guard::$portal = false;
		remove_action( 'phpmailer_init', $alt );
		return $ok;
	}

	public static function queue_mail( $mail ) {
		$mail['id'] = 'mail-' . strtolower( wp_generate_password( 8, false ) );
		$mail['at'] = gmdate( 'Y-m-d\TH:i:s\Z' );
		BCP_Store::put( 's_outbox', $mail['id'], $mail );
		self::send_mail( $mail );
	}

	public static function notify( $to, $text, $tab ) {
		$id = 'nt-' . strtolower( wp_generate_password( 8, false ) );
		BCP_Store::put( 's_notifications', $id, array( 'id' => $id, 'to' => $to, 'text' => $text, 'tab' => $tab, 'at' => gmdate( 'Y-m-d\TH:i:s\Z' ), 'readBy' => array(), '_o' => -time() ) );
	}

	/* ------------------------------------------------------------------ Sign-in */

	private static function too_many_attempts( $login ) {
		$key = 'bcp_login_' . md5( strtolower( $login ) . '|' . ( isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '' ) );
		$n   = (int) get_transient( $key );
		set_transient( $key, $n + 1, 15 * MINUTE_IN_SECONDS );
		return $n >= 8;
	}

	public static function login( WP_REST_Request $req ) {
		$login = trim( (string) $req->get_param( 'login' ) );
		$pass  = (string) $req->get_param( 'password' );
		if ( '' === $login || '' === $pass ) {
			return self::err( 'bcp_login', 'Enter your email or participant ID and your password.' );
		}
		if ( self::too_many_attempts( $login ) ) {
			return self::err( 'bcp_login_limit', 'Too many attempts. Wait 15 minutes and try again.', 429 );
		}
		$bad = 'Email, participant ID or password is incorrect. If you’re under 18 and share a parent’s email, sign in with your participant ID.';
		$doc = BCP_Accounts::find_member( $login );
		$wp  = $doc ? BCP_Accounts::wp_user_for( $doc ) : null;
		if ( ! $doc ) {
			// A WordPress account (for example a site administrator) linked to a member.
			$wp  = get_user_by( is_email( $login ) ? 'email' : 'login', $login );
			$doc = $wp ? BCP_Accounts::portal_user_for_wp( $wp->ID ) : null;
			$return = self::return_url( (string) $req->get_param( 'return' ) );
			if ( $wp && ! $doc && $return && wp_check_password( $pass, $wp->user_pass, $wp->ID ) ) {
				// Someone with a website account but no portal membership (for example a committee member),
				// signing in here on the way to another page of the website: sign them in and send them on.
				wp_clear_auth_cookie();
				wp_set_current_user( $wp->ID );
				wp_set_auth_cookie( $wp->ID, true, is_ssl() );
				do_action( 'wp_login', $wp->user_login, $wp );
				return array( 'ok' => true, 'return' => $return );
			}
			if ( $wp && ! $doc && wp_check_password( $pass, $wp->user_pass, $wp->ID ) ) {
				return self::err( 'bcp_not_linked', 'This WordPress account isn’t linked to a portal registered participant. An administrator can link it under Boxing Canada › Settings.', 403 );
			}
		}
		if ( ! $doc || ! $wp || ! wp_check_password( $pass, $wp->user_pass, $wp->ID ) ) {
			if ( $doc && ! $wp && in_array( $doc['status'], array( 'invited', 'lapsed' ), true ) ) {
				return new WP_Error( 'bcp_not_activated', 'Your portal account hasn’t been activated yet. Use the link or code in your welcome email, or ask for a new one.', array( 'status' => 403, 'canResend' => ! empty( $doc['email'] ) ) );
			}
			return self::err( 'bcp_login', $bad, 403 );
		}
		if ( 'approved' !== $doc['status'] ) {
			$msg = 'pending' === $doc['status'] ? 'Your account is waiting for approval by a PTSO or Boxing Canada administrator.' : ( in_array( $doc['status'], array( 'invited', 'lapsed' ), true ) ? 'This membership hasn’t been activated yet. Use the code in your welcome email under “Activate My Account”.' : 'This account isn’t active. Contact your PTSO.' );
			return self::err( 'bcp_status', $msg, 403 );
		}
		wp_clear_auth_cookie();
		wp_set_current_user( $wp->ID );
		wp_set_auth_cookie( $wp->ID, true, is_ssl() );
		do_action( 'wp_login', $wp->user_login, $wp );
		return array( 'ok' => true, 'userId' => $doc['id'] );
	}

	/** A page of this website to go back to after signing in (never another website). */
	public static function return_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		$ok = wp_validate_redirect( $url, '' );
		if ( ! $ok || false !== strpos( $ok, 'wp-login.php' ) ) {
			return '';
		}
		return wp_parse_url( $ok, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ? $ok : '';
	}

	public static function logout() {
		wp_logout();
		return array( 'ok' => true );
	}

	/** A member with several roles (e.g. boxer and coach) chooses which one to use the portal as. */
	public static function switch_role( WP_REST_Request $req ) {
		$wp  = get_current_user_id();
		$doc = $wp ? BCP_Accounts::portal_user_for_wp( $wp ) : null;
		if ( ! $doc || 'approved' !== ( isset( $doc['status'] ) ? $doc['status'] : '' ) ) {
			return self::err( 'bcp_signin', 'Sign in first.', 401 );
		}
		$role = sanitize_key( (string) $req->get_param( 'role' ) );
		if ( ! in_array( $role, BCP_Access::roles_of( $doc ), true ) ) {
			return self::err( 'bcp_role', 'You don’t hold that role. Ask your PTSO or Boxing Canada to add it to your account.', 403 );
		}
		if ( $role === $doc['role'] ) {
			delete_user_meta( $wp, 'bcp_active_role' );
		} else {
			update_user_meta( $wp, 'bcp_active_role', $role );
		}
		return array( 'ok' => true, 'role' => $role );
	}

	/** The English / Français button, for the person signed in: their emails follow it. */
	public static function my_lang( WP_REST_Request $req ) {
		if ( get_current_user_id() && ! BCP_View_As::view() ) {
			BCP_Accounts::remember_lang( get_current_user_id(), (string) $req->get_param( 'lang' ) );
		}
		return array( 'ok' => true );
	}

	/* ------------------------------------------------------------------ Registration */

	public static function register( WP_REST_Request $req ) {
		$p    = $req->get_json_params();
		$need = array( 'firstName', 'lastName', 'dob', 'email', 'password', 'role', 'province', 'gender' );
		foreach ( $need as $k ) {
			if ( empty( $p[ $k ] ) || ! is_string( $p[ $k ] ) ) {
				return self::err( 'bcp_missing', 'Fill in every field to create the account.' );
			}
		}
		if ( ! in_array( $p['role'], array( 'boxer', 'coach', 'official', 'medical' ), true ) ) {
			return self::err( 'bcp_role', 'Administrator accounts are set up by Boxing Canada.' );
		}
		$email = sanitize_email( $p['email'] );
		if ( ! is_email( $email ) ) {
			return self::err( 'bcp_email', 'Enter a valid email address.' );
		}
		if ( strlen( $p['password'] ) < 8 ) {
			return self::err( 'bcp_pw', 'Use a password of at least 8 characters.' );
		}
		if ( BCP_Accounts::find_member( $email ) || email_exists( $email ) ) {
			return self::err( 'bcp_exists', 'An account already uses this email. Sign in instead.' );
		}
		if ( self::too_many_attempts( 'register' ) ) {
			return self::err( 'bcp_limit', 'Too many attempts. Try again later.', 429 );
		}
		$coach = null;
		if ( ! empty( $p['coachId'] ) ) {
			$all   = BCP_Store::all( 's_users' );
			$sid   = BCP_Store::safe_id( $p['coachId'] );
			$coach = isset( $all[ $sid ] ) && BCP_Access::has_role( $all[ $sid ], 'coach' ) ? $all[ $sid ] : null;
		}
		$id  = 'u-' . strtolower( wp_generate_password( 8, false ) );
		$doc = array(
			'id'               => $id,
			'firstName'        => sanitize_text_field( $p['firstName'] ),
			'lastName'         => sanitize_text_field( $p['lastName'] ),
			'role'             => $p['role'],
			'gender'           => 'F' === $p['gender'] ? 'F' : 'M',
			'dob'              => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $p['dob'] ) ? $p['dob'] : '',
			'province'         => sanitize_text_field( $p['province'] ),
			'email'            => $email,
			'membershipId'     => BCP_Accounts::new_membership_id( $p['role'] ),
			'status'           => 'pending',
			'selectedCoachIds' => array(),
			'club'             => $coach && isset( $coach['club'] ) ? $coach['club'] : '',
			'certs'            => (object) array(),
			'evaluatorPrograms' => array(),
			'createdAt'        => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'_o'               => count( BCP_Store::all( 's_users' ) ),
		);
		if ( 'medical' === $p['role'] ) {
			$doc['honorific'] = 'Dr.';
		}
		BCP_Store::put( 's_users', $id, $doc );
		$wp = BCP_Accounts::ensure_wp_user( $doc, $p['password'] );
		if ( is_wp_error( $wp ) ) {
			BCP_Store::put( 's_users', $id, null );
			return self::err( 'bcp_wp', $wp->get_error_message() );
		}
		if ( $coach && 'boxer' === $p['role'] ) {
			$rid = 'rel-' . strtolower( wp_generate_password( 8, false ) );
			$now = gmdate( 'Y-m-d\TH:i:s\Z' );
			BCP_Store::put( 's_coachRequests', $rid, array( 'id' => $rid, 'boxerId' => $id, 'coachId' => $coach['id'], 'type' => 'start', 'status' => 'pending_coach', 'requestedBy' => $id, 'otherCoaches' => array(), 'at' => $now, 'pendingCoachAt' => $now, 'note' => 'Requested when creating my account.', 'history' => array( array( 'at' => $now, 'by' => $id, 'text' => 'Requested' ) ), '_o' => -time() ) );
		}
		$name = $doc['firstName'] . ' ' . $doc['lastName'];
		self::notify( 'role:nsoadmin', "New registration waiting for approval: $name ({$doc['province']}).", 'USERS' );
		foreach ( BCP_Store::all( 's_users' ) as $u ) {
			if ( 'ptso' === $u['role'] && 'approved' === $u['status'] && $u['province'] === $doc['province'] ) {
				self::notify( $u['id'], "New registration waiting for approval: $name.", 'USERS' );
			}
		}
		return array( 'ok' => true, 'membershipId' => $doc['membershipId'], 'message' => "Thanks, {$doc['firstName']}. Your account request ({$doc['membershipId']}) was sent to your PTSO for approval. You’ll be able to sign in once it’s approved." );
	}

	/* ------------------------------------------------------------------ Activation */

	private static function invite_for_code( $code ) {
		$code = strtoupper( trim( (string) $code ) );
		if ( '' === $code ) {
			return null;
		}
		return BCP_Store::find( 's_users', function ( $u ) use ( $code ) { return 'invited' === $u['status'] && isset( $u['activation']['code'] ) && strtoupper( $u['activation']['code'] ) === $code; } );
	}

	public static function activate_check( WP_REST_Request $req ) {
		if ( self::too_many_attempts( 'activate' ) ) {
			return self::err( 'bcp_limit', 'Too many attempts. Wait 15 minutes and try again.', 429 );
		}
		$u = self::invite_for_code( $req->get_param( 'code' ) );
		if ( ! $u ) {
			return self::err( 'bcp_code', 'That activation code isn’t valid or has already been used.', 404 );
		}
		if ( strtotime( $u['activation']['expiresAt'] ) < time() ) {
			return self::err( 'bcp_expired', 'That code has expired. Request a new one below.', 410 );
		}
		return array( 'ok' => true, 'member' => array( 'id' => $u['id'], 'firstName' => $u['firstName'], 'membershipId' => $u['membershipId'], 'role' => $u['role'], 'province' => $u['province'], 'email' => $u['email'], 'byNumber' => BCP_Accounts::signs_in_by_number( $u ) ) );
	}

	public static function activate( WP_REST_Request $req ) {
		$u  = self::invite_for_code( $req->get_param( 'code' ) );
		$pw = (string) $req->get_param( 'password' );
		if ( ! $u || strtotime( $u['activation']['expiresAt'] ) < time() ) {
			return self::err( 'bcp_code', 'That activation code isn’t valid or has expired.', 404 );
		}
		if ( strlen( $pw ) < 8 ) {
			return self::err( 'bcp_pw', 'Use a password of at least 8 characters.' );
		}
		$wp = BCP_Accounts::ensure_wp_user( $u, $pw );
		if ( is_wp_error( $wp ) ) {
			return self::err( 'bcp_wp', $wp->get_error_message() );
		}
		self::mark_activated( $u );
		if ( '' === (string) $wp->user_email ) {
			self::send_number_notice( $u );
		}
		self::notify( 'role:nsoadmin', "{$u['firstName']} {$u['lastName']} activated their portal account.", 'USERS' );
		wp_set_current_user( $wp->ID );
		wp_set_auth_cookie( $wp->ID, true, is_ssl() );
		return array( 'ok' => true, 'userId' => $u['id'] );
	}

	public static function activate_resend( WP_REST_Request $req ) {
		$email = strtolower( sanitize_email( (string) $req->get_param( 'email' ) ) );
		$msg   = 'If that email belongs to a new registered participant, a fresh activation code is on its way. Check your inbox and spam folder.';
		if ( ! $email ) { // a membership ID from the sign-in box
			$m = BCP_Accounts::find_member( (string) $req->get_param( 'email' ) );
			$email = $m && ! empty( $m['email'] ) ? strtolower( (string) $m['email'] ) : '';
		}
		if ( ! $email || self::too_many_attempts( 'resend' . $email ) ) {
			return array( 'ok' => true, 'message' => $msg );
		}
		// Everyone on this email who hasn't activated gets their own code (each email names its person).
		$n = 0;
		foreach ( BCP_Store::all( 's_users' ) as $x ) {
			if ( is_array( $x ) && in_array( isset( $x['status'] ) ? $x['status'] : '', array( 'invited', 'lapsed' ), true ) && BCP_Accounts::email_of( $x ) === $email && $n++ < 6 ) {
				self::send_activation( $x );
			}
		}
		return array( 'ok' => true, 'message' => $msg );
	}

	/**
	 * Send a member a fresh activation email on their behalf: administrators (PTSO in their province),
	 * and an evaluator for a coach whose evaluation is assigned to them.
	 */
	public static function activate_send( WP_REST_Request $req ) {
		$c = BCP_Access::context();
		if ( ! $c || empty( $c['id'] ) ) {
			return self::err( 'bcp_forbidden', 'Sign in first.', 403 );
		}
		$all = BCP_Store::all( 's_users' );
		$sid = BCP_Store::safe_id( (string) $req->get_param( 'userId' ) );
		$u   = isset( $all[ $sid ] ) ? $all[ $sid ] : null;
		if ( ! $u ) {
			return self::err( 'bcp_missing', 'Registered participant not found.', 404 );
		}
		$ok = 'nsoadmin' === $c['role'] || ( 'ptso' === $c['role'] && $u['province'] === $c['province'] );
		if ( ! $ok ) {
			$mine = BCP_Store::find( 's_evalRequests', function ( $r ) use ( $c, $u ) { return isset( $r['assignedEvaluatorId'], $r['requesterId'] ) && $r['assignedEvaluatorId'] === $c['id'] && $r['requesterId'] === $u['id']; } );
			$ok   = (bool) $mine;
		}
		if ( ! $ok ) {
			return self::err( 'bcp_forbidden', 'You can only send activation emails to coaches you are evaluating.', 403 );
		}
		if ( ! in_array( isset( $u['status'] ) ? $u['status'] : '', array( 'invited', 'lapsed' ), true ) ) {
			return self::err( 'bcp_active', $u['firstName'] . ' has already activated their account.' );
		}
		if ( empty( $u['email'] ) || ! is_email( $u['email'] ) ) {
			return self::err( 'bcp_noemail', 'There is no email address on file for ' . $u['firstName'] . '.' );
		}
		if ( self::too_many_attempts( 'actsend' . $u['id'] ) ) {
			return self::err( 'bcp_slow', 'Several activation emails were just sent. Try again in a few minutes.', 429 );
		}
		self::send_activation( $u );
		$after = BCP_Store::get( 's_users', $sid );
		return array( 'ok' => true, 'email' => $u['email'], 'activation' => is_array( $after ) && isset( $after['activation'] ) ? array( 'createdAt' => $after['activation']['createdAt'], 'expiresAt' => $after['activation']['expiresAt'] ) : null );
	}

	/** The account is active from now on: status, dates, and any "interested" sign-up under the same email. */
	private static function mark_activated( $u, $by = '' ) {
		$now                       = gmdate( 'Y-m-d\TH:i:s\Z' );
		$u['status']               = 'approved';
		$u['activatedAt']          = $now;
		$u['activation']           = isset( $u['activation'] ) && is_array( $u['activation'] ) ? $u['activation'] : array();
		$u['activation']['usedAt'] = $now;
		if ( $by ) {
			$u['activatedBy'] = $by;
		} elseif ( '' !== BCP_Accounts::lang_cookie() ) {
			$u['lang'] = BCP_Accounts::lang_cookie(); // activated by the person: the language they chose on the page
		}
		BCP_Store::put( 's_users', BCP_Store::safe_id( $u['id'] ), $u );
		if ( ! empty( $u['email'] ) ) {
			foreach ( BCP_Store::all( 's_interests' ) as $iid => $i ) {
				if ( isset( $i['email'] ) && strtolower( $i['email'] ) === strtolower( $u['email'] ) ) {
					$i['status'] = 'joined';
					BCP_Store::put( 's_interests', $iid, $i );
				}
			}
		}
		return $u;
	}

	/**
	 * An administrator activates a member's account for them, without any email: NSO Administrators for anyone,
	 * PTSO Administrators for members in their province (not other administrators).
	 *  mode "link":     a fresh activation link and code, shown to the administrator to pass on (by text, phone...).
	 *                   The member still chooses their own password.
	 *  mode "password": the account is active at once, with a password the administrator chose and gives the member.
	 */
	public static function activate_admin( WP_REST_Request $req ) {
		$c = BCP_Access::context();
		if ( ! BCP_Access::is_admin( $c ) ) {
			return self::err( 'bcp_forbidden', 'Only administrators can activate accounts for registered participants.', 403 );
		}
		$all = BCP_Store::all( 's_users' );
		$sid = BCP_Store::safe_id( (string) $req->get_param( 'userId' ) );
		$u   = isset( $all[ $sid ] ) ? $all[ $sid ] : null;
		if ( ! $u ) {
			return self::err( 'bcp_missing', 'Registered participant not found.', 404 );
		}
		if ( 'nsoadmin' !== $c['role'] && ( 'ptso' !== $c['role'] || $u['province'] !== $c['province'] ) ) {
			return self::err( 'bcp_forbidden', 'PTSO administrators can only activate accounts in their own province.', 403 );
		}
		if ( in_array( $u['role'], BCP_Access::ADMIN_ROLES, true ) && 'nsoadmin' !== $c['role'] ) {
			return self::err( 'bcp_forbidden', 'Only Boxing Canada can activate administrator accounts.', 403 );
		}
		if ( ! in_array( isset( $u['status'] ) ? $u['status'] : '', array( 'invited', 'lapsed' ), true ) ) {
			return self::err( 'bcp_active', $u['firstName'] . '’s account is already activated.' );
		}
		$by = isset( $c['id'] ) ? (string) $c['id'] : '';
		if ( 'password' === $req->get_param( 'mode' ) ) {
			$pw = (string) $req->get_param( 'password' );
			if ( strlen( $pw ) < 8 ) {
				return self::err( 'bcp_pw', 'Use a password of at least 8 characters.' );
			}
			$wp = BCP_Accounts::ensure_wp_user( $u, $pw );
			if ( is_wp_error( $wp ) ) {
				return self::err( 'bcp_wp', $wp->get_error_message() );
			}
			self::mark_activated( $u, $by );
			$d   = is_array( $c['doc'] ) ? $c['doc'] : array();
			$who = trim( ( isset( $d['firstName'] ) ? $d['firstName'] : '' ) . ' ' . ( isset( $d['lastName'] ) ? $d['lastName'] : '' ) );
			self::notify( 'role:nsoadmin', "{$u['firstName']} {$u['lastName']}’s portal account was activated by " . ( $who ? $who : 'an administrator' ) . '.', 'USERS' );
			return array( 'ok' => true, 'login' => '' !== (string) $wp->user_email ? $wp->user_email : $u['membershipId'], 'membershipId' => $u['membershipId'] );
		}
		$a = self::issue_activation( $u );
		return array( 'ok' => true, 'code' => $a['code'], 'link' => self::portal_url() . '#activate-' . $a['code'], 'expiresAt' => $a['expiresAt'] );
	}

	/** Tells someone under 18 whose account shares a parent's email to sign in with their participant number. */
	public static function send_number_notice( $u ) {
		if ( ! is_email( BCP_Accounts::email_of( $u ) ) ) {
			return;
		}
		$no   = $u['membershipId'];
		$link = self::portal_url();
		$w    = BCP_Accounts::mail_words(
			$u,
			array( "Boxing Canada: {$u['firstName']}, sign in with your participant ID", "Hi {$u['firstName']},\n\nThis email is also used by another Boxing Canada registered participant. To sign in to the portal, use your participant ID, {$no}, and your password, not this email.\n\nPortal: $link\n\nBoxing Canada" ),
			array( "Boxe Canada : {$u['firstName']}, connectez-vous avec votre numéro de participant", "Bonjour {$u['firstName']},\n\nCe courriel est aussi celui d’une autre personne inscrite à Boxe Canada. Pour vous connecter au portail, utilisez votre numéro de participant, {$no}, et votre mot de passe, et non ce courriel.\n\nPortail : $link\n\nBoxe Canada" )
		);
		self::queue_mail( array( 'kind' => 'signin_number', 'to' => BCP_Accounts::email_of( $u ), 'userId' => $u['id'], 'subject' => $w[0], 'body' => $w[1] ) );
	}

	/** A fresh 14-day activation code for a member who hasn't activated yet (replaces any earlier code). */
	private static function issue_activation( $u ) {
		$u['status']     = 'invited';
		$u['activation'] = array( 'code' => BCP_Accounts::new_code(), 'createdAt' => gmdate( 'c' ), 'expiresAt' => gmdate( 'c', time() + 14 * DAY_IN_SECONDS ) );
		BCP_Store::put( 's_users', BCP_Store::safe_id( $u['id'] ), $u );
		return $u['activation'];
	}

	/** A fresh activation code for a member who hasn't activated yet, emailed to them (the email settings apply). */
	public static function send_activation( $u ) {
		$code = self::issue_activation( $u )['code'];
		$link = self::portal_url() . '#activate-' . $code;
		$w    = BCP_Accounts::mail_words(
			$u,
			array( 'Welcome to Boxing Canada: activate your portal account', "Hi {$u['firstName']},\n\nHere is a new code to activate your Boxing Canada portal account.\n\nActivation link: $link\nOr go to the portal, choose “Activate My Account” and enter this code: $code\n\nThe code expires in 14 days.\n\nBoxing Canada" ),
			array( 'Boxe Canada : activez votre compte du portail', "Bonjour {$u['firstName']},\n\nVoici un nouveau code pour activer votre compte du portail de Boxe Canada.\n\nLien d’activation : $link\nOu allez au portail, choisissez « Activer mon compte » et entrez ce code : $code\n\nLe code expire dans 14 jours.\n\nBoxe Canada" )
		);
		self::queue_mail( array( 'kind' => 'activation', 'to' => $u['email'], 'userId' => $u['id'], 'code' => $code, 'subject' => $w[0], 'body' => $w[1] ) );
		return true;
	}

	/* ------------------------------------------------------------------ Parents & guardians */

	public static function guardian_request( WP_REST_Request $req ) {
		$mid   = strtoupper( trim( (string) $req->get_param( 'membershipId' ) ) );
		$email = strtolower( sanitize_email( (string) $req->get_param( 'email' ) ) );
		$msg   = 'If that participant ID and email match our records, a secure link is on its way to that email.';
		if ( ! $mid || ! $email || self::too_many_attempts( 'guardian' . $mid ) ) {
			return array( 'ok' => true, 'message' => $msg );
		}
		$b = BCP_Store::find( 's_users', function ( $u ) use ( $mid ) { return BCP_Access::has_role( $u, 'boxer' ) && ( strtoupper( (string) $u['membershipId'] ) === $mid || ( isset( $u['legacyIds'] ) && in_array( $mid, array_map( 'strtoupper', (array) $u['legacyIds'] ), true ) ) ); } );
		if ( $b && strtolower( self::guardian_email( $b ) ) === $email ) {
			$code = self::issue_guardian_code( $b );
			$link = self::portal_url() . '#guardian-' . $code;
			$w    = BCP_Accounts::mail_words(
				'' === BCP_Accounts::lang_known( $b ) ? array_merge( $b, array( 'lang' => BCP_Accounts::lang_cookie() ) ) : $b,
				array( "Boxing Canada: {$b['firstName']}’s coach relationships", "Hello,\n\nYou asked for access to {$b['firstName']} {$b['lastName']}’s coach relationships.\n\nOpen this link: $link\nOr go to the portal, choose “Parents & Guardians” and enter this code: $code\n\nThe link works for 7 days.\n\nBoxing Canada" ),
				array( "Boxe Canada : les entraîneurs de {$b['firstName']}", "Bonjour,\n\nVous avez demandé l’accès aux relations d’entraînement de {$b['firstName']} {$b['lastName']}.\n\nOuvrez ce lien : $link\nOu allez au portail, choisissez « Parents et tuteurs » et entrez ce code : $code\n\nLe lien est valide pendant 7 jours.\n\nBoxe Canada" )
			);
			self::queue_mail( array( 'kind' => 'guardian', 'to' => self::guardian_email( $b ), 'userId' => $b['id'], 'code' => $code, 'subject' => $w[0], 'body' => $w[1] ) );
		}
		return array( 'ok' => true, 'message' => $msg );
	}

	/* ------------------------------------------------------------------ Administrators */

	public static function admin_password( WP_REST_Request $req ) {
		$c = BCP_Access::context();
		if ( ! BCP_Access::is_admin( $c ) ) {
			return self::err( 'bcp_forbidden', 'Only administrators can set passwords.', 403 );
		}
		$all = BCP_Store::all( 's_users' );
		$sid = BCP_Store::safe_id( (string) $req->get_param( 'userId' ) );
		$doc = isset( $all[ $sid ] ) ? $all[ $sid ] : null;
		$pw  = (string) $req->get_param( 'password' );
		if ( ! $doc ) {
			return self::err( 'bcp_missing', 'Registered participant not found.', 404 );
		}
		if ( 'ptso' === $c['role'] && $doc['province'] !== $c['province'] ) {
			return self::err( 'bcp_forbidden', 'PTSO administrators can only reset passwords in their own province.', 403 );
		}
		if ( in_array( $doc['role'], BCP_Access::ADMIN_ROLES, true ) && 'nsoadmin' !== $c['role'] ) {
			return self::err( 'bcp_forbidden', 'Only Boxing Canada can reset administrator passwords.', 403 );
		}
		if ( strlen( $pw ) < 8 ) {
			return self::err( 'bcp_pw', 'Use a password of at least 8 characters.' );
		}
		$wp = BCP_Accounts::ensure_wp_user( $doc, $pw );
		return is_wp_error( $wp ) ? self::err( 'bcp_wp', $wp->get_error_message() ) : array( 'ok' => true );
	}

	/* ------------------------------------------------------------------
	 * Who sees which section of the portal (WordPress > Boxing Canada > Settings > Sections by type of access).
	 * Stored as the sections hidden for each role; anything not listed is shown.
	 * ------------------------------------------------------------------ */
	const ROLE_LABELS = array( 'boxer' => 'Boxer', 'coach' => 'Coach', 'official' => 'Official', 'medical' => 'Medical Official', 'ptso' => 'PTSO Administrator', 'nsoadmin' => 'NSO Administrator', 'evaluator' => 'Guest Evaluator (not a member)', 'coachevaluator' => 'Coach Evaluator', 'clubauditor' => 'Club Auditor' );
	/** User types given on top of a registration, whatever it is. People get every section any of their types allows. */
	const EXTRA_TYPES = array( 'coachevaluator', 'clubauditor' );
	const TAB_NAMES   = array(
		'DASHBOARD' => 'Dashboard / Record Book', 'EVENTS' => 'Competition Events', 'SANCTIONS' => 'Sanctions', 'TRAVEL' => 'International Travel Passes',
		'BOXERS' => 'My Boxers', 'BOUTS' => 'Bout Finder', 'COACHES' => 'My Coaches', 'CLUB' => 'Club Manager', 'MYCLUB' => 'My Club', 'EVALS' => 'Certification & Evaluations', 'EVALUATOR' => 'My Evaluation Assignments',
		'USERS' => 'Registered Participants', 'APPROVALS' => 'Approvals', 'COACHPROG' => 'Coach Programs', 'OFFPROG' => 'Officials Programs', 'JUDGING' => 'Judging practice', 'HOF' => 'Hall of Fame', 'CHAMPS' => 'National champions', 'AWARDS' => 'Awards', 'SSPROG' => 'Safe Sport Programs', 'UPLOADS' => 'NSO Uploads', 'SCREENING' => 'Screening',
		'CALENDAR' => 'Calendar', 'SAFESPORT' => 'Safe Sport', 'DOCS' => 'Documents', 'CLUBS' => 'Clubs', 'AUDITS' => 'Club Audits', 'ORGS' => 'Boxing Canada & PTSOs',
	);
	/** The sections each role can have (the same lists as the portal's own code). */
	const ROLE_TABS = array(
		'boxer'    => array( 'DASHBOARD', 'EVENTS', 'COACHES', 'MYCLUB', 'TRAVEL', 'CALENDAR', 'SAFESPORT', 'SCREENING', 'DOCS', 'CLUBS', 'AUDITS', 'ORGS', 'JUDGING', 'HOF', 'CHAMPS', 'AWARDS' ),
		'coach'    => array( 'DASHBOARD', 'CLUB', 'BOXERS', 'MYCLUB', 'BOUTS', 'EVENTS', 'SANCTIONS', 'TRAVEL', 'EVALS', 'EVALUATOR', 'COACHPROG', 'CALENDAR', 'SAFESPORT', 'SCREENING', 'DOCS', 'CLUBS', 'AUDITS', 'ORGS', 'JUDGING', 'HOF', 'CHAMPS', 'AWARDS' ),
		'official' => array( 'EVENTS', 'CLUB', 'MYCLUB', 'SANCTIONS', 'TRAVEL', 'EVALS', 'EVALUATOR', 'OFFPROG', 'CALENDAR', 'SAFESPORT', 'SCREENING', 'DOCS', 'CLUBS', 'AUDITS', 'ORGS', 'JUDGING', 'HOF', 'CHAMPS', 'AWARDS' ),
		'medical'  => array( 'EVENTS', 'DASHBOARD', 'MYCLUB', 'OFFPROG', 'CALENDAR', 'SAFESPORT', 'SCREENING', 'DOCS', 'CLUBS', 'AUDITS', 'ORGS', 'JUDGING', 'HOF', 'CHAMPS', 'AWARDS' ),
		'ptso'     => array( 'SANCTIONS', 'TRAVEL', 'EVENTS', 'BOUTS', 'DASHBOARD', 'USERS', 'APPROVALS', 'COACHPROG', 'OFFPROG', 'EVALUATOR', 'CALENDAR', 'SAFESPORT', 'SCREENING', 'DOCS', 'CLUBS', 'AUDITS', 'ORGS', 'JUDGING', 'HOF', 'CHAMPS', 'AWARDS' ),
		'nsoadmin' => array( 'DASHBOARD', 'EVENTS', 'BOUTS', 'SANCTIONS', 'TRAVEL', 'USERS', 'APPROVALS', 'COACHPROG', 'OFFPROG', 'EVALUATOR', 'SSPROG', 'UPLOADS', 'CALENDAR', 'SAFESPORT', 'SCREENING', 'DOCS', 'CLUBS', 'AUDITS', 'ORGS', 'JUDGING', 'HOF', 'CHAMPS', 'AWARDS' ),
		'evaluator' => array( 'EVALUATOR', 'CALENDAR', 'SAFESPORT', 'SCREENING', 'DOCS', 'CLUBS', 'AUDITS', 'ORGS', 'JUDGING', 'HOF', 'CHAMPS', 'AWARDS' ),
		'coachevaluator' => array( 'EVALUATOR', 'COACHPROG', 'OFFPROG', 'CALENDAR', 'SAFESPORT', 'DOCS', 'CLUBS', 'ORGS', 'JUDGING', 'HOF', 'CHAMPS', 'AWARDS' ),
		'clubauditor'    => array( 'AUDITS', 'COACHPROG', 'OFFPROG', 'CALENDAR', 'SAFESPORT', 'DOCS', 'CLUBS', 'ORGS', 'JUDGING', 'HOF', 'CHAMPS', 'AWARDS' ),
	);

	/**
	 * Sections added to a role later stay hidden until someone ticks them in the grid: round => role => sections.
	 * A saved grid keeps the round it was saved in (opt_in). Add the next round here for the next section; round 2 is the extra types.
	 */
	const OPT_IN_TABS  = array(
		1 => array( 'official' => array( 'OFFPROG' ), 'medical' => array( 'OFFPROG' ) ),
		3 => array( 'coach' => array( 'COACHPROG' ) ),
		// Officials and NSO Administrators always had it
		4 => array( 'boxer' => array( 'JUDGING' ), 'coach' => array( 'JUDGING' ), 'medical' => array( 'JUDGING' ), 'ptso' => array( 'JUDGING' ), 'evaluator' => array( 'JUDGING' ), 'coachevaluator' => array( 'JUDGING' ), 'clubauditor' => array( 'JUDGING' ) ),
		7 => array( 'coach' => array( 'BOUTS' ) ),
	);
	// round 5: National champions moved out of the Hall of Fame; round 6: Awards came beside it. See hidden_tabs()
	const OPT_IN_ROUND = 7;

	/** Clean a role => hidden sections list. Every role keeps at least one section (the extra types may give none). */
	public static function clean_tab_access( $in ) {
		$out = array();
		foreach ( self::ROLE_TABS as $role => $tabs ) {
			$hide = array_values( array_intersect( $tabs, isset( $in[ $role ] ) && is_array( $in[ $role ] ) ? array_map( 'strval', $in[ $role ] ) : array() ) );
			// (these are pages of other plugins: they don't count as the section to land on)
			$own = array_diff( $tabs, array( 'JUDGING', 'HOF', 'CHAMPS', 'AWARDS' ) );
			if ( ! array_diff( $own, $hide ) && ! in_array( $role, self::EXTRA_TYPES, true ) ) {
				$hide = array_values( array_diff( $hide, array( 'ORGS' ) ) );
			}
			$out[ $role ] = $hide;
		}
		return $out;
	}

	/** role => sections hidden for it. */
	public static function hidden_tabs() {
		$v = get_option( 'bcp_tab_access', null );
		if ( ! is_array( $v ) ) { // before the grid: one list hidden from everyone except NSO Administrators
			$old = get_option( 'bcp_hidden_tabs', array() );
			$v   = array();
			foreach ( array_keys( self::ROLE_TABS ) as $role ) {
				$v[ $role ] = 'nsoadmin' === $role ? array() : ( is_array( $old ) ? $old : array() );
			}
		}
		$saved_in = isset( $v['opt_in'] ) ? (int) $v['opt_in'] : 0;
		foreach ( self::OPT_IN_TABS as $round => $by_role ) {
			if ( $saved_in >= $round ) {
				continue;
			}
			foreach ( $by_role as $role => $tabs ) { // the grid hasn't been saved since these sections were offered
				$v[ $role ] = array_merge( isset( $v[ $role ] ) ? (array) $v[ $role ] : array(), $tabs );
			}
		}
		if ( $saved_in < 2 ) { // not saved since the extra types were offered: they change nothing yet
			foreach ( array( 'coachevaluator' => 'EVALUATOR', 'clubauditor' => 'AUDITS' ) as $type => $own ) {
				$v[ $type ] = array_diff( self::ROLE_TABS[ $type ], array( $own ) );
				foreach ( self::ROLE_TABS as $role => $tabs ) {
					if ( $role !== $type && in_array( $own, $tabs, true ) && in_array( $own, isset( $v[ $role ] ) ? (array) $v[ $role ] : array(), true ) ) {
						$v[ $type ] = self::ROLE_TABS[ $type ];
					}
				}
			}
		}
		if ( $saved_in < 5 ) { // National champions was part of the Hall of Fame before: whoever had that has both
			foreach ( array_keys( self::ROLE_TABS ) as $role ) {
				$v[ $role ] = array_diff( isset( $v[ $role ] ) ? (array) $v[ $role ] : array(), array( 'CHAMPS' ) );
				if ( in_array( 'HOF', $v[ $role ], true ) ) {
					$v[ $role ][] = 'CHAMPS';
				}
			}
		}
		if ( $saved_in < 6 ) { // Awards is public like the Hall of Fame and starts with the people who have that
			foreach ( array_keys( self::ROLE_TABS ) as $role ) {
				$v[ $role ] = array_diff( isset( $v[ $role ] ) ? (array) $v[ $role ] : array(), array( 'AWARDS' ) );
				if ( in_array( 'HOF', $v[ $role ], true ) ) {
					$v[ $role ][] = 'AWARDS';
				}
			}
		}
		return self::clean_tab_access( $v );
	}

	/** Does any of this person's types of access have this section ticked? For sections that are pages of other plugins (JUDGING, HOF, CHAMPS, AWARDS). */
	public static function grid_gives( $doc, $tab ) {
		$types = BCP_Access::roles_of( $doc );
		if ( ! empty( $doc['evaluatorPrograms'] ) ) {
			$types[] = 'coachevaluator';
		}
		if ( ! empty( $doc['clubAuditor'] ) ) {
			$types[] = 'clubauditor';
		}
		$hidden = self::hidden_tabs();
		foreach ( $types as $t ) {
			if ( isset( $hidden[ $t ] ) && ! in_array( $tab, $hidden[ $t ], true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether Judging practice is in this person's menu: the grid decides. Someone who is neither an official nor an NSO
	 * Administrator also keeps what Competitions gave them by name, such as a judge level ($own).
	 */
	public static function shows_judging( $doc, $own ) {
		return self::grid_gives( $doc, 'JUDGING' ) || ( $own && ! array_intersect( array( 'official', 'nsoadmin' ), BCP_Access::roles_of( $doc ) ) );
	}

	/** Filter btm_remote_can_practise: the page itself follows the grid too. Staff who run it are never locked out. */
	public static function can_practise( $ok, $wp_id = 0 ) {
		$doc = BCP_Accounts::portal_user_for_wp( $wp_id );
		if ( ! is_array( $doc ) || 'approved' !== $doc['status'] ) {
			return $ok;
		}
		return self::shows_judging( $doc, $ok ) || ( $ok && ( user_can( $wp_id, 'btm_nso' ) || user_can( $wp_id, 'manage_options' ) ) );
	}

	public static function save_tab_access( $hidden_by_role ) {
		$v = self::clean_tab_access( $hidden_by_role );
		update_option( 'bcp_tab_access', $v + array( 'opt_in' => self::OPT_IN_ROUND ), false );
		return $v;
	}
}
