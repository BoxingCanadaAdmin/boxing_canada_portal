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
		self::protect( $dir );
		$name = bin2hex( random_bytes( 16 ) ) . '.' . $ext;
		if ( ! move_uploaded_file( $file['tmp_name'], $dir . $name ) ) {
			return new WP_Error( 'disk', 'The website could not save the picture.', array( 'status' => 500 ) );
		}
		return $name;
	}

	/**
	 * Keep the PowerPoint a slide set was made from, so French slides can be drawn from it later. It comes in pieces,
	 * because websites limit the size of one upload.
	 *
	 * @return array|WP_Error { id: to send with the next piece, or file: its name once complete }
	 */
	public static function deck( $course_id, $id, $at, $bytes, $last ) {
		if ( ! $at && '' === $id && "PK\x03\x04" !== substr( $bytes, 0, 4 ) ) {
			return new WP_Error( 'deck', 'The website could not keep the PowerPoint.', array( 'status' => 400 ) );
		}
		return self::pieces( $course_id, $id, $at, $bytes, $last, '', 'pptx', 'The website could not keep the PowerPoint.' );
	}

	/** Keep a file attached to the course; it comes in pieces too. $name is what it was called on the author's computer. */
	public static function attach( $course_id, $id, $at, $bytes, $last, $name ) {
		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! isset( BCL_Course::ATTACH[ $ext ] ) ) {
			return new WP_Error( 'type', 'This kind of file can’t be attached. Use a PDF, an Office file, a picture, a sound, a video or a ZIP.', array( 'status' => 415 ) );
		}
		return self::pieces( $course_id, $id, $at, $bytes, $last, 'f', $ext, 'The website could not keep this file. It can be up to 150 MB.' );
	}

	private static function pieces( $course_id, $id, $at, $bytes, $last, $prefix, $ext, $sorry ) {
		$dir = self::dir( $course_id );
		if ( ! $at && '' === $id ) {
			$id = bin2hex( random_bytes( 16 ) );
			if ( ! wp_mkdir_p( $dir ) ) {
				return new WP_Error( 'disk', $sorry, array( 'status' => 500 ) );
			}
			self::protect( $dir );
		}
		if ( $last && preg_match( '/^[a-f0-9]{32}$/', $id ) && is_file( $dir . $prefix . $id . '.' . $ext ) ) {
			return array( 'file' => $prefix . $id . '.' . $ext );   // the last piece came twice
		}
		$part = $dir . $id . '.part';
		$have = $at && is_file( $part ) ? filesize( $part ) : 0;
		$len  = strlen( $bytes );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $id ) || ! $len || $at + $len > self::MAX_DECK || ( $have !== $at && $have !== $at + $len ) ) {
			return new WP_Error( 'piece', $sorry, array( 'status' => 400 ) );
		}
		// a piece sent twice (the answer got lost) is not added twice
		if ( $have === $at && file_put_contents( $part, $bytes, FILE_APPEND | LOCK_EX ) !== $len ) { // phpcs:ignore
			return new WP_Error( 'disk', $sorry, array( 'status' => 500 ) );
		}
		if ( ! $last ) {
			return array( 'id' => $id );
		}
		rename( $part, $dir . $prefix . $id . '.' . $ext ); // phpcs:ignore
		return array( 'file' => $prefix . $id . '.' . $ext );
	}

	/** The folder can't be read from outside where the web server listens to .htaccess; names are unguessable anyway. */
	private static function protect( $dir ) {
		$top = dirname( $dir );
		if ( ! file_exists( $top . '/.htaccess' ) ) {
			file_put_contents( $top . '/.htaccess', "Require all denied\n" ); // phpcs:ignore
			file_put_contents( $top . '/index.php', "<?php\n" ); // phpcs:ignore
		}
	}

	/** Hand out a file attached to a course ("course/name") and stop: from the published course, or the draft for managers. */
	public static function serve_attached( $ref ) {
		$p      = explode( '/', (string) $ref );
		$name   = BCL_Course::attached_name( $p[1] ?? '' );
		$course = $name && is_user_logged_in() ? BCL_DB::course( (int) $p[0] ) : null;
		$label  = '';
		$maps   = array();
		if ( $course && BCL_Access::reads( $course ) && $course->version ) {
			$maps[] = BCL_DB::map( $course, $course->version );
		}
		if ( $course && BCL_Access::manages() ) {
			$maps[] = BCL_DB::map( $course, 0 );
		}
		foreach ( $maps as $map ) {
			foreach ( BCL_Course::files( $map ) as $f ) {
				foreach ( array( '', '_fr' ) as $l ) {
					if ( $name === $f[ 'file' . $l ] ) {
						$label = $f[ 'name' . $l ] ? $f[ 'name' . $l ] : $name;
					}
				}
			}
		}
		$path = $label ? self::dir( $course->id ) . $name : '';
		if ( ! $path || ! is_file( $path ) ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}
		$type  = BCL_Course::ATTACH[ pathinfo( $name, PATHINFO_EXTENSION ) ];
		$show  = 'application/pdf' === $type || 0 === strpos( $type, 'image/' );   // the browser shows these itself; the rest is downloaded
		$plain = preg_replace( '/[^A-Za-z0-9._ -]/', '_', remove_accents( $label ) );
		status_header( 200 );
		header( 'Content-Type: ' . $type );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'Content-Disposition: ' . ( $show ? 'inline' : 'attachment' ) . '; filename="' . $plain . '"; filename*=UTF-8\'\'' . rawurlencode( $label ) );
		header( 'Cache-Control: private, max-age=600' );
		header( 'X-Content-Type-Options: nosniff' );
		header_remove( 'Expires' );
		header_remove( 'Pragma' );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		set_time_limit( 0 );
		readfile( $path ); // phpcs:ignore
		exit;
	}

	/** Hand out one picture (or, to managers, a PowerPoint) and stop. */
	public static function serve( $ref ) {
		$p      = explode( '/', (string) $ref );
		$deck   = BCL_Course::deck_name( $p[1] ?? '' );
		$name   = $deck ? $deck : BCL_Course::file_name( $p[1] ?? '' );
		$course = $name && is_user_logged_in() ? BCL_DB::course( (int) $p[0] ) : null;
		$path   = $course ? self::dir( $course->id ) . $name : '';
		if ( ! $course || ! ( $deck ? BCL_Access::manages() : BCL_Access::opens( $course ) ) || ! is_file( $path ) ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}
		status_header( 200 );
		header( 'Content-Type: ' . ( $deck ? 'application/octet-stream' : ( 'png' === substr( $name, -3 ) ? 'image/png' : 'image/jpeg' ) ) );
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
			if ( preg_match( '/^f?[a-f0-9]{32}\.[a-z0-9]{2,4}$/', $f ) ) {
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
