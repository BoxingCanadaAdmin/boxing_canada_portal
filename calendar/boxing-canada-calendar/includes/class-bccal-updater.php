<?php
/**
 * Updates from GitHub: releases tagged calendar-vX.Y.Z in the Boxing Canada portal repository, with
 * boxing-canada-calendar.zip attached. WordPress installs them by itself, like the other Boxing Canada plugins;
 * define BCCAL_DISABLE_AUTO_UPDATE in wp-config.php to install them by hand.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCCAL_Updater {

	const REPO  = 'BoxingCanadaAdmin/boxing_canada_portal';
	const ASSET = 'boxing-canada-calendar.zip';
	const TAG   = 'calendar-v';
	const CACHE = 'bccal_release';
	const SLUG  = 'boxing-canada-calendar';

	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 20, 3 );
		add_filter( 'auto_update_plugin', array( __CLASS__, 'auto' ), 10, 2 );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row' ), 10, 2 );
		add_action( 'admin_post_bccal_check', array( __CLASS__, 'check' ) );
	}

	private static function auto_on() {
		return ! ( defined( 'BCCAL_DISABLE_AUTO_UPDATE' ) && BCCAL_DISABLE_AUTO_UPDATE );
	}

	/** The newest calendar release. The repository also holds the portal's and the Club Finder's releases. */
	public static function latest( $force = false ) {
		$c = get_site_transient( self::CACHE );
		if ( ! $force && is_array( $c ) ) {
			return $c['release'];
		}
		$best = null;
		for ( $page = 1; $page <= 5 && ! $best; $page++ ) {
			$res = wp_remote_get( 'https://api.github.com/repos/' . self::REPO . '/releases?per_page=100&page=' . $page, array( 'timeout' => 15, 'headers' => array( 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'BoxingCanadaCalendar' ) ) );
			if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
				break;
			}
			$list = (array) json_decode( wp_remote_retrieve_body( $res ), true );
			foreach ( $list as $r ) {
				if ( ! empty( $r['draft'] ) || ! empty( $r['prerelease'] ) || 0 !== strpos( (string) $r['tag_name'], self::TAG ) ) {
					continue;
				}
				$v = substr( $r['tag_name'], strlen( self::TAG ) );
				foreach ( (array) $r['assets'] as $a ) {
					if ( self::ASSET === $a['name'] && ( ! $best || version_compare( $v, $best['version'], '>' ) ) ) {
						$best = array( 'version' => $v, 'url' => $r['html_url'], 'package' => $a['browser_download_url'], 'notes' => (string) $r['body'] );
					}
				}
			}
			if ( count( $list ) < 100 ) {
				break;
			}
		}
		set_site_transient( self::CACHE, array( 'release' => $best ), $best ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $best;
	}

	public static function inject( $t ) {
		if ( ! is_object( $t ) ) {
			$t = new stdClass();
		}
		$r    = self::latest();
		$base = plugin_basename( BCCAL_FILE );
		if ( $r && version_compare( $r['version'], BCCAL_VERSION, '>' ) ) {
			$t->response[ $base ] = (object) array( 'slug' => self::SLUG, 'plugin' => $base, 'new_version' => $r['version'], 'url' => $r['url'], 'package' => $r['package'] );
		} else {
			$t->no_update[ $base ] = (object) array( 'slug' => self::SLUG, 'plugin' => $base, 'new_version' => BCCAL_VERSION, 'url' => '', 'package' => '' );
		}
		return $t;
	}

	public static function auto( $update, $item ) {
		return isset( $item->plugin ) && plugin_basename( BCCAL_FILE ) === $item->plugin ? self::auto_on() : $update;
	}

	public static function row( $meta, $file ) {
		if ( plugin_basename( BCCAL_FILE ) === $file && current_user_can( 'update_plugins' ) ) {
			$meta[] = '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bccal_check' ), 'bccal_check' ) ) . '">Check for updates</a>';
			$meta[] = self::auto_on() ? 'Auto-update: on' : 'Auto-update: off';
		}
		return $meta;
	}

	public static function check() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'bccal_check' );
		self::latest( true );
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}

	public static function info( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $res;
		}
		$r = self::latest();
		return (object) array( 'name' => 'Boxing Canada Calendar', 'slug' => self::SLUG, 'version' => $r ? $r['version'] : BCCAL_VERSION, 'author' => 'Boxing Canada', 'sections' => array( 'description' => 'One calendar for Boxing Canada and every PTSO.', 'changelog' => $r ? nl2br( esc_html( $r['notes'] ) ) : '' ), 'download_link' => $r ? $r['package'] : '' );
	}
}
