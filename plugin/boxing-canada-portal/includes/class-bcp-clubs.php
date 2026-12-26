<?php
/**
 * The club directory, shared with other websites.
 *
 * - GET /wp-json/bcp/v1/clubs (public): every club with its public details and map location, for the
 *   Boxing Canada Club Finder plugin that PTSO websites install. ?province=ON narrows it to one province.
 *   Only what the portal's Clubs section shows publicly; never who edited it.
 * - POST /wp-json/bcp/v1/clubs/geocode (administrators): finds a club's map location from its address
 *   with OpenStreetMap's Nominatim service (cached; Nominatim allows about one request a second).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_Clubs {

	const PUBLIC_FIELDS = array( 'id', 'name', 'province', 'city', 'address', 'postal', 'website', 'email', 'phone', 'headCoach', 'programs', 'otherPrograms', 'notes', 'lat', 'lng', 'updatedAt' );
	const PROGRAMS      = array(
		'children'    => array( 'Children', 'Enfants' ),
		'teens'       => array( 'Teens', 'Adolescents' ),
		'adults'      => array( 'Adults', 'Adultes' ),
		'masters'     => array( 'Masters (40+)', 'Maîtres (40+)' ),
		'recreation'  => array( 'Recreational boxing', 'Boxe récréative' ),
		'fitness'     => array( 'Fitness / boxercise', 'Conditionnement physique' ),
		'ncs'         => array( 'Non-competitive sparring', 'Combat non compétitif' ),
		'competition' => array( 'Competition', 'Compétition' ),
		'women'       => array( 'Women only', 'Femmes seulement' ),
		'para'        => array( 'Para boxing', 'Para boxe' ),
		'adaptive'    => array( 'Adaptive programming', 'Programmes adaptés' ),
		'coaching'    => array( 'Coach development', 'Formation d’entraîneurs' ),
	);

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route( 'bcp/v1', '/clubs', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'list_clubs' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( 'bcp/v1', '/clubs/geocode', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'geocode_club' ), 'permission_callback' => '__return_true' ) );
	}

	public static function list_clubs( WP_REST_Request $req ) {
		$prov  = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $req->get_param( 'province' ) ) );
		$out   = array();
		$stamp = '';
		foreach ( BCP_Store::all( 's_clubs' ) as $c ) {
			if ( ! is_array( $c ) || empty( $c['name'] ) || ! empty( $c['deleted'] ) || ( $prov && ( isset( $c['province'] ) ? $c['province'] : '' ) !== $prov ) ) {
				continue;
			}
			$row = array();
			foreach ( self::PUBLIC_FIELDS as $k ) {
				if ( isset( $c[ $k ] ) && '' !== $c[ $k ] ) {
					$row[ $k ] = $c[ $k ];
				}
			}
			// a Boxing Canada Certified Club: its latest audit passed and is still current
			$row['certified'] = BCP_Club_Audits::is_certified( $c );
			if ( $row['certified'] ) {
				$row['certifiedUntil'] = $c['certifiedUntil'];
			}
			$row['lat'] = isset( $row['lat'] ) ? (float) $row['lat'] : null;
			$row['lng'] = isset( $row['lng'] ) ? (float) $row['lng'] : null;
			$out[]      = $row;
			$stamp      = max( $stamp, isset( $c['updatedAt'] ) ? (string) $c['updatedAt'] : '' );
		}
		usort( $out, function ( $a, $b ) { return strcmp( $a['province'] . '|' . $a['name'], $b['province'] . '|' . $b['name'] ); } );
		$programs = array();
		foreach ( self::PROGRAMS as $k => $v ) {
			$programs[] = array( 'key' => $k, 'en' => $v[0], 'fr' => $v[1] );
		}
		$res = new WP_REST_Response( array( 'clubs' => $out, 'programs' => $programs, 'updated' => $stamp, 'source' => home_url( '/portal/' ) ) );
		$res->header( 'Access-Control-Allow-Origin', '*' );
		$res->header( 'Cache-Control', 'public, max-age=300' );
		return $res;
	}

	public static function geocode_club( WP_REST_Request $req ) {
		$c = BCP_Access::context();
		if ( ! $c || ! in_array( $c['role'], array( 'nsoadmin', 'ptso' ), true ) ) {
			return new WP_Error( 'bcp_forbidden', 'Only administrators can do this.', array( 'status' => 403 ) );
		}
		$parts = array();
		foreach ( array( 'address', 'city', 'province', 'postal' ) as $k ) {
			$v = trim( sanitize_text_field( (string) $req->get_param( $k ) ) );
			if ( '' !== $v ) {
				$parts[ $k ] = $v;
			}
		}
		if ( empty( $parts['city'] ) && empty( $parts['postal'] ) && empty( $parts['address'] ) ) {
			return new WP_Error( 'bcp_address', 'Enter the club’s address, city or postal code first.', array( 'status' => 400 ) );
		}
		$hit = self::geocode( $parts );
		if ( is_wp_error( $hit ) ) {
			return $hit;
		}
		if ( ! $hit ) {
			return new WP_Error( 'bcp_notfound', 'That address wasn’t found on the map. Check it, or place the pin on the map yourself.', array( 'status' => 404 ) );
		}
		return $hit;
	}

	/**
	 * Look an address up on OpenStreetMap (Nominatim). Tries the full address, then the postal code, then the city.
	 *
	 * @return array|null|WP_Error [ lat, lng, label, precision ]
	 */
	public static function geocode( $parts ) {
		$prov  = isset( $parts['province'] ) ? $parts['province'] : '';
		$tries = array();
		if ( ! empty( $parts['address'] ) ) {
			$tries[] = array( 'street', array_filter( array( $parts['address'], isset( $parts['city'] ) ? $parts['city'] : '', $prov, isset( $parts['postal'] ) ? $parts['postal'] : '' ) ) );
		}
		if ( ! empty( $parts['postal'] ) ) {
			$tries[] = array( 'postal code', array( $parts['postal'] ) );
		}
		if ( ! empty( $parts['city'] ) ) {
			$tries[] = array( 'city', array_filter( array( $parts['city'], $prov ) ) );
		}
		foreach ( $tries as $t ) {
			$hit = self::nominatim( implode( ', ', $t[1] ) . ', Canada' );
			if ( is_wp_error( $hit ) ) {
				return $hit;
			}
			if ( $hit ) {
				$hit['precision'] = $t[0];
				return $hit;
			}
		}
		return null;
	}

	private static function nominatim( $q ) {
		$key    = 'bcp_geo_' . md5( strtolower( $q ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached['hit'];
		}
		// Nominatim's usage policy: at most one request a second, with an identifying User-Agent.
		$wait = 0;
		while ( get_transient( 'bcp_geo_lock' ) && $wait < 3 ) {
			sleep( 1 );
			$wait++;
		}
		set_transient( 'bcp_geo_lock', 1, 2 );
		$url = add_query_arg( array( 'q' => $q, 'format' => 'jsonv2', 'limit' => 1, 'countrycodes' => 'ca' ), apply_filters( 'bcp_geocode_url', 'https://nominatim.openstreetmap.org/search' ) );
		$res = wp_remote_get( $url, array( 'timeout' => 12, 'headers' => array( 'User-Agent' => 'BoxingCanadaPortal/' . BCP_VERSION . ' (' . home_url( '/' ) . ')', 'Accept-Language' => 'en' ) ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return new WP_Error( 'bcp_geo_down', 'The map service didn’t answer. Try again in a minute, or place the pin on the map yourself.', array( 'status' => 502 ) );
		}
		$rows = json_decode( wp_remote_retrieve_body( $res ), true );
		$hit  = is_array( $rows ) && ! empty( $rows[0]['lat'] ) ? array( 'lat' => round( (float) $rows[0]['lat'], 6 ), 'lng' => round( (float) $rows[0]['lon'], 6 ), 'label' => (string) ( isset( $rows[0]['display_name'] ) ? $rows[0]['display_name'] : '' ) ) : null;
		set_transient( $key, array( 'hit' => $hit ), $hit ? 30 * DAY_IN_SECONDS : DAY_IN_SECONDS );
		return $hit;
	}
}
