<?php
/**
 * Who does what. Managing (the connection to the repository, who may see the reviews, the bouts): NSO Administrators
 * of the Member Portal, Competitions' NSO staff and WordPress administrators. Seeing the reviews: the same people,
 * and either the people whose email address is in the settings or, when the settings say so, everyone who is signed in.
 * Tagging the referee has a list of its own. Someone on that list only opens every shown bout, for the referee: the
 * videos, the referee's figures and the referee's tags, without the boxers' statistics or the tagging of punches.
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

	/** Is this person's email address in that list of the settings ('viewers' or 'referees')? */
	private static function listed( $list ) {
		$u = wp_get_current_user();
		return $u->exists() && '' !== (string) $u->user_email && in_array( strtolower( (string) $u->user_email ), BCAR_Store::settings()[ $list ], true );
	}

	/** Opening Athlete review at all: for the athletes, for the referee, or both. */
	public static function views() {
		$u = wp_get_current_user();
		if ( ! $u->exists() ) {
			return false;
		}
		$ok = self::settings() || 'signed_in' === BCAR_Store::settings()['open_to'] || self::listed( 'viewers' ) || self::listed( 'referees' );
		return (bool) apply_filters( 'bcar_views_access', $ok, $u->ID );
	}

	/** The boxers' statistics and tagging the punches: everyone who may open it, except those listed only for the referee. */
	public static function athlete() {
		return self::views() && ( self::settings() || self::listed( 'viewers' ) || ! self::listed( 'referees' ) );
	}

	/** Tagging the referee: the people listed for it, and the people who manage. */
	public static function referee() {
		return self::views() && ( self::settings() || self::listed( 'referees' ) );
	}
}
