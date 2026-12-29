<?php
/**
 * Photos live in two folders in uploads: "photos" (on a profile that is shown, anyone may see them) and "private"
 * (sent in and not approved yet, taken off a profile, or on a hidden profile; only managers may see them).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCHOF_Photos {

	const MAX   = 10485760;
	const SIDE  = 1600;
	const TYPES = array( IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp' );

	private static function base( $key ) {
		$u = wp_upload_dir( null, false );
		return trailingslashit( $u[ $key ] ) . 'boxing-canada-hall-of-fame/';
	}

	private static function dir( $which ) {
		return self::base( 'basedir' ) . $which . '/';
	}

	private static function ready() {
		$p = self::dir( 'private' );
		if ( ! wp_mkdir_p( self::dir( 'photos' ) ) || ! wp_mkdir_p( $p ) ) {
			return false;
		}
		if ( ! file_exists( $p . '.htaccess' ) ) {
			file_put_contents( $p . '.htaccess', "Require all denied\n" ); // phpcs:ignore
			file_put_contents( $p . 'index.php', "<?php\n" ); // phpcs:ignore
		}
		return true;
	}

	/** The public address of a photo; for a manager who looks at a hidden profile, the address that only managers can open. */
	public static function url( $file ) {
		if ( BCHOF_Access::manages() && ! is_file( self::dir( 'photos' ) . $file ) ) {
			return BCHOF_Page::url( 'manage', array( 'photo' => $file ) );
		}
		$u = self::base( 'baseurl' ) . 'photos/' . rawurlencode( $file );
		return is_ssl() ? set_url_scheme( $u, 'https' ) : $u;
	}

	/** Copies a photo of the starting content. */
	public static function from_data( $file ) {
		$from = BCHOF_DIR . 'data/photos/' . $file;
		if ( preg_match( BCHOF_Member::PHOTO, $file ) && is_file( $from ) && self::ready() && ! is_file( self::dir( 'photos' ) . $file ) ) {
			copy( $from, self::dir( 'photos' ) . $file );
		}
	}

	/** Keeps an uploaded picture in "private": saved again at a sensible size, without hidden details such as where it was taken. */
	public static function take( $file ) {
		if ( ! is_array( $file ) || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error( 'photo', 'The picture did not arrive. It may be too large for this website.', array( 'status' => 400 ) );
		}
		return self::keep( $file['tmp_name'] );
	}

	/** The same for a picture inside a file with suggestions, written as base64. */
	public static function from_text( $data ) {
		$raw = is_string( $data ) && strlen( $data ) <= self::MAX * 4 / 3 + 4 ? base64_decode( $data, true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$tmp = $raw ? tempnam( get_temp_dir(), 'bchof' ) : '';
		if ( ! $tmp || strlen( $raw ) !== file_put_contents( $tmp, $raw ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( $tmp ) {
				wp_delete_file( $tmp );
			}
			return new WP_Error( 'photo', 'The picture could not be read.', array( 'status' => 400 ) );
		}
		$name = self::keep( $tmp );
		wp_delete_file( $tmp );
		return $name;
	}

	private static function keep( $path ) {
		$no = function ( $text, $status ) {
			return new WP_Error( 'photo', $text, array( 'status' => $status ) );
		};
		$size = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $size || ! isset( self::TYPES[ $size[2] ] ) ) {
			return $no( 'Use a JPG, PNG or WebP picture.', 415 );
		}
		// a small file can hold an enormous picture that would use up the memory
		if ( filesize( $path ) > self::MAX || $size[0] * $size[1] > 60000000 ) {
			return $no( 'This picture is too large.', 413 );
		}
		if ( ! self::ready() ) {
			return $no( 'The website could not save the picture.', 500 );
		}
		wp_raise_memory_limit( 'image' );
		$ext = self::TYPES[ $size[2] ];
		$ed  = wp_get_image_editor( $path, array( 'mime_type' => $size['mime'] ) );
		if ( is_wp_error( $ed ) ) {
			return $no( 'The website could not save the picture.', 500 );
		}
		if ( method_exists( $ed, 'maybe_exif_rotate' ) ) {
			$ed->maybe_exif_rotate();
		}
		$now = $ed->get_size();
		if ( max( $now['width'], $now['height'] ) > self::SIDE ) {
			$ed->resize( self::SIDE, self::SIDE );
		}
		$ed->set_quality( 86 );
		add_filter( 'image_strip_meta', '__return_true', 99 );
		$name  = bin2hex( random_bytes( 16 ) ) . '.' . $ext;
		$saved = $ed->save( self::dir( 'private' ) . $name, $size['mime'] );
		remove_filter( 'image_strip_meta', '__return_true', 99 );
		if ( is_wp_error( $saved ) || ! is_file( self::dir( 'private' ) . $name ) ) {
			return $no( 'The website could not save the picture.', 500 );
		}
		return $name;
	}

	public static function exists( $file ) {
		return is_string( $file ) && preg_match( BCHOF_Member::PHOTO, $file ) && ( is_file( self::dir( 'private' ) . $file ) || is_file( self::dir( 'photos' ) . $file ) );
	}

	private static function move( $file, $from, $to ) {
		if ( preg_match( BCHOF_Member::PHOTO, $file ) && is_file( self::dir( $from ) . $file ) && self::ready() ) {
			rename( self::dir( $from ) . $file, self::dir( $to ) . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/** After a profile was saved: only the photos of a shown profile are public. */
	public static function arrange( $old, $new ) {
		$public = 'shown' === $new['status'] ? array_column( $new['doc']['photos'], 'file' ) : array();
		foreach ( $public as $f ) {
			self::move( $f, 'private', 'photos' );
		}
		$before = array_merge( $old ? array_column( $old['doc']['photos'], 'file' ) : array(), array_column( $new['doc']['photos'], 'file' ) );
		foreach ( array_diff( $before, $public ) as $f ) {
			self::move( $f, 'photos', 'private' );
		}
	}

	public static function delete( $files ) {
		foreach ( $files as $f ) {
			if ( is_string( $f ) && preg_match( BCHOF_Member::PHOTO, $f ) ) {
				foreach ( array( 'private', 'photos' ) as $d ) {
					if ( is_file( self::dir( $d ) . $f ) ) {
						wp_delete_file( self::dir( $d ) . $f );
					}
				}
			}
		}
	}

	/** Sends a photo to a manager, wherever it is kept. */
	public static function serve( $file ) {
		$path = self::exists( $file ) ? ( is_file( self::dir( 'private' ) . $file ) ? self::dir( 'private' ) : self::dir( 'photos' ) ) . $file : '';
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		if ( ! $path ) {
			status_header( 404 );
			exit;
		}
		$ext = pathinfo( $path, PATHINFO_EXTENSION );
		status_header( 200 );
		header( 'Content-Type: image/' . ( 'jpg' === $ext ? 'jpeg' : $ext ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'Cache-Control: private, max-age=3600' );
		readfile( $path ); // phpcs:ignore
		exit;
	}
}
