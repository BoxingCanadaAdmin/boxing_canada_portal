<?php
/**
 * Notifications on phones and computers: everything under the portal's bell also arrives as a notification on the
 * devices where the person turned it on, with the number of unread ones on the icon of the portal's app (the portal
 * added to the Home Screen).
 *
 * Web Push, the standard of iPhones (16.4 and later), Android, Chrome, Edge, Firefox and Safari: the device gives the
 * portal an address at Apple, Google, Mozilla or Microsoft, and the portal sends each message there, encrypted for that
 * device alone (RFC 8291) and signed with this website's own key (VAPID, RFC 8292). No outside account is needed.
 *
 * Two kinds of things are under the bell, and both are sent:
 *  - records (s_notifications), a moment after they are saved, by whichever plugin (run_new);
 *  - things to do, which stay until they are done: weekly uploads, cards to mail, pre-bout forms. NotificationBell() in
 *    portal-app.jsx works them out in the browser; due() is the same list. Checked every hour in the daytime (run_due),
 *    and sent once each time one becomes due.
 *
 * @package BCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_Push {

	const KEYS     = 'bcp_push_keys';     // this website's own key pair: devices have to turn notifications on again if it changes
	const CURSOR   = 'bcp_push_cursor';   // the last record looked at
	const KNOWN    = 'bcp_push_due';      // user meta: the things to do already sent
	const TTL      = 259200;              // seconds a device that is off can still get it: 3 days
	const MAX      = 10;                  // devices of one person
	const HOSTS    = '/(^|\.)(push\.apple\.com|fcm\.googleapis\.com|push\.services\.mozilla\.com|notify\.windows\.com)$/';
	const LABELS   = array( 'iPhone', 'iPad', 'Mac', 'Android', 'Windows' );

	public static function init() {
		if ( '1' !== get_option( 'bcp_push_db' ) ) {
			self::install();
		}
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'files' ), 0 );
		add_action( 'bcp_notification_added', array( __CLASS__, 'added' ) );
		add_action( 'bcp_dataset_loaded', array( __CLASS__, 'skip_to_now' ) );
		add_action( 'bcp_push_run', array( __CLASS__, 'run_new' ) );
		add_action( 'bcp_push_due', array( __CLASS__, 'run_due' ) );
		add_action( 'wp_logout', array( __CLASS__, 'signed_out' ) );
		if ( ! wp_next_scheduled( 'bcp_push_due' ) ) {
			wp_schedule_event( time() + 600, 'hourly', 'bcp_push_due' );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'bcp_push_due' );
		wp_clear_scheduled_hook( 'bcp_push_run' );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'bcp_push';
	}

	private static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				hash char(64) NOT NULL,
				wp_user bigint(20) unsigned NOT NULL,
				endpoint text NOT NULL,
				p256dh varchar(120) NOT NULL,
				auth varchar(40) NOT NULL,
				lang varchar(2) NOT NULL DEFAULT 'en',
				label varchar(20) NOT NULL DEFAULT '',
				session char(64) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				sent_at datetime NULL,
				error varchar(190) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				UNIQUE KEY hash (hash),
				KEY wp_user (wp_user)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( 'bcp_push_db', '1' );
	}

	/* ------------------------------------------------------------------ For the page */

	public static function config( $wpid ) {
		$k = self::keys();
		return array( 'on' => (bool) $k, 'key' => $k ? $k['public'] : '', 'worker' => add_query_arg( 'bcp_sw', '1', home_url( '/' ) ), 'scope' => self::scope() );
	}

	/** The portal's own path: the card on the phone (?bcpcard) and the website's other pages keep theirs. */
	private static function scope() {
		$p = wp_parse_url( BCP_REST::portal_url(), PHP_URL_PATH );
		return $p ? $p : '/';
	}

	public static function manifest_url() {
		return add_query_arg( array( 'bcp_manifest' => '1', 'lang' => 'fr' === BCP_Frontend::site_lang() ? 'fr' : 'en' ), home_url( '/' ) );
	}

	/** The app's description (?bcp_manifest=1) and its worker (?bcp_sw=1). */
	public static function files() {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( isset( $_GET['bcp_sw'] ) ) {
			nocache_headers();
			header( 'Content-Type: application/javascript; charset=utf-8' );
			header( 'Service-Worker-Allowed: ' . wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
			echo 'const PORTAL = ' . wp_json_encode( BCP_REST::portal_url() ) . ', ICON = ' . wp_json_encode( BCP_URL . 'assets/img/card-app-192.png' ) . ";\n"; // phpcs:ignore WordPress.Security.EscapeOutput
			readfile( BCP_DIR . 'assets/js/push-worker.js' );
			exit;
		}
		if ( ! isset( $_GET['bcp_manifest'] ) ) {
			return;
		}
		$fr = isset( $_GET['lang'] ) && 'fr' === $_GET['lang'];
		// phpcs:enable
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		header( 'Cache-Control: no-cache' );
		echo wp_json_encode( array(
			'id'               => self::scope(),
			'name'             => $fr ? 'Boxe Canada' : 'Boxing Canada',
			'short_name'       => $fr ? 'Boxe Canada' : 'Boxing Canada',
			'start_url'        => BCP_REST::portal_url(),
			'scope'            => home_url( '/' ),   // Competitions, Learning and the others open inside the app too
			'display'          => 'standalone',
			'background_color' => '#FFFFFF',
			'theme_color'      => '#172031',
			'icons'            => array(
				array( 'src' => BCP_URL . 'assets/img/card-app-192.png', 'sizes' => '192x192', 'type' => 'image/png' ),
				array( 'src' => BCP_URL . 'assets/img/card-app-512.png', 'sizes' => '512x512', 'type' => 'image/png' ),
			),
		), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/* ------------------------------------------------------------------ Turning it on and off */

	public static function routes() {
		$r = function ( $path, $methods, $cb ) {
			register_rest_route( BCP_REST::NS, $path, array( 'methods' => $methods, 'callback' => array( __CLASS__, $cb ), 'permission_callback' => '__return_true' ) );
		};
		$r( '/push/list', 'GET', 'rest_list' );
		$r( '/push/add', 'POST', 'rest_add' );
		$r( '/push/remove', 'POST', 'rest_remove' );
		$r( '/push/test', 'POST', 'rest_test' );
	}

	private static function err( $message, $status = 400 ) {
		return new WP_Error( 'bcp_push', $message, array( 'status' => $status ) );
	}

	/** The signed-in person's portal record, or null. */
	private static function me() {
		return self::person( get_current_user_id() );
	}

	private static function person( $wpid ) {
		$doc = $wpid ? BCP_Accounts::portal_user_for_wp( $wpid ) : null;
		return $doc && 'approved' === ( isset( $doc['status'] ) ? $doc['status'] : '' ) ? $doc : null;
	}

	private static function session() {
		$t = wp_get_session_token();
		return $t ? hash( 'sha256', $t ) : '';
	}

	/** A push service's address: never anywhere else, as the website sends requests there. */
	private static function valid_endpoint( $url ) {
		$u  = is_string( $url ) && strlen( $url ) < 1500 ? wp_parse_url( $url ) : null;
		$ok = is_array( $u ) && 'https' === ( $u['scheme'] ?? '' ) && ! isset( $u['user'] ) && ! isset( $u['port'] ) && preg_match( self::HOSTS, strtolower( $u['host'] ?? '' ) );
		return (bool) $ok;
	}

	private static function devices( $wpid ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE wp_user = %d ORDER BY id', $wpid ), ARRAY_A );
	}

	public static function rest_list() {
		if ( ! self::me() ) {
			return self::err( 'Sign in first.', 401 );
		}
		return array( 'devices' => array_map( function ( $d ) {
			return array( 'id' => (int) $d['id'], 'hash' => $d['hash'], 'label' => $d['label'], 'createdAt' => gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $d['created_at'] . ' UTC' ) ) );
		}, self::devices( get_current_user_id() ) ) );
	}

	/** Also sent each time the portal opens on a device where it is on, so its sign-in and language stay right. */
	public static function rest_add( WP_REST_Request $req ) {
		global $wpdb;
		$doc = self::me();
		if ( ! $doc ) {
			return self::err( 'Sign in first.', 401 );
		}
		$url = (string) $req->get_param( 'endpoint' );
		$key = (string) $req->get_param( 'p256dh' );
		$aut = (string) $req->get_param( 'auth' );
		if ( ! self::keys() || ! self::valid_endpoint( $url ) || 65 !== strlen( self::unb64( $key ) ) || "\x04" !== substr( self::unb64( $key ), 0, 1 ) || 16 !== strlen( self::unb64( $aut ) ) ) {
			return self::err( 'This device’s notifications aren’t supported.' );
		}
		$wpid  = get_current_user_id();
		$hash  = hash( 'sha256', $url );
		$t     = self::table();
		$label = (string) $req->get_param( 'label' );
		$row   = array( 'wp_user' => $wpid, 'endpoint' => $url, 'p256dh' => $key, 'auth' => $aut, 'lang' => 'fr' === $req->get_param( 'lang' ) ? 'fr' : 'en', 'label' => in_array( $label, self::LABELS, true ) ? $label : '', 'session' => self::session() );
		$old   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE hash = %s", $hash ), ARRAY_A );
		if ( $old && ! array_diff_assoc( array_map( 'strval', $row ), $old ) ) {
			return self::rest_list();
		}
		if ( ! (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ) ) {
			self::skip_to_now();   // the first device of all: only what comes after
		}
		$mine = self::devices( $wpid );
		if ( ! $mine ) {
			update_user_meta( $wpid, self::KNOWN, array_column( self::due( $doc, $wpid ), 'id' ) );   // what is already under the bell isn't news
		}
		if ( $old ) {
			$wpdb->update( $t, $row, array( 'id' => $old['id'] ) );
		} else {
			$wpdb->insert( $t, $row + array( 'hash' => $hash, 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) );
			foreach ( array_slice( $mine, 0, max( 0, count( $mine ) + 1 - self::MAX ) ) as $d ) {
				$wpdb->delete( $t, array( 'id' => $d['id'] ) );
			}
		}
		return self::rest_list();
	}

	/** One of the person's devices ({ id }), or this one ({ endpoint }: knowing it is the proof, signed in or not). */
	public static function rest_remove( WP_REST_Request $req ) {
		global $wpdb;
		if ( $req->get_param( 'endpoint' ) ) {
			$wpdb->delete( self::table(), array( 'hash' => hash( 'sha256', (string) $req->get_param( 'endpoint' ) ) ) );
			return self::me() ? self::rest_list() : array( 'devices' => array() );
		}
		if ( ! self::me() ) {
			return self::err( 'Sign in first.', 401 );
		}
		$wpdb->delete( self::table(), array( 'id' => (int) $req->get_param( 'id' ), 'wp_user' => get_current_user_id() ) );
		return self::rest_list();
	}

	/** "Send a test": right away, and says what went wrong. */
	public static function rest_test( WP_REST_Request $req ) {
		$doc  = self::me();
		$hash = hash( 'sha256', (string) $req->get_param( 'endpoint' ) );
		$mine = wp_list_filter( $doc ? self::devices( get_current_user_id() ) : array(), array( 'hash' => $hash ) );
		if ( ! $mine ) {
			return self::err( 'Notifications aren’t on for this device. Turn them on again.', 404 );
		}
		$key = 'bcp_push_test_' . get_current_user_id();
		$n   = (int) get_transient( $key );
		if ( $n >= 10 ) {
			return self::err( 'Too many tests. Try again in a few minutes.', 429 );
		}
		set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
		$d    = reset( $mine );
		$fail = self::send( $d, array(
			'id'    => 'test',
			'body'  => 'fr' === $d['lang'] ? 'Les notifications fonctionnent sur cet appareil.' : 'Notifications work on this device.',
			'badge' => count( self::unread( $doc, self::role( $doc, (int) $d['wp_user'] ) ) ) + count( self::due( $doc, (int) $d['wp_user'] ) ),
		) );
		return '' === $fail ? array( 'ok' => true ) : self::err( 'The test couldn’t be sent: ' . $fail, 502 );
	}

	/** Signing out of the portal or of any other app of the website: no more notifications on that device. */
	public static function signed_out() {
		global $wpdb;
		$s = self::session();
		if ( $s ) {
			$wpdb->delete( self::table(), array( 'session' => $s ) );
		}
	}

	/* ------------------------------------------------------------------ What is under someone's bell */

	private static function role( $doc, $wpid ) {
		return BCP_Access::active_role( $doc, $wpid );
	}

	/** Every notification record, read once: who it is for => [ id => who read it ]. */
	private static $index = null;

	/** The ids of the person's unread notification records. */
	private static function unread( $doc, $role ) {
		if ( null === self::$index ) {
			self::$index = array();
			BCP_Store::each( 's_notifications', function ( $id, $n ) {
				if ( is_array( $n ) && ! empty( $n['to'] ) && ! self::about_updates( $n ) ) {
					self::$index[ $n['to'] ][ $id ] = isset( $n['readBy'] ) ? (array) $n['readBy'] : array();
				}
			} );
		}
		$out = array();
		foreach ( array( $doc['id'], 'role:' . $role ) as $to ) {
			foreach ( isset( self::$index[ $to ] ) ? self::$index[ $to ] : array() as $id => $by ) {
				if ( ! in_array( $doc['id'], $by, true ) ) {
					$out[] = $id;
				}
			}
		}
		return $out;
	}

	/** "The portal was updated from … to …": no longer made since 0.40.0, and those from before are left out of the bell. */
	public static function about_updates( $n ) {
		return 'role:nsoadmin' === ( $n['to'] ?? '' ) && preg_match( '/^The portal (was updated (from|to) |was changed back from |couldn’t update itself )/u', (string) ( $n['text'] ?? '' ) );
	}

	/** Things to do: the same as in NotificationBell() (portal-app.jsx). [ id, text, textFr ] */
	public static function due( $doc, $wpid ) {
		$role = self::role( $doc, $wpid );
		if ( 'nsoadmin' === $role ) {
			return self::due_nso();
		}
		return 'ptso' === $role || ! BCP_REST::grid_gives( $doc, 'EVENTS' ) ? array() : BCP_Ring_Events::forms_due( $doc, $wpid );
	}

	private static $nso = null;
	private static function due_nso() {
		if ( null !== self::$nso ) {
			return self::$nso;
		}
		$out  = array();
		$meta = BCP_Store::get( 'meta', 'nccp' );
		$nccp = isset( $meta['v'] ) && is_array( $meta['v'] ) ? $meta['v'] : array();
		if ( ! isset( $nccp['reminder']['enabled'] ) || false !== $nccp['reminder']['enabled'] ) {
			$week = time() - WEEK_IN_SECONDS;
			$last = array( 'multi' => 0, 'events' => 0, 'cssp' => 0 );
			foreach ( isset( $nccp['imports'] ) ? (array) $nccp['imports'] : array() as $i ) {
				if ( isset( $last[ $i['kind'] ?? '' ] ) ) {
					$last[ $i['kind'] ] = max( $last[ $i['kind'] ], (int) strtotime( (string) ( $i['at'] ?? '' ) ) );
				}
			}
			if ( min( $last ) <= $week ) {
				$out[] = array( 'id' => 'nccp-weekly', 'text' => 'Weekly upload due: import this week’s Locker reports (Multi-Sport – Detail and Events – Detail) and the Sport Integrity Canada Safe Sport report.' );
			}
			$trackie = '';
			BCP_Store::each( 's_users', function ( $id, $u ) use ( &$trackie ) {
				$trackie = is_array( $u ) && isset( $u['trackieSyncedAt'] ) ? max( $trackie, (string) $u['trackieSyncedAt'] ) : $trackie;
			} );
			if ( (int) strtotime( $trackie ) <= $week ) {
				$out[] = array( 'id' => 'trackie-weekly', 'text' => 'Weekly upload due: import this week’s Trackie registrations.' );
			}
		}
		$levels = array();
		foreach ( BCP_Store::all( 's_programs' ) as $p ) {
			foreach ( isset( $p['levels'] ) ? (array) $p['levels'] : array() as $l ) {
				$levels[ $p['id'] . '|' . $l['id'] ] = $l;
			}
		}
		BCP_Store::each( 's_evalRequests', function ( $id, $r ) use ( &$out, $levels ) {
			if ( ! is_array( $r ) || 'todo' !== ( $r['cardMail']['status'] ?? '' ) ) {
				return;
			}
			$u     = BCP_Store::get( 's_users', BCP_Store::safe_id( $r['requesterId'] ?? '' ) );
			$name  = $u ? trim( ( $u['firstName'] ?? '' ) . ' ' . ( $u['lastName'] ?? '' ) ) : '';
			$level = $levels[ ( $r['programId'] ?? '' ) . '|' . ( $r['levelId'] ?? '' ) ] ?? null;
			$out[] = array(
				'id'     => 'card-' . $r['id'],
				'text'   => '🪪 Mail an updated coach card to ' . $name . ' (' . BCP_Coach_Eval::level_name( $level ) . ').',
				'textFr' => '🪪 Postez une carte d’entraîneur à jour à ' . $name . ' (' . BCP_Coach_Eval::level_name( $level, 'fr' ) . ').',
			);
		} );
		self::$nso = $out;
		return $out;
	}

	/* ------------------------------------------------------------------ Sending */

	private static $queued = false;

	/** A notification was saved: it is sent by the website's background tasks, so nobody waits for it. */
	public static function added() {
		if ( self::$queued ) {
			return;
		}
		self::$queued = true;
		add_action( 'shutdown', function () {
			global $wpdb;
			if ( $wpdb->get_var( 'SELECT id FROM ' . self::table() . ' LIMIT 1' ) ) {
				self::soon();
			}
		} );
	}

	private static function soon() {
		if ( ! wp_next_scheduled( 'bcp_push_run' ) ) {
			wp_schedule_single_event( time(), 'bcp_push_run' );
		}
		if ( ! wp_doing_cron() ) {
			spawn_cron();
		}
	}

	private static function last_id() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . BCP_Store::table() );
	}

	/** Nothing saved until now is sent: the first device of all, a backup or the demo data loaded. */
	public static function skip_to_now() {
		update_option( self::CURSOR, self::last_id(), false );
	}

	/** Moves the marker on. False when another background task just did: those notifications are its to send. */
	private static function claim( $from, $to ) {
		global $wpdb;
		$ok = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $to, self::CURSOR, $from ) );
		wp_cache_delete( self::CURSOR, 'options' );
		return (bool) $ok;
	}

	/** Every person with a device: [ wp user id => [ doc, role, devices ] ]. */
	private static function people() {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_results( 'SELECT * FROM ' . self::table() . ' ORDER BY id', ARRAY_A ) as $d ) {
			$id = (int) $d['wp_user'];
			if ( ! isset( $out[ $id ] ) ) {
				$doc        = self::person( $id );
				$out[ $id ] = array( 'doc' => $doc, 'role' => $doc ? self::role( $doc, $id ) : '', 'devices' => array() );
			}
			$out[ $id ]['devices'][] = $d;
		}
		return array_filter( $out, function ( $p ) { return $p['doc']; } );
	}

	/** Sends the notifications saved since the last time. */
	public static function run_new() {
		global $wpdb;
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		self::$index = null;
		self::$nso   = null;
		$from = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::CURSOR ) );
		$to   = self::last_id();
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, data FROM ' . BCP_Store::table() . " WHERE id > %d AND id <= %d AND coll = 's_notifications' AND deleted = 0 ORDER BY id LIMIT 200", $from, $to ), ARRAY_A );
		$more = 200 === count( $rows );
		// moved on before sending: if something stops halfway, nobody gets the same one twice
		$to = $more ? (int) $rows[199]['id'] : $to;
		if ( $to <= $from || ! self::claim( $from, $to ) ) {
			return;
		}
		$new = array();
		foreach ( $rows as $r ) {
			$n = json_decode( $r['data'], true );
			if ( is_array( $n ) && ! empty( $n['to'] ) && ! empty( $n['id'] ) && ! self::about_updates( $n ) && strtotime( (string) ( $n['at'] ?? '' ) ) > time() - DAY_IN_SECONDS ) {
				$new[ $n['to'] ][] = $n;
			}
		}
		foreach ( $new ? self::people() : array() as $wpid => $p ) {
			$mine = array();
			foreach ( array( $p['doc']['id'], 'role:' . $p['role'] ) as $who ) {
				foreach ( isset( $new[ $who ] ) ? $new[ $who ] : array() as $n ) {
					if ( ! in_array( $p['doc']['id'], isset( $n['readBy'] ) ? (array) $n['readBy'] : array(), true ) ) {
						$mine[] = $n;
					}
				}
			}
			if ( $mine ) {
				self::tell( $p, $mine, count( self::unread( $p['doc'], $p['role'] ) ) + count( self::due( $p['doc'], $wpid ) ) );
			}
		}
		if ( $more ) {
			self::soon();
		}
	}

	/** Every hour, in the daytime: things to do that became due since the last time. */
	public static function run_due( $any_hour = false ) {
		$h = (int) wp_date( 'G' );
		if ( true !== $any_hour && ( $h < 8 || $h > 20 ) ) {
			return;
		}
		self::$index = null;
		self::$nso   = null;
		foreach ( self::people() as $wpid => $p ) {
			$due   = self::due( $p['doc'], $wpid );
			$known = (array) get_user_meta( $wpid, self::KNOWN, true );
			$ids   = array_column( $due, 'id' );
			if ( array_values( array_filter( $known ) ) === $ids ) {
				continue;
			}
			update_user_meta( $wpid, self::KNOWN, $ids );   // one that is done leaves the list, so it is sent again when it is due again
			$fresh = array_values( array_filter( $due, function ( $n ) use ( $known ) { return ! in_array( $n['id'], $known, true ); } ) );
			if ( $fresh ) {
				self::tell( $p, $fresh, count( self::unread( $p['doc'], $p['role'] ) ) + count( $due ) );
			}
		}
	}

	/** One person, all their devices. More than three at once become one. */
	private static function tell( $p, $notes, $badge ) {
		foreach ( $p['devices'] as $d ) {
			$fr = 'fr' === $d['lang'];
			$n  = count( $notes );
			if ( $n > 3 ) {
				self::send( $d, array( 'id' => 'several', 'body' => $fr ? "$n nouvelles notifications." : "$n new notifications.", 'badge' => $badge ) );
				continue;
			}
			foreach ( $notes as $x ) {
				self::send( $d, array( 'id' => $x['id'], 'body' => self::words( $x, $fr ), 'badge' => $badge ) );
			}
		}
	}

	/** What shows on the locked screen: the bell's text, except that a concussion check isn't spelled out there. */
	public static function words( $n, $fr ) {
		$t = (string) ( $n['text'] ?? '' );
		if ( false !== strpos( $t, 'SCAT6' ) ) {
			return $fr ? 'Un avis de santé au sujet d’un de vos boxeurs demande votre attention. Ouvrez le portail pour le lire.' : 'A health notice about one of your boxers needs your attention. Open the portal to read it.';
		}
		if ( $fr ) {
			$f = ! empty( $n['textFr'] ) ? (string) $n['textFr'] : BCP_French::text( $t );
			$t = '' !== $f ? $f : $t;
		}
		return mb_strlen( $t ) > 300 ? mb_substr( $t, 0, 299 ) . '…' : $t;
	}

	/** Sends one message to one device. Returns '' or what went wrong. A device that turned notifications off is removed. */
	private static function send( $d, $msg ) {
		global $wpdb;
		$body = self::encrypt( wp_json_encode( array( 'title' => 'fr' === $d['lang'] ? 'Boxe Canada' : 'Boxing Canada' ) + $msg ), self::unb64( $d['p256dh'] ), self::unb64( $d['auth'] ) );
		$jwt  = self::token( $d['endpoint'] );
		$fail = '';
		$code = 0;
		if ( '' === $body || '' === $jwt ) {
			$fail = 'this website couldn’t encrypt it.';
		} else {
			$res  = wp_remote_post( $d['endpoint'], array(
				'timeout'     => 10,
				'redirection' => 0,
				'headers'     => array( 'TTL' => (string) self::TTL, 'Urgency' => 'high', 'Content-Encoding' => 'aes128gcm', 'Content-Type' => 'application/octet-stream', 'Authorization' => $jwt ),
				'body'        => $body,
			) );
			$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
			if ( $code < 200 || $code > 299 ) {
				$fail = is_wp_error( $res ) ? $res->get_error_message() : 'the phone’s notification service answered ' . $code . '. ' . substr( wp_strip_all_tags( (string) wp_remote_retrieve_body( $res ) ), 0, 120 );
			}
		}
		if ( 404 === $code || 410 === $code ) {
			$wpdb->delete( self::table(), array( 'id' => $d['id'] ) );
		} elseif ( '' === $fail ) {
			$wpdb->update( self::table(), array( 'sent_at' => gmdate( 'Y-m-d H:i:s' ), 'error' => '' ), array( 'id' => $d['id'] ) );
		} else {
			$wpdb->update( self::table(), array( 'error' => mb_substr( $fail, 0, 190 ) ), array( 'id' => $d['id'] ) );
		}
		return $fail;
	}

	/* ------------------------------------------------------------------ Encryption */

	public static function b64( $bin ) {
		return rtrim( strtr( base64_encode( $bin ), '+/', '-_' ), '=' );
	}

	public static function unb64( $s ) {
		return is_string( $s ) && strlen( $s ) < 5000 ? (string) base64_decode( strtr( $s, '-_', '+/' ), true ) : '';
	}

	/** A new P-256 key pair: [ private key (PEM), public key (65 bytes) ], or null when this server can't. */
	private static function new_pair() {
		if ( ! function_exists( 'openssl_pkey_derive' ) ) {
			return null;
		}
		$k = openssl_pkey_new( array( 'private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1' ) );
		if ( ! $k || ! openssl_pkey_export( $k, $pem ) ) {
			return null;
		}
		return array( $pem, self::public_of( $k ) );
	}

	private static function public_of( $key ) {
		$d = openssl_pkey_get_details( $key );
		return "\x04" . str_pad( $d['ec']['x'], 32, "\0", STR_PAD_LEFT ) . str_pad( $d['ec']['y'], 32, "\0", STR_PAD_LEFT );
	}

	/** This website's keys: { private (PEM), public (base64url) }, made once. */
	private static function keys() {
		$k = get_option( self::KEYS );
		if ( is_array( $k ) && ! empty( $k['private'] ) ) {
			return $k;
		}
		$p = self::new_pair();
		if ( ! $p ) {
			return null;
		}
		add_option( self::KEYS, array( 'private' => $p[0], 'public' => self::b64( $p[1] ) ), '', false );
		wp_cache_delete( self::KEYS, 'options' );
		return get_option( self::KEYS );   // the ones another request saved first, if any
	}

	/** The Authorization header for a push service. The same one is used for half a day, as the services ask. */
	private static function token( $endpoint ) {
		$u    = wp_parse_url( $endpoint );
		$aud  = $u['scheme'] . '://' . $u['host'];
		$keys = self::keys();
		$slot = 'bcp_push_jwt_' . md5( $aud . '|' . $keys['public'] );
		$had  = get_transient( $slot );
		if ( $had ) {
			return $had;
		}
		$in = self::b64( '{"typ":"JWT","alg":"ES256"}' ) . '.' . self::b64( wp_json_encode( array( 'aud' => $aud, 'exp' => time() + 12 * HOUR_IN_SECONDS, 'sub' => home_url( '/' ) ), JSON_UNESCAPED_SLASHES ) );
		if ( ! openssl_sign( $in, $der, $keys['private'], OPENSSL_ALGO_SHA256 ) ) {
			return '';
		}
		// the signature as two 32-byte numbers, taken out of their DER envelope
		$r   = substr( $der, 4, ord( $der[3] ) );
		$s   = substr( $der, 6 + ord( $der[3] ) );
		$sig = '';
		foreach ( array( $r, $s ) as $x ) {
			$sig .= str_pad( ltrim( $x, "\0" ), 32, "\0", STR_PAD_LEFT );
		}
		$jwt = 'vapid t=' . $in . '.' . self::b64( $sig ) . ', k=' . $keys['public'];
		set_transient( $slot, $jwt, 10 * HOUR_IN_SECONDS );
		return $jwt;
	}

	/** RFC 8291 (aes128gcm). $pair and $salt are only given by the test with the standard's own example. */
	public static function encrypt( $text, $ua_public, $auth, $pair = null, $salt = null ) {
		$pair = $pair ? $pair : self::new_pair();
		$salt = $salt ? $salt : random_bytes( 16 );
		$peer = "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( hex2bin( '3059301306072a8648ce3d020106082a8648ce3d030107034200' ) . $ua_public ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
		$ecdh = $pair ? openssl_pkey_derive( $peer, $pair[0], 32 ) : false;
		if ( ! $ecdh ) {
			return '';
		}
		$ikm = hash_hkdf( 'sha256', str_pad( $ecdh, 32, "\0", STR_PAD_LEFT ), 32, "WebPush: info\0" . $ua_public . $pair[1], $auth );
		$tag = '';
		$out = openssl_encrypt( $text . "\x02", 'aes-128-gcm', hash_hkdf( 'sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt ), OPENSSL_RAW_DATA, hash_hkdf( 'sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt ), $tag );
		return false === $out ? '' : $salt . pack( 'N', 4096 ) . chr( 65 ) . $pair[1] . $out . $tag;
	}
}
