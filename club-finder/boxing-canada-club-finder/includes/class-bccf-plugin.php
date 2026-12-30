<?php
/**
 * Club Finder: settings, the [boxing_club_finder] shortcode, the club data (fetched from the portal and cached)
 * and an address lookup for the search box (OpenStreetMap's Nominatim, cached, through this website).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCCF_Plugin {

	const OPT      = 'bccf_settings';
	const CACHE    = 'bccf_clubs_';
	const BACKUP   = 'bccf_clubs_backup_';
	const PROVINCES = array( 'AB', 'BC', 'MB', 'NB', 'NL', 'NS', 'NT', 'NU', 'ON', 'PE', 'QC', 'SK', 'YT' );

	public static function init() {
		add_shortcode( 'boxing_club_finder', array( __CLASS__, 'shortcode' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_bccf_save', array( __CLASS__, 'save' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BCCF_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function settings() {
		$s = get_option( self::OPT, array() );
		return array_merge(
			array(
				'portal'   => 'https://tournament.boxingcanada.org',
				'province' => '',
				'minutes'  => 15,
				'tiles'    => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
			),
			is_array( $s ) ? $s : array()
		);
	}

	/* ---------------- club data ---------------- */

	/**
	 * Clubs from the portal, cached for a few minutes. If the portal can't be reached, the last good copy is used.
	 *
	 * @return array [ clubs, programs, updated, stale, error ]
	 */
	public static function clubs( $province = '', $force = false ) {
		$s    = self::settings();
		$prov = in_array( $province, self::PROVINCES, true ) ? $province : '';
		$key  = self::CACHE . md5( $s['portal'] . '|' . $prov );
		$got  = $force ? false : get_transient( $key );
		if ( is_array( $got ) ) {
			return $got;
		}
		$url = trailingslashit( $s['portal'] ) . 'wp-json/bcp/v1/clubs' . ( $prov ? '?province=' . $prov : '' );
		$res = wp_remote_get( $url, array( 'timeout' => 10, 'headers' => array( 'Accept' => 'application/json' ) ) );
		$data = ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) ? json_decode( wp_remote_retrieve_body( $res ), true ) : null;
		if ( is_array( $data ) && isset( $data['clubs'] ) && is_array( $data['clubs'] ) ) {
			$out = array( 'clubs' => $data['clubs'], 'programs' => isset( $data['programs'] ) ? $data['programs'] : array(), 'updated' => isset( $data['updated'] ) ? $data['updated'] : '', 'fetched' => time(), 'stale' => false, 'error' => '' );
			set_transient( $key, $out, max( 1, (int) $s['minutes'] ) * MINUTE_IN_SECONDS );
			update_option( self::BACKUP . md5( $s['portal'] . '|' . $prov ), $out, false );
			return $out;
		}
		$why    = is_wp_error( $res ) ? $res->get_error_message() : 'the portal answered ' . wp_remote_retrieve_response_code( $res );
		$backup = get_option( self::BACKUP . md5( $s['portal'] . '|' . $prov ) );
		if ( is_array( $backup ) ) {
			$backup['stale'] = true;
			$backup['error'] = $why;
			set_transient( $key, $backup, 5 * MINUTE_IN_SECONDS ); // try the portal again in a few minutes
			return $backup;
		}
		return array( 'clubs' => array(), 'programs' => array(), 'updated' => '', 'fetched' => 0, 'stale' => true, 'error' => $why );
	}

	/* ---------------- address lookup for the search box ---------------- */

	public static function routes() {
		register_rest_route( 'bccf/v1', '/geocode', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'geocode' ), 'permission_callback' => '__return_true' ) );
	}

	public static function geocode( WP_REST_Request $req ) {
		$q = trim( sanitize_text_field( (string) $req->get_param( 'q' ) ) );
		if ( strlen( $q ) < 3 || strlen( $q ) > 120 ) {
			return new WP_Error( 'bccf_q', 'Enter a postal code, city or address.', array( 'status' => 400 ) );
		}
		$prov = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $req->get_param( 'province' ) ) );
		$key  = 'bccf_geo_' . md5( strtolower( $q . '|' . $prov ) );
		$hit  = get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit['hit'] ? $hit['hit'] : new WP_Error( 'bccf_notfound', 'Not found', array( 'status' => 404 ) );
		}
		// Keep within Nominatim's usage policy: one lookup a second from this website, identified, and cached.
		if ( get_transient( 'bccf_geo_lock' ) ) {
			sleep( 1 );
		}
		set_transient( 'bccf_geo_lock', 1, 1 );
		$query = $q;
		if ( preg_match( '/^[A-Za-z]\d[A-Za-z]\s?\d?[A-Za-z]?\d?$/', $q ) ) {
			$query = strtoupper( $q ); // a postal code
		}
		$url = add_query_arg( array( 'q' => $query . ', Canada', 'format' => 'jsonv2', 'limit' => 1, 'countrycodes' => 'ca' ), apply_filters( 'bccf_geocode_url', 'https://nominatim.openstreetmap.org/search' ) );
		$res = wp_remote_get( $url, array( 'timeout' => 10, 'headers' => array( 'User-Agent' => 'BoxingCanadaClubFinder/' . BCCF_VERSION . ' (' . home_url( '/' ) . ')' ) ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return new WP_Error( 'bccf_down', 'The map search isn’t answering right now.', array( 'status' => 502 ) );
		}
		$rows = json_decode( wp_remote_retrieve_body( $res ), true );
		$out  = is_array( $rows ) && ! empty( $rows[0]['lat'] ) ? array( 'lat' => (float) $rows[0]['lat'], 'lng' => (float) $rows[0]['lon'], 'label' => (string) ( isset( $rows[0]['display_name'] ) ? $rows[0]['display_name'] : $q ) ) : null;
		set_transient( $key, array( 'hit' => $out ), $out ? 30 * DAY_IN_SECONDS : DAY_IN_SECONDS );
		return $out ? $out : new WP_Error( 'bccf_notfound', 'Not found', array( 'status' => 404 ) );
	}

	/* ---------------- the shortcode ---------------- */

	public static function lang( $attr = '' ) {
		if ( in_array( $attr, array( 'en', 'fr' ), true ) ) {
			return $attr;
		}
		// The language chosen on the website: ?lang= in the address, or the choice shared by all the Boxing Canada apps.
		foreach ( array( $_GET, $_COOKIE ) as $i => $from ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$k = $i ? 'btm_lang' : 'lang';
			$l = isset( $from[ $k ] ) && is_string( $from[ $k ] ) ? sanitize_key( wp_unslash( $from[ $k ] ) ) : '';
			if ( in_array( $l, array( 'en', 'fr' ), true ) ) {
				return $l;
			}
		}
		$loc = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		return 0 === strpos( (string) $loc, 'fr' ) ? 'fr' : 'en';
	}

	public static function shortcode( $atts ) {
		$s    = self::settings();
		$atts = shortcode_atts( array( 'province' => $s['province'], 'height' => '560', 'lang' => '' ), $atts, 'boxing_club_finder' );
		$prov = strtoupper( (string) $atts['province'] );
		$prov = in_array( $prov, self::PROVINCES, true ) ? $prov : '';
		$data = self::clubs( $prov );
		$lang = self::lang( $atts['lang'] );
		static $n = 0;
		$n++;
		$id = 'bccf-' . $n;
		wp_enqueue_style( 'bccf-leaflet', BCCF_URL . 'assets/vendor/leaflet/leaflet.css', array(), '1.9.4' );
		wp_enqueue_style( 'bccf', BCCF_URL . 'assets/club-finder.css', array( 'bccf-leaflet' ), BCCF_VERSION );
		wp_enqueue_script( 'bccf-leaflet', BCCF_URL . 'assets/vendor/leaflet/leaflet.js', array(), '1.9.4', true );
		wp_enqueue_script( 'bccf', BCCF_URL . 'assets/club-finder.js', array( 'bccf-leaflet' ), BCCF_VERSION, true );
		$cfg = array(
			'clubs'    => $data['clubs'],
			'programs' => $data['programs'],
			'province' => $prov,
			'lang'     => $lang,
			'geocode'  => esc_url_raw( rest_url( 'bccf/v1/geocode' ) ),
			'tiles'    => $s['tiles'],
			'images'   => BCCF_URL . 'assets/vendor/leaflet/images/',
		);
		$h = max( 320, min( 1200, (int) $atts['height'] ) );
		return '<div class="bccf" id="' . esc_attr( $id ) . '" lang="' . esc_attr( $lang ) . '" style="--bccf-h:' . $h . 'px">'
			. '<script type="application/json" class="bccf-data">' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>'
			. '<noscript>' . esc_html( 'fr' === $lang ? 'Activez JavaScript pour voir la carte des clubs.' : 'Turn on JavaScript to see the club map.' ) . '</noscript>'
			. '</div>';
	}

	/* ---------------- settings screen ---------------- */

	public static function menu() {
		add_options_page( 'Boxing Club Finder', 'Club Finder', 'manage_options', 'bccf', array( __CLASS__, 'page' ) );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=bccf' ) ) . '">Settings</a>' );
		return $links;
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'bccf_save' ) ) {
			wp_die( 'Not allowed.' );
		}
		$in   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each field sanitized below
		$prov = strtoupper( sanitize_text_field( isset( $in['province'] ) ? $in['province'] : '' ) );
		$s    = array(
			'portal'   => esc_url_raw( untrailingslashit( isset( $in['portal'] ) ? $in['portal'] : '' ) ),
			'province' => in_array( $prov, self::PROVINCES, true ) ? $prov : '',
			'minutes'  => max( 1, min( 1440, (int) ( isset( $in['minutes'] ) ? $in['minutes'] : 15 ) ) ),
			'tiles'    => esc_url_raw( isset( $in['tiles'] ) ? $in['tiles'] : '' ),
		);
		if ( ! $s['portal'] ) {
			$s['portal'] = 'https://tournament.boxingcanada.org';
		}
		if ( ! $s['tiles'] || false === strpos( $s['tiles'], '{z}' ) ) {
			$s['tiles'] = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
		}
		update_option( self::OPT, $s );
		$test = self::clubs( $s['province'], true );
		wp_safe_redirect( add_query_arg( array( 'page' => 'bccf', 'saved' => 1, 'n' => count( $test['clubs'] ), 'err' => rawurlencode( $test['error'] ) ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	public static function page() {
		$s    = self::settings();
		$data = self::clubs( $s['province'] );
		$on   = 0;
		foreach ( $data['clubs'] as $c ) {
			if ( isset( $c['lat'] ) && null !== $c['lat'] ) {
				$on++;
			}
		}
		echo '<div class="wrap"><h1>Boxing Club Finder</h1>';
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success"><p>Settings saved.</p></div>';
		}
		echo '<p>Shows the boxing clubs listed on the Boxing Canada National Portal, on a map with a search. Clubs are added and edited on the portal (Clubs), by your PTSO’s administrators; this website picks up changes within ' . (int) $s['minutes'] . ' minutes.</p>';
		echo '<h2>Use it</h2><p>Add this to any page or post: <code>[boxing_club_finder]</code></p>';
		echo '<p>Options: <code>[boxing_club_finder province="ON"]</code> (one province or territory; leave it out for the setting below), <code>height="600"</code> (map height in pixels), <code>lang="fr"</code> (otherwise the site’s language).</p>';
		echo '<h2>Status</h2><p>';
		if ( $data['fetched'] ) {
			echo esc_html( sprintf( '%d clubs (%d on the map), from %s, fetched %s.', count( $data['clubs'] ), $on, $s['portal'], human_time_diff( $data['fetched'] ) . ' ago' ) );
		}
		if ( $data['error'] ) {
			echo ' <strong>' . esc_html( ( $data['fetched'] ? 'Showing the last copy: ' : 'Couldn’t reach the portal: ' ) . $data['error'] ) . '</strong>';
		}
		echo '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'bccf_save' );
		echo '<input type="hidden" name="action" value="bccf_save"><table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="bccf-portal">Portal address</label></th><td><input id="bccf-portal" name="portal" class="regular-text" value="' . esc_attr( $s['portal'] ) . '"><p class="description">Where the club list comes from.</p></td></tr>';
		echo '<tr><th scope="row"><label for="bccf-prov">Province or territory</label></th><td><select id="bccf-prov" name="province"><option value="">All of Canada</option>';
		foreach ( self::PROVINCES as $p ) {
			echo '<option value="' . esc_attr( $p ) . '"' . selected( $s['province'], $p, false ) . '>' . esc_html( $p ) . '</option>';
		}
		echo '</select><p class="description">The clubs shown when the shortcode doesn’t name a province.</p></td></tr>';
		echo '<tr><th scope="row"><label for="bccf-min">Refresh every</label></th><td><input id="bccf-min" name="minutes" type="number" min="1" max="1440" value="' . (int) $s['minutes'] . '"> minutes</td></tr>';
		echo '<tr><th scope="row"><label for="bccf-tiles">Map tiles</label></th><td><input id="bccf-tiles" name="tiles" class="large-text" value="' . esc_attr( $s['tiles'] ) . '"><p class="description">OpenStreetMap by default. A busy website can switch to another tile provider’s address here.</p></td></tr>';
		echo '</table><p class="submit"><button class="button button-primary">Save and refresh the clubs</button></p></form></div>';
	}
}
