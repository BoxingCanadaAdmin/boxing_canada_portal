<?php
/**
 * Who may do what.
 *  - Managers (NSO Administrators of the Member Portal, Competitions' NSO staff, WordPress administrators): everything.
 *  - Instructors (email addresses on a course): run its live classes and see its results.
 *  - Everyone signed in: the published courses that are open to them, or that they were given.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCL_Access {

	/** The person's approved Member Portal record, or null (the Portal may not be installed). */
	public static function portal_doc( $user_id ) {
		static $docs = array();
		if ( ! array_key_exists( $user_id, $docs ) ) {
			$d                = class_exists( 'BCP_Accounts' ) && method_exists( 'BCP_Accounts', 'portal_user_for_wp' ) ? BCP_Accounts::portal_user_for_wp( $user_id ) : null;
			$docs[ $user_id ] = is_array( $d ) && isset( $d['role'], $d['status'] ) && 'approved' === $d['status'] ? $d : null;
		}
		return $docs[ $user_id ];
	}

	public static function manages() {
		$uid = get_current_user_id();
		if ( ! $uid ) {
			return false;
		}
		$doc = self::portal_doc( $uid );
		if ( $doc && 'nsoadmin' === $doc['role'] ) {
			// an NSO Administrator who switched to another of their roles in the Portal sees what that role sees
			$ok = ! method_exists( 'BCP_Access', 'active_role' ) || 'nsoadmin' === BCP_Access::active_role( $doc, $uid );
		} else {
			$ok = current_user_can( 'manage_options' ) || current_user_can( 'btm_nso' );
		}
		return (bool) apply_filters( 'bcl_manages', $ok, $uid );
	}

	public static function instructs( $course ) {
		if ( self::manages() ) {
			return true;
		}
		$u = wp_get_current_user();
		return $u->exists() && in_array( strtolower( $u->user_email ), (array) $course->settings['instructors'], true );
	}

	public static function enrolment( $course_id, $user_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . BCL_DB::t( 'enrolments' ) . ' WHERE course_id = %d AND user_id = %d', $course_id, $user_id ) ); // phpcs:ignore
	}

	private static function open_to( $course, $user_id ) {
		$to = $course->settings['open_to'];
		if ( 'all' === $to ) {
			return true;
		}
		$doc = in_array( $to, array( 'coach', 'official' ), true ) ? self::portal_doc( $user_id ) : null;
		if ( ! $doc ) {
			return false;
		}
		return class_exists( 'BCP_Access' ) && method_exists( 'BCP_Access', 'has_role' ) ? BCP_Access::has_role( $doc, $to ) : $to === $doc['role'];
	}

	/** May the signed-in person see that this course exists? */
	public static function sees( $course ) {
		if ( self::instructs( $course ) ) {
			return true;
		}
		if ( 'published' !== $course->status || ! $course->version ) {
			return false;
		}
		$uid = get_current_user_id();
		return self::open_to( $course, $uid ) || (bool) self::enrolment( $course->id, $uid );
	}

	/**
	 * The signed-in person's enrolment, made now if they may join on their own. A course with a price gives an
	 * enrolment that is 'unpaid' until BCL_Learners::paid() is called (by hand today, by a payment service later).
	 */
	public static function enrol( $course ) {
		$uid = get_current_user_id();
		$e   = self::enrolment( $course->id, $uid );
		if ( $e || ! $uid || ! self::sees( $course ) ) {
			return $e;
		}
		$price = (int) $course->settings['price_cents'];
		BCL_Learners::add( $course, $uid, $price > 0 && ! self::instructs( $course ) ? 'unpaid' : 'active' );
		return self::enrolment( $course->id, $uid );
	}

	/** May the signed-in person have the files attached to the course? Also before starting it, unless it has to be paid for. */
	public static function reads( $course ) {
		return self::opens( $course ) || ( 0 === (int) $course->settings['price_cents'] && self::sees( $course ) && ! self::enrolment( $course->id, get_current_user_id() ) );
	}

	/** May the signed-in person open the course's slides? */
	public static function opens( $course ) {
		if ( self::instructs( $course ) ) {
			return true;
		}
		$e = self::enrolment( $course->id, get_current_user_id() );
		return $e && 'active' === $e->status && 'published' === $course->status;
	}
}
