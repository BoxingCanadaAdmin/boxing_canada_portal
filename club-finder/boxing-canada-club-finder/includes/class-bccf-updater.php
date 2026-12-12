<?php
/**
 * Updates from GitHub: releases tagged club-finder-vX.Y.Z in the Boxing Canada portal repository, with
 * boxing-canada-club-finder.zip attached. WordPress shows them under Dashboard › Updates like any plugin.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCCF_Updater {

	const REPO  = 'BoxingCanadaAdmin/boxing_canada_portal';
	const ASSET = 'boxing-canada-club-finder.zip';
	const TAG   = 'club-finder-v';
	const CACHE = 'bccf_release';

	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 20, 3 );
	}

	public static function latest( $force = false ) {
		$c = get_site_transient( self::CACHE );
		if ( ! $force && is_array( $c ) ) {
			return $c['release'];
		}
		$best = null;
		$res  = wp_remote_get( 'https://api.github.com/repos/' . self::REPO . '/releases?per_page=30', array( 'timeout' => 15, 'headers' => array( 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'BoxingCanadaClubFinder' ) ) );
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			foreach ( (array) json_decode( wp_remote_retrieve_body( $res ), true ) as $r ) {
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
		}
		set_site_transient( self::CACHE, array( 'release' => $best ), $best ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $best;
	}

	public static function inject( $t ) {
		if ( ! is_object( $t ) ) {
			$t = new stdClass();
		}
		$r    = self::latest();
		$base = plugin_basename( BCCF_FILE );
		if ( $r && version_compare( $r['version'], BCCF_VERSION, '>' ) ) {
			$t->response[ $base ] = (object) array( 'slug' => 'boxing-canada-club-finder', 'plugin' => $base, 'new_version' => $r['version'], 'url' => $r['url'], 'package' => $r['package'] );
		} else {
			$t->no_update[ $base ] = (object) array( 'slug' => 'boxing-canada-club-finder', 'plugin' => $base, 'new_version' => BCCF_VERSION, 'url' => '', 'package' => '' );
		}
		return $t;
	}

	public static function info( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || 'boxing-canada-club-finder' !== $args->slug ) {
			return $res;
		}
		$r = self::latest();
		return (object) array( 'name' => 'Boxing Canada Club Finder', 'slug' => 'boxing-canada-club-finder', 'version' => $r ? $r['version'] : BCCF_VERSION, 'author' => 'Boxing Canada', 'sections' => array( 'description' => 'A map and search of boxing clubs, live from the Boxing Canada National Portal.', 'changelog' => $r ? nl2br( esc_html( $r['notes'] ) ) : '' ), 'download_link' => $r ? $r['package'] : '' );
	}
}
