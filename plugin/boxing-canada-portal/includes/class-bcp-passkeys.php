<?php
/**
 * Passkeys: signing in to the portal with Face ID, Touch ID, a fingerprint, Windows Hello or a security key.
 *
 * The phone or computer keeps the private key and checks the person's face, fingerprint or screen lock itself;
 * the portal only ever gets a public key and a signature. Nothing biometric reaches this website.
 *
 * Stored on the WordPress account (user meta):
 *   bcp_passkey_handle  a random name for the account, given to the device instead of the participant ID
 *   bcp_passkey         one row per passkey: id, key (public, PEM), count, label, createdAt, lastUsedAt
 *
 * The signature checks are done by report-uri/passkeys-php (includes/vendor/passkeys-php), which needs PHP 8.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_Passkeys {

	const META    = 'bcp_passkey';
	const HANDLE  = 'bcp_passkey_handle';
	const MAX     = 10;
	const TTL     = 900; // seconds a challenge can be answered
	const RECENT  = 900; // seconds after signing in during which a passkey can be added without the password again
	const LABELS  = array( 'iPhone', 'iPad', 'Mac', 'Android', 'Windows' );

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		$r = function ( $path, $methods, $cb ) {
			register_rest_route( BCP_REST::NS, $path, array( 'methods' => $methods, 'callback' => array( __CLASS__, $cb ), 'permission_callback' => '__return_true' ) );
		};
		$r( '/passkeys/signin/options', 'POST', 'rest_signin_options' );
		$r( '/passkeys/signin', 'POST', 'rest_signin' );
		$r( '/passkeys/list', 'GET', 'rest_list' );
		$r( '/passkeys/add/options', 'POST', 'rest_add_options' );
		$r( '/passkeys/add', 'POST', 'rest_add' );
		$r( '/passkeys/remove', 'POST', 'rest_remove' );
	}

	/* ------------------------------------------------------------------ Set-up */

	/** Passkeys need PHP 8 and https (or localhost, for testing). */
	public static function available() {
		$home = wp_parse_url( home_url() );
		$ok   = PHP_VERSION_ID >= 80000 && function_exists( 'openssl_verify' ) && isset( $home['host'] )
			&& ( 'https' === ( $home['scheme'] ?? '' ) || 'localhost' === $home['host'] );
		return (bool) apply_filters( 'bcp_passkeys_available', $ok );
	}

	/**
	 * The domain passkeys belong to. It can't be changed later without everyone setting up again, so on a
	 * boxingcanada.org address it is boxingcanada.org itself: passkeys keep working if the portal moves to another
	 * boxingcanada.org address. Answers are still only accepted from this website's own address (check_origin).
	 */
	public static function rp_id() {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$rp   = preg_match( '/(^|\.)boxingcanada\.org$/', $host ) ? 'boxingcanada.org' : $host;
		return (string) apply_filters( 'bcp_passkey_rp_id', $rp );
	}

	/** For the page: is it on, does this person have any, and did they sign in just now? */
	public static function config( $wpid ) {
		$on = self::available();
		return array(
			'on'     => $on,
			'count'  => $on && $wpid ? count( self::all( $wpid ) ) : 0,
			'recent' => $on && $wpid ? self::signed_in_recently( $wpid ) : false,
		);
	}

	private static function lib() {
		require_once BCP_DIR . 'includes/vendor/passkeys-php/src/WebAuthn.php';
		return new \ReportUri\Passkeys\WebAuthn( 'Boxing Canada', self::rp_id(), true );
	}

	private static function err( $code, $message, $status = 400 ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	private static function off() {
		return self::err( 'bcp_passkeys_off', 'Passkeys aren’t available on this website.', 404 );
	}

	private static function limited( $what, $max ) {
		$key = 'bcp_passkey_try_' . md5( $what );
		$n   = (int) get_transient( $key );
		set_transient( $key, $n + 1, 15 * MINUTE_IN_SECONDS );
		return $n >= $max;
	}

	private static function b64( $bin ) {
		return rtrim( strtr( base64_encode( $bin ), '+/', '-_' ), '=' );
	}

	private static function unb64( $s ) {
		return is_string( $s ) && strlen( $s ) < 20000 ? (string) base64_decode( strtr( $s, '-_', '+/' ), true ) : '';
	}

	/* ------------------------------------------------------------------ Challenges
	 * A challenge carries its own time and a seal made with this website's secret, so showing the sign-in page
	 * stores nothing. $for says what it may be used for: 'signin', or 'add|<account>'. Each works once. */

	private static function challenge( $for ) {
		$body = random_bytes( 16 ) . pack( 'N', time() );
		return $body . substr( hash_hmac( 'sha256', $for . '|' . $body, wp_salt( 'auth' ), true ), 0, 16 );
	}

	/** The challenge inside a browser's answer if it is one of ours, still fresh and unused; otherwise ''. */
	private static function challenge_from( $client_json, $for ) {
		$c   = json_decode( $client_json, true );
		$raw = is_array( $c ) && isset( $c['challenge'] ) ? self::unb64( $c['challenge'] ) : '';
		if ( 36 !== strlen( $raw ) ) {
			return '';
		}
		$body = substr( $raw, 0, 20 );
		$at   = unpack( 'N', substr( $body, 16 ) )[1];
		if ( ! hash_equals( substr( hash_hmac( 'sha256', $for . '|' . $body, wp_salt( 'auth' ), true ), 0, 16 ), substr( $raw, 20 ) ) ) {
			return '';
		}
		return $at < time() - self::TTL || get_transient( self::used_key( $raw ) ) ? '' : $raw;
	}

	private static function used_key( $raw ) {
		return 'bcp_passkey_used_' . md5( $raw );
	}

	private static function mark_used( $raw ) {
		set_transient( self::used_key( $raw ), 1, self::TTL + 60 );
	}

	/** The answer must come from a page of this website, not just any address under the passkey's domain. */
	private static function check_origin( $client_json ) {
		$c    = json_decode( $client_json, true );
		$home = wp_parse_url( home_url() );
		$ours = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		return is_array( $c ) && isset( $c['origin'] ) && is_string( $c['origin'] ) && 0 === strcasecmp( $c['origin'], $ours );
	}

	/* ------------------------------------------------------------------ Storage */

	private static function all( $wpid ) {
		return array_values( array_filter( (array) get_user_meta( $wpid, self::META, false ), function ( $k ) {
			return is_array( $k ) && ! empty( $k['id'] ) && ! empty( $k['key'] );
		} ) );
	}

	private static function public_list( $wpid ) {
		return array_map( function ( $k ) {
			return array( 'id' => $k['id'], 'label' => $k['label'], 'createdAt' => $k['createdAt'], 'lastUsedAt' => $k['lastUsedAt'] );
		}, self::all( $wpid ) );
	}

	/** The account's random handle (hex), made the first time it is needed. */
	private static function handle( $wpid ) {
		$h = (string) get_user_meta( $wpid, self::HANDLE, true );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $h ) ) {
			$h = bin2hex( random_bytes( 16 ) );
			update_user_meta( $wpid, self::HANDLE, $h );
		}
		return $h;
	}

	private static function signed_in_recently( $wpid ) {
		$token   = wp_get_session_token();
		$session = $token ? WP_Session_Tokens::get_instance( $wpid )->get( $token ) : null;
		return is_array( $session ) && isset( $session['login'] ) && (int) $session['login'] > time() - self::RECENT;
	}

	/** The signed-in person's WordPress account and portal record, or an error. */
	private static function me() {
		if ( ! self::available() ) {
			return self::off();
		}
		$wpid = get_current_user_id();
		$doc  = $wpid ? BCP_Accounts::portal_user_for_wp( $wpid ) : null;
		if ( ! $doc || 'approved' !== $doc['status'] ) {
			return self::err( 'bcp_signin', 'Sign in first.', 401 );
		}
		return array( get_user_by( 'id', $wpid ), $doc );
	}

	/* ------------------------------------------------------------------ Signing in */

	public static function rest_signin_options() {
		if ( ! self::available() ) {
			return self::off();
		}
		return array( 'publicKey' => array( 'challenge' => self::b64( self::challenge( 'signin' ) ), 'rpId' => self::rp_id(), 'timeout' => 300000, 'userVerification' => 'required' ) );
	}

	public static function rest_signin( WP_REST_Request $req ) {
		if ( ! self::available() ) {
			return self::off();
		}
		if ( self::limited( 'signin|' . ( isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '' ), 60 ) ) {
			return self::err( 'bcp_login_limit', 'Too many attempts. Wait 15 minutes and try again.', 429 );
		}
		$client = self::unb64( $req->get_param( 'clientDataJSON' ) );
		$raw    = self::challenge_from( $client, 'signin' );
		if ( '' === $raw ) {
			return self::err( 'bcp_passkey_expired', 'That took too long. Try again.', 403 );
		}
		// The device sends back the account's handle; the passkey must be one of that account's own.
		$handle = bin2hex( self::unb64( $req->get_param( 'userHandle' ) ) );
		$id     = (string) $req->get_param( 'id' );
		$wp     = null;
		$key    = null;
		if ( 32 === strlen( $handle ) ) {
			$found = get_users( array( 'meta_key' => self::HANDLE, 'meta_value' => $handle, 'number' => 1 ) );
			$wp    = $found ? $found[0] : null;
		}
		foreach ( $wp ? self::all( $wp->ID ) : array() as $k ) {
			if ( hash_equals( $k['id'], $id ) ) {
				$key = $k;
			}
		}
		if ( ! $key ) {
			return self::err( 'bcp_passkey_unknown', 'This passkey was removed from your portal account. Sign in with your password, then set it up again.', 404 );
		}
		try {
			if ( ! self::check_origin( $client ) ) {
				throw new Exception( 'origin' );
			}
			$lib = self::lib();
			$lib->processGet( $client, self::unb64( $req->get_param( 'authenticatorData' ) ), self::unb64( $req->get_param( 'signature' ) ), $key['key'], $raw, (int) $key['count'], true );
		} catch ( Throwable $e ) {
			return self::err( 'bcp_passkey', 'That passkey didn’t work. Try again, or sign in with your password.', 403 );
		}
		self::mark_used( $raw );
		$doc = BCP_Accounts::portal_user_for_wp( $wp->ID );
		if ( ! $doc || 'approved' !== $doc['status'] ) {
			return self::err( 'bcp_status', 'This account isn’t active. Contact your PTSO.', 403 );
		}
		$new               = $key;
		$new['count']      = (int) $lib->getSignatureCounter();
		$new['lastUsedAt'] = gmdate( 'Y-m-d\TH:i:s\Z' );
		update_user_meta( $wp->ID, self::META, $new, $key );
		wp_clear_auth_cookie();
		wp_set_current_user( $wp->ID );
		wp_set_auth_cookie( $wp->ID, true, is_ssl() );
		do_action( 'wp_login', $wp->user_login, $wp );
		return array( 'ok' => true, 'userId' => $doc['id'] );
	}

	/* ------------------------------------------------------------------ Managing your own passkeys */

	public static function rest_list() {
		$me = self::me();
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		return array( 'passkeys' => self::public_list( $me[0]->ID ), 'recent' => self::signed_in_recently( $me[0]->ID ) );
	}

	/**
	 * Start adding a passkey. A passkey keeps working after the person signs out, so someone who finds a portal left
	 * open mustn't be able to add their own: unless they signed in just now, the password is needed again.
	 */
	public static function rest_add_options( WP_REST_Request $req ) {
		$me = self::me();
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		list( $wp, $doc ) = $me;
		if ( ! self::signed_in_recently( $wp->ID ) ) {
			$pass = (string) $req->get_param( 'password' );
			if ( '' === $pass ) {
				return self::err( 'bcp_confirm', 'Enter your password to confirm it’s you.', 403 );
			}
			if ( self::limited( 'confirm|' . $wp->ID, 8 ) ) {
				return self::err( 'bcp_login_limit', 'Too many attempts. Wait 15 minutes and try again.', 429 );
			}
			if ( ! wp_check_password( $pass, $wp->user_pass, $wp->ID ) ) {
				return self::err( 'bcp_confirm_wrong', 'That password isn’t right.', 403 );
			}
		}
		$keys = self::all( $wp->ID );
		if ( count( $keys ) >= self::MAX ) {
			return self::err( 'bcp_passkey_max', 'You have the most passkeys an account can have. Remove one you no longer use first.' );
		}
		$name = trim( $doc['firstName'] . ' ' . $doc['lastName'] );
		$algs = array( -7, -257 );
		return array(
			'publicKey' => array(
				'challenge'              => self::b64( self::challenge( 'add|' . $wp->ID ) ),
				'rp'                     => array( 'id' => self::rp_id(), 'name' => 'Boxing Canada' ),
				// families can share a phone and an email address: the name and number tell their passkeys apart
				'user'                   => array( 'id' => self::b64( hex2bin( self::handle( $wp->ID ) ) ), 'name' => $name . ( empty( $doc['membershipId'] ) ? '' : ' (' . $doc['membershipId'] . ')' ), 'displayName' => $name ),
				'pubKeyCredParams'       => array_map( function ( $a ) { return array( 'type' => 'public-key', 'alg' => $a ); }, $algs ),
				'authenticatorSelection' => array( 'residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required' ),
				'hints'                  => array( 'client-device' ),
				'attestation'            => 'none',
				'timeout'                => 300000,
				'excludeCredentials'     => array_map( function ( $k ) { return array( 'type' => 'public-key', 'id' => $k['id'] ); }, $keys ),
			),
		);
	}

	public static function rest_add( WP_REST_Request $req ) {
		$me = self::me();
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		list( $wp, $doc ) = $me;
		$client           = self::unb64( $req->get_param( 'clientDataJSON' ) );
		$raw              = self::challenge_from( $client, 'add|' . $wp->ID );
		if ( '' === $raw ) {
			return self::err( 'bcp_passkey_expired', 'That took too long. Try again.', 403 );
		}
		try {
			if ( ! self::check_origin( $client ) ) {
				throw new Exception( 'origin' );
			}
			$made = self::lib()->processCreate( $client, self::unb64( $req->get_param( 'attestationObject' ) ), $raw, true );
		} catch ( Throwable $e ) {
			return self::err( 'bcp_passkey', 'Your device’s answer couldn’t be checked, so the passkey wasn’t saved. Try again.', 400 );
		}
		self::mark_used( $raw );
		$id = self::b64( $made->credentialId );
		if ( in_array( $id, wp_list_pluck( self::all( $wp->ID ), 'id' ), true ) ) {
			return self::err( 'bcp_passkey_exists', 'This device already has a passkey for your account.' );
		}
		$label = (string) $req->get_param( 'label' );
		$label = in_array( $label, self::LABELS, true ) ? $label : 'Passkey';
		add_user_meta( $wp->ID, self::META, array( 'id' => $id, 'key' => $made->credentialPublicKey, 'count' => (int) $made->signatureCounter, 'label' => $label, 'createdAt' => gmdate( 'Y-m-d\TH:i:s\Z' ), 'lastUsedAt' => '' ) );
		self::tell_owner( $doc, $label );
		return array( 'ok' => true, 'passkeys' => self::public_list( $wp->ID ) );
	}

	public static function rest_remove( WP_REST_Request $req ) {
		$me = self::me();
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		foreach ( self::all( $me[0]->ID ) as $k ) {
			if ( hash_equals( $k['id'], (string) $req->get_param( 'id' ) ) ) {
				delete_user_meta( $me[0]->ID, self::META, $k );
			}
		}
		return array( 'ok' => true, 'passkeys' => self::public_list( $me[0]->ID ) );
	}

	/** An email to the account's owner, so a passkey they didn't add doesn't go unnoticed (under the email settings). */
	private static function tell_owner( $doc, $label ) {
		if ( empty( $doc['email'] ) || ! is_email( $doc['email'] ) ) {
			return;
		}
		$fr   = isset( $doc['lang'] ) && 'fr' === $doc['lang'];
		$on   = 'Passkey' === $label ? '' : ( " ({$label})" );
		$body = $fr
			? "Bonjour {$doc['firstName']},\n\nUne clé d’accès{$on} a été ajoutée à votre compte du portail de Boxe Canada. Vous pouvez maintenant vous connecter avec votre visage, votre empreinte ou le verrouillage de votre appareil.\n\nSi ce n’est pas vous, connectez-vous au portail, ouvrez Mon profil, retirez la clé d’accès, puis changez votre mot de passe.\n\nBoxe Canada"
			: "Hi {$doc['firstName']},\n\nA passkey{$on} was added to your Boxing Canada portal account. You can now sign in with your face, your fingerprint or your device’s screen lock.\n\nIf this wasn’t you, sign in to the portal, open My profile, remove the passkey, then change your password.\n\nBoxing Canada";
		BCP_REST::send_mail( array( 'to' => $doc['email'], 'userId' => $doc['id'], 'kind' => 'passkey_added', 'subject' => $fr ? 'Une clé d’accès a été ajoutée à votre compte' : 'A passkey was added to your account', 'body' => $body ) );
	}
}
