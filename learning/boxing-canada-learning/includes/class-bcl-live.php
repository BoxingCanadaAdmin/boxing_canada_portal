<?php
/**
 * Live classes: the instructor's slide shown to everyone, quizzes answered together, attendance, and a video call
 * beside the slides. Browsers ask every few seconds what is on now; the slide only changes when the instructor moves.
 *
 * Video is either Daily (daily.co: a private room is made for the class with the website's key, everyone gets their own
 * pass to it) or any meeting link: Whereby and Jitsi rooms open beside the slides, Zoom, Teams and Google Meet, which
 * don't allow that, in their own window.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCL_Live {

	const SEEN_GAP = 45;   // seconds without a sign of life after which someone has left

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . BCL_DB::t( 'sessions' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore
	}

	public static function of_course( $course_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . BCL_DB::t( 'sessions' ) . ' WHERE course_id = %d ORDER BY starts_at DESC, id DESC', $course_id ) ); // phpcs:ignore
	}

	public static function summary( $s ) {
		return array( 'id' => (int) $s->id, 'course' => (int) $s->course_id, 'title' => $s->title, 'title_fr' => $s->title_fr, 'starts' => BCL_DB::iso( $s->starts_at ), 'minutes' => (int) $s->minutes, 'status' => $s->status, 'video' => $s->video );
	}

	/** Create or change a class. Returns its id or WP_Error. */
	public static function put( $course, $id, $d ) {
		global $wpdb;
		$when  = strtotime( (string) ( $d['starts'] ?? '' ) );
		$video = in_array( $d['video'] ?? '', array( 'daily', 'link' ), true ) ? $d['video'] : 'none';
		$url   = 'link' === $video ? esc_url_raw( trim( (string) ( $d['video_url'] ?? '' ) ), array( 'https' ) ) : '';
		if ( ! $when ) {
			return new WP_Error( 'when', 'Choose a date and time.', array( 'status' => 400 ) );
		}
		if ( 'link' === $video && ! $url ) {
			return new WP_Error( 'url', 'Paste the video meeting’s link (it starts with https://).', array( 'status' => 400 ) );
		}
		if ( '' !== trim( (string) ( $d['title'] ?? '' ) ) && '' === trim( (string) ( $d['title_fr'] ?? '' ) ) ) {
			return new WP_Error( 'french', 'Give the title in French too.', array( 'status' => 400 ) );
		}
		$row = array(
			'title'     => mb_substr( sanitize_text_field( $d['title'] ?? '' ), 0, 190 ),
			'title_fr'  => mb_substr( sanitize_text_field( $d['title_fr'] ?? '' ), 0, 190 ),
			'starts_at' => gmdate( 'Y-m-d H:i:s', $when ),
			'minutes'   => max( 5, min( 1440, (int) ( $d['minutes'] ?? 60 ) ) ),
			'video'     => $video,
			'video_url' => $url,
		);
		if ( $id ) {
			$wpdb->update( BCL_DB::t( 'sessions' ), $row, array( 'id' => $id, 'course_id' => $course->id ) );
			return $id;
		}
		$wpdb->insert( BCL_DB::t( 'sessions' ), $row + array( 'course_id' => $course->id, 'created_by' => get_current_user_id() ) );
		return (int) $wpdb->insert_id;
	}

	public static function remove( $id ) {
		global $wpdb;
		foreach ( array( 'attendance', 'answers' ) as $t ) {
			$wpdb->delete( BCL_DB::t( $t ), array( 'session_id' => $id ) );
		}
		$wpdb->delete( BCL_DB::t( 'sessions' ), array( 'id' => $id ) );
	}

	/** The instructor starts or ends the class, moves to a slide, or shows a quiz's answers. */
	public static function control( $s, $course, $d ) {
		global $wpdb;
		$row = array();
		$map = BCL_DB::map( $course, (int) $s->version );
		if ( 'start' === ( $d['do'] ?? '' ) ) {
			if ( ! $course->version ) {
				return new WP_Error( 'draft', 'Publish the course first.', array( 'status' => 409 ) );
			}
			$row = array( 'status' => 'live' );
			if ( ! $s->version || 'scheduled' === $s->status ) {
				$map = BCL_DB::map( $course, $course->version );
				$row += array( 'version' => $course->version, 'set_id' => $map['start'], 'at' => 0, 'reveal' => 0 );
			}
		} elseif ( 'end' === ( $d['do'] ?? '' ) ) {
			$row = array( 'status' => 'ended' );
		} elseif ( isset( $d['set'] ) ) {
			$sets = BCL_Course::sets( $map );
			$set  = (string) $d['set'];
			if ( ! isset( $sets[ $set ] ) || 'live' !== $s->status ) {
				return new WP_Error( 'set', 'Start the class first.', array( 'status' => 409 ) );
			}
			$row = array( 'set_id' => $set, 'at' => max( 0, min( count( $sets[ $set ]['items'] ) - 1, (int) ( $d['at'] ?? 0 ) ) ), 'reveal' => 0 );
		} elseif ( isset( $d['reveal'] ) ) {
			$row = array( 'reveal' => $d['reveal'] ? 1 : 0 );
		}
		if ( $row ) {
			$wpdb->update( BCL_DB::t( 'sessions' ), $row, array( 'id' => $s->id ) );
		}
		return self::get( $s->id );
	}

	/** Note that the person is here. Time only adds up while signs of life keep coming. */
	private static function seen( $s ) {
		global $wpdb;
		$uid = get_current_user_id();
		$t   = BCL_DB::t( 'attendance' );
		$a   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE session_id = %d AND user_id = %d", $s->id, $uid ) ); // phpcs:ignore
		if ( ! $a ) {
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $t (session_id, user_id, joined_at, last_seen, seconds) VALUES (%d, %d, %s, %s, 0)", $s->id, $uid, BCL_DB::now(), BCL_DB::now() ) ); // phpcs:ignore
			return;
		}
		$gap = time() - strtotime( $a->last_seen . ' UTC' );
		if ( $gap >= 15 ) {
			$wpdb->update( $t, array( 'last_seen' => BCL_DB::now(), 'seconds' => $a->seconds + ( $gap <= self::SEEN_GAP ? $gap : 0 ) ), array( 'id' => $a->id ) );
		}
	}

	/** What is on now, for the signed-in person. */
	public static function state( $s, $course, $host ) {
		global $wpdb;
		$out = array( 'status' => $s->status, 'set' => $s->set_id, 'at' => (int) $s->at, 'reveal' => (bool) $s->reveal, 'item' => null );
		if ( 'live' === $s->status ) {
			self::seen( $s );
			$sets = BCL_Course::sets( BCL_DB::map( $course, (int) $s->version ) );
			$item = $sets[ $s->set_id ]['items'][ (int) $s->at ] ?? null;
			if ( $item ) {
				// one order for the whole class, so the instructor can talk about "the second answer"
				$out['item'] = BCL_Course::mix( BCL_Course::public_item( $item, $host || $course->settings['show_notes'], $host || $s->reveal ), 'class' . $s->id );
				if ( 'quiz' === $item['type'] ) {
					$out['mine'] = self::mine( $s, $item );
					if ( $host ) {
						$out['tally'] = self::tally( $s, $item );
					}
				}
			}
		}
		if ( $host ) {
			$out['people'] = array();
			$t             = BCL_DB::t( 'attendance' );
			foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT a.user_id, a.last_seen, u.display_name FROM $t a LEFT JOIN {$wpdb->users} u ON u.ID = a.user_id WHERE a.session_id = %d ORDER BY u.display_name", $s->id ) ) as $a ) { // phpcs:ignore
				$out['people'][] = array( 'name' => (string) $a->display_name, 'here' => time() - strtotime( $a->last_seen . ' UTC' ) <= self::SEEN_GAP );
			}
		}
		return $out;
	}

	private static function mine( $s, $item ) {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . BCL_DB::t( 'answers' ) . ' WHERE session_id = %d AND user_id = %d AND item_id = %s', $s->id, get_current_user_id(), $item['id'] ) ); // phpcs:ignore
		if ( ! $r ) {
			return null;
		}
		$given = BCL_DB::json( $r->answers );
		return array(
			'answers' => (object) $given,
			'score'   => $s->reveal ? ( $r->possible > 0 ? round( 100 * $r->earned / $r->possible, 1 ) : 100 ) : null,
			'right'   => $s->reveal ? (object) BCL_Course::grade( $item, $given )['right'] : null,
		);
	}

	/** How the class answered: per question, how many chose each option and how many were right. */
	private static function tally( $s, $item ) {
		global $wpdb;
		$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT answers FROM ' . BCL_DB::t( 'answers' ) . ' WHERE session_id = %d AND item_id = %s', $s->id, $item['id'] ) ); // phpcs:ignore
		$out  = array( 'n' => count( $rows ), 'questions' => array() );
		foreach ( $item['questions'] as $q ) {
			$out['questions'][ $q['id'] ] = array( 'right' => 0, 'options' => array() );
		}
		foreach ( $rows as $r ) {
			$given = BCL_DB::json( $r );
			foreach ( BCL_Course::grade( $item, $given )['right'] as $qid => $ok ) {
				$out['questions'][ $qid ]['right'] += $ok ? 1 : 0;
				foreach ( is_array( $given[ $qid ] ?? null ) ? $given[ $qid ] : array() as $o ) {
					$out['questions'][ $qid ]['options'][ $o ] = ( $out['questions'][ $qid ]['options'][ $o ] ?? 0 ) + 1;
				}
			}
		}
		foreach ( $out['questions'] as &$q ) {
			$q['options'] = (object) $q['options'];
		}
		unset( $q );
		$out['questions'] = (object) $out['questions'];
		return $out;
	}

	public static function answer( $s, $course, $item_id, $answers ) {
		global $wpdb;
		$sets = BCL_Course::sets( BCL_DB::map( $course, (int) $s->version ) );
		$item = $sets[ $s->set_id ]['items'][ (int) $s->at ] ?? null;
		if ( 'live' !== $s->status || $s->reveal || ! $item || 'quiz' !== $item['type'] || $item['id'] !== $item_id ) {
			return new WP_Error( 'closed', 'The class has moved on from this quiz.', array( 'status' => 409 ) );
		}
		$g  = BCL_Course::grade( $item, $answers );
		$ok = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . BCL_DB::t( 'answers' ) . ' (session_id, user_id, item_id, earned, possible, answers) VALUES (%d, %d, %s, %f, %f, %s)', $s->id, get_current_user_id(), $item_id, $g['earned'], $g['possible'], wp_json_encode( BCL_Course::keep_answers( $item, $answers ) ) ) ); // phpcs:ignore
		return $ok ? true : new WP_Error( 'twice', 'You have already answered this quiz.', array( 'status' => 409 ) );
	}

	/** Attendance and quiz scores of a class. */
	public static function report( $s ) {
		global $wpdb;
		$score = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, SUM(earned) AS e, SUM(possible) AS p FROM ' . BCL_DB::t( 'answers' ) . ' WHERE session_id = %d GROUP BY user_id', $s->id ) ) as $r ) { // phpcs:ignore
			$score[ $r->user_id ] = $r->p > 0 ? round( 100 * $r->e / $r->p, 1 ) : null;
		}
		$out = array();
		$t   = BCL_DB::t( 'attendance' );
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT a.*, u.display_name, u.user_email FROM $t a LEFT JOIN {$wpdb->users} u ON u.ID = a.user_id WHERE a.session_id = %d ORDER BY u.display_name", $s->id ) ) as $a ) { // phpcs:ignore
			$out[] = array( 'name' => (string) $a->display_name, 'email' => (string) $a->user_email, 'joined' => BCL_DB::iso( $a->joined_at ), 'minutes' => (int) round( $a->seconds / 60 ), 'score' => $score[ $a->user_id ] ?? null );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ video */

	private static function daily( $path, $body = null ) {
		$res = wp_remote_request(
			'https://api.daily.co/v1/' . $path,
			array(
				'method'  => null === $body ? 'GET' : 'POST',
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'Bearer ' . BCL_DB::setting( 'daily_key' ), 'Content-Type' => 'application/json' ),
				'body'    => null === $body ? null : wp_json_encode( $body ),
			)
		);
		$d = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
		return is_array( $d ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ? $d : null;
	}

	/** Does the key work? */
	public static function daily_ok() {
		return null !== self::daily( 'rooms?limit=1' );
	}

	/** The video call for the signed-in person: { kind: none | frame | link, url }. */
	public static function video( $s, $host, $lang ) {
		if ( 'link' === $s->video ) {
			$h     = strtolower( (string) wp_parse_url( $s->video_url, PHP_URL_HOST ) );
			$frame = preg_match( '/(^|\.)(whereby\.com|daily\.co|8x8\.vc)$/', $h );
			return array( 'kind' => $frame ? 'frame' : 'link', 'url' => $s->video_url );
		}
		if ( 'daily' !== $s->video ) {
			return array( 'kind' => 'none', 'url' => '' );
		}
		if ( 'live' !== $s->status ) {
			return new WP_Error( 'wait', 'The video starts with the class.', array( 'status' => 409 ) );
		}
		$fail = new WP_Error( 'video', 'The video service did not answer. The slides still work; try the video again in a moment.', array( 'status' => 502 ) );
		$name = 'bcl-' . (int) $s->id . '-' . substr( wp_hash( 'bcl-room-' . $s->id ), 0, 10 );
		$end  = time() + $s->minutes * MINUTE_IN_SECONDS + 6 * HOUR_IN_SECONDS;
		$room = self::daily( 'rooms/' . $name );
		if ( ! $room || ( ! empty( $room['config']['exp'] ) && $room['config']['exp'] < time() + HOUR_IN_SECONDS ) ) {
			$props = array( 'properties' => array( 'exp' => $end, 'eject_at_room_exp' => true, 'enable_screenshare' => true ) );
			$made  = self::daily( $room ? 'rooms/' . $name : 'rooms', $props + ( $room ? array() : array( 'name' => $name, 'privacy' => 'private' ) ) );
			$room  = $made ? $made : self::daily( 'rooms/' . $name );   // two people at once: the other one made it
		}
		if ( ! $room || empty( $room['url'] ) ) {
			return $fail;
		}
		$pass = self::daily( 'meeting-tokens', array( 'properties' => array( 'room_name' => $name, 'is_owner' => (bool) $host, 'user_name' => wp_get_current_user()->display_name, 'exp' => $end ) ) );
		if ( ! $pass || empty( $pass['token'] ) ) {
			return $fail;
		}
		return array( 'kind' => 'frame', 'url' => add_query_arg( array( 't' => rawurlencode( $pass['token'] ), 'lang' => 'fr' === $lang ? 'fr' : 'en' ), $room['url'] ) );
	}
}
