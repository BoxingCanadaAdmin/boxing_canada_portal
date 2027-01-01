<?php
/**
 * Access rules: who may read and change each kind of record.
 *
 * Every record leaves the server only after read() approves it, sometimes in a
 * reduced "status only" form (for example a club manager sees that a boxer's
 * Annual Medical is valid, not its clinical contents). Every change from a
 * browser passes through write() first. These rules mirror the portal's
 * screens, so the browser cannot be used to see or change more than its
 * screens allow.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_Access {

	const ADMIN_ROLES    = array( 'ptso', 'nsoadmin' );
	const CLINICAL       = array( 's_annualMedicals', 's_ringsideExams', 's_restPeriodExams' );
	const ADMIN_ONLY_COL = array( 's_programs', 's_nccp', 's_logos', 's_docs', 's_interests' );

	/** User fields only administrators can change. */
	const PROTECTED_USER_FIELDS = array( 'role', 'status', 'province', 'membershipId', 'nationalTeam', 'ntHistory', 'certs', 'certHistory', 'evaluatorPrograms', 'clubManagerOf', 'clubManagerSince', 'activation', 'trackie', 'trackieSyncedAt', 'classification', 'classHistory', 'testData', 'wpUserId', 'nccp', 'roles', 'nccpLinked', 'cssp', 'trackieEdits', 'trackieHeld', 'legacyIds', 'materials', 'offQuals', 'nonMember', 'paperBook', 'eventAdmin', 'adminLog', 'clubAuditor', 'photo' );

	/** Fields of a member visible to other members. */
	const PROFILE_FIELDS = array( 'id', 'firstName', 'lastName', 'honorific', 'role', 'gender', 'province', 'club', 'membershipId', 'status', 'classification', 'nationalTeam', 'certs', 'evaluatorPrograms', 'clubManagerOf', 'nccp', 'roles', '_o' );

	/**
	 * NSO Event Administrator: an approved NSO or PTSO Administrator who was also given the management of every event in
	 * the Competitions app (`eventAdmin` on their record). Being an administrator of the portal does not include it. The
	 * Competitions app asks this.
	 */
	public static function is_event_admin( $u ) {
		return is_array( $u ) && ! empty( $u['eventAdmin'] ) && isset( $u['role'], $u['status'] ) && 'approved' === $u['status'] && in_array( $u['role'], self::ADMIN_ROLES, true );
	}

	/**
	 * Only an NSO Administrator gives or takes away NSO Event Administrator access. It ends when the person stops being
	 * an administrator, so it does not come back by itself if they are made one again.
	 */
	private static function keep_event_admin( $old, $new, $c ) {
		$on = 'nsoadmin' === $c['role'] ? ! empty( $new['eventAdmin'] ) : ! empty( $old['eventAdmin'] );
		unset( $new['eventAdmin'] );
		if ( $on && isset( $new['role'] ) && in_array( $new['role'], self::ADMIN_ROLES, true ) ) {
			$new['eventAdmin'] = true;
		}
		return $new;
	}

	/** A member's NCCP #: one Boxing Canada linked by hand to a Locker record wins, then Trackie, then the profile. */
	public static function nccp_of( $u ) {
		foreach ( array( isset( $u['nccpLinked'] ) ? $u['nccpLinked'] : '', isset( $u['trackie']['NCCP #'] ) ? $u['trackie']['NCCP #'] : '', isset( $u['nccp'] ) ? $u['nccp'] : '' ) as $v ) {
			$v = trim( (string) $v );
			if ( '' !== $v ) {
				return $v;
			}
		}
		return '';
	}

	/* ------------------------------------------------------------------
	 * Who is asking
	 * ------------------------------------------------------------------ */

	private static $ctx = null;

	/**
	 * The access context for this request.
	 * Roles: public, guardian, boxer, coach, official, medical, ptso, nsoadmin.
	 */
	/** Roles a member can hold together (a Senior boxer who is also a coach); u.roles lists them all. */
	const MULTI_ROLES = array( 'boxer', 'coach', 'official' );

	/** Every role the member holds: their main role plus any in u.roles. */
	public static function roles_of( $u ) {
		if ( ! is_array( $u ) || empty( $u['role'] ) ) {
			return array();
		}
		$r = array( $u['role'] );
		foreach ( (array) ( isset( $u['roles'] ) ? $u['roles'] : array() ) as $x ) {
			if ( in_array( $x, self::MULTI_ROLES, true ) ) {
				$r[] = $x;
			}
		}
		return array_values( array_unique( $r ) );
	}

	public static function has_role( $u, $role ) {
		if ( ! is_array( $u ) ) {
			return false;
		}
		if ( isset( $u['role'] ) && $u['role'] === $role ) {
			return true;
		}
		return ! empty( $u['roles'] ) && in_array( $role, self::MULTI_ROLES, true ) && in_array( $role, (array) $u['roles'], true );
	}

	/** The role a member with several roles has chosen to use the portal as (their main role otherwise). */
	public static function active_role( $doc, $wp_user_id ) {
		$want = $wp_user_id ? (string) get_user_meta( $wp_user_id, 'bcp_active_role', true ) : '';
		return ( $want && in_array( $want, self::roles_of( $doc ), true ) ) ? $want : $doc['role'];
	}

	public static function context( $guardian_code = '' ) {
		if ( null !== self::$ctx ) {
			return self::$ctx;
		}
		$c = array(
			'role'      => 'public',
			'id'        => null,
			'doc'       => null,
			'province'  => null,
			'coached'   => array(),
			'club'      => null,
			'clubBoxers' => array(),
			'events'    => array(),
			'evalFor'   => array(),
			'evalNccp'  => array(),
			'clubNccp'  => array(),
			'clubIds'   => array(),
			'child'     => null,
			'code'      => null,
			'wp'        => get_current_user_id(),
		);
		$view = BCP_View_As::view();   // an NSO Administrator looking at the portal as this person
		$doc  = $view ? $view['doc'] : BCP_Accounts::portal_user_for_wp( $c['wp'] );
		if ( $doc && 'approved' === ( isset( $doc['status'] ) ? $doc['status'] : '' ) ) {
			$c['role']     = $view ? $view['role'] : self::active_role( $doc, $c['wp'] );
			$c['id']       = $doc['id'];
			$c['doc']      = $doc;
			$c['province'] = isset( $doc['province'] ) ? $doc['province'] : null;
			// One pass over the members (read a few hundred at a time, not all kept in memory): the boxers this
			// person coaches and, for a club manager, the club's boxers and coaches.
			$club = ! empty( $doc['clubManagerOf'] ) && ( self::has_role( $doc, 'coach' ) || self::has_role( $doc, 'official' ) ) ? $doc['clubManagerOf'] : null;
			$c['club'] = $club;
			$c['clubIds'] = self::is_admin( $c ) ? array() : BCP_Club_Audits::clubs_run_by( $doc );   // listed clubs whose audits they may read
			BCP_Store::each(
				's_users',
				function ( $id, $u ) use ( &$c, $doc, $club ) {
					if ( ! is_array( $u ) || empty( $u['id'] ) ) {
						return;
					}
					$boxer = self::has_role( $u, 'boxer' );
					if ( $boxer && ! empty( $u['selectedCoachIds'] ) && in_array( $doc['id'], (array) $u['selectedCoachIds'], true ) ) {
						$c['coached'][] = $u['id'];
					}
					if ( $club && isset( $u['club'] ) && $u['club'] === $club ) {
						if ( $boxer ) {
							$c['clubBoxers'][] = $u['id'];
						}
						if ( '' !== self::nccp_of( $u ) && self::has_role( $u, 'coach' ) ) {
							$c['clubNccp'][ self::nccp_of( $u ) ] = true;   // the club's coaches' NCCP numbers, looked up per Locker record
						}
					}
				}
			);
			foreach ( BCP_Store::all( 's_events' ) as $ev ) {
				$staff = array_merge( array_column( (array) ( isset( $ev['officials'] ) ? $ev['officials'] : array() ), 'userId' ), (array) ( isset( $ev['physicianIds'] ) ? $ev['physicianIds'] : array() ) );
				if ( in_array( $doc['id'], $staff, true ) ) {
					$c['events'][] = $ev['id'];
				}
			}
			foreach ( BCP_Store::all( 's_evalRequests' ) as $r ) {
				if ( isset( $r['assignedEvaluatorId'] ) && $r['assignedEvaluatorId'] === $doc['id'] ) {
					$c['evalFor'][] = $r['requesterId'];
					if ( ! empty( $r['nccp'] ) ) {
						$c['evalNccp'][] = (string) $r['nccp'];
					}
				}
			}
			// The Locker courses this person took: they may see who facilitated those.
			if ( ! self::is_admin( $c ) && '' !== self::nccp_of( $doc ) ) {
				$c['myNccp'] = self::nccp_of( $doc );
				$rec = BCP_Store::get( 's_nccp', BCP_Store::safe_id( self::nccp_of( $doc ) ) );
				foreach ( is_array( $rec ) && isset( $rec['events'] ) ? (array) $rec['events'] : array() as $e ) {
					if ( ! empty( $e['eventId'] ) ) {
						$c['myCourses'][] = (string) $e['eventId'];
					}
				}
			}
		} elseif ( $guardian_code ) {
			$g = self::guardian_code( $guardian_code );
			if ( $g ) {
				$c['role']  = 'guardian';
				$c['child'] = $g['boxerId'];
				$c['code']  = $g['code'];
			}
		}
		self::$ctx = $c;
		return $c;
	}

	public static function reset_context() {
		self::$ctx = null;
	}

	/** A key that changes whenever what this person may see changes. */
	public static function scope_key( $c ) {
		$doc = $c['doc'] ? $c['doc'] : array();
		return md5( wp_json_encode( array( $c['role'], $c['id'], $c['province'], $c['coached'], $c['club'], $c['clubBoxers'], $c['events'], $c['evalFor'], $c['evalNccp'], $c['child'], $c['clubIds'], isset( $doc['nationalTeam'] ) ? $doc['nationalTeam'] : null, isset( $c['myCourses'] ) ? $c['myCourses'] : array(), isset( $c['myNccp'] ) ? $c['myNccp'] : '' ) ) );
	}

	public static function guardian_code( $code ) {
		$code = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $code ) );
		if ( '' === $code ) {
			return null;
		}
		$g = BCP_Store::find( 's_guardianCodes', function ( $x ) use ( $code ) { return isset( $x['code'] ) && strtoupper( $x['code'] ) === $code; } );
		if ( ! $g || strtotime( $g['expiresAt'] ) < time() ) {
			return null;
		}
		return $g;
	}

	/* ------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------ */

	public static function is_admin( $c ) {
		return in_array( $c['role'], self::ADMIN_ROLES, true );
	}

	private static function user( $id ) {
		static $one = array();
		$sid = BCP_Store::safe_id( $id );
		if ( BCP_Store::cached( 's_users' ) ) {
			$all = BCP_Store::all( 's_users' );
			return isset( $all[ $sid ] ) ? $all[ $sid ] : null;
		}
		if ( ! array_key_exists( $sid, $one ) ) {   // one record at a time, not the whole membership
			$one[ $sid ] = BCP_Store::get( 's_users', $sid );
		}
		return $one[ $sid ];
	}

	public static function province_of( $user_id ) {
		$u = self::user( $user_id );
		return $u && isset( $u['province'] ) ? $u['province'] : null;
	}

	/** Full clinical access to a boxer's records. */
	public static function clinical_full( $c, $boxer_id ) {
		if ( in_array( $c['role'], array( 'nsoadmin', 'medical' ), true ) ) {
			return true;
		}
		if ( 'ptso' === $c['role'] ) {
			return self::province_of( $boxer_id ) === $c['province'];
		}
		return $boxer_id === $c['id'] || in_array( $boxer_id, $c['coached'], true );
	}

	/** Status-only access (eligibility, readiness) to a boxer. */
	private static function status_access( $c, $boxer_id ) {
		if ( self::is_admin( $c ) ) {
			return true;
		}
		if ( in_array( $boxer_id, $c['clubBoxers'], true ) ) {
			return true;
		}
		if ( 'official' === $c['role'] ) {
			foreach ( BCP_Store::all( 's_events' ) as $ev ) {
				if ( in_array( $ev['id'], $c['events'], true ) && in_array( $boxer_id, (array) $ev['registeredBoxerIds'], true ) ) {
					return true;
				}
			}
		}
		return false;
	}

	private static function pick( $doc, $keys ) {
		return array_intersect_key( $doc, array_flip( $keys ) );
	}

	private static function profile( $u, $c ) {
		$p = self::pick( $u, self::PROFILE_FIELDS );
		if ( isset( $u['nationalTeam'] ) && is_array( $u['nationalTeam'] ) ) {
			$p['nationalTeam'] = self::pick( $u['nationalTeam'], array( 'level' ) );
		}
		// Coaches' NCCP level is shown to boxers choosing a coach.
		if ( self::has_role( $u, 'coach' ) && isset( $u['trackie'] ) && is_array( $u['trackie'] ) ) {
			$p['trackie'] = self::pick( $u['trackie'], array( 'COACH LEVEL', 'CLUB NAME' ) );
		}
		if ( isset( $u['trackieCoachLevel'] ) ) {
			$p['trackieCoachLevel'] = $u['trackieCoachLevel'];
		}
		// Coaches, officials and medical staff see boxers' dates of birth (age categories); other boxers don't.
		if ( self::has_role( $u, 'boxer' ) && in_array( $c['role'], array( 'coach', 'official', 'medical' ), true ) && isset( $u['dob'] ) ) {
			$p['dob'] = $u['dob'];
		}
		$p['selectedCoachIds'] = in_array( $c['role'], array( 'coach', 'official', 'medical' ), true ) && isset( $u['selectedCoachIds'] ) ? $u['selectedCoachIds'] : array();
		$p['_profile'] = true;
		return $p;
	}

	private static function name_of( $id ) {
		$u = self::user( $id );
		return $u ? trim( ( isset( $u['firstName'] ) ? $u['firstName'] : '' ) . ' ' . ( isset( $u['lastName'] ) ? $u['lastName'] : '' ) ) : '';
	}

	private static function strip_secrets( $u ) {
		unset( $u['password'] );
		return $u;
	}

	/* ------------------------------------------------------------------
	 * Reading
	 * ------------------------------------------------------------------ */

	/**
	 * What this person may see of a document: the document, a reduced copy, or null.
	 */
	public static function read( $coll, $doc_id, $d, $c ) {
		if ( ! is_array( $d ) ) {
			return null;
		}
		$role  = $c['role'];
		$admin = self::is_admin( $c );
		$me    = $c['id'];
		$authd = ! in_array( $role, array( 'public', 'guardian' ), true );

		switch ( $coll ) {
			case 'meta':
				if ( 'nccp' === $doc_id ) {
					return $authd ? $d : null;
				}
				if ( 'orgProfiles' === $doc_id && ! $authd ) {
					if ( isset( $d['v'] ) && is_array( $d['v'] ) ) {
						$d['v'] = BCP_Leader_Photos::for_public( $d['v'] );
					}
					return $d;
				}
				return $d;

			case 's_logos':
				return $d;

			case 's_programs':
				return $authd ? $d : null;

			case 's_users':
				$d = self::strip_secrets( $d );
				if ( 'nsoadmin' === $role || 'ptso' === $role || 'medical' === $role || $d['id'] === $me ) {
					return $d;
				}
				if ( 'guardian' === $role ) {
					return $d['id'] === $c['child'] ? $d : ( self::has_role( $d, 'coach' ) ? self::profile( $d, $c ) : null );
				}
				if ( 'public' === $role ) {
					return null;
				}
				if ( in_array( $d['id'], $c['coached'], true ) ) {
					return $d;
				}
				if ( in_array( $d['id'], $c['evalFor'], true ) ) {
					return self::for_evaluator( $d, $c );
				}
				return self::profile( $d, $c );

			case 's_annualMedicals':
			case 's_ringsideExams':
			case 's_restPeriodExams':
				$bid = isset( $d['boxerId'] ) ? $d['boxerId'] : '';
				if ( $authd && self::clinical_full( $c, $bid ) ) {
					return $d;
				}
				if ( $authd && self::status_access( $c, $bid ) ) {
					if ( 's_annualMedicals' === $coll ) {
						return self::pick( $d, array( 'id', 'boxerId', 'examDate', '_o' ) ) + array( '_statusOnly' => true );
					}
					if ( 's_restPeriodExams' === $coll ) {
						return self::pick( $d, array( 'id', 'boxerId', 'eventId', 'startDate', 'days', 'dueDate', 'completed', 'isFitToBox', '_o' ) ) + array( '_statusOnly' => true );
					}
				}
				return null;

			case 's_preBoutQuestionnaires':
				$bid = isset( $d['boxerId'] ) ? $d['boxerId'] : '';
				if ( $authd && self::clinical_full( $c, $bid ) ) {
					return $d;
				}
				if ( $authd && ( self::status_access( $c, $bid ) || ( 'official' === $role && in_array( $d['eventId'], $c['events'], true ) ) ) ) {
					$o = self::pick( $d, array( 'id', 'eventId', 'boxerId', '_o' ) );
					foreach ( array( 'boxer', 'coach', 'nonPregnancy' ) as $part ) {
						$o[ $part ] = ! empty( $d[ $part ]['savedAt'] ) ? array( 'savedAt' => $d[ $part ]['savedAt'] ) : null;
					}
					return $o + array( '_statusOnly' => true );
				}
				return null;

			case 's_scatScreens':
				$bid = isset( $d['boxerId'] ) ? $d['boxerId'] : '';
				if ( $authd && self::clinical_full( $c, $bid ) ) {
					return $d;
				}
				if ( $authd && self::status_access( $c, $bid ) ) {
					$o             = self::pick( $d, array( 'id', 'boxerId', 'at', 'required', 'emergency', 'status', '_o' ) );
					$o['followUp'] = ! empty( $d['followUp'] ) ? self::pick( $d['followUp'], array( 'outcome', 'date' ) ) : null;
					$o['reasons']  = array();
					$o['scores']   = (object) array();
					return $o + array( '_statusOnly' => true );
				}
				return null;

			case 's_events':
				$d = self::with_level( $d );
				if ( $authd ) {
					return $d;
				}
				if ( isset( $d['isPublic'] ) && false === $d['isPublic'] ) {
					return null;
				}
				return self::pick( $d, array( 'id', 'name', 'province', 'date', 'endDate', 'firstPreBoutCheckDateTime', 'firstBoutTime', 'location', 'weightClasses', 'livestreamUrl', 'sanctionLevel', 'isPublic', 'scatRequired', 'scatWithinDays', '_o' ) ) + array( 'registeredBoxerIds' => array(), 'officials' => array(), 'physicianIds' => array(), 'bouts' => array() );

			case 's_sanctions':
				if ( $admin ) {
					return $d;
				}
				if ( $authd && ( $d['requestedByUserId'] === $me || ( $c['club'] && isset( $d['info']['club'] ) && $d['info']['club'] === $c['club'] ) ) ) {
					return $d;
				}
				return null;

			case 's_itps':
				if ( 'nsoadmin' === $role || ( 'ptso' === $role && $d['province'] === $c['province'] ) ) {
					return $d;
				}
				if ( ! $authd ) {
					return null;
				}
				if ( $d['submittedBy'] === $me ) {
					return $d;
				}
				foreach ( (array) $d['members'] as $m ) {
					if ( ( isset( $m['userId'] ) && $m['userId'] === $me ) || ( $c['club'] && isset( $m['club'] ) && $m['club'] === $c['club'] ) ) {
						return $d;
					}
				}
				return null;

			case 's_docs':
				$aud = (array) ( isset( $d['audience'] ) ? $d['audience'] : array() );
				if ( $admin || ( $authd && isset( $d['uploadedBy'] ) && $d['uploadedBy'] === $me ) ) {
					return $d;
				}
				if ( 'published' !== ( isset( $d['status'] ) ? $d['status'] : '' ) ) {
					return null;
				}
				if ( in_array( 'public', $aud, true ) ) {
					return $d;
				}
				if ( ! $authd ) {
					return null;
				}
				if ( in_array( $role, $aud, true ) ) {
					return $d;
				}
				if ( in_array( 'nationalteam', $aud, true ) && ! empty( $c['doc']['nationalTeam'] ) ) {
					$levels = (array) ( isset( $d['ntLevels'] ) ? $d['ntLevels'] : array() );
					return ( ! $levels || in_array( $c['doc']['nationalTeam']['level'], $levels, true ) ) ? $d : null;
				}
				return null;

			case 's_calendar':
				if ( $authd ) {
					return $d;
				}
				return ( ! empty( $d['isPublic'] ) && ! empty( $d['nsoApproval'] ) && empty( $d['rejection'] ) ) ? self::pick( $d, array( 'id', 'title', 'type', 'province', 'location', 'startDate', 'endDate', 'startTime', 'endTime', 'description', 'hostClub', 'link', 'isPublic', 'nsoApproval', 'ptsoApproval', 'scope', 'online', '_o' ) ) : null;

			case 's_evalRequests':
				if ( 'nsoadmin' === $role || ( 'ptso' === $role && self::province_of( $d['requesterId'] ) === $c['province'] ) ) {
					return $d;
				}
				if ( $authd && isset( $d['assignedEvaluatorId'] ) && $d['assignedEvaluatorId'] === $me ) {
					return $d;
				}
				if ( $authd && $d['requesterId'] === $me ) {
					if ( ! empty( $d['test'] ) && empty( $d['coachInvolved'] ) ) {
						return null; // a test request the coach hasn't been told about
					}
					// The coach sees the evaluator's tools only once they're completed and shared.
					foreach ( isset( $d['tasks'] ) ? (array) $d['tasks'] : array() as $i => $t ) {
						if ( isset( $t['evalTools'] ) && ( ! is_array( $t['evalTools'] ) || ! isset( $t['evalTools']['status'] ) || 'shared' !== $t['evalTools']['status'] ) ) {
							unset( $d['tasks'][ $i ]['evalTools'] );
						}
					}
					return $d;
				}
				return null;

			case 's_nccp':
				if ( $admin ) {
					return $d;
				}
				if ( ! $authd ) {
					return null;
				}
				$no = isset( $d['no'] ) ? (string) $d['no'] : '';
				if ( in_array( $no, $c['evalNccp'], true ) ) {
					return $d;
				}
				foreach ( array_merge( array( $me ), $c['evalFor'] ) as $uid ) {
					$u = self::user( $uid );
					if ( $u && ( self::nccp_of( $u ) === $no || ( isset( $u['nccp'] ) && (string) $u['nccp'] === $no ) || ( isset( $u['trackie']['NCCP #'] ) && (string) $u['trackie']['NCCP #'] === $no ) ) ) {
						return $d;
					}
				}
				if ( $c['club'] && isset( $c['clubNccp'][ $no ] ) ) {
					return $d;
				}
				return null;

			case 's_notifications':
				if ( ! $authd ) {
					return null;
				}
				$to = isset( $d['to'] ) ? $d['to'] : '';
				return ( $to === $me || $to === 'role:' . $role ) && ! BCP_Push::about_updates( $d ) ? $d : null;

			case 's_interests':
				return ( 'nsoadmin' === $role || ( 'ptso' === $role && ( empty( $d['province'] ) || $d['province'] === $c['province'] ) ) ) ? $d : null;

			case 's_outbox':
				return $admin ? $d : null;

			case 's_importReview':
				// Imported people Boxing Canada still has to match to a member (names and emails): NSO only.
				return 'nsoadmin' === $role ? $d : null;

			case 's_seasons':
				// Membership by season, kept from every Trackie import: NSO in full; a PTSO only its own province's members.
				if ( 'nsoadmin' === $role ) {
					return $d;
				}
				if ( 'ptso' === $role && $c['province'] ) {
					$d['members'] = array_filter(
						isset( $d['members'] ) && is_array( $d['members'] ) ? $d['members'] : array(),
						function ( $v ) use ( $c ) {
							return is_array( $v ) && isset( $v[1] ) && $v[1] === $c['province'];
						}
					);
					if ( ! $d['members'] ) {
						$d['members'] = new stdClass();
					}
					return $d;
				}
				return null;

			case 's_openRequests':
				if ( $admin ) {
					return $d;
				}
				return ( $authd && ( $d['boxerId'] === $me || $d['requestedBy'] === $me || in_array( $d['boxerId'], $c['coached'], true ) ) ) ? $d : null;

			case 's_coachRequests':
				if ( $admin ) {
					return $d;
				}
				if ( 'guardian' === $role ) {
					return $d['boxerId'] === $c['child'] ? $d : null;
				}
				if ( ! $authd ) {
					return null;
				}
				if ( in_array( $me, array( $d['boxerId'], $d['coachId'], isset( $d['requestedBy'] ) ? $d['requestedBy'] : '' ), true ) ) {
					return $d;
				}
				return ( $c['club'] && ! empty( $d['clubName'] ) && $d['clubName'] === $c['club'] ) ? $d : null;

			case 's_guardianCodes':
				if ( $admin ) {
					return $d;
				}
				return ( 'guardian' === $role && $d['code'] === $c['code'] ) ? $d : null;

			case 's_evalIntake':
				// Square order emails: Boxing Canada only.
				return 'nsoadmin' === $role ? $d : null;

			case 's_files':
				// File records stay on the server; downloads are checked one by one.
				return null;

			case 's_bookPages':
			case 's_bookBouts':
				// Boxing books have their own requests (BCP_Books), so they never travel with everything else.
				return null;

			case 's_boutRequests':
			case 's_boutMatches':
				// So does the Bout Finder (BCP_Bout_Finder): contact details and ratings are given out one by one.
				return null;

			case 's_screening':
				// Screening Policy files (criminal record checks, disclosures): Boxing Canada and the member only.
				if ( 'nsoadmin' === $role ) {
					return $d;
				}
				if ( $authd && isset( $d['userId'] ) && $d['userId'] === $me ) {
					unset( $d['internalNote'] );
					return $d;
				}
				return null;

			case 's_clubs':
				// The club directory is public.
				return BCP_Club_Audits::read_club( $d, $c );

			case 's_clubAudits':
				return BCP_Club_Audits::read( $d, $c );

			case 's_cards':
				// Membership cards: administrators (PTSOs for their province) and the member, for their own active card.
				if ( 'nsoadmin' === $role || ( 'ptso' === $role && self::province_of( $d['userId'] ) === $c['province'] ) ) {
					return $d;
				}
				return ( $authd && $d['userId'] === $me && empty( $d['revokedAt'] ) ) ? $d : null;
		}
		if ( 's_courseLeads' === $coll && ! $admin && $authd ) {
			// Who facilitated a Locker course: the coaches who took it, with the names only.
			if ( empty( $c['myCourses'] ) || ! isset( $d['eventId'] ) || ! in_array( (string) $d['eventId'], $c['myCourses'], true ) ) {
				return null;
			}
			$leads = array();
			foreach ( isset( $d['leads'] ) ? (array) $d['leads'] : array() as $l ) {
				if ( ! empty( $l['userId'] ) ) {
					$l['name'] = self::name_of( $l['userId'] );
				}
				$leads[] = self::pick( $l, array( 'userId', 'name' ) );
			}
			return array( 'id' => $d['id'], 'eventId' => $d['eventId'], 'leads' => $leads, '_o' => isset( $d['_o'] ) ? $d['_o'] : 0 );
		}
		if ( 's_pastEvals' === $coll && ! $admin ) {
			// A completed evaluation from before the portal: the coach it is about, with the evaluator's name only.
			if ( ! $authd || empty( $c['myNccp'] ) || ! isset( $d['no'] ) || (string) $d['no'] !== $c['myNccp'] ) {
				return null;
			}
			$l = isset( $d['lead'] ) ? (array) $d['lead'] : array();
			if ( ! empty( $l['userId'] ) ) {
				$l['name'] = self::name_of( $l['userId'] );
			}
			$p         = self::pick( $d, array( 'id', 'no', 'context', 'challenge', 'date', '_o' ) );
			$p['lead'] = self::pick( $l, array( 'userId', 'name' ) );
			return $p;
		}
		if ( 's_offCourses' === $coll && ! $admin && $authd ) {
			// A recorded officials course: the officials who completed it, without the other people on it.
			if ( ! isset( $d['status'] ) || 'recorded' !== $d['status'] ) {
				return null;
			}
			foreach ( isset( $d['officials'] ) ? (array) $d['officials'] : array() as $o ) {
				if ( isset( $o['userId'] ) && $o['userId'] === $me && ( ! isset( $o['result'] ) || 'incomplete' !== $o['result'] ) ) {
					$p = self::pick( $d, array( 'id', 'status', 'typeKey', 'name', 'levels', 'date', 'province', 'instructorId', 'instructorName', '_o' ) );
					if ( ! empty( $p['instructorId'] ) ) {
						$p['instructorName'] = self::name_of( $p['instructorId'] );
					}
					$p['officials'] = array( self::pick( $o, array( 'userId', 'result', 'typeKey' ) ) );
					return $p;
				}
			}
			return null;
		}
		// Unknown collections: administrators only.
		return $admin ? $d : null;
	}

	/**
	 * A member's own screening record (Screening Policy). Boxing Canada adds people to screening and
	 * reviews what they send; the member may only answer the questions and add or withdraw files that
	 * haven't been reviewed yet. Everything else is kept as it was.
	 */
	private static function write_screening( $old, $new, $c ) {
		$me = $c['id'];
		if ( null === $old || null === $new ) {
			return array( 'deny', null, 'Boxing Canada adds and removes people from screening.' );
		}
		if ( ! $me || ! isset( $old['userId'] ) || $old['userId'] !== $me ) {
			return array( 'deny', null, 'You can only change your own screening.' );
		}
		$out = $old;
		foreach ( array( 'answers', 'answeredAt' ) as $k ) {
			if ( array_key_exists( $k, $new ) ) {
				$out[ $k ] = $new[ $k ];
			}
		}
		$old_items = isset( $old['items'] ) && is_array( $old['items'] ) ? $old['items'] : array();
		$new_items = isset( $new['items'] ) && is_array( $new['items'] ) ? $new['items'] : array();
		foreach ( array_unique( array_merge( array_keys( $old_items ), array_keys( $new_items ) ) ) as $key ) {
			$key = (string) $key;
			if ( ! preg_match( '/^[a-z0-9_-]{1,40}$/i', $key ) ) {
				continue;
			}
			$o        = isset( $old_items[ $key ] ) && is_array( $old_items[ $key ] ) ? $old_items[ $key ] : array();
			$n        = isset( $new_items[ $key ] ) && is_array( $new_items[ $key ] ) ? $new_items[ $key ] : array();
			$reviewed = isset( $o['reviewedAt'] ) ? (string) $o['reviewedAt'] : '';
			$subs     = array();
			$old_ids  = array();
			foreach ( (array) ( isset( $o['submissions'] ) ? $o['submissions'] : array() ) as $s ) {
				if ( ! is_array( $s ) || empty( $s['id'] ) ) {
					continue;
				}
				$old_ids[ $s['id'] ] = $s;
			}
			$wanted = array();
			foreach ( (array) ( isset( $n['submissions'] ) ? $n['submissions'] : array() ) as $s ) {
				if ( is_array( $s ) && ! empty( $s['id'] ) ) {
					$wanted[ $s['id'] ] = $s;
				}
			}
			// Files already reviewed stay; files not reviewed yet may be withdrawn.
			foreach ( $old_ids as $id => $s ) {
				$was_reviewed = '' !== $reviewed && isset( $s['at'] ) && (string) $s['at'] <= $reviewed;
				if ( $was_reviewed || isset( $wanted[ $id ] ) ) {
					$subs[] = $s;
				}
			}
			$added = false;
			foreach ( $wanted as $id => $s ) {
				if ( isset( $old_ids[ $id ] ) ) {
					continue;
				}
				$fid  = isset( $s['fileId'] ) ? BCP_Store::safe_id( (string) $s['fileId'] ) : '';
				$file = $fid ? BCP_Store::get( 's_files', $fid ) : null;
				if ( ! $file || ! isset( $file['screeningUser'] ) || $file['screeningUser'] !== $me ) {
					continue; // only files this member uploaded for their own screening
				}
				$subs[] = array(
					'id'     => (string) $id,
					'fileId' => $fid,
					'name'   => $file['name'],
					'mime'   => $file['mime'],
					'size'   => (int) $file['size'],
					'at'     => gmdate( 'Y-m-d\TH:i:s\Z' ),
					'by'     => $me,
					'note'   => isset( $s['note'] ) ? substr( wp_strip_all_tags( (string) $s['note'] ), 0, 500 ) : '',
				);
				$added = true;
			}
			if ( ! $subs && ! $o ) {
				continue;
			}
			$item                = $o;
			$item['submissions'] = $subs;
			$pending             = false;
			foreach ( $subs as $s ) {
				if ( '' === $reviewed || ( isset( $s['at'] ) && (string) $s['at'] > $reviewed ) ) {
					$pending = true;
				}
			}
			if ( $added || $pending ) {
				$item['status'] = 'submitted';
				if ( $added ) {
					$item['submittedAt'] = gmdate( 'Y-m-d\TH:i:s\Z' );
				}
			} elseif ( isset( $o['status'] ) && 'submitted' === $o['status'] ) {
				// everything waiting for review was withdrawn: back to the last decision, if any
				$item['status'] = isset( $o['lastDecision'] ) ? $o['lastDecision'] : 'missing';
			}
			$out['items'][ $key ] = $item;
		}
		if ( isset( $new['_o'] ) ) {
			$out['_o'] = $new['_o'];
		}
		return array( 'ok', $out, '' );
	}

	/** Add the sanction level (NSO/PTSO) to events created from a sanction. */
	private static function with_level( $ev ) {
		if ( empty( $ev['sanctionLevel'] ) && ! empty( $ev['sanctionId'] ) ) {
			$all = BCP_Store::all( 's_sanctions' );
			$sid = BCP_Store::safe_id( $ev['sanctionId'] );
			if ( isset( $all[ $sid ]['type'] ) ) {
				$ev['sanctionLevel'] = $all[ $sid ]['type'];
			}
		}
		return $ev;
	}

	/* ------------------------------------------------------------------
	 * Writing
	 * ------------------------------------------------------------------ */

	/**
	 * Decide on a change.
	 *
	 * @return array [ 'ok' | 'skip' | 'deny', data to store (for ok), reason ]
	 */
	public static function write( $coll, $doc_id, $old, $new, $c ) {
		$role  = $c['role'];
		$me    = $c['id'];
		$authd = ! in_array( $role, array( 'public', 'guardian' ), true );
		$deny  = function ( $why ) { return array( 'deny', null, $why ); };
		$ok    = function ( $data ) { return array( 'ok', $data, '' ); };
		$is_create = null === $old;
		$is_delete = null === $new;
		$d         = $is_delete ? $old : $new;

		if ( 's_cards' === $coll ) {
			return $deny( 'Participant cards are issued and cancelled through their own screens.' );
		}
		if ( ! $is_delete && strlen( wp_json_encode( $new ) ) > 2 * MB_IN_BYTES ) {
			return $deny( 'That record is too large to save.' );
		}

		if ( 's_bookPages' === $coll || 's_bookBouts' === $coll ) {
			return $deny( 'Boxing books are changed through their own screens.' );
		}
		if ( 's_boutRequests' === $coll || 's_boutMatches' === $coll ) {
			return $deny( 'The Bout Finder is changed through its own screens.' );
		}
		if ( 's_clubAudits' === $coll ) {
			return BCP_Club_Audits::write( $doc_id, $old, $new, $c );
		}
		if ( 's_clubs' === $coll && ! $is_delete ) {
			$new = BCP_Club_Audits::keep_certification( $old, $new );
		}

		// Boxing Canada administrators: everything except clinical records, which only medical staff and PTSOs record.
		if ( 'nsoadmin' === $role ) {
			if ( 's_users' === $coll && ! $is_delete ) {
				unset( $new['password'] );
				$new = self::keep_event_admin( $old, $new, $c );
			}
			if ( 's_guardianCodes' === $coll ) {
				return array( 'skip', null, '' );
			}
			if ( 's_evalRequests' === $coll && $old && $new ) {
				$new = self::admin_eval_merge( $old, $new );
			}
			return $ok( $new );
		}

		if ( 's_signatures' === $coll ) {
			return $deny( 'Only Boxing Canada administrators can change signatures.' );
		}
		if ( 's_clubs' === $coll ) {
			// PTSO Administrators keep their own province's clubs; Boxing Canada edits every club.
			if ( 'ptso' !== $role ) {
				return $deny( 'Only administrators can change the club list.' );
			}
			$was = $old && isset( $old['province'] ) ? $old['province'] : $c['province'];
			$now = $new && isset( $new['province'] ) ? $new['province'] : $was;
			return ( $was === $c['province'] && $now === $c['province'] ) ? $ok( $new ) : $deny( 'You can only change clubs in your own province.' );
		}
		if ( 's_pastEvals' === $coll ) {
			return $deny( 'Only Boxing Canada administrators record past evaluations.' );
		}
		if ( 's_courseLeads' === $coll ) {
			return $deny( 'Only Boxing Canada administrators record who facilitated a course.' );
		}
		if ( 's_importReview' === $coll || 's_seasons' === $coll ) {
			return $deny( 'Only Boxing Canada administrators match imported records.' );
		}
		if ( 'meta' === $coll && 'screeningConfig' === $doc_id ) {
			return $deny( 'Only Boxing Canada changes the screening settings.' );
		}
		if ( 's_screening' === $coll ) {
			return self::write_screening( $old, $new, $c );
		}
		switch ( $coll ) {
			case 'meta':
			case 's_programs':
			case 's_nccp':
			case 's_logos':
			case 's_docs':
				return 'ptso' === $role ? $ok( $new ) : $deny( 'Only administrators can change this.' );

			case 's_interests':
				if ( $is_create && ! $is_delete ) {
					return $ok( $new );
				}
				return 'ptso' === $role ? $ok( $new ) : $deny( 'Only administrators can change this.' );

			case 's_notifications':
				if ( $is_create && ! $is_delete && ( $authd || 'guardian' === $role ) ) {
					return $ok( $new );
				}
				if ( $authd && ! $is_create && ! $is_delete ) {
					// Marking as read: only the readBy list may change.
					$a = $old;
					$b = $new;
					unset( $a['readBy'], $b['readBy'], $a['_o'], $b['_o'] );
					return $a == $b ? $ok( $new ) : $deny( 'Notifications can’t be edited.' );
				}
				return self::is_admin( $c ) ? $ok( $new ) : $deny( 'Notifications can’t be deleted.' );

			case 's_outbox':
				if ( $is_create && ! $is_delete && ( $authd || 'guardian' === $role ) ) {
					return $ok( $new );
				}
				return self::is_admin( $c ) ? $ok( $new ) : $deny( 'Only administrators can change sent emails.' );

			case 's_guardianCodes':
				// Codes are always generated on the server when a parent email is sent.
				return array( 'skip', null, '' );

			case 's_users':
				$r = self::write_user( $old, $new, $c );
				if ( 'ok' === $r[0] && is_array( $r[1] ) ) {
					$r[1] = BCP_Accounts::ensure_member_no( $r[1], $old );
				}
				return $r;

			case 's_annualMedicals':
			case 's_ringsideExams':
			case 's_restPeriodExams':
				if ( 'medical' === $role || ( 'ptso' === $role && self::province_of( $d['boxerId'] ) === $c['province'] ) ) {
					return $ok( $new );
				}
				return $deny( 'Only medical practitioners and PTSO administrators record medical examinations.' );

			case 's_preBoutQuestionnaires':
				if ( self::is_admin( $c ) || ( $authd && ( $d['boxerId'] === $me || in_array( $d['boxerId'], $c['coached'], true ) ) ) ) {
					return $ok( $new );
				}
				return $deny( 'Only the boxer and their coaches complete these forms.' );

			case 's_scatScreens':
				if ( self::is_admin( $c ) || 'medical' === $role ) {
					return $ok( $new );
				}
				if ( $is_create && $authd && ( $d['boxerId'] === $me || in_array( $d['boxerId'], $c['coached'], true ) ) ) {
					return $ok( $new );
				}
				return $deny( 'Only the boxer, their coaches and medical officials can record SCAT6 screenings.' );

			case 's_events':
				if ( 'ptso' === $role ) {
					return $ok( $new );
				}
				if ( ! $is_create && ! $is_delete && in_array( $role, array( 'official', 'medical' ), true ) && in_array( $old['id'], $c['events'], true ) ) {
					return $ok( $new );
				}
				return $deny( 'Only administrators and the event’s officials can change events.' );

			case 's_sanctions':
				if ( 'ptso' === $role ) {
					return $ok( $new );
				}
				if ( $authd && ! $is_delete && $d['requestedByUserId'] === $me && ( $is_create || in_array( $old['status'], array( 'draft', 'returned', 'submitted' ), true ) ) && in_array( $new['status'], array( 'draft', 'submitted' ), true ) ) {
					return $ok( $new );
				}
				return $deny( 'Only the applicant can change a sanction request before it is decided.' );

			case 's_itps':
				if ( 'ptso' === $role ) {
					return $ok( $new );
				}
				if ( $authd && ! $is_delete && $d['submittedBy'] === $me ) {
					if ( ! $is_create && ( $old['ptso'] != $new['ptso'] || $old['nso'] != $new['nso'] ) ) {
						return $deny( 'Approvals are recorded by administrators.' );
					}
					return $ok( $new );
				}
				return $deny( 'Only the team leader can change this travel pass.' );

			case 's_calendar':
				if ( 'ptso' === $role ) {
					return $ok( $new );
				}
				if ( $authd && $d['createdBy'] === $me ) {
					if ( ! $is_create && ! $is_delete && ( ( isset( $old['nsoApproval'] ) ? $old['nsoApproval'] : null ) != ( isset( $new['nsoApproval'] ) ? $new['nsoApproval'] : null ) || ( isset( $old['ptsoApproval'] ) ? $old['ptsoApproval'] : null ) != ( isset( $new['ptsoApproval'] ) ? $new['ptsoApproval'] : null ) ) ) {
						return $deny( 'Approvals are recorded by administrators.' );
					}
					return $ok( $new );
				}
				return $deny( 'Only the organizer can change this calendar event.' );

			case 's_evalRequests':
				if ( 'ptso' === $role ) {
					return $deny( 'Evaluations are managed by Boxing Canada.' );
				}
				return self::write_eval_request( $old, $new, $c );

			case 's_evalIntake':
			case 's_files':
				return $deny( 'Only Boxing Canada can change this.' );

			case 's_openRequests':
				if ( 'ptso' === $role ) {
					return $ok( $new );
				}
				if ( $is_create && $authd && ( $d['boxerId'] === $me || in_array( $d['boxerId'], $c['coached'], true ) ) ) {
					return $ok( $new );
				}
				if ( ! $is_create && ! $is_delete && $authd && $old['requestedBy'] === $me && 'cancelled' === $new['status'] ) {
					return $ok( $new );
				}
				return $deny( 'Novice to Open requests are decided by administrators.' );

			case 's_coachRequests':
				if ( 'ptso' === $role ) {
					return $ok( $new );
				}
				if ( $is_delete ) {
					return $deny( 'Requests can’t be deleted.' );
				}
				if ( 'guardian' === $role ) {
					return $d['boxerId'] === $c['child'] ? $ok( $new ) : $deny( 'Not your child’s request.' );
				}
				if ( $authd ) {
					$parties = array( $d['boxerId'], $d['coachId'], isset( $d['requestedBy'] ) ? $d['requestedBy'] : '' );
					if ( ! $is_create ) {
						$parties = array_merge( $parties, array( $old['boxerId'], $old['coachId'] ) );
					}
					if ( in_array( $me, $parties, true ) || ( $c['club'] && in_array( $d['boxerId'], $c['clubBoxers'], true ) ) ) {
						return $ok( $new );
					}
				}
				return $deny( 'You aren’t part of this coaching request.' );
		}

		return self::is_admin( $c ) ? $ok( $new ) : $deny( 'You can’t change this.' );
	}

	/* ------------------------------------------------------------------
	 * Coach evaluations
	 * ------------------------------------------------------------------ */

	/** What an evaluator sees of a coach they are evaluating: profile, contact and membership status. */
	private static function for_evaluator( $u, $c ) {
		$p = self::profile( $u, $c );
		foreach ( array( 'email', 'phone', 'lang', 'nccp', 'certHistory' ) as $k ) {
			if ( isset( $u[ $k ] ) ) {
				$p[ $k ] = $u[ $k ];
			}
		}
		if ( isset( $u['trackie'] ) && is_array( $u['trackie'] ) ) {
			$p['trackie'] = self::pick( $u['trackie'], array( 'MEMBER #', 'MEMBERSHIP TYPE', 'NSO EXPIRY', 'NSO JOIN DATE', 'CLUB NAME', 'COACH LEVEL', 'NCCP #', 'DATE OF CRIMINAL RECORD CHECK', 'LANGUAGE', 'PREFERRED LANGUAGE', 'INDIVIDUAL EMAIL' ) );
		}
		$p['_evaluating'] = true;
		return $p;
	}

	/** Everything in both copies, by id (for administrators, whose copy may be a few seconds old). */
	private static function union_thread( $old, $new ) {
		$out  = array_values( (array) $old );
		$seen = array();
		foreach ( $out as $e ) {
			if ( isset( $e['id'] ) ) {
				$seen[ $e['id'] ] = true;
			}
		}
		foreach ( (array) $new as $e ) {
			if ( is_array( $e ) && ! empty( $e['id'] ) && ! isset( $seen[ $e['id'] ] ) ) {
				$out[]            = $e;
				$seen[ $e['id'] ] = true;
			}
		}
		return $out;
	}

	/** An administrator's change to an evaluation never removes the coach's work or anyone's comments. */
	private static function admin_eval_merge( $old, $new ) {
		foreach ( array( 'messages', 'history' ) as $k ) {
			$new[ $k ] = self::union_thread( isset( $old[ $k ] ) ? $old[ $k ] : array(), isset( $new[ $k ] ) ? $new[ $k ] : array() );
		}
		$old_tasks = self::by_id( isset( $old['tasks'] ) ? $old['tasks'] : array() );
		foreach ( (array) ( isset( $new['tasks'] ) ? $new['tasks'] : array() ) as $i => $t ) {
			if ( ! is_array( $t ) || ! isset( $t['id'], $old_tasks[ $t['id'] ] ) ) {
				continue;
			}
			$o = $old_tasks[ $t['id'] ];
			foreach ( array( 'submissions', 'answer', 'submittedAt', 'draftAt' ) as $k ) {
				if ( array_key_exists( $k, $o ) ) {
					$t[ $k ] = $o[ $k ];
				}
			}
			$t['comments']      = self::union_thread( isset( $o['comments'] ) ? $o['comments'] : array(), isset( $t['comments'] ) ? $t['comments'] : array() );
			$new['tasks'][ $i ] = $t;
		}
		return $new;
	}

	/** Comments, messages and history: keep everything already there, add only new entries written by this person. */
	private static function merge_thread( $old, $new, $me ) {
		$out  = array_values( (array) $old );
		$seen = array();
		foreach ( $out as $e ) {
			if ( isset( $e['id'] ) ) {
				$seen[ $e['id'] ] = true;
			}
		}
		foreach ( (array) $new as $e ) {
			if ( ! is_array( $e ) || empty( $e['id'] ) || isset( $seen[ $e['id'] ] ) || ( isset( $e['by'] ) ? $e['by'] : '' ) !== $me ) {
				continue;
			}
			$e['text']        = isset( $e['text'] ) ? sanitize_textarea_field( (string) $e['text'] ) : '';
			$out[]            = $e;
			$seen[ $e['id'] ] = true;
		}
		return $out;
	}

	private static function by_id( $list ) {
		$m = array();
		foreach ( (array) $list as $x ) {
			if ( is_array( $x ) && isset( $x['id'] ) ) {
				$m[ $x['id'] ] = $x;
			}
		}
		return $m;
	}

	/**
	 * A shared evaluation: requests come from the Square store (created on the
	 * server). The coach adds their own work to each task; the evaluator checks
	 * readiness, gives feedback and records the outcome. Each side's changes are
	 * merged into the saved record, so neither can overwrite the other's work.
	 */
	private static function write_eval_request( $old, $new, $c ) {
		$me    = $c['id'];
		$authd = ! in_array( $c['role'], array( 'public', 'guardian' ), true );
		if ( ! $authd || null === $old ) {
			return array( 'deny', null, 'Evaluation requests come from the Boxing Canada store.' );
		}
		if ( null === $new ) {
			return array( 'deny', null, 'Evaluation requests can’t be deleted.' );
		}
		$is_coach = $old['requesterId'] === $me;
		$is_eval  = isset( $old['assignedEvaluatorId'] ) && $old['assignedEvaluatorId'] === $me;
		if ( ! $is_coach && ! $is_eval ) {
			return array( 'deny', null, 'You can’t change this evaluation request.' );
		}
		$out       = $old;
		$old_tasks = self::by_id( isset( $old['tasks'] ) ? $old['tasks'] : array() );
		$new_tasks = self::by_id( isset( $new['tasks'] ) ? $new['tasks'] : array() );
		$coach_keys = array( 'submissions', 'answer', 'submittedAt', 'draftAt' );
		$eval_keys  = array( 'assignment', 'review', 'evalTools', 'request' );

		$out['messages'] = self::merge_thread( isset( $old['messages'] ) ? $old['messages'] : array(), isset( $new['messages'] ) ? $new['messages'] : array(), $me );
		$out['history']  = self::merge_thread( isset( $old['history'] ) ? $old['history'] : array(), isset( $new['history'] ) ? $new['history'] : array(), $me );

		if ( $is_eval ) {
			if ( 'completed' !== $old['status'] && in_array( $new['status'], array( 'assigned', 'not_ready', 'in_progress', 'completed' ), true ) ) {
				$out['status'] = $new['status'];
			}
			foreach ( array( 'track', 'readiness', 'outcome', 'emails', 'lockerEntry', 'startedAt', 'evaluatorNotes', 'finalFeedback' ) as $k ) {
				if ( array_key_exists( $k, $new ) ) {
					$out[ $k ] = $new[ $k ];
				}
			}
			if ( ! $old_tasks ) {
				// Starting the evaluation: the tasks are copied from the pathway, without any coach work.
				$out['tasks'] = array();
				foreach ( $new_tasks as $t ) {
					foreach ( $coach_keys as $k ) {
						unset( $t[ $k ] );
					}
					$t['submissions'] = array();
					$t['comments']    = self::merge_thread( array(), isset( $t['comments'] ) ? $t['comments'] : array(), $me );
					$out['tasks'][]   = $t;
				}
				return array( 'ok', $out, '' );
			}
		}

		if ( $is_coach && ! $is_eval ) {
			if ( 'paid' === $old['status'] && 'cancelled' === $new['status'] ) {
				$out['status'] = 'cancelled';
			}
			if ( isset( $new['coachSeenAt'] ) ) {
				$out['coachSeenAt'] = $new['coachSeenAt'];
			}
		}

		$tasks = array();
		foreach ( (array) ( isset( $old['tasks'] ) ? $old['tasks'] : array() ) as $t ) {
			$n = isset( $new_tasks[ $t['id'] ] ) ? $new_tasks[ $t['id'] ] : null;
			if ( $n ) {
				$done = isset( $t['review']['status'] ) && 'complete' === $t['review']['status'];
				if ( $is_coach && ! $done && 'in_progress' === $old['status'] ) {
					foreach ( $coach_keys as $k ) {
						if ( array_key_exists( $k, $n ) ) {
							$t[ $k ] = $n[ $k ];
						}
					}
					$t['submissions'] = array_values( array_filter( (array) $t['submissions'], function ( $x ) {
						return is_array( $x ) && ( empty( $x['url'] ) || preg_match( '#^https?://#i', $x['url'] ) );
					} ) );
				}
				if ( $is_eval ) {
					foreach ( $eval_keys as $k ) {
						if ( array_key_exists( $k, $n ) ) {
							$t[ $k ] = $n[ $k ];
						}
					}
				}
				$t['comments'] = self::merge_thread( isset( $t['comments'] ) ? $t['comments'] : array(), isset( $n['comments'] ) ? $n['comments'] : array(), $me );
			}
			$tasks[] = $t;
		}
		$out['tasks'] = $tasks;
		return array( 'ok', $out, '' );
	}

	/** Changes to a member record. */
	private static function write_user( $old, $new, $c ) {
		$role = $c['role'];
		$me   = $c['id'];
		if ( null !== $new ) {
			unset( $new['password'] );
		}
		if ( 'ptso' === $role ) {
			// PTSOs manage members, but can't make NSO administrators or move people between provinces' admin roles.
			if ( null !== $new && 'nsoadmin' === $new['role'] && ( ! $old || 'nsoadmin' !== $old['role'] ) ) {
				return array( 'deny', null, 'Only Boxing Canada can appoint NSO administrators.' );
			}
			// A PTSO appoints administrators for its own province only.
			if ( null !== $new && 'ptso' === $new['role'] && ( ! $old || 'ptso' !== $old['role'] || $old['province'] !== $new['province'] ) && ( isset( $new['province'] ) ? $new['province'] : '' ) !== $c['province'] ) {
				return array( 'deny', null, 'You can only add administrators for your own province.' );
			}
			return array( 'ok', null === $new ? null : BCP_Club_Audits::keep_auditor( $old, self::keep_event_admin( $old, $new, $c ) ), '' );
		}
		if ( null === $old || null === $new ) {
			return array( 'deny', null, 'Only administrators can add or remove registered participants.' );
		}
		$keep_all_but = function ( $allowed ) use ( $old, $new ) {
			$out = $old;
			foreach ( $allowed as $k ) {
				if ( array_key_exists( $k, $new ) ) {
					$out[ $k ] = $new[ $k ];
				}
			}
			return $out;
		};
		$coach_diff = array_values( array_diff(
			array_merge( array_diff( (array) $new['selectedCoachIds'], (array) $old['selectedCoachIds'] ), array_diff( (array) $old['selectedCoachIds'], (array) $new['selectedCoachIds'] ) ),
			array()
		) );

		// Your own record: everything except administrator-managed fields.
		if ( $old['id'] === $me ) {
			$out = $new;
			foreach ( self::PROTECTED_USER_FIELDS as $k ) {
				if ( array_key_exists( $k, $old ) ) {
					$out[ $k ] = $old[ $k ];
				} else {
					unset( $out[ $k ] );
				}
			}
			$out = self::maybe_allow_open( $old, $new, $out, $c );
			return array( 'ok', $out, '' );
		}

		// A parent or guardian: only coach relationships of their child.
		if ( 'guardian' === $role ) {
			return $old['id'] === $c['child'] ? array( 'ok', $keep_all_but( array( 'selectedCoachIds', 'coachLog' ) ), '' ) : array( 'deny', null, 'Not your child.' );
		}

		// A coach accepting or ending their own coaching relationship, or a club manager for their club's boxers.
		$club_ok = $c['club'] && isset( $old['club'] ) && $old['club'] === $c['club'];
		if ( self::has_role( $old, 'boxer' ) && ( $club_ok || ( $coach_diff && array( $me ) === array_values( array_unique( $coach_diff ) ) ) || ( ! $coach_diff && in_array( $old['id'], $c['coached'], true ) ) ) ) {
			$out = $keep_all_but( array( 'selectedCoachIds', 'coachLog' ) );
			$out = self::maybe_allow_open( $old, $new, $out, $c );
			return array( 'ok', $out, '' );
		}
		return array( 'deny', null, 'You can’t change another registered participant’s record.' );
	}

	/** A boxer with 10 or more completed bouts may be moved to Open by themselves or their coach. */
	private static function maybe_allow_open( $old, $new, $out, $c ) {
		$from = isset( $old['classification'] ) ? $old['classification'] : 'novice';
		$to   = isset( $new['classification'] ) ? $new['classification'] : $from;
		if ( 'open' === $to && 'open' !== $from && ( $old['id'] === $c['id'] || in_array( $old['id'], $c['coached'], true ) ) && self::completed_bouts( $old['id'] ) >= 10 ) {
			$out['classification'] = 'open';
			$out['classHistory']   = isset( $new['classHistory'] ) ? $new['classHistory'] : ( isset( $old['classHistory'] ) ? $old['classHistory'] : array() );
		}
		return $out;
	}

	private static function completed_bouts( $boxer_id ) {
		$n = 0;
		foreach ( BCP_Store::all( 's_events' ) as $ev ) {
			foreach ( (array) ( isset( $ev['bouts'] ) ? $ev['bouts'] : array() ) as $b ) {
				$in = ( isset( $b['redId'] ) && $b['redId'] === $boxer_id ) || ( isset( $b['blueId'] ) && $b['blueId'] === $boxer_id );
				if ( $in && ! empty( $b['winner'] ) ) {
					$n++;
				}
			}
		}
		return $n;
	}
}
