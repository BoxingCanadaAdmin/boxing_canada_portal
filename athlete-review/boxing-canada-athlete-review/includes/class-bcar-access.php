<?php
/**
 * Who does what. Managing (the connection to the repository, who may see the reviews, the bouts): NSO Administrators
 * of the Member Portal, Competitions' NSO staff and WordPress administrators. Seeing the reviews: the same people,
 * and either the people whose email address is in the settings or, when the settings say so, everyone who is signed in.
 * Nobody sees a review without signing in.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCAR_Access {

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
		return (bool) apply_filters( 'bcar_settings_access', $ok, $uid );
	}

	/** Fetching everyone's tags, for the analysis to learn from: the people who manage, unless a filter says otherwise. */
	public static function export() {
		return (bool) apply_filters( 'bcar_export_access', self::settings(), get_current_user_id() );
	}

	public static function views() {
		$u = wp_get_current_user();
		if ( ! $u->exists() ) {
			return false;
		}
		$s  = BCAR_Store::settings();
		$ok = self::settings() || 'signed_in' === $s['open_to'] || in_array( strtolower( (string) $u->user_email ), $s['viewers'], true );
		return (bool) apply_filters( 'bcar_views_access', $ok, $u->ID );
	}
}
