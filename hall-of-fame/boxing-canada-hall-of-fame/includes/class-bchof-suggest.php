<?php
/**
 * Suggestions from the public. One suggestion holds up to one text, a few links and a few photos; each of these is
 * approved (and may be edited first) or declined on its own. Nothing shows on a profile before that.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCHOF_Suggest {

	const PARTS  = array( 'bio', 'record', 'clubs', 'dates', 'other' );
	const LINKS  = 5;
	const PHOTOS = 5;
	const HOURLY = 8;
	const FIELDS = array( 'first', 'last', 'cats', 'clubs', 'born', 'born_fr', 'died', 'died_fr', 'bio', 'bio_fr', 'record', 'record_fr' );

	/** Proof that the form was open on this website, without a cookie: it also has to work inside other websites. */
	public static function token() {
		$t = time();
		return $t . '.' . substr( wp_hash( 'bchof-suggest-' . $t ), 0, 20 );
	}

	private static function token_ok( $x ) {
		$p = explode( '.', is_string( $x ) ? $x : '' );
		return 2 === count( $p ) && ctype_digit( $p[0] ) && time() - $p[0] < 2 * DAY_IN_SECONDS && hash_equals( substr( wp_hash( 'bchof-suggest-' . $p[0] ), 0, 20 ), $p[1] );
	}

	private static function counter() {
		return 'bchof_sent_' . substr( wp_hash( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ), 0, 24 ); // phpcs:ignore
	}

	/**
	 * @param array $in    the form's fields
	 * @param array $files $_FILES-style list under 'photo'
	 * @return true|WP_Error
	 */
	public static function receive( $in, $files ) {
		global $wpdb;
		$no = function ( $text, $status = 400 ) {
			return new WP_Error( 'suggest', $text, array( 'status' => $status ) );
		};
		$str = function ( $k, $max ) use ( $in ) {
			return mb_substr( trim( sanitize_textarea_field( is_string( $in[ $k ] ?? null ) ? $in[ $k ] : '' ) ), 0, $max );
		};
		$m = BCHOF_Store::by_slug( sanitize_title( is_string( $in['member'] ?? null ) ? $in['member'] : '' ) );
		if ( ! $m || 'shown' !== $m['status'] || ! BCHOF_Store::settings()['suggest'] ) {
			return $no( 'This profile doesn’t exist.', 404 );
		}
		if ( ! self::token_ok( $in['token'] ?? '' ) ) {
			return $no( 'This page was open for a long time. Reload it and try again.' );
		}
		if ( '' !== $str( 'website', 100 ) ) {
			return true;   // a field people don't see: only a robot fills it in
		}
		$name  = sanitize_text_field( $str( 'name', 150 ) );
		$email = sanitize_email( $str( 'email', 190 ) );
		if ( ! $name || ! is_email( $email ) ) {
			return $no( 'Write your name and your email address.' );
		}
		$count = (int) get_transient( self::counter() );
		if ( $count >= self::HOURLY ) {
			return $no( 'Too many suggestions from here in a short time. Try again in an hour.', 429 );
		}
		$lang  = 'fr' === ( $in['lang'] ?? '' ) ? 'fr' : 'en';
		$items = array();
		$text  = $str( 'text', 40000 );
		if ( '' !== $text ) {
			$part    = in_array( $in['part'] ?? '', self::PARTS, true ) ? $in['part'] : 'other';
			$items[] = array( 'type' => 'text', 'part' => $part, 'replace' => ! empty( $in['replace'] ) && in_array( $part, array( 'bio', 'record', 'clubs' ), true ), 'text' => $text );
		}
		$urls   = is_array( $in['url'] ?? null ) ? array_values( $in['url'] ) : array();
		$titles = is_array( $in['url_title'] ?? null ) ? array_values( $in['url_title'] ) : array();
		foreach ( array_slice( $urls, 0, self::LINKS ) as $i => $u ) {
			if ( ! is_string( $u ) || '' === trim( $u ) ) {
				continue;
			}
			$l = BCHOF_Member::link( array( 'url' => $u, 'title' => $titles[ $i ] ?? '' ) );
			if ( ! $l ) {
				return $no( 'Check the web address of the link.' );
			}
			$items[] = array( 'type' => 'link', 'url' => $l['url'], 'title' => $l['title'] );
		}
		$photos = array();
		foreach ( is_array( $files['photo']['name'] ?? null ) ? array_keys( $files['photo']['name'] ) : array() as $i ) {
			if ( UPLOAD_ERR_NO_FILE !== $files['photo']['error'][ $i ] && count( $photos ) < self::PHOTOS ) {
				$photos[ $i ] = array( 'tmp_name' => $files['photo']['tmp_name'][ $i ], 'error' => $files['photo']['error'][ $i ] );
			}
		}
		if ( ! $items && ! $photos ) {
			return $no( 'Add a text, a link or a photo first.' );
		}
		if ( $photos && empty( $in['rights'] ) ) {
			return $no( 'Confirm that these photos may be published.' );
		}
		set_transient( self::counter(), $count + 1, HOUR_IN_SECONDS );
		$kept = array();
		foreach ( $photos as $i => $f ) {
			$file = BCHOF_Photos::take( $f );
			if ( is_wp_error( $file ) ) {
				BCHOF_Photos::delete( $kept );
				return $file;
			}
			$kept[] = $file;
			$get    = function ( $k ) use ( $in, $i ) {
				return is_array( $in[ $k ] ?? null ) && isset( $in[ $k ][ $i ] ) ? $in[ $k ][ $i ] : '';
			};
			$p       = BCHOF_Member::photo( array( 'file' => $file, 'slot' => $get( 'slot' ), 'caption' => $get( 'caption' ), 'credit' => $get( 'credit' ) ) );
			$items[] = array( 'type' => 'photo', 'file' => $p['file'], 'slot' => $p['slot'], 'caption' => $p['caption'], 'credit' => $p['credit'] );
		}
		foreach ( $items as $n => $x ) {
			$items[ $n ]['state'] = 'waiting';
		}
		$ok = $wpdb->insert( BCHOF_Store::t( 'suggestions' ), array( 'member_id' => $m['id'], 'state' => 'waiting', 'items' => wp_json_encode( $items ), 'name' => $name, 'email' => $email, 'source' => $str( 'source', 2000 ), 'lang' => $lang, 'sent_at' => current_time( 'mysql', true ) ) );
		if ( ! $ok ) {
			BCHOF_Photos::delete( $kept );
			return $no( 'Something went wrong. Check your internet and try again.', 500 );
		}
		self::tell( $m );
		return true;
	}

	/**
	 * Suggestions prepared in a file (docs/hall-of-fame.md has the format): texts in both languages, links and photos for many profiles at once,
	 * with their sources. They wait for approval like any other. What was loaded before, or is on the profile already, is left out.
	 *
	 * @return array|WP_Error { added, again, unknown: names without a profile, photos: how many could not be read }
	 */
	public static function load( $in ) {
		global $wpdb;
		$list = is_array( $in ) && 'suggestions' === ( $in['hall_of_fame'] ?? '' ) && is_array( $in['suggestions'] ?? null ) ? $in['suggestions'] : array();
		if ( ! $list || count( $list ) > 500 ) {
			return new WP_Error( 'file', 'This is not a file with Hall of Fame suggestions.', array( 'status' => 400 ) );
		}
		$line = function ( $v, $max ) {
			return mb_substr( sanitize_text_field( is_string( $v ) ? $v : '' ), 0, $max );
		};
		$from = $line( $in['from'] ?? '', 150 );
		$out  = array( 'added' => 0, 'again' => 0, 'unknown' => array(), 'photos' => 0 );
		foreach ( $list as $x ) {
			$slug = is_array( $x ) && is_string( $x['member'] ?? null ) ? sanitize_title( $x['member'] ) : '';
			$m    = $slug ? BCHOF_Store::by_slug( $slug ) : null;
			$new  = is_array( $x ) && true === ( $x['new'] ?? null );
			if ( ! $m && $slug && $new ) {   // a new member: hidden until the profile is approved
				$f = (array) ( $x['fields'] ?? array() );
				$d = array( 'slug' => $slug, 'first' => $f['first'] ?? '', 'last' => $f['last'] ?? '', 'year' => $x['year'] ?? 0 );
				$m = '' !== BCHOF_Member::name( BCHOF_Member::clean( $d ) ) ? BCHOF_Store::add( $d, $from, 'hidden' ) : null;
			}
			if ( ! $m ) {
				$out['unknown'][] = $slug ? $slug : '?';
				continue;
			}
			$items  = array();
			$sent   = array_intersect_key( is_array( $x['fields'] ?? null ) ? $x['fields'] : array(), array_flip( self::FIELDS ) );
			$fields = array_intersect_key( BCHOF_Member::clean( $sent ), $sent );
			if ( $fields && BCHOF_Member::clean( $fields, $m['doc'] ) !== $m['doc'] ) {
				$sources = array_map( function ( $s ) use ( $line ) {
					return $line( $s, 1000 );
				}, array_slice( array_values( (array) ( $x['sources'] ?? array() ) ), 0, 20 ) );
				$items[] = array( 'type' => 'profile', 'fields' => $fields, 'sources' => array_values( array_filter( $sources ) ), 'check' => $line( $x['check'] ?? '', 2000 ) ) + ( $new ? array( 'new' => true ) : array() );
			}
			$have = array_column( $m['doc']['links'], 'url' );
			foreach ( array_slice( array_filter( (array) ( $x['links'] ?? array() ), 'is_array' ), 0, 20 ) as $l ) {
				$l = BCHOF_Member::link( $l );
				if ( $l && ! in_array( $l['url'], $have, true ) ) {
					$have[]  = $l['url'];
					$items[] = array( 'type' => 'link' ) + $l;
				}
			}
			$pics = array();
			foreach ( array_slice( array_filter( (array) ( $x['photos'] ?? array() ), 'is_array' ), 0, self::PHOTOS ) as $p ) {
				if ( is_string( $p['data'] ?? null ) ) {
					$pics[ hash( 'sha256', $p['data'] ) ] = $p;
				}
			}
			foreach ( self::for_member( $m['id'] ) as $s ) {   // the same part, whatever was decided about it
				foreach ( $s['items'] as $old ) {
					unset( $old['state'], $pics[ $old['sha'] ?? '' ] );
					$items = array_filter( $items, function ( $i ) use ( $old ) {
						return $i != $old; // phpcs:ignore
					} );
				}
			}
			$kept = array();
			$bad  = 0;
			foreach ( $pics as $sha => $p ) {
				$file = BCHOF_Photos::from_text( $p['data'] );
				if ( is_wp_error( $file ) ) {
					++$bad;
					continue;
				}
				$kept[]  = $file;
				$items[] = array( 'type' => 'photo', 'sha' => $sha, 'check' => $line( $p['check'] ?? '', 500 ) ) + array_diff_key( BCHOF_Member::photo( array( 'file' => $file ) + $p ), array( 'pos' => 1 ) );
			}
			$out['photos'] += $bad;
			if ( ! $items && $bad ) {
				continue;
			}
			if ( ! $items ) {
				++$out['again'];
				continue;
			}
			foreach ( $items as $n => $i ) {
				$items[ $n ]['state'] = 'waiting';
			}
			$ok = $wpdb->insert( BCHOF_Store::t( 'suggestions' ), array( 'member_id' => $m['id'], 'state' => 'waiting', 'items' => wp_json_encode( array_values( $items ) ), 'name' => $from, 'email' => '', 'source' => '', 'lang' => 'en', 'sent_at' => current_time( 'mysql', true ) ) );
			if ( ! $ok ) {
				BCHOF_Photos::delete( $kept );
				return new WP_Error( 'save', 'Something went wrong on the website. Try again.', array( 'status' => 500 ) );
			}
			++$out['added'];
		}
		return $out;
	}

	/** An email to the addresses in the settings (none to start with). Only says that there is something to read. */
	private static function tell( $m ) {
		$to = BCHOF_Store::settings()['notify'];
		$n  = BCHOF_Member::name( $m['doc'] );
		$u  = BCHOF_Page::url( 'manage' ) . '#suggestions';
		foreach ( $to as $a ) {
			wp_mail( $a, 'Hall of Fame: new suggestion for ' . $n . ' / Panthéon : nouvelle proposition pour ' . $n, "Someone sent a suggestion for the Hall of Fame profile of $n. Read and approve it here:\n$u\n\nQuelqu’un a envoyé une proposition pour le profil de $n au Panthéon. Pour la lire et l’approuver :\n$u\n" );
		}
	}

	private static function row( $r ) {
		return array( 'id' => (int) $r->id, 'member_id' => (int) $r->member_id, 'state' => $r->state, 'items' => (array) json_decode( $r->items, true ), 'name' => $r->name, 'email' => $r->email, 'source' => $r->source, 'lang' => $r->lang, 'sent_at' => $r->sent_at . 'Z', 'done_by' => $r->done_by, 'done_at' => $r->done_at ? $r->done_at . 'Z' : '' );
	}

	public static function by_id( $id ) {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . BCHOF_Store::t( 'suggestions' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore
		return $r ? self::row( $r ) : null;
	}

	public static function all( $state ) {
		global $wpdb;
		$order = 'waiting' === $state ? 'id' : 'done_at DESC, id DESC';
		return array_map( array( __CLASS__, 'row' ), (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . BCHOF_Store::t( 'suggestions' ) . " WHERE state = %s ORDER BY $order LIMIT 300", $state ) ) ); // phpcs:ignore
	}

	public static function for_member( $id ) {
		global $wpdb;
		return array_map( array( __CLASS__, 'row' ), (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . BCHOF_Store::t( 'suggestions' ) . ' WHERE member_id = %d', $id ) ) ); // phpcs:ignore
	}

	public static function waiting() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . BCHOF_Store::t( 'suggestions' ) . " WHERE state = 'waiting'" ); // phpcs:ignore
	}

	/**
	 * Adds one part to the profile, or declines it.
	 *
	 * @param array $change for a yes: { rev, fields: { bio, bio_fr, … } } for a text or a profile, { rev, link } or { rev, photo }
	 * @return array|WP_Error { suggestion, member }
	 */
	public static function decide( $s, $n, $yes, $change, $by ) {
		global $wpdb;
		$item = $s['items'][ $n ] ?? null;
		if ( ! $item || 'waiting' !== $item['state'] ) {
			return new WP_Error( 'done', 'This was already decided. Reload the page.', array( 'status' => 409 ) );
		}
		$m = BCHOF_Store::by_id( $s['member_id'] );
		if ( ! $m ) {
			return new WP_Error( 'gone', 'This profile doesn’t exist.', array( 'status' => 404 ) );
		}
		if ( $yes ) {
			$doc = $m['doc'];
			if ( 'text' === $item['type'] || 'profile' === $item['type'] ) {
				$may = 'text' === $item['type'] ? array_diff( self::FIELDS, array( 'first', 'last', 'cats' ) ) : array_keys( $item['fields'] );
				$doc = array_merge( $doc, array_intersect_key( (array) ( $change['fields'] ?? array() ), array_flip( $may ) ) );
				if ( '' === BCHOF_Member::name( BCHOF_Member::clean( $doc ) ) ) {
					return new WP_Error( 'name', 'Write the member’s name.', array( 'status' => 400 ) );
				}
				if ( BCHOF_Member::clean( $doc ) === $m['doc'] ) {
					return new WP_Error( 'same', 'The profile already says this. Change the text first, or decline the suggestion.', array( 'status' => 400 ) );
				}
			} elseif ( 'link' === $item['type'] ) {
				$l = BCHOF_Member::link( (array) ( $change['link'] ?? array() ) );
				if ( ! $l ) {
					return new WP_Error( 'link', 'Check the web address of the link.', array( 'status' => 400 ) );
				}
				$doc['links'][] = $l;
			} else {
				$doc['photos'][] = array( 'file' => $item['file'] ) + (array) ( $change['photo'] ?? array() );
			}
			$m = BCHOF_Store::save( $m['id'], $doc, $change['rev'] ?? 0, $by, empty( $item['new'] ) ? null : 'shown' );
			if ( is_wp_error( $m ) ) {
				return $m;
			}
		} elseif ( 'photo' === $item['type'] ) {
			BCHOF_Photos::delete( array( $item['file'] ) );   // a declined photo isn't kept
		}
		$s['items'][ $n ]['state'] = $yes ? 'added' : 'declined';
		$left = array_filter( $s['items'], function ( $x ) {
			return 'waiting' === $x['state'];
		} );
		$set = array( 'items' => wp_json_encode( $s['items'] ) );
		if ( ! $left ) {
			$set += array( 'state' => 'done', 'done_by' => $by, 'done_at' => current_time( 'mysql', true ) );
		}
		$wpdb->update( BCHOF_Store::t( 'suggestions' ), $set, array( 'id' => $s['id'] ) );
		return array( 'suggestion' => self::by_id( $s['id'] ), 'member' => $m );
	}

	/** Deletes a suggestion with the sender's name and email. Photos that were added to the profile stay. */
	public static function remove( $s ) {
		global $wpdb;
		foreach ( $s['items'] as $x ) {
			if ( 'photo' === $x['type'] && 'waiting' === $x['state'] ) {
				BCHOF_Photos::delete( array( $x['file'] ) );
			}
		}
		$wpdb->delete( BCHOF_Store::t( 'suggestions' ), array( 'id' => $s['id'] ) );
	}
}
