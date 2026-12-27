<?php
/**
 * Who manages the Hall of Fame (edits profiles, approves suggestions): NSO Administrators of the Member Portal, Competitions'
 * NSO staff, WordPress administrators, and the people whose email address is in the settings (the Hall of Fame Committee, for example).
 * Only the first three change the settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCHOF_Access {

	/** The person's approved Member Portal record, or null (the Portal may not be installed). */
	public static function portal_doc( $user_id ) {
		$d = $user_id && class_exists( 'BCP_Accounts' ) && method_exists( 'BCP_Accounts', 'portal_user_for_wp' ) ? BCP_Accounts::portal_user_for_wp( $user_id ) : null;
		return is_array( $d ) && isset( $d['role'], $d['status'] ) && 'approved' === $d['status'] ? $d : null;
	}

	public static function settings() {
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
		return (bool) apply_filters( 'bchof_settings_access', $ok, $uid );
	}

	public static function manages() {
		$u = wp_get_current_user();
		return $u->exists() && ( self::settings() || in_array( strtolower( $u->user_email ), BCHOF_Store::settings()['reviewers'], true ) );
	}
}
