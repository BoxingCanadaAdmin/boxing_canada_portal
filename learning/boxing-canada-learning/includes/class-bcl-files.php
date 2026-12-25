<?php
/**
 * Slide pictures. They are kept in the uploads folder under names nobody can guess, and are only handed out
 * (at /learning/?slide=course/name) to people who may open the course.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCL_Files {

	const MAX_BYTES   = 8388608;     // one slide's picture
	const MAX_DECK    = 157286400;   // a presentation fetched from Google

	private static function dir( $course_id ) {
		$u = wp_upload_dir( null, false );
		return trailingslashit( $u['basedir'] ) . 'boxing-canada-learning/' . (int) $course_id . '/';
	}

	/** Keep an uploaded picture; returns its name or WP_Error. */
	public static function keep( $course_id, $file ) {
		if ( ! is_array( $file ) || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error( 'upload', 'The picture did not arrive. Try again.', array( 'status' => 400 ) );
		}
		if ( filesize( $file['tmp_name'] ) > self::MAX_BYTES ) {
			return new WP_Error( 'large', 'This slide’s picture is too large.', array( 'status' => 413 ) );
		}
		$info = @getimagesize( $file['tmp_name'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$ext  = $info ? ( array( IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png' )[ $info[2] ] ?? '' ) : '';
		if ( ! $ext ) {
			return new WP_Error( 'type', 'Slides must be pictures.', array( 'status' => 415 ) );
		}
		$dir = self::dir( $course_id );
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'disk', 'The website could not save the picture.', array( 'status' => 500 ) );
		}
		$top = dirname( $dir );
		if ( ! file_exists( $top . '/.htaccess' ) ) {
			file_put_contents( $top . '/.htaccess', "Require all denied\n" ); // phpcs:ignore
			file_put_contents( $top . '/index.php', "<?php\n" ); // phpcs:ignore
		}
		$name = bin2hex( random_bytes( 16 ) ) . '.' . $ext;
		if ( ! move_uploaded_file( $file['tmp_name'], $dir . $name ) ) {
			return new WP_Error( 'disk', 'The website could not save the picture.', array( 'status' => 500 ) );
		}
		return $name;
	}

	/** Hand out one picture and stop. */
	public static function serve( $ref ) {
		$p      = explode( '/', (string) $ref );
		$name   = BCL_Course::file_name( $p[1] ?? '' );
		$course = $name && is_user_logged_in() ? BCL_DB::course( (int) $p[0] ) : null;
		$path   = $course ? self::dir( $course->id ) . $name : '';
		if ( ! $course || ! BCL_Access::opens( $course ) || ! is_file( $path ) ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}
		status_header( 200 );
		header( 'Content-Type: ' . ( 'png' === substr( $name, -3 ) ? 'image/png' : 'image/jpeg' ) );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'Cache-Control: private, max-age=604800, immutable' );
		header( 'X-Content-Type-Options: nosniff' );
		header_remove( 'Expires' );
		header_remove( 'Pragma' );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		readfile( $path ); // phpcs:ignore
		exit;
	}

	public static function remove_course( $course_id ) {
		$dir = self::dir( $course_id );
		foreach ( is_dir( $dir ) ? (array) scandir( $dir ) : array() as $f ) {
			if ( BCL_Course::file_name( $f ) ) {
				wp_delete_file( $dir . $f );
			}
		}
		if ( is_dir( $dir ) ) {
			@rmdir( $dir ); // phpcs:ignore
		}
	}

	/** The id in a Google Slides link, or ''. (Links from "Publish to web" have another kind of id and can't be fetched.) */
	public static function google_id( $url ) {
		return preg_match( '~^https://docs\.google\.com/(?:a/[^/]+/)?presentation/(?:u/\d+/)?d/([\w-]{20,})~', trim( (string) $url ), $m ) && 'e' !== $m[1] ? $m[1] : '';
	}

	/** Fetch a Google Slides presentation as PDF (its pictures) or PowerPoint (its notes) and pass it to the browser. */
	public static function google( $url, $as ) {
		$id = self::google_id( $url );
		if ( ! $id ) {
			return new WP_Error( 'link', 'This is not a Google Slides link. Copy it from the address bar of the presentation.', array( 'status' => 400 ) );
		}
		$as   = 'pptx' === $as ? 'pptx' : 'pdf';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$tmp  = wp_tempnam( 'bcl-google' );
		$res  = wp_safe_remote_get( 'https://docs.google.com/presentation/d/' . $id . '/export/' . $as, array( 'timeout' => 90, 'redirection' => 5, 'stream' => true, 'filename' => $tmp, 'limit_response_size' => self::MAX_DECK ) );
		$head = is_wp_error( $res ) ? '' : (string) file_get_contents( $tmp, false, null, 0, 4 ); // phpcs:ignore
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) || ! in_array( $head, array( '%PDF', "PK\x03\x04" ), true ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'google', 'Google did not hand over the presentation. In Google Slides, choose Share, set General access to “Anyone with the link”, and try again.', array( 'status' => 502 ) );
		}
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		readfile( $tmp ); // phpcs:ignore
		wp_delete_file( $tmp );
		exit;
	}
}
