<?php
/**
 * "View as": an NSO Administrator opens the portal exactly as one registered participant sees it, for testing
 * before launch, without needing (or changing) that person's password or activation.
 *
 * It belongs to one browser tab, never to the administrator's sign-in: the portal page is opened with
 * ?view_as=<person>, and that page sends the person with each of its requests. The administrator's other tabs, and the
 * other apps on this website, keep working as the administrator. Every request checks again that the signed-in person is
 * an NSO Administrator and that the feature is on (Settings, "View as").
 *
 * For such a request the current user becomes the participant's own website account (or nobody, when they have none), so
 * no permission of the administrator's can leak into what is shown. Only viewing is allowed unless the page was opened
 * with changes on (view_changes=1). What was opened and changed is kept in a log.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_View_As {

	const LOG     = 'bcp_view_as_log';
	const LOG_MAX = 500;

	/** The view this request is for: admin (WordPress user ID), doc, changes, role. Null outside "View as". */
	private static $view = null;

	public static function init() {
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'gate' ), 5, 3 );
		add_filter( 'btm_remote_view_as', array( __CLASS__, 'judging' ) );
		add_filter( 'btm_remote_can_practise', array( 'BCP_REST', 'can_practise' ), 10, 2 );
	}

	public static function enabled() {
		$s = BCP_Plugin::settings();
		return ! empty( $s['view_as'] );
	}

	/** May the signed-in person use it? NSO Administrators, by their main role. */
	public static function allowed( $wp_id ) {
		$me = self::enabled() && $wp_id ? BCP_Accounts::portal_user_for_wp( $wp_id ) : null;
		return $me && 'nsoadmin' === $me['role'] && 'approved' === $me['status'];
	}

	/**
	 * The view asked for, checked. Someone who hasn't activated their account yet can be viewed too: they are shown as
	 * they will be once they have.
	 *
	 * @return array|WP_Error
	 */
	private static function resolve( $person, $changes, $role ) {
		$wp_id = get_current_user_id();
		if ( ! self::allowed( $wp_id ) ) {
			return self::err( 'Only an NSO Administrator can view the portal as someone else, while “View as” is turned on.' );
		}
		$doc = BCP_Store::get( 's_users', BCP_Store::safe_id( (string) $person ) );
		if ( ! is_array( $doc ) || ! in_array( $doc['status'], array( 'approved', 'invited', 'lapsed' ), true ) ) {
			return self::err( 'That registered participant wasn’t found.' );
		}
		$wp = BCP_Accounts::wp_user_for( $doc );
		if ( 'nsoadmin' === $doc['role'] || ( $wp && user_can( $wp, 'manage_options' ) ) ) {
			return self::err( 'Administrators of Boxing Canada or of this website can’t be viewed this way.' );
		}
		$doc['status'] = 'approved';
		$role          = sanitize_key( (string) $role );
		return array(
			'admin'   => $wp_id,
			'wp'      => $wp ? (int) $wp->ID : 0,
			'doc'     => $doc,
			'changes' => (bool) $changes,
			'role'    => in_array( $role, BCP_Access::roles_of( $doc ), true ) ? $role : $doc['role'],
		);
	}

	private static function err( $message ) {
		return new WP_Error( 'bcp_view_as', $message, array( 'status' => 403 ) );
	}

	/** The person being viewed (with the role chosen for them), or null. Used by BCP_Access::context(). */
	public static function view() {
		if ( self::$view ) {   // read again: a change just made can alter what they may see next
			$doc = BCP_Store::get( 's_users', BCP_Store::safe_id( self::$view['doc']['id'] ) );
			if ( is_array( $doc ) ) {
				self::$view['doc'] = array_merge( $doc, array( 'status' => 'approved' ) );
			}
		}
		return self::$view;
	}

	/** Who really makes a change: the administrator while viewing as someone, otherwise the signed-in person. */
	public static function writer() {
		return self::$view ? self::$view['admin'] : get_current_user_id();
	}

	/* ------------------------------------------------------------------ The page */

	/** The view asked for in the page's address, or null. Opening one is logged. */
	public static function for_page() {
		// phpcs:disable WordPress.Security.NonceVerification -- only chooses what to show; checked in resolve()
		if ( empty( $_GET['view_as'] ) || ! is_string( $_GET['view_as'] ) ) {
			return null;
		}
		$v = self::resolve( wp_unslash( $_GET['view_as'] ), isset( $_GET['view_changes'] ) && '1' === $_GET['view_changes'], isset( $_GET['view_role'] ) && is_string( $_GET['view_role'] ) ? wp_unslash( $_GET['view_role'] ) : '' );
		// phpcs:enable
		if ( is_wp_error( $v ) ) {
			return null;
		}
		self::log( $v, $v['changes'] ? 'changes' : 'view' );
		return $v;
	}

	/** Run something as the person's own website account (nobody if they have none), then go back. */
	public static function run_as( $view, $fn ) {
		$was = get_current_user_id();
		if ( $view ) {
			wp_set_current_user( $view['wp'] );
		}
		$out = $fn();
		if ( $view ) {
			wp_set_current_user( $was );
		}
		return $out;
	}

	/**
	 * Filter btm_remote_view_as: Judging practice (the Competitions plugin) opened from a "View as" page shows that
	 * person's practice, view only. Null when it isn't; a view that isn't allowed shows nobody's.
	 *
	 * @return array|null id, wp (their website account, 0 if none), name, may (have they Judging practice?)
	 */
	public static function judging( $none = null ) {
		// phpcs:ignore WordPress.Security.NonceVerification -- only chooses what to show; checked in resolve()
		$person = isset( $_SERVER['HTTP_X_BCP_VIEW_AS'] ) ? wp_unslash( $_SERVER['HTTP_X_BCP_VIEW_AS'] ) : ( isset( $_GET['view_as'] ) ? wp_unslash( $_GET['view_as'] ) : '' );
		if ( '' === $person ) {
			return $none;
		}
		$v = is_string( $person ) ? self::resolve( $person, false, '' ) : null;
		if ( ! is_array( $v ) ) {
			return array( 'id' => '', 'wp' => 0, 'name' => '', 'may' => false );
		}
		return array(
			'id'   => $v['doc']['id'],
			'wp'   => $v['wp'],
			'name' => trim( $v['doc']['firstName'] . ' ' . $v['doc']['lastName'] ),
			'may'  => BCP_REST::shows_judging( $v['doc'], $v['wp'] && BTM_Remote::can_practise( $v['wp'] ) ),
		);
	}

	/* ------------------------------------------------------------------ Its requests */

	/** Every portal request from a "View as" page passes here before anything else sees it. */
	public static function gate( $result, $server, $req ) {
		$route = strtolower( (string) $req->get_route() );
		if ( null !== $result || 0 !== strpos( $route, '/' . BCP_REST::NS . '/' ) ) {
			return $result;
		}
		// requests carry it in headers; links to files and forms, which can't, in their address
		$person = $req->get_header( 'x_bcp_view_as' );
		$query  = $req->get_query_params();
		$from   = $person ? array( 'c' => $req->get_header( 'x_bcp_view_changes' ), 'r' => $req->get_header( 'x_bcp_view_role' ) )
			: array( 'c' => isset( $query['view_changes'] ) ? $query['view_changes'] : '', 'r' => isset( $query['view_role'] ) ? $query['view_role'] : '' );
		$person = $person ? $person : ( isset( $query['view_as'] ) ? $query['view_as'] : '' );
		if ( ! is_string( $person ) || '' === $person ) {
			return $result;
		}
		$v = self::resolve( $person, '1' === $from['c'], is_string( $from['r'] ) ? $from['r'] : '' );
		if ( is_wp_error( $v ) ) {
			return $v;
		}
		$path = substr( $route, strlen( '/' . BCP_REST::NS . '/' ) );
		$read = in_array( $req->get_method(), array( 'GET', 'HEAD' ), true );
		if ( preg_match( '#^(passkeys|push|login|logout|me/role|register|activate|password|admin/password)(/|$)#', $path ) ) {
			return self::err( 'Signing in, passwords and Face ID belong to the participant: they aren’t available while viewing as them.' );
		}
		self::$view = $v;
		wp_set_current_user( $v['wp'] );
		BCP_Access::reset_context();
		if ( $v['changes'] ) {
			if ( ! $read && 'write' !== $path && 'cards/mine' !== $path ) {
				self::log( $v, 'saved', $path );
			}
			return $result;
		}
		$look = 'You’re only viewing: nothing was saved. Turn on changes at the top of the page to try this.';
		if ( 'write' === $path ) {
			return rest_ensure_response( self::refuse_writes( (array) $req->get_param( 'ops' ), $look ) );
		}
		if ( 'cards/mine' === $path && ! BCP_Cards::has_card( $v['doc']['id'] ) ) {
			return self::err( 'No card has been made for this participant yet. Theirs is made the first time they open it.' );
		}
		if ( ( ! $read && 'cards/mine' !== $path ) || 'ring-form' === $path ) {
			return self::err( $look );
		}
		return $result;
	}

	/** Reading a notification marks it as read by itself: that is left out quietly. Anything else says it wasn't saved. */
	private static function refuse_writes( $ops, $why ) {
		$out = array();
		foreach ( $ops as $op ) {
			$out[] = is_array( $op ) && isset( $op['c'] ) && 's_notifications' === $op['c'] ? array( 'status' => 'skip' ) : array( 'status' => 'denied', 'message' => $why );
		}
		return array( 'results' => $out, 'rev' => BCP_Store::current_rev() );
	}

	/** A record saved through the portal while viewing as someone (BCP_REST::write). */
	public static function saved( $coll, $id ) {
		if ( self::$view && 's_notifications' !== $coll ) {
			self::log( self::$view, 'saved', $coll . '/' . $id );
		}
	}

	/* ------------------------------------------------------------------ Log */

	private static function log( $v, $what, $detail = '' ) {
		$log = self::entries();
		$row = array(
			'at'     => time(),
			'by'     => $v['admin'],
			'id'     => $v['doc']['id'],
			'no'     => isset( $v['doc']['membershipId'] ) ? (string) $v['doc']['membershipId'] : '',
			'name'   => trim( ( isset( $v['doc']['firstName'] ) ? $v['doc']['firstName'] : '' ) . ' ' . ( isset( $v['doc']['lastName'] ) ? $v['doc']['lastName'] : '' ) ),
			'what'   => $what,
			'detail' => substr( $detail, 0, 120 ),
		);
		$last = $log ? $log[0] : null;
		// the same page reloaded, or the same record saved again, within half an hour is one line
		if ( $last && $last['at'] > time() - 1800 && array( $last['by'], $last['id'], $last['what'], $last['detail'] ) === array( $row['by'], $row['id'], $row['what'], $row['detail'] ) ) {
			return;
		}
		array_unshift( $log, $row );
		update_option( self::LOG, array_slice( $log, 0, self::LOG_MAX ), false );
	}

	/** Newest first. */
	public static function entries() {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? $log : array();
	}

	/** The Settings screen's section: the switch and the log. */
	public static function admin_section( $form ) {
		$form(
			'view_as',
			'<p>Lets NSO Administrators open the portal as any registered participant (Registered Participants › View as), to test it before launch. It opens in its own tab, needs no password, and only looks unless changes are turned on there. Passwords and Face ID stay out of reach.</p>'
			. '<p><label><input type="checkbox" name="view_as" value="1"' . checked( self::enabled(), true, false ) . '> <strong>Allow “View as”.</strong> Turn this off when registered participants start using the portal for real.</label></p>',
			'Save'
		);
		$log = array_slice( self::entries(), 0, 100 );
		if ( ! $log ) {
			echo '<p class="description">Nobody has used it yet.</p>';
			return;
		}
		$label = array( 'view' => 'Viewed the portal as', 'changes' => 'Opened with changes on, as', 'saved' => 'Saved a change as' );
		echo '<details><summary>Log: the last ' . count( $log ) . '</summary><table class="widefat striped" style="max-width:900px"><thead><tr><th>When</th><th>Administrator</th><th>What</th><th>Participant</th><th>Record</th></tr></thead><tbody>';
		foreach ( $log as $r ) {
			$by = get_userdata( (int) $r['by'] );
			echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', (int) $r['at'] ) ) . '</td><td>' . esc_html( $by ? $by->display_name : '#' . (int) $r['by'] ) . '</td><td>' . esc_html( isset( $label[ $r['what'] ] ) ? $label[ $r['what'] ] : $r['what'] ) . '</td><td>' . esc_html( $r['name'] . ( $r['no'] ? ' (' . $r['no'] . ')' : '' ) ) . '</td><td>' . esc_html( $r['detail'] ) . '</td></tr>';
		}
		echo '</tbody></table></details>';
	}
}
