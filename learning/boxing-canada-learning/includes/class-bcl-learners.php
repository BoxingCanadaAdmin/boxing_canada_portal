<?php
/**
 * People on courses: enrolments, runs through a course, and results.
 *
 * For other plugins:
 *   action bcl_course_finished( $course, $user_id, $enrolment, $passed )   someone finished a course
 *   action bcl_enrolled( $course, $user_id, $status )                      someone was enrolled ('unpaid' = a price is owed)
 *   filter bcl_payment_url( '', $course, $user_id )                        a checkout page for an unpaid enrolment
 *   BCL_Learners::paid( $course_id, $user_id, $cents, $reference )         call when the money has arrived
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCL_Learners {

	public static function add( $course, $user_id, $status = 'active' ) {
		global $wpdb;
		$old = BCL_Access::enrolment( $course->id, $user_id );
		if ( $old ) {
			if ( $old->status !== $status && 'active' === $status ) {
				$wpdb->update( BCL_DB::t( 'enrolments' ), array( 'status' => 'active' ), array( 'id' => $old->id ) );
			}
			return;
		}
		$doc = BCL_Access::portal_doc( $user_id );
		$wpdb->insert(
			BCL_DB::t( 'enrolments' ),
			array(
				'course_id'   => $course->id,
				'user_id'     => $user_id,
				'participant' => $doc ? (string) ( ! empty( $doc['membershipId'] ) ? $doc['membershipId'] : $doc['id'] ) : '',
				'status'      => $status,
				'price_cents' => (int) $course->settings['price_cents'],
				'created_at'  => BCL_DB::now(),
			)
		);
		do_action( 'bcl_enrolled', $course, $user_id, $status );
	}

	public static function paid( $course_id, $user_id, $cents, $reference ) {
		global $wpdb;
		$course = BCL_DB::course( $course_id );
		if ( ! $course ) {
			return false;
		}
		self::add( $course, $user_id );
		return false !== $wpdb->update( BCL_DB::t( 'enrolments' ), array( 'paid_cents' => (int) $cents, 'payment_ref' => mb_substr( (string) $reference, 0, 190 ) ), array( 'course_id' => $course->id, 'user_id' => $user_id ) );
	}

	/* ---- attempts ---- */

	public static function attempt( $id ) {
		global $wpdb;
		$a = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . BCL_DB::t( 'attempts' ) . ' WHERE id = %d AND user_id = %d', $id, get_current_user_id() ) ); // phpcs:ignore
		if ( $a ) {
			$a->state = BCL_DB::json( $a->state );
		}
		return $a;
	}

	/** The signed-in person's runs through a course (not previews), latest first. */
	public static function attempts( $course_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT id, status, score, version, finished_at FROM ' . BCL_DB::t( 'attempts' ) . " WHERE course_id = %d AND user_id = %d AND status <> 'preview' ORDER BY id DESC", $course_id, get_current_user_id() ) ); // phpcs:ignore
	}

	/** Continue the run in progress, or begin a new one. Returns the attempt's id or WP_Error. */
	public static function start( $course, $preview ) {
		global $wpdb;
		$uid = get_current_user_id();
		$map = BCL_DB::map( $course, $preview ? 0 : $course->version );
		if ( $preview ) {
			$wpdb->delete( BCL_DB::t( 'attempts' ), array( 'course_id' => $course->id, 'user_id' => $uid, 'status' => 'preview' ) );
		} else {
			$runs = self::attempts( $course->id );
			if ( $runs && 'going' === $runs[0]->status ) {
				return (int) $runs[0]->id;
			}
			if ( $course->settings['max_tries'] && count( $runs ) >= $course->settings['max_tries'] ) {
				return new WP_Error( 'tries', 'You have used all your tries for this course.', array( 'status' => 403 ) );
			}
		}
		$wpdb->insert(
			BCL_DB::t( 'attempts' ),
			array(
				'course_id'  => $course->id,
				'user_id'    => $uid,
				'version'    => $preview ? 0 : $course->version,
				'state'      => wp_json_encode( BCL_Course::begin( $map ) ),
				'status'     => $preview ? 'preview' : 'going',
				'started_at' => BCL_DB::now(),
				'updated_at' => BCL_DB::now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/** Save where the learner is; when the course ended, work out the result. Returns the refreshed attempt or WP_Error. */
	public static function save( $course, $attempt, $map, $state ) {
		global $wpdb;
		$row = array( 'state' => wp_json_encode( $state ), 'rev' => $attempt->rev + 1, 'updated_at' => BCL_DB::now() );
		$end = ! empty( $state['ended'] );
		if ( $end ) {
			$r                  = BCL_Course::result( $map, $state, (int) $course->settings['pass_mark'] );
			$row['score']       = $r['score'];
			$row['finished_at'] = BCL_DB::now();
			if ( 'preview' !== $attempt->status ) {
				$row['status'] = $r['passed'] ? 'passed' : 'failed';
			}
		}
		// only if nothing else moved this run meanwhile (two tabs, a double click): a quiz try can't be used twice
		if ( ! $wpdb->update( BCL_DB::t( 'attempts' ), $row, array( 'id' => $attempt->id, 'rev' => $attempt->rev ) ) ) {
			return new WP_Error( 'moved', 'This course moved on in another window. Reload the page.', array( 'status' => 409 ) );
		}
		if ( $end && 'preview' !== $attempt->status ) {
			self::record( $course, $attempt->user_id, $r );
		}
		return self::attempt( $attempt->id );
	}

	/** Keep the person's best result: a pass stays a pass. */
	private static function record( $course, $user_id, $r ) {
		global $wpdb;
		$e = BCL_Access::enrolment( $course->id, $user_id );
		if ( ! $e ) {
			self::add( $course, $user_id );
			$e = BCL_Access::enrolment( $course->id, $user_id );
		}
		$better = ( $r['passed'] && 'passed' !== $e->result ) || ( $r['passed'] === ( 'passed' === $e->result ) && ( '' === $e->result || (float) $r['score'] > (float) $e->score ) );
		if ( $better ) {
			$wpdb->update( BCL_DB::t( 'enrolments' ), array( 'result' => $r['passed'] ? 'passed' : 'failed', 'score' => $r['score'], 'completed_at' => 'passed' === $e->result ? $e->completed_at : BCL_DB::now() ), array( 'id' => $e->id ) );
		}
		do_action( 'bcl_course_finished', $course, $user_id, BCL_Access::enrolment( $course->id, $user_id ), $r['passed'] );
	}

	/** Everyone on a course, for the people who run it. */
	public static function report( $course_id ) {
		global $wpdb;
		$tries = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, COUNT(*) AS n, MAX(updated_at) AS seen FROM ' . BCL_DB::t( 'attempts' ) . " WHERE course_id = %d AND status <> 'preview' GROUP BY user_id", $course_id ) ) as $a ) { // phpcs:ignore
			$tries[ $a->user_id ] = $a;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT e.*, u.display_name, u.user_email FROM ' . BCL_DB::t( 'enrolments' ) . " e LEFT JOIN {$wpdb->users} u ON u.ID = e.user_id WHERE e.course_id = %d ORDER BY u.display_name", $course_id ) ); // phpcs:ignore
		return array_map(
			function ( $e ) use ( $tries ) {
				$t = $tries[ $e->user_id ] ?? null;
				return array(
					'user'        => (int) $e->user_id,
					'name'        => (string) $e->display_name,
					'email'       => (string) $e->user_email,
					'participant' => $e->participant,
					'status'      => $e->status,
					'result'      => $e->result,
					'score'       => null === $e->score ? null : (float) $e->score,
					'completed'   => BCL_DB::iso( $e->completed_at ),
					'tries'       => $t ? (int) $t->n : 0,
					'seen'        => $t ? BCL_DB::iso( $t->seen ) : null,
					'paid'        => (int) $e->paid_cents,
				);
			},
			$rows
		);
	}
}
