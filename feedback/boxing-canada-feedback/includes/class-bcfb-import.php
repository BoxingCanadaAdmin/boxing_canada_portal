<?php
/**
 * Brings in answers that were collected before, from a file made for it (docs/feedback.md, "Earlier answers").
 * The file: { bcfb_import: 1, forms: [ { template | settings, map, subjects: [ { key, en, fr } ], responses: [ { ref, about, at, lang, answers } ] } ] }
 *
 * The old questions are kept as a version of the form with a number below zero: they show in the results and graphs and are
 * never asked again. A question with the same id as one of the form's own adds up with it. Each answer has its own "ref", so
 * the same file can be brought in twice without counting anyone twice.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCFB_Import {

	const MAX = 5000;   // answers in one form of a file

	/** @return array|WP_Error { forms: [ { id, title, title_fr, added, before, bad } ] } */
	public static function run( $data ) {
		if ( ! is_array( $data ) || 1 !== ( $data['bcfb_import'] ?? 0 ) || empty( $data['forms'] ) || ! is_array( $data['forms'] ) ) {
			return new WP_Error( 'no', 'This is not a file with earlier answers.', array( 'status' => 400 ) );
		}
		$out = array();
		foreach ( array_slice( array_values( $data['forms'] ), 0, 50 ) as $x ) {
			$f = is_array( $x ) ? self::target( $x ) : null;
			if ( ! $f ) {
				return new WP_Error( 'no', 'This is not a file with earlier answers.', array( 'status' => 400 ) );
			}
			$out[] = array( 'id' => $f->id, 'title' => $f->settings['title'], 'title_fr' => $f->settings['title_fr'] ) + self::add( $f, $x );
		}
		return array( 'forms' => $out );
	}

	/** The form the answers go to. A starter form that was deleted is made again; a form of the file's own is made closed. */
	private static function target( $x ) {
		global $wpdb;
		$tpl  = BCFB_DB::templates()[ is_string( $x['template'] ?? null ) ? $x['template'] : '' ] ?? null;
		$s    = $tpl ? $tpl['settings'] : ( is_array( $x['settings'] ?? null ) ? $x['settings'] : array() );
		$name = BCFB_Form::text( $s['title'] ?? '', false, 190 );
		if ( '' === $name || empty( $x['map'] ) ) {
			return null;
		}
		$f = BCFB_DB::by_slug( trim( substr( sanitize_title( $name ), 0, 60 ), '-' ) );
		if ( $f ) {
			return $f;
		}
		$id = BCFB_DB::create( $tpl ? $tpl : array( 'settings' => array( 'title' => $name, 'title_fr' => BCFB_Form::text( $s['title_fr'] ?? '', false, 190 ), 'program' => in_array( $s['program'] ?? '', BCFB_DB::PROGRAMS, true ) ? $s['program'] : 'other' ), 'map' => $x['map'] ) );
		if ( ! $tpl ) {
			$wpdb->update( BCFB_DB::t( 'forms' ), array( 'status' => 'closed' ), array( 'id' => $id ) );
		}
		return BCFB_DB::form( $id );
	}

	private static function add( $f, $x ) {
		global $wpdb;
		list( $map, $ids ) = self::fit( BCFB_Form::clean( $x['map'] ), array_merge( array( BCFB_DB::map( $f, 0 ) ), BCFB_DB::maps( $f->id, true ) ) );
		$v = self::version( $f, $map );
		foreach ( (array) ( $x['subjects'] ?? array() ) as $s ) {
			if ( is_array( $s ) && is_string( $s['key'] ?? null ) && is_string( $s['en'] ?? null ) ) {
				BCFB_DB::subject( $f->id, $s['key'], $s['en'], is_string( $s['fr'] ?? null ) ? $s['fr'] : '' );
			}
		}
		$subs = BCFB_DB::subjects( $f->id );
		$out  = array( 'added' => 0, 'before' => 0, 'bad' => 0 );
		foreach ( array_slice( array_values( (array) ( $x['responses'] ?? array() ) ), 0, self::MAX ) as $r ) {
			$at = is_array( $r ) && is_string( $r['at'] ?? null ) && preg_match( '/^(\d{4})-(\d\d)-(\d\d)$/', $r['at'], $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $r['at'] : '';
			if ( '' === $at || ! is_string( $r['ref'] ?? null ) || '' === $r['ref'] || ! is_array( $r['answers'] ?? null ) ) {
				++$out['bad'];
				continue;
			}
			$raw = array();
			foreach ( $r['answers'] as $k => $a ) {
				$p = explode( '~', (string) $k, 2 );
				$raw[ ( $ids[ $p[0] ] ?? $p[0] ) . ( isset( $p[1] ) ? '~' . $p[1] : '' ) ] = $a;
			}
			list( $keep, $bad ) = BCFB_Form::answers( $map, $raw );
			if ( $bad || ! $keep ) {
				++$out['bad'];
				continue;
			}
			// the number comes from the file's own mark: the same answer always gets the same one
			$id = 1000000000 + hexdec( substr( sha1( 'bcfb' . $f->id . '|' . $r['ref'] ), 0, 12 ) );
			if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . BCFB_DB::t( 'responses' ) . ' WHERE id = %d', $id ) ) ) { // phpcs:ignore
				++$out['before'];
				continue;
			}
			$about = substr( sanitize_title( is_string( $r['about'] ?? null ) ? $r['about'] : '' ), 0, 60 );
			$ok    = $wpdb->insert( BCFB_DB::t( 'responses' ), array( 'id' => $id, 'form_id' => $f->id, 'version' => $v, 'about' => isset( $subs[ $about ] ) ? $about : '', 'lang' => in_array( $r['lang'] ?? '', array( 'en', 'fr' ), true ) ? $r['lang'] : '', 'answers' => wp_json_encode( $keep ), 'submitted_at' => $at . ' 00:00:00' ) );
			++$out[ $ok ? 'added' : 'bad' ];
		}
		return $out;
	}

	/** A question that was changed on this website can't take the old answers: they get a question of their own. [ map, { old id: new id } ] */
	private static function fit( $map, $others ) {
		$ids = array();
		foreach ( $others as $o ) {
			$have = BCFB_Form::items( $o );
			foreach ( BCFB_Form::items( $map ) as $id => $i ) {
				if ( isset( $have[ $id ] ) && ! BCFB_Form::adds_up( $have[ $id ], $i ) ) {
					$ids[ $id ] = substr( 'old-' . $id, 0, 40 );
				}
			}
		}
		foreach ( $map['sections'] as &$s ) {
			foreach ( $s['items'] as &$i ) {
				$i['id'] = $ids[ $i['id'] ] ?? $i['id'];
			}
			unset( $i );
		}
		unset( $s );
		return array( $map, $ids );
	}

	/** The version these questions are kept as: the same one when the file was brought in before. */
	private static function version( $f, $map ) {
		global $wpdb;
		$json = wp_json_encode( $map );
		$low  = 0;
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT version, map FROM ' . BCFB_DB::t( 'versions' ) . ' WHERE form_id = %d AND version < 0', $f->id ) ) as $r ) { // phpcs:ignore
			if ( $r->map === $json ) {
				return (int) $r->version;
			}
			$low = min( $low, (int) $r->version );
		}
		$wpdb->insert( BCFB_DB::t( 'versions' ), array( 'form_id' => $f->id, 'version' => $low - 1, 'map' => $json, 'published_by' => get_current_user_id(), 'published_at' => BCFB_DB::now() ) );
		return $low - 1;
	}
}
