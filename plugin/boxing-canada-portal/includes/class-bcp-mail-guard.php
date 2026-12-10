<?php
/**
 * Email safety switch.
 *
 * While real member data is being loaded and checked, nothing should reach real people.
 * Every email WordPress sends passes through wp_mail(); this catches it just before it goes out
 * (the pre_wp_mail filter) and, depending on Tools › Boxing Canada Portal › Email:
 *
 *  - hold:     nothing is sent. The email is kept in the email log so you can read it.
 *  - redirect: the email goes to your test address(es) instead, with the real recipient noted at the top.
 *  - live:     emails go to the people they're addressed to.
 *
 * "This website" scope covers every plugin and WordPress itself (password resets, other plugins'
 * notices). "Portal" scope covers only the portal's own emails. Emails addressed only to this
 * website's administrators or to the test addresses always go through, so administrators can
 * still reset their passwords. "Testers" (limited testing) get emails addressed to them for real
 * in hold and redirect modes; everyone else stays held or redirected.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_Mail_Guard {

	const LOG     = 'bcp_mail_log';
	const LOG_MAX = 200;

	/** True while the portal itself is sending (BCP_REST::send_mail). */
	public static $portal = false;
	/** True while sending the redirected copy, so it isn't caught again. */
	private static $redirecting = false;

	public static function init() {
		add_filter( 'pre_wp_mail', array( __CLASS__, 'filter' ), 1, 2 );
	}

	/** The mode in force: hold, redirect or live. Redirect with no test address behaves as hold. */
	public static function mode() {
		$s = BCP_Plugin::settings();
		$m = in_array( $s['email_mode'], array( 'hold', 'redirect', 'live' ), true ) ? $s['email_mode'] : 'hold';
		return ( 'redirect' === $m && ! self::test_addresses() ) ? 'hold' : $m;
	}

	public static function test_addresses() {
		return self::address_list( 'email_test_to' );
	}

	/** Testers: people who get their own emails for real while everyone else is held or redirected. */
	public static function live_addresses() {
		return self::address_list( 'email_live_to' );
	}

	/** Limited testing: addresses that get a hidden copy of every email sent to a tester. */
	public static function copy_addresses() {
		return self::address_list( 'email_copy_to' );
	}

	private static function address_list( $key ) {
		$s   = BCP_Plugin::settings();
		$out = array();
		foreach ( preg_split( '/[\s,;]+/', isset( $s[ $key ] ) ? (string) $s[ $key ] : '' ) as $e ) {
			$e = sanitize_email( $e );
			if ( $e && is_email( $e ) ) {
				$out[] = strtolower( $e );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** Addresses that are always allowed: the test addresses and this website's administrators. */
	private static function allowed() {
		static $admins = null;   // looked up once per request (an import can queue thousands of emails)
		if ( null === $admins ) {
			$admins = array();
			foreach ( get_users( array( 'role' => 'administrator', 'fields' => array( 'user_email' ) ) ) as $u ) {
				$admins[] = strtolower( $u->user_email );
			}
			$admins[] = strtolower( (string) get_option( 'admin_email' ) );
		}
		$a = array_merge( self::test_addresses(), $admins );
		return array_unique( array_filter( $a ) );
	}

	/** Pull plain addresses out of "Name <a@b>", lists, arrays. */
	private static function addresses( $v ) {
		$out = array();
		foreach ( (array) $v as $item ) {
			foreach ( explode( ',', (string) $item ) as $part ) {
				if ( preg_match( '/<([^>]+)>/', $part, $m ) ) {
					$part = $m[1];
				}
				$part = strtolower( trim( $part ) );
				if ( '' !== $part ) {
					$out[] = $part;
				}
			}
		}
		return $out;
	}

	private static function header_lines( $headers ) {
		if ( ! is_array( $headers ) ) {
			$headers = preg_split( "/\r\n|\n|\r/", (string) $headers );
		}
		return array_values( array_filter( array_map( 'trim', $headers ) ) );
	}

	public static function filter( $return, $atts ) {
		if ( null !== $return || self::$redirecting ) {
			return $return;
		}
		$mode = self::mode();
		$s    = BCP_Plugin::settings();
		if ( 'live' === $mode || ( ! self::$portal && 'site' !== $s['email_scope'] ) ) {
			return $return;
		}
		$headers = self::header_lines( isset( $atts['headers'] ) ? $atts['headers'] : array() );
		$to      = self::addresses( isset( $atts['to'] ) ? $atts['to'] : '' );
		$copies  = array();
		$kept    = array();
		foreach ( $headers as $h ) {
			if ( preg_match( '/^(cc|bcc)\s*:(.*)$/i', $h, $m ) ) {
				$copies = array_merge( $copies, self::addresses( $m[2] ) );
			} else {
				$kept[] = $h;
			}
		}
		$everyone = array_unique( array_merge( $to, $copies ) );
		if ( $everyone && ! array_diff( $everyone, self::allowed() ) ) {
			return $return;   // only administrators or test addresses: send as it is
		}
		$subject = isset( $atts['subject'] ) ? (string) $atts['subject'] : '';
		$message = isset( $atts['message'] ) ? (string) $atts['message'] : '';
		// Limited testing: an email to testers goes to them for real. Copies to anyone who isn't a tester (or an administrator) are left off.
		$ok_list = array_unique( array_merge( self::allowed(), self::live_addresses() ) );
		if ( $to && self::live_addresses() && ! array_diff( $to, $ok_list ) ) {
			$keep = $kept;
			$cc   = array_values( array_diff( array_unique( array_merge( array_intersect( array_unique( $copies ), $ok_list ), self::copy_addresses() ) ), $to ) );
			if ( $cc ) {
				$keep[] = 'Bcc: ' . implode( ', ', $cc );
			}
			self::$redirecting = true;
			$ok = wp_mail( isset( $atts['to'] ) ? $atts['to'] : $to, $subject, $message, $keep, isset( $atts['attachments'] ) ? $atts['attachments'] : array() );
			self::$redirecting = false;
			self::log( $ok ? 'sent to tester' : 'failed', array_merge( $to, $cc ), $subject, $message );
			return $ok;
		}
		if ( 'hold' === $mode ) {
			self::log( 'held', $everyone, $subject, $message );
			return true;   // reported as sent, so the portal carries on normally
		}
		// redirect
		$html  = (bool) preg_grep( '/^content-type:\s*text\/html/i', $kept );
		$note  = 'TEST: this email was redirected by the Boxing Canada Portal. It would have gone to: ' . implode( ', ', $everyone ) . '.';
		$body  = $html ? '<p style="background:#FFF4E0;border:1px solid #E0B252;padding:8px 12px;font:14px sans-serif">' . esc_html( $note ) . '</p>' . $message : $note . "\n\n" . $message;
		self::$redirecting = true;
		$ok = wp_mail( self::test_addresses(), '[TEST for ' . implode( ', ', $to ) . '] ' . $subject, $body, $kept, isset( $atts['attachments'] ) ? $atts['attachments'] : array() );
		self::$redirecting = false;
		self::log( $ok ? 'redirected' : 'failed', $everyone, $subject, $message );
		return $ok;
	}

	public static function log( $result, $to, $subject, $message ) {
		$log = get_option( self::LOG, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift(
			$log,
			array(
				'at'      => gmdate( 'Y-m-d H:i:s' ),
				'result'  => $result,
				'source'  => self::$portal ? 'portal' : 'website',
				'to'      => implode( ', ', (array) $to ),
				'subject' => wp_strip_all_tags( $subject ),
				'body'    => mb_substr( wp_strip_all_tags( $message ), 0, 2000 ),
			)
		);
		update_option( self::LOG, array_slice( $log, 0, self::LOG_MAX ), false );
	}

	public static function entries() {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? $log : array();
	}

	public static function clear() {
		delete_option( self::LOG );
	}
}
