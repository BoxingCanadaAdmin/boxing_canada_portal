<?php
/**
 * The annual awards: one row per award, with its pictures and everyone who won it, year by year. The starting list is
 * content/awards.php (published results; a line that stops PHP and then JSON), read once. After that the website is the source.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCHOF_Awards {

	/** The address of the page. BCHOF_Store::add() keeps members away from it. */
	const PAGE = 'awards';

	/* ------------------------------------------------ data */

	public static function table() {
		return 'CREATE TABLE ' . BCHOF_Store::t( 'awards' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			status varchar(20) NOT NULL DEFAULT 'hidden',
			place int(11) NOT NULL DEFAULT 0,
			doc longtext NOT NULL,
			rev int(11) NOT NULL DEFAULT 1,
			updated_by varchar(190) NOT NULL DEFAULT '',
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id)
		) " . $GLOBALS['wpdb']->get_charset_collate() . ';';
	}

	/** Once per website. */
	public static function load_starting_list() {
		// add_option is false when it was done before, or another request is doing it
		if ( ! add_option( 'bchof_awards_loaded', current_time( 'mysql', true ), '', false ) ) {
			return;
		}
		foreach ( (array) json_decode( (string) preg_replace( '/^.*\n/', '', (string) file_get_contents( BCHOF_DIR . 'content/awards.php' ), 1 ), true ) as $a ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			self::save( 0, $a, 0, 'Published results', 'shown' );
		}
	}

	private static function row( $r ) {
		return $r ? array( 'id' => (int) $r->id, 'status' => $r->status, 'place' => (int) $r->place, 'rev' => (int) $r->rev, 'updated_by' => $r->updated_by, 'updated_at' => $r->updated_at . 'Z', 'doc' => json_decode( $r->doc, true ) ) : null;
	}

	/** In the order chosen in the management. */
	public static function all( $hidden = false ) {
		global $wpdb;
		return array_map( array( __CLASS__, 'row' ), (array) $wpdb->get_results( 'SELECT * FROM ' . BCHOF_Store::t( 'awards' ) . ( $hidden ? '' : " WHERE status = 'shown'" ) . ' ORDER BY place, id' ) ); // phpcs:ignore
	}

	public static function by_id( $id ) {
		global $wpdb;
		return self::row( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . BCHOF_Store::t( 'awards' ) . ' WHERE id = %d', $id ) ) ); // phpcs:ignore
	}

	/** What the management screens list. */
	public static function summary() {
		return array_map( function ( $a ) {
			$d = $a['doc'];
			$w = array_values( array_filter( $d['winners'], function ( $w ) {
				return '' !== $w['name'];
			} ) );
			return array( 'id' => $a['id'], 'status' => $a['status'], 'name' => $d['name'], 'name_fr' => $d['name_fr'], 'photo' => self::main( $d )['file'] ?? '', 'n' => count( $w ), 'last' => $w ? $w[0]['year'] . ' – ' . $w[0]['name'] : '', 'check' => count( array_filter( array_column( $d['winners'], 'check' ) ) ) + ( '' !== $d['notes'] ? 1 : 0 ) );
		}, self::all( true ) );
	}

	private static function main( $doc ) {
		return BCHOF_Member::slot( $doc, 'head' );
	}

	private static function text( $s, $max, $lines = false ) {
		$s = is_scalar( $s ) ? (string) $s : '';
		return mb_substr( trim( $lines ? sanitize_textarea_field( $s ) : sanitize_text_field( $s ) ), 0, $max );
	}

	/** @return array|WP_Error { name, about, notes, photos, winners: [{ year, name, prov, what, member, check }] }: the newest year first. name, about and what have _fr beside them. */
	private static function clean( $in ) {
		$d = array();
		foreach ( array( 'name' => 200, 'about' => 3000 ) as $k => $max ) {
			$d[ $k ]         = self::text( $in[ $k ] ?? '', $max, 'about' === $k );
			$d[ $k . '_fr' ] = self::text( $in[ $k . '_fr' ] ?? '', $max, 'about' === $k );
		}
		$d['notes'] = self::text( $in['notes'] ?? '', 5000, true );
		if ( '' === $d['name'] . $d['name_fr'] ) {
			return new WP_Error( 'name', 'Write the name of the award.', array( 'status' => 400 ) );
		}
		$photos = BCHOF_Member::slots( array_slice( array_values( array_filter( array_map( array( 'BCHOF_Member', 'photo' ), (array) ( $in['photos'] ?? array() ) ) ) ), 0, 60 ) );
		foreach ( $photos as $i => $p ) {   // one main picture ("head"), the rest is "more"
			$photos[ $i ]['slot'] = 'head' === $p['slot'] ? 'head' : 'more';
		}
		if ( $photos && ! in_array( 'head', array_column( $photos, 'slot' ), true ) ) {
			$photos[0]['slot'] = 'head';
		}
		$d['photos'] = $photos;
		$rows        = array();
		foreach ( array_slice( (array) ( $in['winners'] ?? array() ), 0, 500 ) as $r ) {
			$r    = (array) $r;
			$year = trim( (string) ( $r['year'] ?? '' ) );
			$name = self::text( $r['name'] ?? '', 150 );
			if ( '' === $year && '' === $name ) {
				continue;
			}
			if ( ! preg_match( '/^\d{4}$/', $year ) || $year < 1880 || $year > (int) gmdate( 'Y' ) + 1 ) {
				return new WP_Error( 'year', 'Write the year of every winner, such as 2026.', array( 'status' => 400 ) );
			}
			$prov   = strtoupper( self::text( $r['prov'] ?? '', 5 ) );
			$rows[] = array(
				'year'    => (int) $year,
				'name'    => $name,
				'prov'    => '' !== $name && isset( BCHOF_Champions::PROV[ $prov ] ) ? $prov : '',
				'what'    => self::text( $r['what'] ?? '', 300 ),
				'what_fr' => self::text( $r['what_fr'] ?? '', 300 ),
				'member'  => sanitize_title( self::text( $r['member'] ?? '', 150 ) ),
				'check'   => self::text( $r['check'] ?? '', 500 ),
			);
		}
		$at = array_keys( $rows );   // several winners in one year keep their order, also in PHP 7
		array_multisort( array_column( $rows, 'year' ), SORT_DESC, $at, SORT_ASC, $rows );
		$d['winners'] = $rows;
		return $d;
	}

	/** Adds an award (id 0) or saves one. Refuses when someone else saved in the meantime. */
	public static function save( $id, $in, $rev, $by, $status = null ) {
		global $wpdb;
		$old = $id ? self::by_id( $id ) : null;
		if ( $id && ! $old ) {
			return new WP_Error( 'gone', 'This award isn’t in the list any more.', array( 'status' => 404 ) );
		}
		$doc = self::clean( $in );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$status = in_array( $status, array( 'shown', 'hidden' ), true ) ? $status : ( $old ? $old['status'] : 'hidden' );
		$cols   = array( 'status' => $status, 'doc' => wp_json_encode( $doc ), 'rev' => (int) $rev + 1, 'updated_by' => $by, 'updated_at' => current_time( 'mysql', true ) );
		if ( ! $old ) {
			$cols['place'] = 1 + (int) $wpdb->get_var( 'SELECT MAX(place) FROM ' . BCHOF_Store::t( 'awards' ) ); // phpcs:ignore
			$wpdb->insert( BCHOF_Store::t( 'awards' ), $cols );
			$id = $wpdb->insert_id;
		} elseif ( ! $wpdb->update( BCHOF_Store::t( 'awards' ), $cols, array( 'id' => $id, 'rev' => (int) $rev ) ) ) {
			return new WP_Error( 'late', 'Someone else changed this award in the meantime. Reload the page to see their version.', array( 'status' => 409 ) );
		}
		$new = self::by_id( $id );
		BCHOF_Photos::arrange( $old, $new );
		return $new;
	}

	/** @param array $ids every award, in the new order */
	public static function order( $ids ) {
		global $wpdb;
		foreach ( array_values( array_map( 'intval', $ids ) ) as $i => $id ) {
			$wpdb->update( BCHOF_Store::t( 'awards' ), array( 'place' => $i + 1 ), array( 'id' => $id ) );
		}
	}

	/** For good, with the pictures. */
	public static function remove( $a ) {
		global $wpdb;
		$wpdb->delete( BCHOF_Store::t( 'awards' ), array( 'id' => $a['id'] ) );
		BCHOF_Photos::delete( array_column( $a['doc']['photos'], 'file' ) );
	}

	/** For other websites and programs: without the notes and the hidden awards. */
	public static function open() {
		return array_map( function ( $a ) {
			$d = $a['doc'];
			return array(
				'name'     => $d['name'],
				'name_fr'  => $d['name_fr'],
				'about'    => $d['about'],
				'about_fr' => $d['about_fr'],
				'photos'   => array_map( function ( $p ) {
					return array( 'url' => BCHOF_Photos::url( $p['file'] ), 'main' => 'head' === $p['slot'], 'caption' => $p['caption'], 'caption_fr' => $p['caption_fr'], 'credit' => $p['credit'] );
				}, $d['photos'] ),
				'winners'  => array_map( function ( $w ) {
					return array( 'year' => $w['year'], 'name' => $w['name'], 'province' => $w['prov'], 'for' => $w['what'], 'for_fr' => $w['what_fr'] );
				}, $d['winners'] ),
			);
		}, self::all() );
	}

	/* ------------------------------------------------ the public page */

	/** Everyone who manages sees hidden awards too, marked, except when viewing the Portal as someone else. */
	private static function seen() {
		return self::all( ! isset( $_GET['view_as'] ) && BCHOF_Access::manages() ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/** Is there anything to show? */
	public static function any() {
		return (bool) self::seen();
	}

	/** Every award with its picture and winners. hof.js adds the filters and folds long lists. $manage: address of the management, or empty. */
	public static function html( $url, $heading, $manage = '' ) {
		$t    = function ( $s, $v = array() ) {
			return esc_html( BCHOF_Text::t( $s, $v ) );
		};
		$lang = BCHOF_Text::lang();
		$all  = self::seen();
		$link = BCHOF_Champions::profiles();
		$out  = BCHOF_Champions::tabs( self::PAGE, $url );
		if ( $heading || $manage ) {
			$out .= '<div class="bchof-top bchof-bar"><h1' . ( $heading ? ' data-bcu="hide"' : ' class="bchof-sr"' ) . '>' . $t( 'Awards' ) . '</h1>' . ( $manage ? '<a class="bchof-btn bchof-manage" data-bcu="more" href="' . esc_url( $manage ) . '">' . $t( 'Manage the awards' ) . '</a>' : '' ) . '</div>';
		} else {
			$out .= '<h1 class="bchof-sr">' . $t( 'Awards' ) . '</h1>';
		}
		$years = array();
		$list  = '';
		$body  = '';
		foreach ( $all as $a ) {
			$d     = $a['doc'];
			$name  = BCHOF_Member::text( $d, 'name', $lang );
			$about = BCHOF_Member::text( $d, 'about', $lang );
			$main  = self::main( $d );
			$list .= '<option value="' . $a['id'] . '">' . esc_html( $name ) . '</option>';
			$body .= '<section class="bchof-award" id="a' . $a['id'] . '"><div class="bchof-pics">';
			$body .= $main ? BCHOF_View::figure( $main, $name, '' ) : '<div class="bchof-cup" aria-hidden="true"><svg viewBox="0 0 48 48" width="72" height="72" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"><path d="M14 7h20v13a10 10 0 0 1-20 0zM14 11H7c0 7 3 11 8 12M34 11h7c0 7-3 11-8 12M24 30v7M16 41h16M19 37h10v4H19z"/></svg></div>';
			$more  = array_filter( $d['photos'], function ( $p ) {
				return 'head' !== $p['slot'];
			} );
			if ( $more ) {
				$body .= '<div class="bchof-thumbs">';
				foreach ( $more as $p ) {
					$body .= BCHOF_View::figure( $p, $name, '' );
				}
				$body .= '</div>';
			}
			$body .= '</div><div><h2>' . esc_html( $name ) . '</h2>' . ( 'shown' !== $a['status'] ? '<p class="bchof-err">' . $t( 'Hidden: only the people who manage the Hall of Fame see this award.' ) . '</p>' : '' ) . ( $about ? '<div class="bchof-about">' . BCHOF_View::lines( $about ) . '</div>' : '' );
			$body .= $d['winners'] ? '<ul class="bchof-winners">' : '<p class="bchof-small">' . $t( 'No winners yet.' ) . '</p>';
			foreach ( $d['winners'] as $w ) {
				$years[ $w['year'] ] = 1;
				$who   = '' === $w['name'] ? '<em>' . $t( 'Not awarded' ) . '</em>' : esc_html( $w['name'] );
				$m     = $link( $w['name'], $w['member'] );
				$who   = $m ? '<a href="' . $url( $m ) . '" title="' . esc_attr( BCHOF_Text::t( 'In the Hall of Fame' ) ) . '">' . $who . '</a>' : $who;
				$what  = BCHOF_Member::text( $w, 'what', $lang );
				$p     = BCHOF_Champions::PROV[ $w['prov'] ] ?? null;
				$body .= '<li data-year="' . $w['year'] . '" data-name="' . esc_attr( BCHOF_Champions::plain( $w['name'] ) ) . '"><span class="bchof-when">' . $w['year'] . '</span><span><strong>' . $who . '</strong>' . ( $what ? '<small>' . esc_html( $what ) . '</small>' : '' ) . '</span><span>' . ( $p ? '<abbr title="' . esc_attr( $p[ 'fr' === $lang ? 1 : 0 ] ) . '">' . $w['prov'] . '</abbr>' : '' ) . '</span></li>';
			}
			$body .= ( $d['winners'] ? '</ul>' : '' ) . '<button type="button" class="bchof-btn bchof-all" hidden>' . $t( 'Show all {n} years', array( 'n' => count( array_unique( array_column( $d['winners'], 'year' ) ) ) ) ) . '</button></div></section>';
		}
		if ( $years ) {
			krsort( $years );
			$out .= '<form class="bchof-find" data-awards role="search" hidden><label data-bcu="choice" data-bcu-label="' . esc_attr( BCHOF_Text::t( 'Award' ) ) . '"><span>' . $t( 'Award' ) . '</span><select name="award"><option value="">' . $t( 'All awards' ) . '</option>' . $list . '</select></label><label data-bcu="choice" data-bcu-label="' . esc_attr( BCHOF_Text::t( 'Year' ) ) . '"><span>' . $t( 'Year' ) . '</span><select name="year"><option value="">' . $t( 'Any year' ) . '</option>';
			foreach ( array_keys( $years ) as $y ) {
				$out .= '<option>' . $y . '</option>';
			}
			$out .= '</select></label><label class="bchof-q" data-bcu="open" data-bcu-label="' . esc_attr( BCHOF_Text::t( 'Search by name' ) ) . '"><span>' . $t( 'Search by name' ) . '</span><input type="search" name="q" autocomplete="off"></label></form>';
		}
		return $out . $body . '<div class="bchof-none"' . ( $all ? ' hidden' : '' ) . '><p>' . $t( $all ? 'No winner matches.' : 'No awards yet.' ) . '</p>' . ( $all ? '<button type="button" class="bchof-btn">' . $t( 'Show all awards' ) . '</button>' : '' ) . '</div>';
	}
}
