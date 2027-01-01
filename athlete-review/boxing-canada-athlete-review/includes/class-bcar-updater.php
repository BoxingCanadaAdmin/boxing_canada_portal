<?php
/**
 * Updates from GitHub: releases tagged athlete-review-vX.Y.Z in the Boxing Canada portal repository, with
 * boxing-canada-athlete-review.zip attached. They show under Plugins like any update, and install by themselves
 * unless auto-updates are switched off for this plugin there.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCAR_Updater {

	const REPO  = 'BoxingCanadaAdmin/boxing_canada_portal';
	const ASSET = 'boxing-canada-athlete-review.zip';
	const TAG   = 'athlete-review-v';
	const CACHE = 'bcar_release';
	const SLUG  = 'boxing-canada-athlete-review';

	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 20, 3 );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row' ), 10, 2 );
		add_action( 'admin_post_bcar_check', array( __CLASS__, 'check' ) );
		add_action( 'admin_init', array( __CLASS__, 'auto_on' ) );
		add_action( 'upgrader_process_complete', function () {
			delete_site_transient( self::CACHE );
		} );
	}

	/** Auto-updates start switched on; after that the switch on the Plugins screen decides. */
	public static function auto_on() {
		if ( get_site_option( 'bcar_auto_update_set' ) ) {
			return;
		}
		$list   = (array) get_site_option( 'auto_update_plugins', array() );
		$list[] = plugin_basename( BCAR_FILE );
		update_site_option( 'auto_update_plugins', array_values( array_unique( $list ) ) );
		update_site_option( 'bcar_auto_update_set', 1 );
	}

	public static function latest() {
		$c = get_site_transient( self::CACHE );
		if ( is_array( $c ) ) {
			return $c['release'];
		}
		// the tags of this plugin only, however many Portal releases came in between
		$best = null;
		$get  = array( 'timeout' => 15, 'headers' => array( 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'BoxingCanadaAthleteReview' ) );
		$res  = wp_remote_get( 'https://api.github.com/repos/' . self::REPO . '/git/matching-refs/tags/' . self::TAG, $get );
		$v    = '';
		foreach ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ? (array) json_decode( wp_remote_retrieve_body( $res ), true ) : array() as $r ) {
			$n = substr( (string) ( $r['ref'] ?? '' ), strlen( 'refs/tags/' . self::TAG ) );
			$v = preg_match( '/^\d+\.\d+\.\d+$/', $n ) && ( ! $v || version_compare( $n, $v, '>' ) ) ? $n : $v;
		}
		if ( $v ) {
			$res = wp_remote_get( 'https://api.github.com/repos/' . self::REPO . '/releases/tags/' . self::TAG . $v, $get );
			$r   = is_wp_error( $res ) ? array() : (array) json_decode( wp_remote_retrieve_body( $res ), true );
			foreach ( (array) ( $r['assets'] ?? array() ) as $a ) {
				if ( self::ASSET === ( $a['name'] ?? '' ) ) {
					$best = array( 'version' => $v, 'url' => (string) $r['html_url'], 'package' => $a['browser_download_url'], 'notes' => (string) ( $r['body'] ?? '' ) );
				}
			}
		}
		set_site_transient( self::CACHE, array( 'release' => $best ), $best ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $best;
	}

	public static function inject( $t ) {
		if ( ! is_object( $t ) ) {
			return $t;
		}
		$r    = self::latest();
		$base = plugin_basename( BCAR_FILE );
		$item = (object) array( 'id' => 'github.com/' . self::REPO . '/athlete-review', 'slug' => self::SLUG, 'plugin' => $base, 'new_version' => $r ? $r['version'] : BCAR_VERSION, 'url' => $r ? $r['url'] : '', 'package' => $r ? $r['package'] : '' );
		if ( $r && version_compare( $r['version'], BCAR_VERSION, '>' ) ) {
			$t->response[ $base ] = $item;
			unset( $t->no_update[ $base ] );
		} else {
			$t->no_update[ $base ] = $item;
			unset( $t->response[ $base ] );
		}
		return $t;
	}

	public static function info( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $res;
		}
		$r = self::latest();
		return (object) array( 'name' => 'Boxing Canada Athlete Review', 'slug' => self::SLUG, 'version' => $r ? $r['version'] : BCAR_VERSION, 'author' => 'Boxing Canada', 'sections' => array( 'description' => 'Bout reviews for coaches and boxers: the bout video and its ring-map animation side by side.', 'changelog' => $r ? nl2br( esc_html( $r['notes'] ) ) : '' ), 'download_link' => $r ? $r['package'] : '' );
	}

	public static function row( $meta, $file ) {
		if ( plugin_basename( BCAR_FILE ) === $file && current_user_can( 'update_plugins' ) ) {
			$meta[] = '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bcar_check' ), 'bcar_check' ) ) . '">Check for updates</a>';
		}
		return $meta;
	}

	public static function check() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'bcar_check' );
		delete_site_transient( self::CACHE );
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}
}
