<?php
/**
 * Files: pictures shown in a form (anyone may see them), and files people send with their answers (staff only).
 * They are kept in the uploads folder under names nobody can guess, and handed out at /feedback/?pic= and ?sent=.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCFB_Files {

	const MAX_PICTURE = 8388608;
	const MAX_SENT    = 26214400;

	private static function dir( $form_id ) {
		$u   = wp_upload_dir( null, false );
		$top = trailingslashit( $u['basedir'] ) . 'boxing-canada-feedback/';
		return $form_id ? $top . (int) $form_id . '/' : $top;
	}

	private static function keep( $form_id, $file, $exts, $max, $sorry ) {
		$no = function ( $text, $status ) {
			return new WP_Error( 'upload', $text, array( 'status' => $status ) );
		};
		if ( ! is_array( $file ) || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return $no( 'The file did not arrive. It may be too large for this website.', 400 );
		}
		$ext = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
		if ( ! isset( $exts[ $ext ] ) ) {
			return $no( $sorry, 415 );
		}
		if ( filesize( $file['tmp_name'] ) > $max ) {
			return $no( 'This file is too large.', 413 );
		}
		// a picture has to be one: these are shown to everyone
		if ( 'pictures' === $form_id && ! @getimagesize( $file['tmp_name'] ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return $no( $sorry, 415 );
		}
		$dir = 'pictures' === $form_id ? self::dir( 0 ) . 'pictures/' : self::dir( $form_id );
		$top = self::dir( 0 );
		if ( ! wp_mkdir_p( $dir ) ) {
			return $no( 'The website could not save the file.', 500 );
		}
		if ( ! file_exists( $top . '.htaccess' ) ) {
			file_put_contents( $top . '.htaccess', "Require all denied\n" ); // phpcs:ignore
			file_put_contents( $top . 'index.php', "<?php\n" ); // phpcs:ignore
		}
		$name = BCFB_DB::token( 16 ) . '.' . ( 'jpeg' === $ext ? 'jpg' : $ext );
		return move_uploaded_file( $file['tmp_name'], $dir . $name ) ? $name : $no( 'The website could not save the file.', 500 );
	}

	/** A picture for a form. */
	public static function picture( $file ) {
		return self::keep( 'pictures', $file, array( 'jpg' => 1, 'jpeg' => 1, 'png' => 1, 'webp' => 1, 'gif' => 1 ), self::MAX_PICTURE, 'Use a JPG, PNG, WebP or GIF picture.' );
	}

	/** A file someone sends with their answer to $item. */
	public static function sent( $form_id, $item, $file ) {
		$exts = array();
		foreach ( $item['types'] ? $item['types'] : array_keys( BCFB_Form::FILES ) as $t ) {
			$exts += BCFB_Form::FILES[ $t ];
		}
		return self::keep( $form_id, $file, $exts, self::MAX_SENT, 'This kind of file can’t be sent here.' );
	}

	public static function exists( $form_id, $name ) {
		return is_file( self::dir( $form_id ) . $name );
	}

	/** Removes files of deleted answers, and files whose answer was never sent (older than two days). */
	public static function tidy( $form_id ) {
		global $wpdb;
		$dir  = self::dir( $form_id );
		$list = $form_id && is_dir( $dir ) ? (array) glob( $dir . '*' ) : array();
		foreach ( $list as $path ) {
			$n = basename( $path );
			if ( is_file( $path ) && filemtime( $path ) < time() - 2 * DAY_IN_SECONDS && ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . BCFB_DB::t( 'responses' ) . ' WHERE form_id = %d AND answers LIKE %s LIMIT 1', $form_id, '%' . $wpdb->esc_like( $n ) . '%' ) ) ) { // phpcs:ignore
				wp_delete_file( $path );
			}
		}
	}

	/** Deletes files sent with an answer. */
	public static function remove( $form_id, $answers ) {
		foreach ( $answers as $v ) {
			foreach ( is_array( $v ) ? $v : array() as $f ) {
				if ( is_array( $f ) && isset( $f['file'] ) && preg_match( '/^[a-f0-9]{32}\.[a-z0-9]{2,4}$/', $f['file'] ) ) {
					wp_delete_file( self::dir( $form_id ) . $f['file'] );
				}
			}
		}
	}

	private static function out( $path, $type, $inline ) {
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		status_header( 200 );   // WordPress found no page of its own at this address
		header( 'Content-Type: ' . $type );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Security-Policy: default-src \'none\'' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'Cache-Control: ' . ( $inline ? 'public, max-age=31536000, immutable' : 'private, no-store' ) );
		if ( ! $inline ) {
			header( 'Content-Disposition: attachment; filename="' . basename( $path ) . '"' );
		}
		readfile( $path ); // phpcs:ignore
		exit;
	}

	public static function serve_picture( $name ) {
		$type = array( 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif' );
		if ( preg_match( '/^[a-f0-9]{32}\.(jpg|png|webp|gif)$/', (string) $name, $m ) && is_file( self::dir( 0 ) . 'pictures/' . $name ) ) {
			self::out( self::dir( 0 ) . 'pictures/' . $name, $type[ $m[1] ], true );
		}
		status_header( 404 );
		exit;
	}

	/** "form/name", for people who may see the form's results. */
	public static function serve_sent( $ref ) {
		$p    = explode( '/', (string) $ref );
		$form = is_user_logged_in() ? BCFB_DB::form( (int) $p[0] ) : null;
		if ( $form && BCFB_Access::reads( $form ) && preg_match( '/^[a-f0-9]{32}\.[a-z0-9]{2,4}$/', $p[1] ?? '' ) && self::exists( $form->id, $p[1] ) ) {
			self::out( self::dir( $form->id ) . $p[1], 'application/octet-stream', false );
		}
		status_header( 404 );
		exit;
	}
}
