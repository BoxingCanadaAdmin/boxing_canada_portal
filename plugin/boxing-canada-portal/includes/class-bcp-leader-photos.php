<?php
/**
 * Photos of the people on the Boxing Canada & PTSOs pages.
 *
 * POST /wp-json/bcp/v1/leaders/photo saves one photo, square and small, and answers with its address:
 * - `file`: a photo from the computer (NSO and PTSO Administrators), or
 * - `url`: a photo on a PTSO's website or the profile photo that Trackie links to (NSO Administrators only).
 * `crop` ("x,y,size", parts of the width and height from 0 to 1) keeps one square of the picture; without it, the middle.
 *
 * The pages are public, so these files are too: they are in uploads/bcp-leaders under names that can't be guessed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_Leader_Photos {

	const MAX_BYTES = 12582912; // 12 MB
	const SIZE      = 480;

	public static function init() {
		add_action(
			'rest_api_init',
			function () {
				register_rest_route( 'bcp/v1', '/leaders/photo', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_photo' ), 'permission_callback' => '__return_true' ) );
			}
		);
	}

	private static function err( $code, $msg, $status = 400 ) {
		return new WP_Error( $code, $msg, array( 'status' => $status ) );
	}

	public static function rest_photo( WP_REST_Request $req ) {
		$c = BCP_Access::context();
		if ( ! $c || ! in_array( $c['role'], array( 'nsoadmin', 'ptso' ), true ) ) {
			return self::err( 'bcp_forbidden', 'Only administrators can add these photos.', 403 );
		}
		$url   = trim( (string) $req->get_param( 'url' ) );
		$files = $req->get_file_params();
		if ( '' !== $url ) {
			if ( 'nsoadmin' !== $c['role'] ) {
				return self::err( 'bcp_forbidden', 'Only Boxing Canada can copy a photo from another website.', 403 );
			}
			$tmp = self::fetch( $url );
		} else {
			$f = isset( $files['file'] ) ? $files['file'] : null;
			if ( ! $f || ! empty( $f['error'] ) || empty( $f['tmp_name'] ) || ! is_uploaded_file( $f['tmp_name'] ) ) {
				return self::err( 'bcp_upload', 'The photo didn’t arrive. Try again.' );
			}
			$tmp = $f['tmp_name'];
		}
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}
		$saved = self::save( $tmp, (string) $req->get_param( 'crop' ) );
		if ( '' !== $url ) {
			wp_delete_file( $tmp );
		}
		return is_wp_error( $saved ) ? $saved : array( 'ok' => true, 'url' => $saved );
	}

	/** Copy a picture from a website to a temporary file. */
	private static function fetch( $url ) {
		$url = esc_url_raw( $url, array( 'https', 'http' ) );
		if ( ! $url || ! wp_http_validate_url( $url ) ) {
			return self::err( 'bcp_url', 'That isn’t the address of a photo.' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$tmp = wp_tempnam( 'bcp-leader' );
		// wp_safe_remote_get refuses addresses inside the server's own network, also after a redirect.
		$r = wp_safe_remote_get( $url, array( 'timeout' => 20, 'redirection' => 3, 'stream' => true, 'filename' => $tmp, 'limit_response_size' => self::MAX_BYTES + 1 ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			wp_delete_file( $tmp );
			return self::err( 'bcp_fetch', 'The photo couldn’t be opened at its address.', 502 );
		}
		return $tmp;
	}

	/** Make a square JPEG of a picture. Returns its address. */
	private static function save( $file, $crop ) {
		$bytes = (int) @filesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$img   = $bytes && $bytes <= self::MAX_BYTES ? @getimagesize( $file ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $img || ! in_array( $img[2], array( IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP ), true ) || $img[0] < 80 || $img[1] < 80 || $img[0] * $img[1] > 40000000 ) {
			return self::err( 'bcp_photo', 'That isn’t a photo we can use. Choose a JPEG, PNG or WebP of at least 80 by 80 pixels.' );
		}
		wp_raise_memory_limit( 'image' );
		$ed = wp_get_image_editor( $file );
		if ( is_wp_error( $ed ) ) {
			return self::err( 'bcp_photo', 'The server couldn’t read this photo.' );
		}
		$ed->maybe_exif_rotate();
		$s = $ed->get_size();
		$w = $s['width'];
		$h = $s['height'];
		$n = min( $w, $h );
		$x = (int) ( ( $w - $n ) / 2 );
		$y = (int) ( ( $h - $n ) / 4 ); // faces are above the middle of a tall photo
		$p = array_map( 'floatval', explode( ',', $crop ) );
		if ( 3 === count( $p ) && $p[0] >= 0 && $p[1] >= 0 && $p[2] > 0.02 ) {
			$x = min( (int) ( $p[0] * $w ), $w - 80 );
			$y = min( (int) ( $p[1] * $h ), $h - 80 );
			$n = min( max( 80, (int) ( $p[2] * $w ) ), $w - $x, $h - $y );
		}
		$to  = min( self::SIZE, $n );
		$cut = $ed->crop( $x, $y, $n, $n, $to, $to );
		if ( is_wp_error( $cut ) ) {
			return self::err( 'bcp_photo', 'The server couldn’t read this photo.' );
		}
		$up  = wp_upload_dir( null, false );
		$dir = trailingslashit( $up['basedir'] ) . 'bcp-leaders';
		if ( ! wp_mkdir_p( $dir ) ) {
			return self::err( 'bcp_store', 'The photo couldn’t be saved on the server.', 500 );
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" );
		}
		$ed->set_quality( 85 );
		$out = $ed->save( $dir . '/' . strtolower( wp_generate_password( 24, false ) ) . '.jpg', 'image/jpeg' );
		if ( is_wp_error( $out ) ) {
			return self::err( 'bcp_store', 'The photo couldn’t be saved on the server.', 500 );
		}
		return trailingslashit( $up['baseurl'] ) . 'bcp-leaders/' . $out['file'];
	}

	/** The pages as people who aren't signed in get them: without contact details marked as not public, or participants' ids. */
	public static function for_public( $orgs ) {
		foreach ( $orgs as $code => $o ) {
			if ( ! is_array( $o ) || empty( $o['sections'] ) || ! is_array( $o['sections'] ) ) {
				continue;
			}
			foreach ( $o['sections'] as $i => $s ) {
				foreach ( (array) ( isset( $s['people'] ) ? $s['people'] : array() ) as $k => $p ) {
					unset( $p['memberId'] );
					if ( isset( $p['publicContact'] ) && false === $p['publicContact'] && ( ! empty( $p['email'] ) || ! empty( $p['phone'] ) ) ) {
						$p['email']         = '';
						$p['phone']         = '';
						$p['contactHidden'] = true;
					}
					$orgs[ $code ]['sections'][ $i ]['people'][ $k ] = $p;
				}
			}
		}
		return $orgs;
	}
}
