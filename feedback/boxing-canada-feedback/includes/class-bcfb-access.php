<?php
/**
 * Who may do what.
 *  - Managers (NSO Administrators of the Member Portal, Competitions' NSO staff, WordPress administrators): everything.
 *  - Viewers (email addresses on a form): its results and graphs.
 *  - Everyone else: fill in the forms that are open to them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCFB_Access {

	/** The person's approved Member Portal record, or null (the Portal may not be installed). */
	public static function portal_doc( $user_id ) {
		$d = $user_id && class_exists( 'BCP_Accounts' ) && method_exists( 'BCP_Accounts', 'portal_user_for_wp' ) ? BCP_Accounts::portal_user_for_wp( $user_id ) : null;
		return is_array( $d ) && isset( $d['role'], $d['status'] ) && 'approved' === $d['status'] ? $d : null;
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
		return (bool) apply_filters( 'bcfb_manages', $ok, $uid );
	}

	/** May the signed-in person see the form's results? */
	public static function reads( $form ) {
		if ( self::manages() ) {
			return true;
		}
		$u = wp_get_current_user();
		return $u->exists() && in_array( strtolower( $u->user_email ), (array) $form->settings['viewers'], true );
	}

	/** Has the signed-in person anything to run here? */
	public static function staff() {
		static $yes = array();
		$uid = get_current_user_id();
		if ( ! isset( $yes[ $uid ] ) ) {
			$yes[ $uid ] = $uid && self::manages();
			foreach ( $uid && ! $yes[ $uid ] ? BCFB_DB::forms() : array() as $f ) {
				$yes[ $uid ] = $yes[ $uid ] || self::reads( $f );
			}
		}
		return $yes[ $uid ];
	}
}
