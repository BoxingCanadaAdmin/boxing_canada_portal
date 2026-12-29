<?php
/**
 * Club audits: the Club Audit Checklist, filled in online by club auditors.
 *
 * - Boxing Canada names club auditors (`clubAuditor` on a participant's record: which provinces they audit in).
 * - An audit (s_clubAudits) is a draft only its auditor and Boxing Canada can see until it is submitted. The server
 *   then checks that it is complete, and locks it.
 * - An NSO Administrator reviews each submitted audit and decides: pass or not. Nothing is certified without that.
 * - A submitted audit can be read by its auditor, NSO Administrators, the PTSO Administrators of the club's
 *   province, and the club's manager and contacts.
 * - A club whose latest reviewed audit passed is a Boxing Canada Certified Club for 12 months from the audit date.
 *   The dates are kept on the club (`certifiedOn`, `certifiedUntil`) by the server only, and are public.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_Club_Audits {

	/** The checklist's items (the wording is CLUB_AUDIT_TOOL in source/portal-app.jsx, with the same keys). */
	const ITEMS = array( 'affiliation', 'roster', 'signage', 'conduct', 'concussion', 'eap', 'locker', 'safesport', 'headway', 'firstaid', 'screening', 'waivers', 'medicals', 'incidents', 'exits', 'platform', 'ropes', 'gear', 'conditions' );

	/** compliant, minor non-compliance, major non-compliance */
	const RATINGS = array( 'c', 'minor', 'major' );

	/** How long a passed audit certifies a club. */
	const VALID_MONTHS = 12;

	public static function init() {
		add_action( 'bcp_after_write', array( __CLASS__, 'after_write' ), 10, 5 );
		add_action(
			'rest_api_init',
			function () {
				register_rest_route( 'bcp/v1', '/clubs/certificate', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'certificate' ), 'permission_callback' => '__return_true' ) );
			}
		);
	}

	/* ------------------------------------------------------------------ Who */

	/** The provinces this person audits in: null = not an auditor, array() = all of Canada. */
	public static function auditor_provinces( $u ) {
		if ( ! is_array( $u ) || empty( $u['clubAuditor'] ) || ! is_array( $u['clubAuditor'] ) ) {
			return null;
		}
		$p = isset( $u['clubAuditor']['provinces'] ) ? (array) $u['clubAuditor']['provinces'] : array();
		return array_values( array_filter( array_map( 'strval', $p ) ) );
	}

	private static function same_name( $a, $b ) {
		$n = function ( $s ) { return trim( preg_replace( '/\s+/', ' ', strtolower( remove_accents( (string) $s ) ) ) ); };
		return '' !== $n( $a ) && $n( $a ) === $n( $b );
	}

	/** Is this person the club's manager, or one of its named contacts? */
	public static function runs_club( $u, $club ) {
		if ( ! is_array( $u ) || empty( $u['id'] ) || ! is_array( $club ) ) {
			return false;
		}
		if ( in_array( $u['id'], (array) ( isset( $club['contactIds'] ) ? $club['contactIds'] : array() ), true ) ) {
			return true;
		}
		return ! empty( $u['clubManagerOf'] ) && ( BCP_Access::has_role( $u, 'coach' ) || BCP_Access::has_role( $u, 'official' ) )
			&& isset( $u['province'], $club['province'], $club['name'] ) && $u['province'] === $club['province'] && self::same_name( $u['clubManagerOf'], $club['name'] );
	}

	/** The ids of the listed clubs this person manages or is a contact for. */
	public static function clubs_run_by( $u ) {
		$out = array();
		foreach ( BCP_Store::all( 's_clubs' ) as $id => $club ) {
			if ( self::runs_club( $u, $club ) ) {
				$out[] = (string) $id;
			}
		}
		return $out;
	}

	/** Auditors don't audit a club they manage, are a contact for, or are registered with. */
	private static function conflict( $u, $club ) {
		return self::runs_club( $u, $club ) || ( isset( $u['province'], $club['province'] ) && $u['province'] === $club['province'] && self::same_name( isset( $u['club'] ) ? $u['club'] : '', $club['name'] ) );
	}

	/* ------------------------------------------------------------------ Reading */

	public static function read( $d, $c ) {
		if ( 'nsoadmin' === $c['role'] || ( $c['id'] && isset( $d['auditorId'] ) && $d['auditorId'] === $c['id'] ) ) {
			return $d;
		}
		if ( ! $c['id'] || 'submitted' !== ( isset( $d['status'] ) ? $d['status'] : '' ) ) {
			return null;
		}
		if ( 'ptso' === $c['role'] && $c['province'] && isset( $d['province'] ) && $d['province'] === $c['province'] ) {
			return $d;
		}
		return isset( $d['clubId'] ) && in_array( (string) $d['clubId'], $c['clubIds'], true ) ? $d : null;
	}

	/** A club as this person may see it: who its contacts are is for administrators and the contact, its owner/operator for administrators and the club. */
	public static function read_club( $club, $c ) {
		if ( isset( $club['aka'] ) && ! BCP_Access::is_admin( $c ) ) {
			unset( $club['aka'] ); // spellings typed in Trackie, kept for matching
		}
		if ( isset( $club['ownerOperator'] ) && ! BCP_Access::is_admin( $c ) && ! ( isset( $club['id'] ) && in_array( (string) $club['id'], $c['clubIds'], true ) ) ) {
			unset( $club['ownerOperator'] );
		}
		if ( isset( $club['contactIds'] ) && ! BCP_Access::is_admin( $c ) ) {
			$club['contactIds'] = array_values( array_intersect( (array) $club['contactIds'], array( (string) $c['id'] ) ) );
			if ( ! $club['contactIds'] ) {
				unset( $club['contactIds'] );
			}
		}
		return $club;
	}

	public static function is_certified( $club ) {
		return ! empty( $club['certifiedUntil'] ) && (string) $club['certifiedUntil'] >= current_time( 'Y-m-d' );
	}

	/* ------------------------------------------------------------------ Writing */

	/** The club list can be edited by administrators, but certification only comes from audits. */
	public static function keep_certification( $old, $new ) {
		foreach ( array( 'certifiedOn', 'certifiedUntil' ) as $k ) {
			unset( $new[ $k ] );
			if ( is_array( $old ) && ! empty( $old[ $k ] ) ) {
				$new[ $k ] = $old[ $k ];
			}
		}
		return $new;
	}

	/** Only Boxing Canada names club auditors. */
	public static function keep_auditor( $old, $new ) {
		unset( $new['clubAuditor'] );
		if ( is_array( $old ) && ! empty( $old['clubAuditor'] ) ) {
			$new['clubAuditor'] = $old['clubAuditor'];
		}
		return $new;
	}

	private static function now() {
		return gmdate( 'Y-m-d\TH:i:s\Z' );
	}

	private static function text( $v, $max ) {
		return mb_substr( sanitize_textarea_field( is_scalar( $v ) ? (string) $v : '' ), 0, $max );
	}

	/** @return array [ 'ok' | 'skip' | 'deny', data, reason ] */
	public static function write( $doc_id, $old, $new, $c ) {
		$deny      = function ( $why ) { return array( 'deny', null, $why ); };
		$nso       = 'nsoadmin' === $c['role'];
		$mine      = $old && $c['id'] && isset( $old['auditorId'] ) && $old['auditorId'] === $c['id'];
		$submitted = $old && 'submitted' === $old['status'];
		if ( ! $c['id'] ) {
			return $deny( 'Sign in to work on club audits.' );
		}
		if ( null === $new ) {
			if ( null === $old || $nso || ( $mine && ! $submitted && empty( $old['reopened'] ) ) ) {
				return array( 'ok', null, '' );
			}
			return $deny( 'Only Boxing Canada can delete a submitted audit.' );
		}
		// Boxing Canada returns a submitted audit to its auditor to correct it.
		if ( $submitted ) {
			$dec     = isset( $new['decision'] ) && is_array( $new['decision'] ) ? $new['decision'] : array();
			$outcome = isset( $dec['outcome'] ) ? $dec['outcome'] : '';
			if ( $nso && 'submitted' === ( isset( $new['status'] ) ? $new['status'] : '' ) && in_array( $outcome, array( 'pass', 'fail' ), true ) ) {
				$out  = $old;
				$note = self::text( isset( $dec['note'] ) ? $dec['note'] : '', 2000 );
				if ( isset( $old['decision'] ) ) {
					if ( $old['decision']['outcome'] === $outcome && $old['decision']['note'] === $note ) {
						return array( 'skip', null, '' );
					}
					$out['pastDecisions'] = array_merge( isset( $old['pastDecisions'] ) ? (array) $old['pastDecisions'] : array(), array( $old['decision'] ) );
				}
				$out['decision']   = array( 'outcome' => $outcome, 'note' => $note, 'at' => self::now(), 'by' => $c['id'], 'byName' => trim( $c['doc']['firstName'] . ' ' . $c['doc']['lastName'] ) );
				$out['result']     = $outcome;
				$out['validUntil'] = 'pass' === $outcome ? self::valid_until( $old['auditDate'] ) : '';
				return array( 'ok', $out, '' );
			}
			if ( $nso && 'draft' === ( isset( $new['status'] ) ? $new['status'] : '' ) ) {
				$out             = $old;
				$out['status']   = 'draft';
				$out['reopened'] = array_merge(
					isset( $old['reopened'] ) ? (array) $old['reopened'] : array(),
					array( array( 'at' => self::now(), 'by' => $c['id'], 'submittedAt' => $old['submittedAt'], 'result' => isset( $old['result'] ) ? $old['result'] : '', 'note' => self::text( isset( $new['reopenNote'] ) ? $new['reopenNote'] : '', 500 ) ) )
				);
				foreach ( array( 'submittedAt', 'result', 'validUntil', 'counts', 'signature', 'decision' ) as $k ) {
					unset( $out[ $k ] );
				}
				return array( 'ok', $out, '' );
			}
			return $deny( 'This audit has been submitted, so it can’t be changed. Ask Boxing Canada to reopen it.' );
		}
		if ( $old && ! $mine ) {
			return $deny( 'Only the auditor can change this audit.' );
		}
		$provinces = self::auditor_provinces( $c['doc'] );
		if ( null === $provinces ) {
			return $deny( 'Only club auditors named by Boxing Canada can fill in club audits.' );
		}
		$club_id = $old ? $old['clubId'] : ( isset( $new['clubId'] ) && is_scalar( $new['clubId'] ) ? (string) $new['clubId'] : '' );
		$club    = BCP_Store::get( 's_clubs', BCP_Store::safe_id( $club_id ) );
		if ( ! $club ) {
			return $deny( 'That club isn’t in the club list.' );
		}
		$prov = isset( $club['province'] ) ? $club['province'] : '';
		if ( $provinces && ! in_array( $prov, $provinces, true ) ) {
			return $deny( 'You aren’t an auditor for that province.' );
		}
		if ( self::conflict( $c['doc'], $club ) ) {
			return $deny( 'You can’t audit your own club.' );
		}

		$out = $old ? $old : array(
			'id'        => $doc_id,
			'clubId'    => $club_id,
			'auditorId' => $c['id'],
			'createdAt' => self::now(),
		);
		$out['clubName']    = $club['name'];
		$out['clubCity']    = isset( $club['city'] ) ? $club['city'] : '';
		$out['province']    = $prov;
		$out['auditorName'] = trim( $c['doc']['firstName'] . ' ' . $c['doc']['lastName'] );
		$out['updatedAt']   = self::now();
		$out['status']      = 'draft';
		$out['auditDate']   = isset( $new['auditDate'] ) && is_string( $new['auditDate'] ) && preg_match( '/^(\d{4})-(\d\d)-(\d\d)$/', $new['auditDate'], $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $new['auditDate'] : '';
		$out['summary']     = self::text( isset( $new['summary'] ) ? $new['summary'] : '', 4000 );
		$out['ownerOperator'] = trim( sanitize_text_field( self::text( isset( $new['ownerOperator'] ) ? $new['ownerOperator'] : '', 120 ) ) );
		$answers            = array();
		$in                 = isset( $new['answers'] ) && is_array( $new['answers'] ) ? $new['answers'] : array();
		foreach ( self::ITEMS as $k ) {
			$a      = isset( $in[ $k ] ) && is_array( $in[ $k ] ) ? $in[ $k ] : array();
			$rating = isset( $a['rating'] ) && in_array( $a['rating'], self::RATINGS, true ) ? $a['rating'] : '';
			$notes  = self::text( isset( $a['notes'] ) ? $a['notes'] : '', 4000 );
			if ( $rating || '' !== $notes ) {
				$answers[ $k ] = array( 'rating' => $rating, 'notes' => $notes );
			}
		}
		$out['answers'] = $answers ? $answers : new stdClass();
		if ( isset( $new['_o'] ) ) {
			$out['_o'] = $new['_o'];
		}
		if ( 'submitted' !== ( isset( $new['status'] ) ? $new['status'] : '' ) ) {
			return array( 'ok', $out, '' );
		}

		// Submitting: complete, dated and signed.
		$counts = array( 'c' => 0, 'minor' => 0, 'major' => 0 );
		foreach ( self::ITEMS as $k ) {
			if ( empty( $answers[ $k ]['rating'] ) ) {
				return $deny( 'Rate every item before you submit the audit.' );
			}
			$counts[ $answers[ $k ]['rating'] ]++;
		}
		if ( '' === $out['auditDate'] || $out['auditDate'] > current_time( 'Y-m-d' ) ) {
			return $deny( 'Enter the date of the audit (today or earlier).' );
		}
		if ( '' === $out['ownerOperator'] ) {
			return $deny( 'Enter the name of the club’s owner/operator.' );
		}
		$sig = isset( $new['signature'] ) && is_array( $new['signature'] ) ? $new['signature'] : array();
		$by  = self::text( isset( $sig['name'] ) ? $sig['name'] : '', 120 );
		if ( '' === trim( $by ) || empty( $sig['agreed'] ) ) {
			return $deny( 'Sign the audit before you submit it.' );
		}
		$out['signature']   = array( 'name' => $by, 'agreed' => true, 'at' => self::now() );
		$out['counts']      = $counts;
		$out['result']      = '';   // until Boxing Canada decides
		$out['validUntil']  = '';
		$out['submittedAt'] = self::now();
		$out['status']      = 'submitted';
		return array( 'ok', $out, '' );
	}

	/** The last day a passed audit counts: the day before its anniversary, 12 months on. */
	public static function valid_until( $date ) {
		return gmdate( 'Y-m-d', strtotime( $date . 'T12:00:00Z +' . self::VALID_MONTHS . ' months -1 day' ) );
	}

	/* ------------------------------------------------------------------ The certificate */

	/**
	 * GET /clubs/certificate?club=ID: what goes on a certified club's certificate (the browser draws it), for the
	 * club's manager and contacts, the PTSO Administrators of its province and NSO Administrators. It carries the
	 * Executive Director's signature, so it is only given out while the club is certified.
	 */
	public static function certificate( WP_REST_Request $req ) {
		$c    = BCP_Access::context();
		$club = BCP_Store::get( 's_clubs', BCP_Store::safe_id( (string) $req->get_param( 'club' ) ) );
		$ok   = $c && $c['id'] && $club && empty( $club['deleted'] ) && (
			'nsoadmin' === $c['role']
			|| ( 'ptso' === $c['role'] && $c['province'] && isset( $club['province'] ) && $club['province'] === $c['province'] )
			|| in_array( (string) $club['id'], $c['clubIds'], true )
		);
		if ( ! $ok ) {
			return new WP_Error( 'bcp_forbidden', 'Only the club, its PTSO and Boxing Canada can get its certificate.', array( 'status' => 403 ) );
		}
		if ( ! self::is_certified( $club ) ) {
			return new WP_Error( 'bcp_not_certified', 'Only a club that is certified now has a certificate.', array( 'status' => 409 ) );
		}
		$sig = BCP_Store::get( 's_signatures', 'ed' );
		$res = new WP_REST_Response(
			array(
				'club'           => $club['name'],
				'owner'          => isset( $club['ownerOperator'] ) ? trim( (string) $club['ownerOperator'] ) : '',
				'certifiedOn'    => $club['certifiedOn'],
				'certifiedUntil' => $club['certifiedUntil'],
				'signature'      => is_array( $sig ) && ! empty( $sig['image'] ) ? array_intersect_key( $sig, array_flip( array( 'image', 'name', 'titleEn', 'titleFr' ) ) ) : null,
			)
		);
		$res->header( 'Cache-Control', 'no-store, private' );
		return $res;
	}

	/* ------------------------------------------------------------------ After a change */

	public static function after_write( $coll, $id, $old, $new, $c ) {
		if ( 's_clubAudits' !== $coll ) {
			return;
		}
		$d    = $new ? $new : $old;
		$was  = $old && 'submitted' === $old['status'];
		$is   = $new && 'submitted' === $new['status'];
		if ( ! $d || ( ! $was && ! $is ) ) {
			return;
		}
		// a confirmed pass puts the owner/operator the auditor recorded on the club, for its certificate
		if ( $is && 'pass' === $new['result'] && ( empty( $old['result'] ) || 'pass' !== $old['result'] ) && ! empty( $new['ownerOperator'] ) ) {
			$sid  = BCP_Store::safe_id( $d['clubId'] );
			$club = BCP_Store::get( 's_clubs', $sid );
			if ( $club && ( ! isset( $club['ownerOperator'] ) || $club['ownerOperator'] !== $new['ownerOperator'] ) ) {
				$club['ownerOperator'] = $new['ownerOperator'];
				BCP_Store::put( 's_clubs', $sid, $club );
			}
		}
		self::refresh_certification( $d['clubId'] );
		if ( $is && ! $was ) {
			self::tell_people( $d, 'Club audit submitted: ' . $d['clubName'] . ' (' . $d['province'] . '). Boxing Canada will review it.' );
			BCP_REST::notify( 'role:nsoadmin', 'Club audit to review: ' . $d['clubName'] . ' (' . $d['province'] . ').', 'AUDITS' );
		} elseif ( $is && ! empty( $new['result'] ) && ( empty( $old['result'] ) || $old['result'] !== $new['result'] ) ) {
			$text = 'pass' === $new['result'] ? 'Boxing Canada confirmed the audit of ' . $d['clubName'] . '. It is a Boxing Canada Certified Club until ' . $new['validUntil'] . '. Its certificate is in Club Audits.' : 'Boxing Canada reviewed the audit of ' . $d['clubName'] . '. The club did not pass.';
			self::tell_people( $d, $text );
			BCP_REST::notify( $d['auditorId'], $text, 'AUDITS' );
		} elseif ( $was && $new && ! $is ) {
			BCP_REST::notify( $d['auditorId'], 'Boxing Canada reopened your audit of ' . $d['clubName'] . ' so you can correct it.', 'AUDITS' );
		}
	}

	/** The club's latest reviewed audit decides: a newer one that didn't pass ends the certification; one still waiting for review changes nothing. */
	public static function refresh_certification( $club_id ) {
		$sid  = BCP_Store::safe_id( $club_id );
		$club = BCP_Store::get( 's_clubs', $sid );
		if ( ! $club ) {
			return;
		}
		$last = null;
		BCP_Store::each(
			's_clubAudits',
			function ( $id, $a ) use ( &$last, $club_id ) {
				if ( is_array( $a ) && 'submitted' === $a['status'] && ! empty( $a['result'] ) && $a['clubId'] === $club_id && ( ! $last || strcmp( $a['auditDate'] . $a['submittedAt'], $last['auditDate'] . $last['submittedAt'] ) > 0 ) ) {
					$last = $a;
				}
			}
		);
		$pass = $last && 'pass' === $last['result'];
		$next = self::keep_certification( $pass ? array( 'certifiedOn' => $last['auditDate'], 'certifiedUntil' => $last['validUntil'] ) : null, $club );
		if ( $next != $club ) { // phpcs:ignore Universal.Operators.StrictComparisons -- same keys and values, in any order
			BCP_Store::put( 's_clubs', $sid, $next );
		}
	}

	/** Tell the province's administrators, and the club's manager and contacts. */
	private static function tell_people( $a, $text ) {
		$club = BCP_Store::get( 's_clubs', BCP_Store::safe_id( $a['clubId'] ) );
		$to   = array();
		BCP_Store::each(
			's_users',
			function ( $id, $u ) use ( &$to, $a, $club ) {
				if ( ! is_array( $u ) || empty( $u['id'] ) || $u['id'] === $a['auditorId'] || 'approved' !== ( isset( $u['status'] ) ? $u['status'] : '' ) ) {
					return;
				}
				if ( ( 'ptso' === $u['role'] && isset( $u['province'] ) && $u['province'] === $a['province'] ) || self::runs_club( $u, $club ) ) {
					$to[] = $u['id'];
				}
			}
		);
		foreach ( $to as $uid ) {
			BCP_REST::notify( $uid, $text, 'AUDITS' );
		}
	}
}
