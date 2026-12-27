<?php
/**
 * Automatic English to French translation, as a first draft for a person to check. It uses the service (Microsoft
 * Translator, DeepL or MyMemory) and key that were set up once in Governance (the Committees plugin).
 * Another service can be used with the filter bchof_translate( null, $english ): return the French text or a WP_Error.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCHOF_Translate {

	const SECONDS = 15;   // work on one request for at most about this long

	/** 'on', or 'off' (set it up in Governance), or 'none' (that plugin isn't here). */
	public static function state() {
		if ( has_filter( 'bchof_translate' ) ) {
			return 'on';
		}
		if ( ! class_exists( 'FV_Translate' ) || ! method_exists( 'FV_Translate', 'enabled' ) || ! is_callable( array( 'FV_Translate', 'translate' ) ) ) {
			return 'none';
		}
		return FV_Translate::enabled() ? 'on' : 'off';
	}

	/** Translates as many of the texts as fit in the time: { done: [ French, ... ] }, in order. The browser asks again for the rest. */
	public static function many( $texts ) {
		if ( 'on' !== self::state() ) {
			return new WP_Error( 'off', 'Automatic translation is not set up.', array( 'status' => 409 ) );
		}
		$until = microtime( true ) + self::SECONDS;
		$done  = array();
		foreach ( array_slice( array_values( $texts ), 0, 40 ) as $en ) {
			$en = is_string( $en ) ? mb_substr( $en, 0, 10000 ) : '';
			$fr = apply_filters( 'bchof_translate', null, $en );
			if ( null === $fr ) {
				$fr = FV_Translate::translate( $en, 'en', 'fr' );
			}
			if ( is_wp_error( $fr ) ) {
				if ( $done ) {
					break;   // keep what worked; the next request reports the problem
				}
				return new WP_Error( 'translate', $fr->get_error_message(), array( 'status' => 502 ) );
			}
			$done[] = (string) $fr;
			if ( microtime( true ) > $until ) {
				break;
			}
		}
		return array( 'done' => $done );
	}
}
