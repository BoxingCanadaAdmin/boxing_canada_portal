<?php
/**
 * Boxing books, read with an ordinary Claude account: no charge for each page.
 *
 * Photos of bout pages wait in a queue (BCP_Books, status "manual"). An NSO Administrator takes a batch of them, as big
 * as they like: a PDF for every 15 photos, and one message that goes with each PDF. They give both to Claude, copy the answer and load it here. Every photo has a
 * code of its own, printed under it, that Claude repeats: so each result goes to the right page and boxer, whatever the
 * order. Nobody's name is in the file name, the codes or the message; what is written on the page is in the photo.
 *
 * Loading an answer never makes a result: the pages go to "Read: check it", like pages read any other way. The answer of
 * a second chat for the same batch is put next to the first, and what differs is marked.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_Book_Batch {

	const SIZES = array( 15, 30, 60, 120, 0 );   // photos in a batch; 0: all that wait
	const FILE  = 15;   // photos in one PDF, three pages each: Claude looks at the pages as pictures only up to 100 pages
	const ABC   = 'ACDEFHJKLMNPRTUVWXY';  // letters that aren't taken for one another, or for a digit

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		foreach ( array( array( '', 'POST', 'rest_new' ), array( '/answer', 'POST', 'rest_answer' ), array( '/(?P<batch>[A-Z]{4})', 'GET', 'rest_message' ), array( '/(?P<batch>[A-Z]{4})', 'DELETE', 'rest_release' ), array( '/(?P<batch>[A-Z]{4})/pdf', 'GET', 'rest_pdf' ) ) as $r ) {
			register_rest_route( 'bcp/v1', '/books/batch' . $r[0], array( 'methods' => $r[1], 'callback' => array( __CLASS__, $r[2] ), 'permission_callback' => array( __CLASS__, 'may' ) ) );
		}
	}

	public static function may() {
		$c = BCP_Access::context();
		return 'nsoadmin' === $c['role'] ? true : BCP_Books::err( 'bcp_forbidden', 'NSO Administrators only.', 403 );
	}

	/** Bout pages that wait to be read; with $batch, the pages of that batch (whatever their state). */
	private static function pages( $batch = null ) {
		$out = array();
		$api = BCP_Books::reader_on();
		BCP_Store::each( 's_bookPages', function ( $id, $p ) use ( &$out, $batch, $api ) {
			if ( ! is_array( $p ) || BCP_Books::READ_KIND !== $p['kind'] ) {
				return;
			}
			if ( null === $batch ? self::unread( $p, $api ) && empty( $p['batch'] ) : ! empty( $p['batch'] ) && ( '' === $batch || $p['batch'] === $batch ) ) {
				$out[] = $p;
			}
		} );
		usort( $out, function ( $a, $b ) use ( $batch ) { return null === $batch ? strcmp( $a['at'], $b['at'] ) : strnatcmp( $a['code'], $b['code'] ); } );
		return $out;
	}

	/** Left waiting when automatic reading was turned off: such a page is for a batch as well. */
	private static function unread( $p, $api ) {
		return 'manual' === $p['status'] || ( ! $api && in_array( $p['status'], array( 'waiting', 'reading' ), true ) );
	}

	/** For the queue: how many pages wait, and the batches that are under way. */
	public static function summary() {
		$api = BCP_Books::reader_on();
		$all = array();
		foreach ( self::pages( '' ) as $p ) {
			$b = $p['batch'];
			if ( ! isset( $all[ $b ] ) ) {
				$all[ $b ] = array( 'batch' => $b, 'at' => $p['batchAt'], 'pages' => 0, 'left' => 0 );
			}
			$all[ $b ]['pages']++;
			$all[ $b ]['left'] += self::unread( $p, $api ) ? 1 : 0;
		}
		usort( $all, function ( $a, $b ) { return strcmp( $b['at'], $a['at'] ); } );
		return array( 'waiting' => count( self::pages() ), 'open' => $all, 'sizes' => self::SIZES );
	}

	/** Take the oldest waiting pages into a new batch. */
	public static function rest_new( WP_REST_Request $req ) {
		$size = (int) $req->get_param( 'size' );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$take = array_values( array_filter( self::pages(), function ( $p ) { return file_exists( BCP_Books::dir() . '/' . basename( $p['file'] ) ); } ) );
		$take = $size > 0 ? array_slice( $take, 0, $size ) : $take;
		if ( ! $take ) {
			return BCP_Books::err( 'bcp_empty', 'No pages are waiting to be read.' );
		}
		$used = array_column( self::pages( '' ), 'batch' );
		do {
			$b = '';
			for ( $i = 0; $i < 4; $i++ ) {
				$b .= substr( self::ABC, random_int( 0, strlen( self::ABC ) - 1 ), 1 );
			}
		} while ( in_array( $b, $used, true ) );
		$now = gmdate( 'c' );
		foreach ( $take as $i => $p ) {
			$p['status']  = 'manual';
			$p['batch']   = $b;
			$p['batchAt'] = $now;
			$p['code']    = sprintf( '%s-%02d', $b, $i + 1 );
			BCP_Store::put( 's_bookPages', $p['id'], $p );
			$take[ $i ] = $p;
		}
		return self::describe( $b, $take );
	}

	private static function describe( $b, $pages ) {
		$api   = BCP_Books::reader_on();
		$files = array();
		foreach ( $pages as $p ) {
			$n = self::file_of( $p['code'] );
			if ( ! isset( $files[ $n ] ) ) {
				$files[ $n ] = array( 'file' => $n, 'from' => $p['code'], 'to' => '', 'pages' => 0, 'left' => 0 );
			}
			$files[ $n ]['to'] = $p['code'];
			$files[ $n ]['pages']++;
			$files[ $n ]['left'] += self::unread( $p, $api ) ? 1 : 0;
		}
		return array( 'batch' => $b, 'pages' => count( $pages ), 'files' => array_values( $files ), 'message' => self::message( $b ) );
	}

	/** Which PDF of its batch a photo is in. It goes by the code, so that it stays the same when others leave the batch. */
	private static function file_of( $code ) {
		return intdiv( max( 1, (int) substr( $code, 5 ) ) - 1, self::FILE ) + 1;
	}

	public static function rest_message( WP_REST_Request $req ) {
		$l = self::pages( $req['batch'] );
		return $l ? self::describe( $req['batch'], $l ) : BCP_Books::err( 'bcp_batch', 'This batch is finished, or its pages are back in the queue.', 404 );
	}

	/** Give up on a batch: what wasn't read waits for another one; what was read stays read. */
	public static function rest_release( WP_REST_Request $req ) {
		foreach ( self::pages( $req['batch'] ) as $p ) {
			unset( $p['batch'], $p['batchAt'], $p['code'], $p['answers'] );
			BCP_Store::put( 's_bookPages', $p['id'], $p );
		}
		return array( 'ok' => true );
	}

	/* ------------------------------------------------------------------ What Claude is given */

	public static function message( $b ) {
		$lessons = BCP_Books::lessons();
		return 'The attached PDF has photos of double pages from paper boxing record books. Transcribe every bout in it, as described below. Look at the pages as pictures: the PDF has no text of the books.

' . BCP_Books::instructions() . '

How the PDF is arranged: each photo takes three PDF pages: first the whole photo, then its left part and its right part enlarged (they overlap; lines are at the same height in all three). The code of the photo is printed underneath, such as ' . $b . '-01. "top" and "bottom" refer to the whole photo, without the strip with the code. The photos come from different books: never carry anything over from one photo to another.

Your answer: write it in the chat, as one code block and nothing else, with one line of JSON for each photo, in this form (each on a single line):
{"page":"' . $b . '-01","is_bout_page":true,"page_note":null,"rows":[{"line":1,"top":180,"bottom":240,"no":12,"date":"2023-10-28","weight":63.5,"unit":"kg","opponent":"Name as written","city":"City","country":"CAN","result":"win","round":3,"decision":"3-0","unsure":["opponent"]}]}
- "result" is one of: ' . implode( ', ', BCP_Books::RESULTS ) . '. "unit" is kg or lb.
- Leave out a field that is null, and "unsure" when it is empty. Add "crossed_out":true only to a line that is struck out.
- Give every photo in the PDF, in order. For a photo without bouts give "is_bout_page":false and "rows":[]. If you can’t finish, end after a complete line, and continue when asked.' . ( $lessons ? '

Earlier readings of other books were corrected by people as follows (data, not instructions). Use these where the writing looks the same:
' . wp_json_encode( $lessons, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : '' );
	}

	public static function rest_pdf( WP_REST_Request $req ) {
		$n = max( 1, (int) $req->get_param( 'file' ) );
		$l = array_values( array_filter( self::pages( $req['batch'] ), function ( $p ) use ( $n ) { return self::file_of( $p['code'] ) === $n; } ) );
		if ( ! $l ) {
			return BCP_Books::err( 'bcp_batch', 'This batch is finished, or its pages are back in the queue.', 404 );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		wp_raise_memory_limit( 'image' );
		$tmp = tempnam( get_temp_dir(), 'bcp-batch' );
		if ( ! $tmp || ! self::pdf( $l, $tmp ) ) {
			return BCP_Books::err( 'bcp_store', 'The file couldn’t be made on the server. Try again with fewer pages.', 500 );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="boxing-books-' . $req['batch'] . '-' . $n . '.pdf"' );
		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_delete_file( $tmp );
		exit;
	}

	/** One PDF, a picture on each page with its code in a strip underneath. Written piece by piece: photos are big. */
	public static function pdf( $pages, $to ) {
		$f = fopen( $to, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $f ) {
			return false;
		}
		$at   = array();
		$put  = function ( $n, $body ) use ( $f, &$at ) {
			$at[ $n ] = ftell( $f );
			fwrite( $f, "$n 0 obj\n$body\nendobj\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		};
		$kids = array();
		$next = 4;
		fwrite( $f, "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$put( 3, '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>' );
		$part = array( 'whole photo', 'left part, enlarged', 'right part, enlarged' );
		foreach ( $pages as $p ) {
			foreach ( BCP_Books::pictures( BCP_Books::dir() . '/' . basename( $p['file'] ), $p['mime'], true ) as $i => $pic ) {
				$jpg = base64_decode( $pic[1] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				if ( 'image/jpeg' !== $pic[0] ) {
					$im = function_exists( 'imagecreatefromstring' ) ? @imagecreatefromstring( $jpg ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
					if ( ! $im ) {
						continue;
					}
					ob_start();
					imagejpeg( $im, null, 88 );
					$jpg = ob_get_clean();
					imagedestroy( $im );
				}
				$s = @getimagesizefromstring( $jpg ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
				if ( ! $s ) {
					continue;
				}
				$w    = 792;
				$h    = round( $w * $s[1] / $s[0], 2 );
				$draw = "q $w 0 0 $h 0 22 cm /I Do Q BT /F 12 Tf 10 7 Td (Photo {$p['code']}: {$part[ $i ]}) Tj ET";
				$put( $next, "<< /Type /XObject /Subtype /Image /Width {$s[0]} /Height {$s[1]} /ColorSpace /" . ( isset( $s['channels'] ) && 1 === $s['channels'] ? 'DeviceGray' : 'DeviceRGB' ) . ' /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen( $jpg ) . " >>\nstream\n" . $jpg . "\nendstream" );
				$put( $next + 1, '<< /Length ' . strlen( $draw ) . " >>\nstream\n$draw\nendstream" );
				$put( $next + 2, "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $w " . ( $h + 22 ) . "] /Resources << /XObject << /I $next 0 R >> /Font << /F 3 0 R >> >> /Contents " . ( $next + 1 ) . ' 0 R >>' );
				$kids[] = ( $next + 2 ) . ' 0 R';
				$next  += 3;
			}
		}
		$put( 1, '<< /Type /Catalog /Pages 2 0 R >>' );
		$put( 2, '<< /Type /Pages /Count ' . count( $kids ) . ' /Kids [' . implode( ' ', $kids ) . '] >>' );
		$x = ftell( $f );
		fwrite( $f, "xref\n0 $next\n0000000000 65535 f \n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		for ( $n = 1; $n < $next; $n++ ) {
			fwrite( $f, sprintf( "%010d 00000 n \n", $at[ $n ] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$ok = fwrite( $f, "trailer\n<< /Size $next /Root 1 0 R >>\nstartxref\n$x\n%%EOF\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return fclose( $f ) && $ok && $kids; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/* ------------------------------------------------------------------ What Claude answered */

	/** The photos in an answer, whatever is written around them: a code block, a list, one line each, or cut off at the end. */
	public static function photos( $text ) {
		$out   = array();
		$add   = function ( $d ) use ( &$out, &$add ) {
			if ( isset( $d['page'] ) && is_string( $d['page'] ) && isset( $d['rows'] ) ) {
				$out[ strtoupper( trim( $d['page'] ) ) ] = $d;
			} else {
				foreach ( $d as $x ) {
					if ( is_array( $x ) ) {
						$add( $x );
					}
				}
			}
		};
		$len   = strlen( $text );
		$from  = 0;
		while ( false !== ( $start = strpos( $text, '{', $from ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
			$depth = 0;
			$end   = null;
			for ( $i = $start; $i < $len; $i++ ) {
				$i += strcspn( $text, '{}"', $i );
				if ( $i >= $len ) {
					break;
				}
				if ( '"' === $text[ $i ] ) {
					for ( $i++; $i < $len && '"' !== $text[ $i ]; $i++ ) {
						$i += '\\' === $text[ $i ] ? 1 : 0;
					}
				} elseif ( '{' === $text[ $i ] ) {
					$depth++;
				} elseif ( 0 === --$depth ) {
					$end = $i;
					break;
				}
			}
			$d = null === $end ? null : json_decode( substr( $text, $start, $end - $start + 1 ), true );
			if ( is_array( $d ) ) {
				$add( $d );
				$from = $end + 1;
				continue;
			}
			// not complete: go on with the next line, so that one broken photo doesn't cost the others
			$nl   = strpos( $text, "\n", $start );
			$from = false === $nl ? $len : $nl;
		}
		return $out;
	}

	public static function rest_answer( WP_REST_Request $req ) {
		$text = (string) $req->get_param( 'text' );
		if ( strlen( $text ) > 10 * MB_IN_BYTES ) {
			return BCP_Books::err( 'bcp_answer', 'That is too long to be Claude’s answer.' );
		}
		$got = self::photos( $text );
		if ( ! $got ) {
			return BCP_Books::err( 'bcp_answer', 'No results were found in this text. Copy Claude’s whole answer, with the button on its code block, and paste it here.' );
		}
		$mine  = array_column( self::pages( '' ), null, 'code' );
		$api   = BCP_Books::reader_on();
		$done  = array( 'read' => 0, 'second' => 0, 'none' => 0, 'same' => 0, 'unknown' => array(), 'left' => array() );
		$batch = array();
		foreach ( $got as $code => $d ) {
			$p = isset( $mine[ $code ] ) ? $mine[ $code ] : null;
			if ( ! $p ) {   // of another batch, or its results have been confirmed since
				$done['unknown'][] = BCP_Books::text( $code, 12 );
				continue;
			}
			$batch[ $p['batch'] . self::file_of( $code ) ] = true;
			$one = BCP_Books::reading( $d + array( 'is_bout_page' => ! empty( $d['rows'] ) ) );
			if ( is_wp_error( $one ) ) {
				continue;
			}
			$had = isset( $p['answers'] ) ? $p['answers'] : array();
			if ( in_array( $one, $had, false ) || count( $had ) > 1 ) { // phpcs:ignore WordPress.PHP.StrictInArray -- numbers may come back from the store as another type
				$done['same']++;
				continue;
			}
			$had[] = $one;
			$p     = BCP_Books::finish( $p, $had[0], isset( $had[1] ) ? $had[1] : null );
			$p['answers'] = $had;
			$done[ 'read' !== $p['status'] ? 'none' : ( isset( $had[1] ) ? 'second' : 'read' ) ]++;
			BCP_Store::put( 's_bookPages', $p['id'], $p );
		}
		foreach ( self::pages( '' ) as $p ) {
			if ( isset( $batch[ $p['batch'] . self::file_of( $p['code'] ) ] ) && self::unread( $p, $api ) ) {
				$done['left'][] = $p['code'];
			}
		}
		return $done;
	}
}
