<?php
/**
 * Who is looking at the calendar, from the Boxing Canada Portal's accounts (the same sign-in), and what they may do.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCCAL_People {

	private static $me = null;

	/**
	 * The person: signed (a known person), id (their portal id, or wp:<user id>), name, email, role (portal role in use),
	 * province, nso (Boxing Canada administrator), ptso (province code of a PTSO administrator, else '').
	 */
	public static function me() {
		if ( null !== self::$me ) {
			return self::$me;
		}
		$wp = get_current_user_id();
		$me = array( 'signed' => (bool) $wp, 'wp' => $wp, 'id' => $wp ? 'wp:' . $wp : '', 'name' => '', 'email' => '', 'role' => 'public', 'province' => '', 'nso' => false, 'ptso' => '', 'context' => null );
		if ( $wp ) {
			$u           = wp_get_current_user();
			$me['name']  = $u->display_name;
			$me['email'] = $u->user_email;
		}
		if ( $wp && class_exists( 'BCP_Access' ) ) {
			$c = BCP_Access::context();
			$me['context'] = $c;
			if ( is_array( $c['doc'] ) ) {
				$me['id']       = (string) $c['id'];
				$me['name']     = trim( ( isset( $c['doc']['firstName'] ) ? $c['doc']['firstName'] : '' ) . ' ' . ( isset( $c['doc']['lastName'] ) ? $c['doc']['lastName'] : '' ) );
				$me['email']    = ! empty( $c['doc']['email'] ) ? (string) $c['doc']['email'] : $me['email'];
				$me['role']     = (string) $c['role'];
				$me['province'] = isset( BCCAL_Store::PROVINCES[ (string) $c['province'] ] ) ? (string) $c['province'] : '';
				$me['nso']      = 'nsoadmin' === $c['role'];
				$me['ptso']     = 'ptso' === $c['role'] ? $me['province'] : '';
			}
		}
		// a website administrator without a portal profile
		if ( $wp && 'public' === $me['role'] && current_user_can( 'manage_options' ) ) {
			$me['nso']  = true;
			$me['role'] = 'nsoadmin';
		}
		self::$me = $me;
		return $me;
	}

	public static function reset() {
		self::$me = null;
	}

	/** Coaches, officials, medical officials and administrators add events (the portal calendar's rule). */
	public static function can_add( $me ) {
		return in_array( $me['role'], array( 'coach', 'official', 'medical', 'ptso', 'nsoadmin' ), true );
	}

	public static function runs( $e, $me ) {
		return $me['nso'] || ( '' !== $me['ptso'] && $me['ptso'] === $e['province'] );
	}

	public static function owns( $e, $me ) {
		return '' !== $me['id'] && $e['createdBy'] === $me['id'];
	}

	public static function can_edit( $e, $me ) {
		return self::runs( $e, $me ) || self::owns( $e, $me );
	}

	/** 'ptso', 'nso' or '': whose approval this person can give now. */
	public static function can_approve( $e, $me ) {
		$s = BCCAL_Store::state( $e );
		if ( $me['nso'] && in_array( $s, array( 'nso', 'both' ), true ) ) {
			return 'nso';
		}
		return '' !== $me['ptso'] && $me['ptso'] === $e['province'] && in_array( $s, array( 'ptso', 'both' ), true ) ? 'ptso' : '';
	}

	/* ------------------------------------------------------------------ Notifications (the portal's bell) */

	/** Portal ids of the approved administrators: a province's PTSO, or Boxing Canada ('nso'). */
	private static function admins( $who ) {
		$out = array();
		BCP_Store::each( 's_users', function ( $id, $u ) use ( $who, &$out ) {
			if ( ! is_array( $u ) || empty( $u['id'] ) || 'approved' !== ( isset( $u['status'] ) ? $u['status'] : '' ) ) {
				return;
			}
			if ( 'nso' === $who ? BCP_Access::has_role( $u, 'nsoadmin' ) : ( BCP_Access::has_role( $u, 'ptso' ) && isset( $u['province'] ) && $u['province'] === $who ) ) {
				$out[] = $u['id'];
			}
		} );
		return $out;
	}

	private static function notify( $to, $en, $fr, $url ) {
		foreach ( array_unique( array_filter( $to ) ) as $id ) {
			$nid = 'nt-' . strtolower( wp_generate_password( 10, false ) );
			BCP_Store::put( 's_notifications', $nid, array( 'id' => $nid, 'to' => $id, 'text' => $en, 'textFr' => $fr, 'tab' => 'CALENDAR', 'nav' => array( 'calendarUrl' => $url ), 'at' => gmdate( 'Y-m-d\TH:i:s\Z' ), 'readBy' => array(), '_o' => -time() ) );
		}
	}

	/** Tells the people whose turn it is that an event waits for them. */
	public static function tell_approvers( $e, $me ) {
		if ( ! class_exists( 'BCP_Store' ) ) {
			return;
		}
		$s = BCCAL_Store::state( $e );
		if ( ! in_array( $s, array( 'ptso', 'both', 'nso' ), true ) ) {
			return;
		}
		$to = array_diff( self::admins( 'nso' === $s ? 'nso' : $e['province'] ), array( $me['id'] ) );
		self::notify( $to, sprintf( 'Calendar: “%s” is waiting for your approval.', BCCAL_Store::text( $e, 'title', false ) ), sprintf( 'Calendrier : « %s » attend votre approbation.', BCCAL_Store::text( $e, 'title', true ) ), BCCAL_Page::url( array( 'event' => 'own-' . $e['id'] ) ) );
	}

	/** Tells the organizer what was decided. */
	public static function tell_organizer( $e, $me ) {
		if ( ! class_exists( 'BCP_Store' ) || '' === $e['createdBy'] || 0 === strpos( $e['createdBy'], 'wp:' ) || $e['createdBy'] === $me['id'] ) {
			return;
		}
		$s = BCCAL_Store::state( $e );
		if ( 'published' === $s ) {
			$en = sprintf( 'Calendar: “%s” is approved and on the calendar.', BCCAL_Store::text( $e, 'title', false ) );
			$fr = sprintf( 'Calendrier : « %s » est approuvé et affiché au calendrier.', BCCAL_Store::text( $e, 'title', true ) );
		} elseif ( 'rejected' === $s ) {
			$en = sprintf( 'Calendar: “%s” was not approved. Reason: %s', BCCAL_Store::text( $e, 'title', false ), $e['rejection']['reason'] );
			$fr = sprintf( 'Calendrier : « %s » n’a pas été approuvé. Raison : %s', BCCAL_Store::text( $e, 'title', true ), $e['rejection']['reason'] );
		} else {
			return;
		}
		self::notify( array( $e['createdBy'] ), $en, $fr, BCCAL_Page::url( array( 'event' => 'own-' . $e['id'] ) ) );
	}
}
