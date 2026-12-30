<?php
/**
 * Links portal members to WordPress accounts.
 *
 * Each member who can sign in has a WordPress user (role "Portal member", which
 * can't reach the WordPress dashboard) with the user meta bcp_user_id pointing
 * at their portal member record. WordPress handles passwords, sessions and
 * password resets.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_Accounts {

	const ID_PREFIX = array(
		'boxer'    => 'BC-2026-',
		'coach'    => 'BC-COA-',
		'official' => 'BC-OFF-',
		'medical'  => 'BC-MED-',
		'ptso'     => 'BC-PTSO-',
		'nsoadmin' => 'BC-NSO-',
		'evaluator' => 'BC-EVAL-',
	);

	/** Demo accounts shown as one-click sign-in cards in test mode. */
	const DEMO_IDS = array( 'u-b1', 'u-b2', 'u-c1', 'u-c2', 'u-c5', 'u-o1', 'u-m1', 'u-p1', 'u-s1' );

	public static function register_role() {
		if ( ! get_role( 'bcp_member' ) ) {
			add_role( 'bcp_member', 'Portal registered participant', array( 'read' => true ) );
		}
	}

	/** The portal member record linked to a WordPress user. */
	public static function portal_user_for_wp( $wp_id ) {
		if ( ! $wp_id ) {
			return null;
		}
		$pid = get_user_meta( $wp_id, 'bcp_user_id', true );
		if ( ! $pid ) {
			return null;
		}
		return BCP_Store::get( 's_users', BCP_Store::safe_id( $pid ) );   // one record, not the whole membership
	}

	/* ---------- The language of someone's emails ---------- */

	/** 'en' or 'fr' when it's on their record: chosen in the portal, set by an administrator or given in Trackie. '' when it isn't known. */
	public static function lang_known( $u ) {
		$t = isset( $u['trackie'] ) && is_array( $u['trackie'] ) ? $u['trackie'] : array();
		foreach ( array( isset( $u['lang'] ) ? $u['lang'] : '', isset( $t['LANGUAGE'] ) ? $t['LANGUAGE'] : '', isset( $t['PREFERRED LANGUAGE'] ) ? $t['PREFERRED LANGUAGE'] : '' ) as $l ) {
			$l = strtolower( trim( (string) $l ) );
			if ( '' !== $l ) {
				return 0 === strpos( $l, 'fr' ) ? 'fr' : 'en';
			}
		}
		return '';
	}

	/** Their language, or the likelier one (French in Québec). The browser's langOf() is the same. */
	public static function lang_of( $u ) {
		$l = self::lang_known( $u );
		return '' !== $l ? $l : ( isset( $u['province'] ) && 'QC' === $u['province'] ? 'fr' : 'en' );
	}

	/**
	 * array( subject, body ) of an email in the person's language, or in both when it isn't known (the likelier first).
	 * $en and $fr are array( subject, body ). The browser's mailWords() is the same.
	 */
	public static function mail_words( $u, $en, $fr ) {
		$l = self::lang_known( $u );
		if ( '' !== $l ) {
			return 'fr' === $l ? $fr : $en;
		}
		list( $a, $b ) = 'fr' === self::lang_of( $u ) ? array( $fr, $en ) : array( $en, $fr );
		return array( $a[0] . ' / ' . $b[0], $a[1] . "\n\n----------------------------------------\n\n" . $b[1] );
	}

	/** The language chosen with the English / Français button in this browser, or ''. */
	public static function lang_cookie() {
		$l = isset( $_COOKIE['btm_lang'] ) ? (string) $_COOKIE['btm_lang'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return in_array( $l, array( 'en', 'fr' ), true ) ? $l : '';
	}

	/** Keeps the language somebody chose on their own record, so their emails come in it. */
	public static function remember_lang( $wp_id, $lang ) {
		$doc = in_array( $lang, array( 'en', 'fr' ), true ) ? self::portal_user_for_wp( $wp_id ) : null;
		if ( $doc && ( ! isset( $doc['lang'] ) || $doc['lang'] !== $lang ) ) {
			$doc['lang'] = $lang;
			BCP_Store::put( 's_users', BCP_Store::safe_id( $doc['id'] ), $doc );
		}
	}

	/** Signing in with a language already chosen in this browser. */
	public static function on_login( $login, $user = null ) {
		if ( $user && '' !== self::lang_cookie() ) {
			self::remember_lang( $user->ID, self::lang_cookie() );
		}
	}

	/**
	 * Find a member by participant number, email address or an older ID, in that order. Several people can have the
	 * same email on their record: the email means the one whose sign-in uses it, then an activated adult.
	 */
	public static function find_member( $login ) {
		$login = strtolower( trim( (string) $login ) );
		if ( '' === $login ) {
			return null;
		}
		$legacy = null;
		$emails = array();
		foreach ( BCP_Store::all( 's_users' ) as $u ) {
			if ( ! is_array( $u ) || ! isset( $u['id'] ) ) {
				continue;
			}
			if ( strtolower( (string) ( isset( $u['membershipId'] ) ? $u['membershipId'] : '' ) ) === $login ) {
				return $u;
			}
			if ( self::email_of( $u ) === $login ) {
				$emails[] = $u;
			} elseif ( ! $legacy && isset( $u['legacyIds'] ) && is_array( $u['legacyIds'] ) && in_array( $login, array_map( 'strtolower', $u['legacyIds'] ), true ) ) {
				$legacy = $u;
			}
		}
		if ( ! $emails ) {
			return $legacy;
		}
		if ( 1 === count( $emails ) ) {
			return $emails[0];
		}
		$wp     = get_user_by( 'email', $login );
		$holder = $wp ? (string) get_user_meta( $wp->ID, 'bcp_user_id', true ) : '';
		$best   = null;
		$top    = -1;
		foreach ( $emails as $u ) {
			if ( '' !== $holder && $u['id'] === $holder ) {
				return $u;
			}
			$rank = ( 'approved' === ( isset( $u['status'] ) ? $u['status'] : '' ) ? 2 : 0 ) + ( self::is_minor( $u ) ? 0 : 1 );
			if ( $rank > $top ) {
				$top  = $rank;
				$best = $u;
			}
		}
		return $best;
	}

	public static function email_of( $u ) {
		return strtolower( trim( (string) ( isset( $u['email'] ) ? $u['email'] : '' ) ) );
	}

	/** Under 18 today. Without a usable date of birth, a person counts as an adult. */
	public static function is_minor( $u ) {
		$dob = isset( $u['dob'] ) ? substr( (string) $u['dob'], 0, 10 ) : '';
		if ( ! preg_match( '/^(\d{4})-(\d{2}-\d{2})$/', $dob, $m ) ) {
			return false;
		}
		$ref = BCP_Plugin::ref_date();
		$age = (int) substr( $ref, 0, 4 ) - (int) $m[1] - ( substr( $ref, 5 ) < $m[2] ? 1 : 0 );
		return $age >= 0 && $age < 18;
	}

	/**
	 * Whether this member signs in with their participant number only: their account has no email of its own, or,
	 * before they activate, they are under 18 and someone else's account already uses the email.
	 */
	public static function signs_in_by_number( $doc ) {
		$wp = self::wp_user_for( $doc );
		if ( $wp ) {
			return '' === (string) $wp->user_email;
		}
		$email = self::email_of( $doc );
		return self::is_minor( $doc ) && '' !== $email && (bool) email_exists( $email );
	}

	/** Change the email of a member's WordPress account ('' for none), without WordPress's own notice about it. */
	private static function set_wp_email( $wp, $email ) {
		add_filter( 'send_email_change_email', '__return_false', 99 );
		$r = wp_update_user( array( 'ID' => $wp->ID, 'user_email' => $email ) );
		remove_filter( 'send_email_change_email', '__return_false', 99 );
		return ! is_wp_error( $r );
	}

	/** An ordinary portal member's account: never a website administrator's or a portal administrator's. */
	private static function plain_account( $wp, $doc ) {
		return array( 'bcp_member' ) === array_values( (array) $wp->roles ) && ! array_intersect( BCP_Access::roles_of( $doc ), BCP_Access::ADMIN_ROLES );
	}

	/** After an email was changed in the portal, the account's own email follows it (when no other account has it). */
	public static function sync_wp_email( $wp, $doc ) {
		$email = sanitize_email( self::email_of( $doc ) );
		if ( '' === (string) $wp->user_email || strtolower( $wp->user_email ) === $email || ! is_email( $email ) || email_exists( $email ) || ! self::plain_account( $wp, $doc ) ) {
			return $wp;
		}
		self::set_wp_email( $wp, $email );
		return get_user_by( 'id', $wp->ID );
	}

	/**
	 * Free an email for an adult who is activating, when the account using it should no longer have it: its owner's
	 * email was changed in the portal, or its owner is under 18 (they then sign in with their participant number).
	 */
	private static function release_email( $wp, $email ) {
		$holder = self::portal_user_for_wp( $wp->ID );
		if ( ! $holder || ! self::plain_account( $wp, $holder ) ) {
			return false;
		}
		if ( self::email_of( $holder ) !== strtolower( $email ) ) {
			$new = sanitize_email( self::email_of( $holder ) );
			return self::set_wp_email( $wp, is_email( $new ) && ! email_exists( $new ) ? $new : '' );
		}
		if ( ! self::is_minor( $holder ) || ! self::set_wp_email( $wp, '' ) ) {
			return false;
		}
		BCP_REST::send_number_notice( $holder );
		return true;
	}

	/** The WordPress user linked to a member, if any. */
	public static function wp_user_for( $doc ) {
		$found = get_users( array( 'meta_key' => 'bcp_user_id', 'meta_value' => $doc['id'], 'number' => 1 ) );
		if ( $found ) {
			return $found[0];
		}
		return null;
	}

	/**
	 * Make sure a member has a WordPress account, creating one if needed.
	 * A new account gets $password, or a random one if none is given.
	 *
	 * @return WP_User|WP_Error
	 */
	public static function ensure_wp_user( $doc, $password = null ) {
		$user = self::wp_user_for( $doc );
		if ( $user ) {
			if ( $password ) {
				wp_set_password( $password, $user->ID );
				// wp_set_password() ends the current session for that user: they sign in again.
			}
			return $user;
		}
		$email = isset( $doc['email'] ) ? sanitize_email( $doc['email'] ) : '';
		if ( $email && email_exists( $email ) ) {
			$existing = get_user_by( 'email', $email );
			$linked   = get_user_meta( $existing->ID, 'bcp_user_id', true );
			if ( self::is_minor( $doc ) ) {
				$email = ''; // a parent's email: the account has none of its own, and signs in with the participant number
			} elseif ( $linked && $linked !== $doc['id'] ) {
				if ( ! self::release_email( $existing, $email ) ) {
					return new WP_Error( 'bcp_email_taken', 'Another adult already uses this email for their portal account. Ask your PTSO or Boxing Canada to put your own email on your record, then activate again.' );
				}
			} else {
				update_user_meta( $existing->ID, 'bcp_user_id', $doc['id'] );
				if ( $password ) {
					wp_set_password( $password, $existing->ID );
				}
				return get_user_by( 'id', $existing->ID );
			}
		}
		$login = sanitize_user( strtolower( isset( $doc['membershipId'] ) && $doc['membershipId'] ? $doc['membershipId'] : $doc['id'] ), true );
		if ( username_exists( $login ) ) {
			$login .= '-' . wp_generate_password( 4, false );
		}
		$id = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => $password ? $password : wp_generate_password( 24 ),
				'first_name'   => isset( $doc['firstName'] ) ? $doc['firstName'] : '',
				'last_name'    => isset( $doc['lastName'] ) ? $doc['lastName'] : '',
				'display_name' => trim( ( isset( $doc['firstName'] ) ? $doc['firstName'] : '' ) . ' ' . ( isset( $doc['lastName'] ) ? $doc['lastName'] : '' ) ),
				'role'         => 'bcp_member',
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		update_user_meta( $id, 'bcp_user_id', $doc['id'] );
		return get_user_by( 'id', $id );
	}

	/** Create sign-in accounts for the demo members (test mode). */
	public static function create_demo_logins() {
		$n = 0;
		foreach ( BCP_Store::all( 's_users' ) as $doc ) {
			if ( ! is_array( $doc ) || ! empty( $doc['testData'] ) || 'approved' !== $doc['status'] || 0 !== strpos( $doc['id'], 'u-' ) ) {
				continue;
			}
			$u = self::ensure_wp_user( $doc, BCP_DEMO_PASSWORD );
			if ( ! is_wp_error( $u ) ) {
				$n++;
			}
		}
		return $n;
	}

	/** Remove the WordPress accounts of demo members (leaves administrators alone). */
	public static function delete_demo_logins() {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$users = get_users( array( 'role' => 'bcp_member', 'meta_key' => 'bcp_user_id', 'fields' => array( 'ID' ) ) );
		foreach ( $users as $u ) {
			if ( 0 === strpos( (string) get_user_meta( $u->ID, 'bcp_user_id', true ), 'u-' ) ) {
				wp_delete_user( $u->ID );
			}
		}
	}

	/** New membership ID for a role. */
	/* ---------- Member numbers ----------
	   Every member has one permanent Boxing Canada member number, digits only, printed on their card
	   (membershipId). It is the member's Trackie person number (24049 in ON-2026-CH-M-24049-112415) the first
	   time the portal sees one, and it never changes after that, even if Trackie gives them a new one.
	   Members with no Trackie record get a number from 900001 up, well above Trackie's. Older IDs
	   (BC-2026-1234, BC-COA-1234) are kept in legacyIds so members can still sign in with them. */
	const MEMBER_NO_START = 900001;

	public static function is_member_no( $v ) {
		return is_string( $v ) && preg_match( '/^\d{1,7}$/', $v );
	}

	/** The Trackie person number in a member's Trackie record, or ''. */
	public static function trackie_person_no( $u ) {
		$m = isset( $u['trackie']['MEMBER #'] ) ? trim( (string) $u['trackie']['MEMBER #'] ) : '';
		$p = explode( '-', $m );
		$n = count( $p ) >= 6 ? $p[ count( $p ) - 2 ] : '';
		return preg_match( '/^\d{1,6}$/', $n ) ? ltrim( $n, '0' ) : '';
	}

	/** Member numbers already in use (this request's view, updated as numbers are handed out). */
	private static $used_nos = null;
	private static function used_nos() {
		if ( null === self::$used_nos ) {
			self::$used_nos = array();
			foreach ( BCP_Store::all( 's_users' ) as $id => $u ) {
				if ( is_array( $u ) && isset( $u['membershipId'] ) && self::is_member_no( $u['membershipId'] ) ) {
					self::$used_nos[ $u['membershipId'] ] = isset( $u['id'] ) ? $u['id'] : $id;
				}
			}
		}
		return self::$used_nos;
	}

	/** The next number for a member without a Trackie person number. */
	public static function next_portal_no() {
		$used = self::used_nos();
		$n    = max( self::MEMBER_NO_START, (int) get_option( 'bcp_member_no_next', self::MEMBER_NO_START ) );
		while ( isset( $used[ (string) $n ] ) ) {
			$n++;
		}
		update_option( 'bcp_member_no_next', $n + 1, false );
		return (string) $n;
	}

	/**
	 * Give a member record its permanent number if it doesn't have one yet. An existing number never changes
	 * (administrators can still correct it in Edit account). Returns the record.
	 */
	public static function ensure_member_no( $doc, $old = null ) {
		if ( ! is_array( $doc ) ) {
			return $doc;
		}
		$used = self::used_nos();
		$cur  = isset( $doc['membershipId'] ) ? (string) $doc['membershipId'] : '';
		if ( $old && isset( $old['membershipId'] ) && self::is_member_no( (string) $old['membershipId'] ) && $cur !== $old['membershipId'] && ! ( self::is_member_no( $cur ) && ! isset( $used[ $cur ] ) ) ) {
			$doc['membershipId'] = $old['membershipId']; // keep the permanent number
			$cur                 = $old['membershipId'];
		}
		if ( self::is_member_no( $cur ) && ( ! isset( $used[ $cur ] ) || $used[ $cur ] === $doc['id'] ) ) {
			self::$used_nos[ $cur ] = $doc['id'];
			return $doc;
		}
		if ( '' !== $cur && ! self::is_member_no( $cur ) ) {
			$legacy = isset( $doc['legacyIds'] ) && is_array( $doc['legacyIds'] ) ? $doc['legacyIds'] : array();
			if ( ! in_array( $cur, $legacy, true ) ) {
				$legacy[] = $cur;
			}
			$doc['legacyIds'] = $legacy;
		}
		$t                   = self::trackie_person_no( $doc );
		$no                  = ( '' !== $t && ! isset( $used[ $t ] ) ) ? $t : self::next_portal_no();
		$doc['membershipId'] = $no;
		self::$used_nos[ $no ] = $doc['id'];
		return $doc;
	}

	/** One-time renumbering of every member (members with a Trackie record first, so they keep Trackie's number). */
	public static function assign_member_numbers() {
		if ( get_option( 'bcp_member_nos_done' ) ) {
			return 0;
		}
		// Runs in short slices across requests (about 10 seconds each), one request at a time, until done.
		if ( get_transient( 'bcp_member_nos_running' ) ) {
			return 0;
		}
		set_transient( 'bcp_member_nos_running', 1, 60 );
		$start = microtime( true );
		$all = BCP_Store::all( 's_users' );
		uasort(
			$all,
			function ( $a, $b ) {
				$ta = is_array( $a ) && '' !== self::trackie_person_no( $a );
				$tb = is_array( $b ) && '' !== self::trackie_person_no( $b );
				if ( $ta !== $tb ) {
					return $ta ? -1 : 1;
				}
				$sa = is_array( $a ) && 'approved' === $a['status'];
				$sb = is_array( $b ) && 'approved' === $b['status'];
				return $sa === $sb ? 0 : ( $sa ? -1 : 1 );
			}
		);
		$n = 0;
		foreach ( $all as $id => $u ) {
			if ( ! is_array( $u ) || self::is_member_no( isset( $u['membershipId'] ) ? (string) $u['membershipId'] : '' ) ) {
				continue;
			}
			if ( microtime( true ) - $start > 10 ) {
				delete_transient( 'bcp_member_nos_running' );
				return $n; // carry on in the next request
			}
			$new = self::ensure_member_no( $u );
			if ( $new !== $u ) {
				BCP_Store::put( 's_users', $id, $new );
				$n++;
			}
		}
		update_option( 'bcp_member_nos_done', time(), false );
		delete_transient( 'bcp_member_nos_running' );
		return $n;
	}

	public static function new_membership_id( $role ) {
		return self::next_portal_no();
	}

	public static function new_code( $len = 8 ) {
		$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$s     = '';
		for ( $i = 0; $i < $len; $i++ ) {
			$s .= $chars[ wp_rand( 0, strlen( $chars ) - 1 ) ];
		}
		return $s;
	}

	/** Public summary of the demo accounts (test mode sign-in cards). */
	public static function demo_cards() {
		$out = array();
		foreach ( self::DEMO_IDS as $id ) {
			$u = BCP_Store::get( 's_users', $id );
			if ( $u && self::wp_user_for( $u ) ) {
				$out[] = array(
					'id'           => $u['id'],
					'firstName'    => $u['firstName'],
					'lastName'     => $u['lastName'],
					'honorific'    => isset( $u['honorific'] ) ? $u['honorific'] : '',
					'role'         => $u['role'],
					'membershipId' => $u['membershipId'],
					'email'        => $u['email'],
					'province'     => $u['province'],
					'status'       => $u['status'],
					'password'     => BCP_DEMO_PASSWORD,
				);
			}
		}
		return $out;
	}

	/** Coaches a new boxer can pick when registering (name, club, province only). */
	public static function public_coaches() {
		$out = array();
		// scanned in chunks: the page needs only the coaches' names, not every member in memory
		BCP_Store::each(
			's_users',
			function ( $id, $u ) use ( &$out ) {
				if ( ! is_array( $u ) || ! BCP_Access::has_role( $u, 'coach' ) || 'approved' !== $u['status'] || ! empty( $u['testData'] ) ) {
					return;
				}
				$out[] = array(
					'id'           => $u['id'],
					'firstName'    => $u['firstName'],
					'lastName'     => $u['lastName'],
					'role'         => 'coach',
					'status'       => 'approved',
					'club'         => isset( $u['club'] ) ? $u['club'] : '',
					'province'     => $u['province'],
					'email'        => '',
					'membershipId' => '',
				);
			}
		);
		return $out;
	}
}
