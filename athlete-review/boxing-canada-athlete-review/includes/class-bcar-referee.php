<?php
/**
 * Referee tags: what a person says about the referee while watching a bout. For each step-in the analysis found, and
 * each one it missed and the person added by hand: what the referee did (a break, a caution, a count...), which boxer
 * it was for and why, and its start and end where the person moved them (t stays what the step-in is known by). Each person's tags are their own, as with the punches (class-bcar-tags.php), but they sit in a
 * table of their own and are made by other people: BCAR_Access::referee(). export() is the file of all of them.
 * All times are seconds of the bout video, kept as whole hundredths.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCAR_Referee {

	/** What the referee did, in the order of the digits 1 to 9 on the page. */
	const ACTIONS = array(
		'break'   => '“Break”',   // the command; plain Break is the rest between rounds
		'stop'    => 'Stop only',
		'word'    => 'Word with a boxer',
		'caution' => 'Caution',
		'warning' => 'Warning (point off)',
		'count'   => 'Eight count',
		'doctor'  => 'Doctor called',
		'end'     => 'Ends the bout',
		'other'   => 'Something else',
	);

	/** Why: the fouls of the World Boxing rules (8.5) put in groups, then what is nobody's foul. */
	const REASONS = array(
		'holding' => 'Holding or clinch',
		'pushing' => 'Pushing or wrestling',
		'low'     => 'Low blow',
		'head'    => 'Use of the head',
		'behind'  => 'Back of the head or back',
		'open'    => 'Open glove or slap',
		'duck'    => 'Ducking low',
		'passive' => 'Passive',
		'late'    => 'Hitting after break or stop',
		'hurt'    => 'Hurt or knocked down',
		'injury'  => 'Injury or cut',
		'gear'    => 'Gumshield or equipment',
		'other'   => 'Another reason',
	);

	const TO   = array( 'red', 'blue', 'both' );
	const MAX  = 1000;   // one person's tags on one bout
	const SNAP = 0.03;   // a tag this close (seconds) to a step-in of the analysis is a tag of that step-in

	public static function t() {
		global $wpdb;
		return $wpdb->prefix . 'bcar_ref_tags';
	}

	/** Called from BCAR_Store::install(), which has loaded dbDelta. */
	public static function install() {
		global $wpdb;
		$c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::t() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			bout varchar(60) NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			t_cs int(10) unsigned NOT NULL DEFAULT 0,
			src varchar(10) NOT NULL DEFAULT 'analysis',
			verdict varchar(10) NOT NULL DEFAULT 'step',
			action varchar(10) NOT NULL DEFAULT '',
			directed varchar(5) NOT NULL DEFAULT '',
			reason varchar(10) NOT NULL DEFAULT '',
			start_cs int(10) unsigned DEFAULT NULL,
			end_cs int(10) unsigned DEFAULT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY one (bout,user_id,t_cs),
			KEY bout (bout)
		) $c;" );
	}

	/** The rows of one person on a bout, in the order of the video. */
	private static function rows( $tag, $uid ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE bout = %s AND user_id = %d ORDER BY t_cs, id', $tag, $uid ), ARRAY_A ); // phpcs:ignore
		// the database may compare without regard to capitals; YouTube IDs do differ by them
		return array_values( array_filter( (array) $rows, function ( $r ) use ( $tag ) {
			return $r['bout'] === $tag;
		} ) );
	}

	private static function out( $r ) {
		return array( 't' => (int) $r['t_cs'] / 100, 'src' => $r['src'], 'verdict' => $r['verdict'], 'action' => $r['action'], 'to' => $r['directed'], 'reason' => $r['reason'], 'start' => self::sec( $r['start_cs'] ), 'end' => self::sec( $r['end_cs'] ) );
	}

	/** Hundredths as seconds; null (not moved) stays null. */
	private static function sec( $cs ) {
		return null === $cs ? null : (int) $cs / 100;
	}

	public static function mine( $tag, $uid ) {
		return array_map( array( __CLASS__, 'out' ), self::rows( $tag, (int) $uid ) );
	}

	/** The analysis's step-ins of a bout, in its own order. */
	public static function found( $d ) {
		$out = array();
		foreach ( (array) ( $d['referee']['interventions'] ?? array() ) as $i ) {
			if ( is_array( $i ) && isset( $i['t_start'] ) && is_numeric( $i['t_start'] ) ) {
				$t     = round( (float) $i['t_start'], 2 );
				$out[] = array( 't' => $t, 'end' => isset( $i['t_end'] ) && is_numeric( $i['t_end'] ) ? max( $t, round( (float) $i['t_end'], 2 ) ) : $t ) + $i;
			}
		}
		return $out;
	}

	private static function bad( $msg, $status = 400 ) {
		return new WP_Error( 'tag', BCAR_Text::t( $msg ), array( 'status' => $status ) );
	}

	/**
	 * Saves one tag of this person on this bout ($b: the bout with its data): t, the verdict ('step', or 'none' when the
	 * analysis saw a step-in where there was none) and, for a step-in, what has been said so far of action, to and reason,
	 * and start and end (both, or neither) when the person moved them.
	 * Tagging the same moment again replaces the tag. Returns the tag as it was kept, or a WP_Error in plain words.
	 */
	public static function save( $b, $uid, $in ) {
		global $wpdb;
		$d   = is_array( $b['data'] ?? null ) ? $b['data'] : array();
		$uid = (int) $uid;
		$v   = $in['verdict'] ?? '';
		$a   = $in['action'] ?? '';
		$to  = $in['to'] ?? '';
		$why = $in['reason'] ?? '';
		if ( ! $uid || ! isset( $in['t'] ) || ! is_numeric( $in['t'] ) || ! in_array( $v, array( 'step', 'none' ), true )
			|| ! is_string( $a ) || ( '' !== $a && ! isset( self::ACTIONS[ $a ] ) )
			|| ( '' !== $to && ! in_array( $to, self::TO, true ) )
			|| ! is_string( $why ) || ( '' !== $why && ! isset( self::REASONS[ $why ] ) ) ) {
			return self::bad( 'That tag can’t be kept as it is.' );
		}
		list( $lo, $hi ) = BCAR_Tags::span( $d );
		$t               = (float) $in['t'];
		if ( $t < $lo || $t > $hi ) {
			return self::bad( 'That moment is not in this bout.' );
		}
		$step = 'step' === $v;
		$from = $step ? ( $in['start'] ?? null ) : null;
		$till = $step ? ( $in['end'] ?? null ) : null;
		if ( null !== $from || null !== $till ) {
			if ( ! is_numeric( $from ) || ! is_numeric( $till ) || $till < $from ) {
				return self::bad( 'That tag can’t be kept as it is.' );
			}
			if ( $from < $lo || $till > $hi ) {
				return self::bad( 'That moment is not in this bout.' );
			}
		}
		$row  = array( 'bout' => $b['tag'], 'user_id' => $uid, 't_cs' => BCAR_Tags::cs( $t ), 'src' => 'hand', 'verdict' => $v, 'action' => $step ? $a : '', 'directed' => $step ? $to : '', 'reason' => $step ? $why : '', 'start_cs' => null === $from ? null : BCAR_Tags::cs( $from ), 'end_cs' => null === $till ? null : BCAR_Tags::cs( $till ), 'updated_at' => gmdate( 'Y-m-d H:i:s' ) );
		$near = null;
		foreach ( self::found( $d ) as $i ) {
			$gap = abs( $i['t'] - $t );
			if ( $gap <= self::SNAP && ( null === $near || $gap < abs( $near - $t ) ) ) {
				$near = $i['t'];
			}
		}
		if ( null !== $near ) {
			$row['src']  = 'analysis';
			$row['t_cs'] = BCAR_Tags::cs( $near );
		} elseif ( ! $step ) {
			return self::bad( 'That tag can’t be kept as it is.' );   // "not a step-in" is only said of something the analysis found
		}
		$old = self::rows( $b['tag'], $uid );
		foreach ( $old as $o ) {
			if ( (int) $o['t_cs'] === $row['t_cs'] ) {
				return false !== $wpdb->update( self::t(), $row, array( 'id' => (int) $o['id'] ) ) ? self::out( $row ) : self::bad( 'The tag could not be saved.', 500 );
			}
		}
		if ( count( $old ) >= self::MAX ) {
			return self::bad( 'This bout has as many of your tags as it can take.' );
		}
		return $wpdb->insert( self::t(), $row ) ? self::out( $row ) : self::bad( 'The tag could not be saved.', 500 );
	}

	/** Takes one of this person's tags away again. Nothing to take away is fine too. */
	public static function remove( $tag, $uid, $in ) {
		global $wpdb;
		if ( ! is_array( $in ) || ! isset( $in['t'] ) || ! is_numeric( $in['t'] ) ) {
			return self::bad( 'That tag can’t be kept as it is.' );
		}
		foreach ( self::rows( $tag, (int) $uid ) as $o ) {
			if ( (int) $o['t_cs'] === BCAR_Tags::cs( $in['t'] ) ) {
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
	 * Everything tagged (docs/athlete-review.md says how it is read): for each bout, each moment with what each person
	 * said of it. People are their account's number here, and nothing else about them.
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
			$b     = BCAR_Store::by_tag( $tag );
			$d     = $b ? $b['data'] : array();
			$found = array();
			foreach ( self::found( $d ) as $i ) {
				$found[ BCAR_Tags::cs( $i['t'] ) ] = $i;
			}
			$events = array();
			foreach ( $rows as $r ) {
				$k = (int) $r['t_cs'];
				if ( ! isset( $events[ $k ] ) ) {
					list( $round, $clock ) = BCAR_Tags::round_of( $d, $k / 100 );
					$events[ $k ]          = array( 't' => $k / 100, 'round' => $round, 'clock' => $clock, 'found' => isset( $found[ $k ] ), 't_end' => isset( $found[ $k ] ) ? $found[ $k ]['end'] : null, 'tags' => array() );
				}
				$events[ $k ]['tags'][] = array( 'tagger' => (int) $r['user_id'], 'verdict' => $r['verdict'], 'action' => $r['action'] ? $r['action'] : null, 'directed_at' => $r['directed'] ? $r['directed'] : null, 'reason' => $r['reason'] ? $r['reason'] : null, 't_start' => self::sec( $r['start_cs'] ), 't_end' => self::sec( $r['end_cs'] ), 'at' => str_replace( ' ', 'T', $r['updated_at'] ) . 'Z' );
			}
			$bouts[] = array(
				'tag'          => $tag,
				'source_video' => $b ? $b['source_video'] : '',
				'referee'      => $b ? $b['referee'] : '',
				'analysed'     => $b ? $b['analysed'] : '',
				'data_sha'     => $b ? $b['data_sha'] : '',
				'found'        => count( $found ),
				'events'       => array_values( $events ),
			);
		}
		return array( 'format' => 'bcar-referee-tags/1', 'exported' => gmdate( 'Y-m-d\TH:i:s\Z' ), 'plugin' => BCAR_VERSION, 'actions' => self::ACTIONS, 'reasons' => self::REASONS, 'bouts' => $bouts );
	}
}
