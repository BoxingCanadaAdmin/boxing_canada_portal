<?php
/**
 * Tags: what a person says about a bout while watching it. For each punch-like movement the analysis found: a punch
 * (and whether it landed), a feint, or no punch at all, and which punch it was, by the number coaches call it. Also
 * the punches the analysis missed, added by hand, and the stretches the boxers spent in a clinch. Each person's tags are their own, so two people can tag the same bout and
 * where they agree says how far a tag can be trusted. The analysis learns from them: export() is what it fetches.
 * All times are seconds of the bout video, kept as whole hundredths.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCAR_Tags {

	const VERDICTS = array( 'punch', 'feint', 'none' );   // intended to hit; meant not to; the analysis saw a punch where there was none
	// Which punch, by the numbers a coach calls: the odd ones are the lead hand, the even ones the rear hand.
	const TYPES    = array( 1 => 'jab', 2 => 'cross', 3 => 'lead hook', 4 => 'rear hook', 5 => 'lead uppercut', 6 => 'rear uppercut' );
	const MAX      = 4000;                                // one person's tags on one bout
	const SNAP     = 0.03;                                // a tag this close (seconds) to a punch of the analysis is a tag of that punch
	const CLINCH   = array( 0.3, 180 );                   // the shortest and the longest clinch that is kept, in seconds

	public static function t() {
		global $wpdb;
		return $wpdb->prefix . 'bcar_tags';
	}

	/** Called from BCAR_Store::install(), which has loaded dbDelta. */
	public static function install() {
		global $wpdb;
		$c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::t() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			bout varchar(60) NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			kind varchar(10) NOT NULL DEFAULT 'punch',
			who varchar(4) NOT NULL DEFAULT '',
			t_cs int(10) unsigned NOT NULL DEFAULT 0,
			end_cs int(10) unsigned NOT NULL DEFAULT 0,
			src varchar(10) NOT NULL DEFAULT 'analysis',
			verdict varchar(10) NOT NULL DEFAULT '',
			landed varchar(4) NOT NULL DEFAULT '',
			ptype tinyint(3) unsigned NOT NULL DEFAULT 0,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY one (bout,user_id,kind,who,t_cs),
			KEY bout (bout)
		) $c;" );
	}

	private static function cs( $s ) {
		return (int) round( (float) $s * 100 );
	}

	/** The rows of a bout (one person's, or everyone's), in the order of the video. */
	private static function rows( $tag, $uid = 0 ) {
		global $wpdb;
		$sql  = 'SELECT * FROM ' . self::t() . ' WHERE bout = %s' . ( $uid ? ' AND user_id = %d' : '' ) . ' ORDER BY t_cs, id';
		$rows = $wpdb->get_results( $uid ? $wpdb->prepare( $sql, $tag, $uid ) : $wpdb->prepare( $sql, $tag ), ARRAY_A ); // phpcs:ignore
		// the database may compare without regard to capitals; YouTube IDs do differ by them
		return array_values( array_filter( (array) $rows, function ( $r ) use ( $tag ) {
			return $r['bout'] === $tag;
		} ) );
	}

	private static function out( $r ) {
		if ( 'clinch' === $r['kind'] ) {
			return array( 'kind' => 'clinch', 't' => (int) $r['t_cs'] / 100, 'end' => (int) $r['end_cs'] / 100 );
		}
		return array( 'kind' => 'punch', 'who' => $r['who'], 't' => (int) $r['t_cs'] / 100, 'src' => $r['src'], 'verdict' => $r['verdict'], 'landed' => $r['landed'], 'type' => (int) ( $r['ptype'] ?? 0 ) );
	}

	/** One person's tags on a bout. */
	public static function mine( $tag, $uid ) {
		return array_map( array( __CLASS__, 'out' ), self::rows( $tag, (int) $uid ) );
	}

	/** The part of the video a tag may sit in: the bout's own part of a longer video, else the whole video. */
	private static function span( $d ) {
		$s = $d['video_span_s'] ?? null;
		if ( is_array( $s ) && isset( $s[0], $s[1] ) && is_numeric( $s[0] ) && is_numeric( $s[1] ) && $s[1] > $s[0] ) {
			return array( (float) $s[0], (float) $s[1] );
		}
		$end = is_numeric( $d['video_duration_s'] ?? null ) ? (float) $d['video_duration_s'] : 0.0;
		foreach ( (array) ( $d['timeline'] ?? array() ) as $r ) {
			$end = max( $end, is_array( $r ) && is_numeric( $r['video_end_s'] ?? null ) ? (float) $r['video_end_s'] : 0.0 );
		}
		return array( 0.0, $end > 0 ? $end + 1 : 86400.0 );
	}

	/** The analysis's punches of a bout, by boxer and hundredth of a second. */
	private static function found( $d ) {
		$out = array();
		foreach ( (array) ( $d['punch_events'] ?? array() ) as $p ) {
			if ( is_array( $p ) && isset( $p['t'], $p['who'] ) && is_numeric( $p['t'] ) ) {
				$out[ ( 'blue' === $p['who'] ? 'blue' : 'red' ) . '|' . self::cs( $p['t'] ) ] = $p;
			}
		}
		return $out;
	}

	private static function round_of( $d, $t ) {
		foreach ( (array) ( $d['timeline'] ?? array() ) as $r ) {
			if ( is_array( $r ) && isset( $r['round'], $r['video_start_s'], $r['video_end_s'] ) && $t >= (float) $r['video_start_s'] && $t < (float) $r['video_end_s'] ) {
				return array( (int) $r['round'], round( (float) $r['video_end_s'] - $t, 2 ) );
			}
		}
		return array( 0, null );
	}

	/**
	 * Saves one tag of this person on this bout ($b: the bout with its data). A punch: who, t, verdict, for a punch
	 * whether it landed ('yes', 'no', or '' when the camera didn't show) and, when it was said, which punch it was
	 * (type: 1 to 6, see TYPES). A clinch: t and end.
	 * Tagging the same punch again replaces the tag. Returns the tag as it was kept, or a WP_Error in plain words.
	 */
	public static function save( $b, $uid, $in ) {
		global $wpdb;
		$bad = function ( $msg ) {
			return new WP_Error( 'tag', $msg, array( 'status' => 400 ) );
		};
		$d   = is_array( $b['data'] ?? null ) ? $b['data'] : array();
		$uid = (int) $uid;
		if ( ! $uid || ! isset( $in['t'] ) || ! is_numeric( $in['t'] ) ) {
			return $bad( BCAR_Text::t( 'That tag can’t be kept as it is.' ) );
		}
		list( $lo, $hi ) = self::span( $d );
		$t               = (float) $in['t'];
		if ( $t < $lo || $t > $hi ) {
			return $bad( BCAR_Text::t( 'That moment is not in this bout.' ) );
		}
		$row = array( 'bout' => $b['tag'], 'user_id' => $uid, 'kind' => 'punch', 'who' => '', 't_cs' => self::cs( $t ), 'end_cs' => 0, 'src' => 'hand', 'verdict' => '', 'landed' => '', 'ptype' => 0, 'updated_at' => gmdate( 'Y-m-d H:i:s' ) );
		$old = self::rows( $b['tag'], $uid );

		if ( 'clinch' === ( $in['kind'] ?? '' ) ) {
			$end = isset( $in['end'] ) && is_numeric( $in['end'] ) ? (float) $in['end'] : -1;
			if ( $end > $hi || $end - $t < self::CLINCH[0] || $end - $t > self::CLINCH[1] ) {
				return $bad( BCAR_Text::t( 'A clinch is kept when it lasts between {a} and {b} seconds. Mark its start and its end again.', array( 'a' => str_replace( '.', 'fr' === BCAR_Text::lang() ? ',' : '.', (string) self::CLINCH[0] ), 'b' => self::CLINCH[1] ) ) );
			}
			$row['kind']   = 'clinch';
			$row['end_cs'] = self::cs( $end );
			foreach ( $old as $o ) {
				if ( 'clinch' === $o['kind'] && (int) $o['t_cs'] !== $row['t_cs'] && (int) $o['t_cs'] < $row['end_cs'] && (int) $o['end_cs'] > $row['t_cs'] ) {
					return $bad( BCAR_Text::t( 'This clinch overlaps one you already marked. Remove that one first.' ) );
				}
			}
		} else {
			$who = $in['who'] ?? '';
			$v   = $in['verdict'] ?? '';
			$l   = $in['landed'] ?? '';
			$ty  = $in['type'] ?? 0;
			if ( ! in_array( $who, array( 'red', 'blue' ), true ) || ! in_array( $v, self::VERDICTS, true ) || ! in_array( $l, array( 'yes', 'no', '' ), true ) || ! is_int( $ty ) || ( 0 !== $ty && ! isset( self::TYPES[ $ty ] ) ) ) {
				return $bad( BCAR_Text::t( 'That tag can’t be kept as it is.' ) );
			}
			$row['who']     = $who;
			$row['verdict'] = $v;
			$row['landed']  = 'punch' === $v ? $l : '';   // only a punch can land
			$row['ptype']   = 'none' === $v ? 0 : $ty;    // a punch and a feint are one of the six; what was no punch is none of them
			// the punch of the analysis this tag is about, if there is one at this moment
			$near = null;
			foreach ( self::found( $d ) as $p ) {
				$gap = abs( (float) $p['t'] - $t );
				if ( ( 'blue' === $p['who'] ? 'blue' : 'red' ) === $who && $gap <= self::SNAP && ( null === $near || $gap < abs( (float) $near['t'] - $t ) ) ) {
					$near = $p;
				}
			}
			if ( $near ) {
				$row['src']  = 'analysis';
				$row['t_cs'] = self::cs( $near['t'] );
			} elseif ( 'none' === $v ) {
				return $bad( BCAR_Text::t( 'That tag can’t be kept as it is.' ) );   // "not a punch" is only said of something the analysis found
			}
		}

		foreach ( $old as $o ) {
			if ( $o['kind'] === $row['kind'] && $o['who'] === $row['who'] && (int) $o['t_cs'] === $row['t_cs'] ) {
				return false !== $wpdb->update( self::t(), $row, array( 'id' => (int) $o['id'] ) ) ? self::out( $row ) : new WP_Error( 'tag', BCAR_Text::t( 'The tag could not be saved.' ), array( 'status' => 500 ) );
			}
		}
		if ( count( $old ) >= self::MAX ) {
			return $bad( BCAR_Text::t( 'This bout has as many of your tags as it can take.' ) );
		}
		return $wpdb->insert( self::t(), $row ) ? self::out( $row ) : new WP_Error( 'tag', BCAR_Text::t( 'The tag could not be saved.' ), array( 'status' => 500 ) );
	}

	/** Takes one of this person's tags away again: a punch by who and t, a clinch by t. Nothing to take away is fine too. */
	public static function remove( $tag, $uid, $in ) {
		global $wpdb;
		if ( ! is_array( $in ) || ! isset( $in['t'] ) || ! is_numeric( $in['t'] ) ) {
			return new WP_Error( 'tag', BCAR_Text::t( 'That tag can’t be kept as it is.' ), array( 'status' => 400 ) );
		}
		$kind = 'clinch' === ( $in['kind'] ?? '' ) ? 'clinch' : 'punch';
		$who  = 'clinch' === $kind ? '' : (string) ( $in['who'] ?? '' );
		foreach ( self::rows( $tag, (int) $uid ) as $o ) {
			if ( $o['kind'] === $kind && $o['who'] === $who && (int) $o['t_cs'] === self::cs( $in['t'] ) ) {
				$wpdb->delete( self::t(), array( 'id' => (int) $o['id'] ) );
			}
		}
		return true;
	}

	/** For the manage page: how much has been tagged. */
	public static function totals() {
		global $wpdb;
		$r = $wpdb->get_row( 'SELECT COUNT(*) AS n, COUNT(DISTINCT bout) AS b, COUNT(DISTINCT user_id) AS p FROM ' . self::t(), ARRAY_A ); // phpcs:ignore
		return array( 'tags' => (int) ( $r['n'] ?? 0 ), 'bouts' => (int) ( $r['b'] ?? 0 ), 'people' => (int) ( $r['p'] ?? 0 ) );
	}

	/**
	 * Everything tagged, for the analysis to learn from (docs/athlete-review.md says how it is read). One entry for each
	 * bout; in it one entry for each tagged moment with what each person said, the clinches, and how much of each round
	 * each person went through. People are their account's number here, and nothing else about them: no name, no address.
	 */
	public static function export( $only = '' ) {
		global $wpdb;
		$by = array();
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . self::t() . ' ORDER BY bout, t_cs, user_id, id', ARRAY_A ) as $r ) { // phpcs:ignore
			if ( '' === $only || $r['bout'] === $only ) {
				$by[ $r['bout'] ][] = $r;
			}
		}
		$bouts = array();
		foreach ( $by as $tag => $rows ) {
			$b      = BCAR_Store::by_tag( $tag );
			$d      = $b ? $b['data'] : array();
			$found  = self::found( $d );
			$events = array();
			$clinch = array();
			$seen   = array();   // person => round => punches of the analysis they tagged
			foreach ( $rows as $r ) {
				$t   = (int) $r['t_cs'] / 100;
				$uid = (int) $r['user_id'];
				if ( 'clinch' === $r['kind'] ) {
					$clinch[] = array( 'tagger' => $uid, 't_start' => $t, 't_end' => (int) $r['end_cs'] / 100, 'round' => self::round_of( $d, $t )[0] );
					continue;
				}
				$k = $r['who'] . '|' . $r['t_cs'];
				if ( ! isset( $events[ $k ] ) ) {
					$p = $found[ $k ] ?? null;
					list( $round, $clock ) = self::round_of( $d, $t );
					$events[ $k ] = array(
						'who'     => $r['who'],
						't'       => $t,
						'round'   => $p && isset( $p['round'] ) ? (int) $p['round'] : $round,
						'clock'   => $p && isset( $p['clock'] ) && is_numeric( $p['clock'] ) ? (float) $p['clock'] : $clock,
						'dist_ft' => $p && isset( $p['dist_ft'] ) && is_numeric( $p['dist_ft'] ) ? (float) $p['dist_ft'] : null,
						'found'   => (bool) $p,   // false: added by hand, or found by an earlier analysis and not by this one
						'tags'    => array(),
					);
				}
				$events[ $k ]['tags'][] = array( 'tagger' => $uid, 'verdict' => $r['verdict'], 'landed' => '' === $r['landed'] ? null : 'yes' === $r['landed'], 'type' => (int) $r['ptype'] ? (int) $r['ptype'] : null, 'at' => str_replace( ' ', 'T', $r['updated_at'] ) . 'Z' );
				if ( isset( $found[ $k ] ) ) {
					$seen[ $uid ][ $events[ $k ]['round'] ] = ( $seen[ $uid ][ $events[ $k ]['round'] ] ?? 0 ) + 1;
				}
			}
			$in_round = array();
			foreach ( $found as $p ) {
				$n              = (int) ( $p['round'] ?? 0 );
				$in_round[ $n ] = ( $in_round[ $n ] ?? 0 ) + 1;
			}
			$cover = array();
			foreach ( $seen as $uid => $rs ) {
				foreach ( $in_round as $n => $all ) {
					$cover[] = array( 'tagger' => $uid, 'round' => $n, 'found' => $all, 'tagged' => (int) ( $rs[ $n ] ?? 0 ) );
				}
			}
			$rounds = array();
			foreach ( (array) ( $d['timeline'] ?? array() ) as $r ) {
				if ( is_array( $r ) && isset( $r['round'], $r['video_start_s'], $r['video_end_s'] ) ) {
					$rounds[] = array( 'round' => (int) $r['round'], 'video_start_s' => (float) $r['video_start_s'], 'video_end_s' => (float) $r['video_end_s'] );
				}
			}
			$bouts[] = array(
				'tag'          => $tag,
				'source_video' => $b ? $b['source_video'] : '',
				'analysed'     => $b ? $b['analysed'] : '',
				'data_sha'     => $b ? $b['data_sha'] : '',
				'rounds'       => $rounds,
				'events'       => array_values( $events ),
				'clinches'     => $clinch,
				'coverage'     => $cover,
			);
		}
		return array( 'format' => 'bcar-tags/1', 'exported' => gmdate( 'Y-m-d\TH:i:s\Z' ), 'plugin' => BCAR_VERSION, 'types' => self::TYPES, 'bouts' => $bouts );
	}
}
