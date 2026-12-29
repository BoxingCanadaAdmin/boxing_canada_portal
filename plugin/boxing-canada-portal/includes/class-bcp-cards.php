<?php
/**
 * Membership cards.
 *
 * Every member can have a card whose QR code holds a link with a long random
 * token, for example https://portal.boxingcanada.org/?mc=K7QX2…  The token
 * reveals nothing about the member and can't be guessed. Scanning it:
 *
 *  - with a phone camera opens a verification page: anyone sees whether the
 *    card belongs to a current member (and, depending on the settings, their
 *    first name and last initial); signed-in officials, medical staff and
 *    administrators see the membership details they need;
 *  - from another plugin on this website, bcp_card_lookup( $code, $scopes )
 *    returns the member's details so forms can be filled in;
 *  - from an app on another website, POST /wp-json/bcp/v1/cards/verify with
 *    that app's key (Tools › Boxing Canada Portal › Connected apps).
 *
 * The token is tied to the member's permanent portal record, not to the yearly
 * membership number, so a printed card keeps working after renewal: each scan
 * checks the membership as it stands today. A lost card is revoked and a new
 * one issued; the old one stops working immediately. Every scan is logged.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_Cards {

	const COLL = 's_cards';

	/** Detail groups ("scopes") an app or scanner can receive. "membership" is always included. */
	const SCOPES = array(
		'membership'  => 'Membership status: current or not, type, category, expiry, role',
		'identity'    => 'Name, participant number, province, PTSO and club',
		'contact'     => 'Email and phone',
		'competition' => 'Gender, date of birth, age, Novice/Open, National Team, eligibility to compete (Annual Medical, rest periods), coaches',
		'credentials' => 'Coaching and officiating levels, evaluator, club manager',
	);

	/** Portal roles whose signed-in members see details when they scan a card, and which scopes. */
	const SCANNER_SCOPES = array(
		'nsoadmin' => array( 'membership', 'identity', 'contact', 'competition', 'credentials' ),
		'ptso'     => array( 'membership', 'identity', 'contact', 'competition', 'credentials' ),
		'medical'  => array( 'membership', 'identity', 'competition' ),
		'official' => array( 'membership', 'identity', 'competition', 'credentials' ),
	);

	const ROLE_LABELS = array(
		'boxer'    => 'Boxer',
		'coach'    => 'Coach',
		'official' => 'Official',
		'medical'  => 'Medical Official',
		'ptso'     => 'PTSO Administrator',
		'nsoadmin' => 'NSO Administrator',
		'evaluator' => 'Guest Evaluator',
	);

	const PROVINCES = array(
		'AB' => array( 'Alberta', 'Alberta Amateur Boxing Association' ),
		'BC' => array( 'British Columbia', 'Boxing BC' ),
		'MB' => array( 'Manitoba', 'Manitoba Amateur Boxing Association' ),
		'NB' => array( 'New Brunswick', 'Boxing New Brunswick' ),
		'NL' => array( 'Newfoundland and Labrador', 'Boxing Newfoundland and Labrador' ),
		'NS' => array( 'Nova Scotia', 'Boxing Nova Scotia' ),
		'NT' => array( 'Northwest Territories', 'Boxing NWT' ),
		'NU' => array( 'Nunavut', 'Boxing Nunavut' ),
		'ON' => array( 'Ontario', 'Boxing Ontario' ),
		'PE' => array( 'Prince Edward Island', 'Boxing PEI' ),
		'QC' => array( 'Québec', 'Boxe Québec' ),
		'SK' => array( 'Saskatchewan', 'Saskatchewan Amateur Boxing Association' ),
		'YT' => array( 'Yukon', 'Boxing Yukon' ),
	);

	/** The PTSO names printed beside each flag on the card (the same names the portal app prints). */
	const CARD_PTSO = array(
		'AB' => 'Boxing Alberta',
		'BC' => 'Boxing BC',
		'MB' => 'Boxing Manitoba',
		'NB' => 'Boxing New Brunswick',
		'NL' => 'Boxing Newfoundland and Labrador',
		'NS' => 'Boxing Nova Scotia',
		'NT' => 'Boxing NWT',
		'NU' => 'Boxing Nunavut',
		'ON' => 'Boxing Ontario',
		'PE' => 'Boxing PEI',
		'QC' => 'Boxe Québec',
		'SK' => 'Boxing Saskatchewan',
		'YT' => 'Boxing Yukon',
	);

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'scan_page' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'phone_card' ), 0 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'register_scripts' ) );
		add_action( 'bcp_daily', array( __CLASS__, 'trim_log' ) );
	}

	/* ------------------------------------------------------------------
	 * Storage
	 * ------------------------------------------------------------------ */

	public static function log_table() {
		global $wpdb;
		return $wpdb->prefix . 'bcp_card_scans';
	}

	/** Called from BCP_Store::install(). */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::log_table();
		dbDelta(
			"CREATE TABLE $t (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				at datetime NOT NULL,
				card_id varchar(64) NOT NULL DEFAULT '',
				member_id varchar(64) NOT NULL DEFAULT '',
				result varchar(20) NOT NULL DEFAULT '',
				via varchar(20) NOT NULL DEFAULT '',
				actor varchar(190) NOT NULL DEFAULT '',
				ip_hash varchar(16) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY member_id (member_id),
				KEY at (at)
			) {$wpdb->get_charset_collate()};"
		);
	}

	/** 130-bit random token in an alphabet without look-alike characters. */
	public static function new_token() {
		$alpha = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$bytes = random_bytes( 26 );
		$s     = '';
		for ( $i = 0; $i < 26; $i++ ) {
			$s .= $alpha[ ord( $bytes[ $i ] ) & 31 ];
		}
		return $s;
	}

	public static function card_id_for( $token ) {
		return 'card-' . substr( hash( 'sha256', strtoupper( $token ) ), 0, 24 );
	}

	public static function card_url( $token ) {
		return add_query_arg( 'mc', $token, home_url( '/' ) );
	}

	/**
	 * The member's own card on their phone: a private link, different from the QR code on the card,
	 * so scanning someone's card never opens their phone card. Saved to the home screen it opens
	 * like an app and keeps working without a connection (see phone_card()).
	 */
	public static function phone_key( $token ) {
		return substr( hash_hmac( 'sha256', 'phone-card|' . strtoupper( $token ), wp_salt( 'auth' ) ), 0, 16 );
	}

	public static function phone_url( $token ) {
		return add_query_arg( 'bcpcard', $token . '-' . self::phone_key( $token ), home_url( '/' ) );
	}

	/** The card from a phone-card link, or null. */
	public static function card_from_phone_code( $code ) {
		if ( ! preg_match( '/^([A-Z2-9]{20,40})-([a-f0-9]{16})$/', (string) $code, $m ) || ! hash_equals( self::phone_key( $m[1] ), $m[2] ) ) {
			return null;
		}
		return self::card_for_token( $m[1] );
	}

	/** Pull a token out of whatever was scanned: a card URL, or the token itself. */
	public static function token_from( $code ) {
		$code = trim( (string) $code );
		if ( preg_match( '/[?&]mc=([A-Za-z0-9]{20,40})/', $code, $m ) ) {
			return strtoupper( $m[1] );
		}
		if ( preg_match( '/^[A-Za-z0-9]{20,40}$/', $code ) ) {
			return strtoupper( $code );
		}
		return '';
	}

	public static function card_for_token( $token ) {
		if ( ! $token ) {
			return null;
		}
		$card = BCP_Store::get( self::COLL, self::card_id_for( $token ) );
		return ( $card && hash_equals( (string) $card['token'], $token ) ) ? $card : null;
	}

	public static function active_card_of( $member_id ) {
		return BCP_Store::find( self::COLL, function ( $c ) use ( $member_id ) {
			return $c['userId'] === $member_id && empty( $c['revokedAt'] );
		} );
	}

	/** A guest evaluator, or someone given a portal account without a membership (until Trackie sends one). */
	public static function non_member( $u ) {
		if ( ! is_array( $u ) ) {
			return false;
		}
		if ( isset( $u['role'] ) && 'evaluator' === $u['role'] ) {
			return true;
		}
		return ! empty( $u['nonMember'] ) && empty( $u['trackie']['NSO EXPIRY'] );
	}

	private static function member( $id ) {
		$all = BCP_Store::all( 's_users' );
		$sid = BCP_Store::safe_id( $id );
		return isset( $all[ $sid ] ) ? $all[ $sid ] : null;
	}

	public static function has_card( $member_id ) {
		return (bool) self::active_card_of( $member_id );
	}

	/** Give a member a card if they don't have an active one. Returns the card. */
	public static function issue( $member_id, $by = '' ) {
		$card = self::active_card_of( $member_id );
		if ( $card ) {
			return $card;
		}
		$token = self::new_token();
		$card  = array(
			'id'       => self::card_id_for( $token ),
			'userId'   => $member_id,
			'token'    => $token,
			'issuedAt' => gmdate( 'Y-m-d\TH:i:s' ),
			'issuedBy' => $by,
			'printedAt' => null,
			'revokedAt' => null,
			'_o'       => -time(),
		);
		BCP_Store::put( self::COLL, $card['id'], $card, get_current_user_id() );
		return $card;
	}

	public static function revoke( $card_id, $by, $reason ) {
		$card = BCP_Store::get( self::COLL, $card_id );
		if ( ! $card || ! empty( $card['revokedAt'] ) ) {
			return $card;
		}
		$card['revokedAt']    = gmdate( 'Y-m-d\TH:i:s' );
		$card['revokedBy']    = $by;
		$card['revokeReason'] = $reason;
		BCP_Store::put( self::COLL, $card_id, $card, get_current_user_id() );
		return $card;
	}

	/* ------------------------------------------------------------------
	 * What a scan returns
	 * ------------------------------------------------------------------ */

	private static function trackie( $u ) {
		return isset( $u['trackie'] ) && is_array( $u['trackie'] ) ? $u['trackie'] : array();
	}

	/**
	 * Trackie lists every membership a person bought in one field ("Senior  Coach"). Same rules as the portal app.
	 *
	 * @return string[] e.g. array( 'Senior', 'Coach' ).
	 */
	public static function split_types( $raw ) {
		$known = array(
			'Non-Competitive Sparring' => '/non[\s-]*competitive(?:[\s-]*sparring)?/i',
			'U13 (Junior A)'           => '/(?:\bu-?13\b[\s(]*)?junior[\s-]*a\b\)?|\bu-?13\b/i',
			'U15 (Junior B)'           => '/(?:\bu-?15\b[\s(]*)?junior[\s-]*b\b\)?|\bu-?15\b/i',
			'U17 (Junior C)'           => '/(?:\bu-?17\b[\s(]*)?junior[\s-]*c\b\)?|\bu-?17\b/i',
			'Recreational'             => '/recreational/i',
			'Masters'                  => '/masters?\b/i',
			'Lifetime'                 => '/lifetime/i',
			'Senior'                   => '/senior/i',
			'U19 (Youth)'              => '/(?:\bu-?19\b[\s(]*)?youth\)?|\bu-?19\b/i',
			'Coach'                    => '/coach(?:es)?\b/i',
			'Official'                 => '/officials?\b/i',
		);
		$out = array();
		foreach ( preg_split( '/\s{2,}|[,;|\n\r\/]+|\s+[+&]\s+|\s+and\s+/i', (string) $raw ) as $piece ) {
			$rest = trim( $piece );
			if ( '' === $rest ) {
				continue;
			}
			foreach ( $known as $name => $re ) {
				if ( preg_match( $re, $rest ) ) {
					$out[] = $name;
					$rest  = preg_replace( $re, ' ', $rest );
				}
			}
			$rest = trim( preg_replace( '/^[\s\-–:()]+|[\s\-–:()]+$/u', '', preg_replace( '/\s+/', ' ', $rest ) ) );
			if ( '' !== $rest && preg_match( '/[a-z]/i', $rest ) && ! preg_match( '/^(members?|membership|type|and|&)(\s+(members?|membership|type))*$/i', $rest ) ) {
				$out[] = $rest;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** current | expired | pending | inactive */
	public static function membership_status( $u ) {
		$st = isset( $u['status'] ) ? $u['status'] : '';
		if ( self::non_member( $u ) ) {
			return 'inactive'; // a guest evaluator, or someone with a portal account but no membership
		}
		if ( 'pending' === $st ) {
			return 'pending';
		}
		if ( ! in_array( $st, array( 'approved', 'invited', 'lapsed' ), true ) ) {
			return 'inactive';
		}
		$t   = self::trackie( $u );
		$exp = isset( $t['NSO EXPIRY'] ) ? substr( (string) $t['NSO EXPIRY'], 0, 10 ) : '';
		if ( $exp && $exp < BCP_Plugin::ref_date() ) {
			return 'expired';
		}
		return 'current';
	}

	private static function age_on( $dob, $date ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $dob ) ) {
			return null;
		}
		$a = (int) substr( $date, 0, 4 ) - (int) substr( $dob, 0, 4 );
		if ( substr( $date, 5, 5 ) < substr( $dob, 5, 5 ) ) {
			$a--;
		}
		return $a;
	}

	/** Same rules as the portal's Record Book. */
	public static function eligibility( $u ) {
		if ( ! BCP_Access::has_role( $u, 'boxer' ) ) {
			return null;
		}
		$today = BCP_Plugin::ref_date();
		foreach ( BCP_Store::all( 's_restPeriodExams' ) as $r ) {
			if ( isset( $r['boxerId'] ) && $r['boxerId'] === $u['id'] && ( empty( $r['completed'] ) || 'yes' !== ( isset( $r['isFitToBox'] ) ? $r['isFitToBox'] : '' ) ) ) {
				return array( 'status' => 'rest', 'eligible' => false, 'label' => 'Medical Suspension / Rest Active', 'annualMedicalValidUntil' => self::medical_until( $u ) );
			}
		}
		$until = self::medical_until( $u );
		if ( ! $until ) {
			return array( 'status' => 'no_medical', 'eligible' => false, 'label' => 'No Annual Medical on file', 'annualMedicalValidUntil' => null );
		}
		if ( $until < $today ) {
			return array( 'status' => 'medical_expired', 'eligible' => false, 'label' => 'Annual Medical Expired', 'annualMedicalValidUntil' => $until );
		}
		return array( 'status' => 'eligible', 'eligible' => true, 'label' => 'Eligible to Compete', 'annualMedicalValidUntil' => $until );
	}

	private static function medical_until( $u ) {
		$latest = '';
		foreach ( BCP_Store::all( 's_annualMedicals' ) as $m ) {
			if ( isset( $m['boxerId'] ) && $m['boxerId'] === $u['id'] && ! empty( $m['examDate'] ) && $m['examDate'] > $latest ) {
				$latest = $m['examDate'];
			}
		}
		return $latest ? gmdate( 'Y-m-d', strtotime( $latest . ' +365 days' ) ) : null;
	}

	private static function scat_open( $u ) {
		$latest = null;
		foreach ( BCP_Store::all( 's_scatScreens' ) as $s ) {
			if ( isset( $s['boxerId'] ) && $s['boxerId'] === $u['id'] && ( ! $latest || $s['at'] > $latest['at'] ) ) {
				$latest = $s;
			}
		}
		return $latest && ! empty( $latest['required'] ) && empty( $latest['followUp'] );
	}

	private static function level_name( $prog_id, $level_id ) {
		foreach ( BCP_Store::all( 's_programs' ) as $p ) {
			if ( $p['id'] === $prog_id ) {
				foreach ( (array) $p['levels'] as $l ) {
					if ( $l['id'] === $level_id ) {
						return $l['name'];
					}
				}
			}
		}
		return $level_id;
	}

	/**
	 * The member's details, limited to the given scopes.
	 *
	 * @return array member (nested) and fields (flat, for filling in forms).
	 */
	/** A Trackie member # (PROV-YEAR-TYPE-G-PERSON-TXN): the person number, which stays the same every season. */
	private static function person_no( $member_no ) {
		$p = explode( '-', trim( (string) $member_no ) );
		$n = count( $p ) >= 6 ? $p[ count( $p ) - 2 ] : '';
		return preg_match( '/^\d{1,6}$/', $n ) ? ltrim( $n, '0' ) : '';
	}

	private static function pd_name( $s ) {
		return trim( preg_replace( '/[^a-z]+/', ' ', strtolower( remove_accents( (string) $s ) ) ) );
	}

	/**
	 * A member's seasons, from the season history kept from Trackie imports (same matching as the portal's
	 * Membership history): person number, member #, name and date of birth, or email. Newest first.
	 * Cached for a few hours: the history only changes when an administrator imports a season.
	 *
	 * @return array[] [ 'year' => '2026', 'types' => [...], 'province' => 'ON' ]
	 */
	public static function membership_history( $u ) {
		$t     = self::trackie( $u );
		$no    = isset( $t['MEMBER #'] ) ? trim( (string) $t['MEMBER #'] ) : '';
		$cache = 'bcp_mhist_' . md5( $u['id'] . '|' . $no . '|' . get_option( 'bcp_seasons_rev', '' ) );
		$hit   = get_transient( $cache );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$dob  = isset( $u['dob'] ) ? substr( (string) $u['dob'], 0, 10 ) : '';
		$keys = array_filter( array( $no, isset( $u['email'] ) ? strtolower( (string) $u['email'] ) : '', $dob ? 'n:' . self::pd_name( $u['firstName'] . ' ' . $u['lastName'] ) . '|' . $dob : '' ) );
		$tdob = isset( $t['DATE OF BIRTH'] ) ? substr( (string) $t['DATE OF BIRTH'], 0, 10 ) : '';
		if ( $tdob && ( ! empty( $t['FIRST NAME'] ) || ! empty( $t['LAST NAME'] ) ) ) {
			$keys[] = 'n:' . self::pd_name( ( isset( $t['FIRST NAME'] ) ? $t['FIRST NAME'] : '' ) . ' ' . ( isset( $t['LAST NAME'] ) ? $t['LAST NAME'] : '' ) ) . '|' . $tdob;
		}
		$keys = array_flip( $keys );
		$pns  = array();
		$pn_list = array( isset( $u['membershipId'] ) ? (string) $u['membershipId'] : '', self::person_no( $no ) );
		foreach ( ( isset( $u['legacyIds'] ) && is_array( $u['legacyIds'] ) ? $u['legacyIds'] : array() ) as $l ) {
			$pn_list[] = self::person_no( $l );
		}
		foreach ( $pn_list as $x ) {
			if ( preg_match( '/^\d{1,7}$/', $x ) ) {
				$pns[ ltrim( $x, '0' ) ] = true;
			}
		}
		$rows = array();
		BCP_Store::each(
			's_seasons',
			function ( $id, $doc ) use ( &$rows, $keys, $pns ) {
				if ( empty( $doc['members'] ) || ! is_array( $doc['members'] ) ) {
					return;
				}
				$types = array();
				$provs = array();
				foreach ( $doc['members'] as $k => $v ) {
					$hit = isset( $keys[ $k ] ) || ( '' !== self::person_no( $k ) && isset( $pns[ self::person_no( $k ) ] ) );
					if ( ! $hit && ! empty( $v[3] ) ) {
						foreach ( explode( ' ', (string) $v[3] ) as $m ) {
							if ( isset( $keys[ $m ] ) || ( '' !== self::person_no( $m ) && isset( $pns[ self::person_no( $m ) ] ) ) ) {
								$hit = true;
								break;
							}
						}
					}
					if ( $hit ) {
						$types = array_merge( $types, self::split_types( isset( $v[0] ) ? $v[0] : '' ) );
						if ( ! empty( $v[1] ) ) {
							$provs[] = $v[1];
						}
					}
				}
				if ( $types || $provs ) {
					$rows[] = array( 'year' => (string) $doc['year'], 'types' => array_values( array_unique( $types ) ), 'province' => implode( ', ', array_unique( $provs ) ) );
				}
			},
			1
		);
		$cy = isset( $t['SEASON YEAR'] ) ? substr( trim( (string) $t['SEASON YEAR'] ), 0, 4 ) : '';
		if ( preg_match( '/^\d{4}$/', $cy ) && ! in_array( $cy, wp_list_pluck( $rows, 'year' ), true ) ) {
			$rows[] = array( 'year' => $cy, 'types' => self::split_types( isset( $t['MEMBERSHIP TYPE'] ) ? $t['MEMBERSHIP TYPE'] : '' ), 'province' => isset( $u['province'] ) ? $u['province'] : '' );
		}
		usort( $rows, function ( $a, $b ) { return strcmp( $b['year'], $a['year'] ); } );
		set_transient( $cache, $rows, 6 * HOUR_IN_SECONDS );
		return $rows;
	}

	public static function profile( $u, $scopes ) {
		$scopes = array_unique( array_merge( array( 'membership' ), (array) $scopes ) );
		$t      = self::trackie( $u );
		$status = self::membership_status( $u );
		$prov   = isset( $u['province'] ) ? $u['province'] : '';
		$types  = self::split_types( isset( $t['MEMBERSHIP TYPE'] ) ? $t['MEMBERSHIP TYPE'] : '' );
		if ( ! $types ) {
			$types = array( isset( self::ROLE_LABELS[ $u['role'] ] ) ? self::ROLE_LABELS[ $u['role'] ] : 'Member' );
		}
		$m      = array(
			'id'             => $u['id'],
			'current'        => 'current' === $status,
			'status'         => $status,
			'membershipType' => implode( ' + ', $types ),
			'membershipTypes' => $types,
			'category'       => isset( $t['CATEGORY'] ) ? $t['CATEGORY'] : '',
			'expiresOn'      => isset( $t['NSO EXPIRY'] ) ? substr( (string) $t['NSO EXPIRY'], 0, 10 ) : null,
			'season'         => isset( $t['SEASON YEAR'] ) ? (string) $t['SEASON YEAR'] : '',
			'role'           => $u['role'],
			'roleLabel'      => isset( self::ROLE_LABELS[ $u['role'] ] ) ? self::ROLE_LABELS[ $u['role'] ] : $u['role'],
		);
		$f = array(
			'member_id'       => $u['id'],
			'current'         => $m['current'] ? 'yes' : 'no',
			'membership_status' => $status,
			'membership_type' => $m['membershipType'],
			'category'        => $m['category'],
			'expires_on'      => (string) $m['expiresOn'],
			'role'            => $m['roleLabel'],
		);
		if ( in_array( 'identity', $scopes, true ) ) {
			$m['firstName']      = $u['firstName'];
			$m['lastName']       = $u['lastName'];
			$m['membershipId']   = isset( $u['membershipId'] ) ? $u['membershipId'] : '';
			$m['trackieNumber']  = isset( $t['MEMBER #'] ) ? $t['MEMBER #'] : '';
			$m['province']       = $prov;
			$m['provinceName']   = isset( self::PROVINCES[ $prov ] ) ? self::PROVINCES[ $prov ][0] : $prov;
			$m['ptso']           = isset( self::PROVINCES[ $prov ] ) ? self::PROVINCES[ $prov ][1] : '';
			$m['club']           = ! empty( $u['club'] ) ? $u['club'] : ( isset( $t['CLUB NAME'] ) ? $t['CLUB NAME'] : '' );
			$f += array(
				'first_name'     => $m['firstName'],
				'last_name'      => $m['lastName'],
				'full_name'      => trim( $m['firstName'] . ' ' . $m['lastName'] ),
				'membership_id'  => $m['membershipId'],
				'trackie_number' => $m['trackieNumber'],
				'province'       => $prov,
				'province_name'  => $m['provinceName'],
				'ptso'           => $m['ptso'],
				'club'           => $m['club'],
			);
		}
		if ( in_array( 'contact', $scopes, true ) ) {
			$m['email'] = isset( $u['email'] ) ? $u['email'] : '';
			$m['phone'] = isset( $u['phone'] ) && $u['phone'] ? $u['phone'] : ( isset( $t['PHONE NUMBER'] ) ? $t['PHONE NUMBER'] : '' );
			$f         += array( 'email' => $m['email'], 'phone' => $m['phone'] );
		}
		if ( in_array( 'competition', $scopes, true ) ) {
			$dob             = isset( $u['dob'] ) ? $u['dob'] : '';
			$m['gender']     = isset( $u['gender'] ) ? $u['gender'] : '';
			$m['dob']        = $dob;
			$m['age']        = self::age_on( $dob, BCP_Plugin::ref_date() );
			$m['ageOnDec31'] = $dob ? (int) substr( BCP_Plugin::ref_date(), 0, 4 ) - (int) substr( $dob, 0, 4 ) : null;
			$m['adult']      = null === $m['age'] ? null : $m['age'] >= 18;
			if ( BCP_Access::has_role( $u, 'boxer' ) ) {
				$m['classification']    = isset( $u['classification'] ) ? $u['classification'] : 'novice';
				$m['nationalTeamLevel'] = ! empty( $u['nationalTeam']['level'] ) ? $u['nationalTeam']['level'] : null;
				$m['eligibility']       = self::eligibility( $u );
				$m['scatFollowUpNeeded'] = self::scat_open( $u );
				$m['coaches']           = array();
				foreach ( (array) ( isset( $u['selectedCoachIds'] ) ? $u['selectedCoachIds'] : array() ) as $cid ) {
					$c = self::member( $cid );
					if ( $c ) {
						$m['coaches'][] = array( 'id' => $c['id'], 'name' => $c['firstName'] . ' ' . $c['lastName'], 'club' => isset( $c['club'] ) ? $c['club'] : '' );
					}
				}
			}
			$f += array(
				'gender'          => $m['gender'],
				'dob'             => $dob,
				'age'             => null === $m['age'] ? '' : (string) $m['age'],
				'age_on_dec_31'   => null === $m['ageOnDec31'] ? '' : (string) $m['ageOnDec31'],
				'classification'  => isset( $m['classification'] ) ? $m['classification'] : '',
				'eligible_to_compete' => isset( $m['eligibility'] ) && $m['eligibility'] ? ( $m['eligibility']['eligible'] ? 'yes' : 'no' ) : '',
				'eligibility'     => isset( $m['eligibility'] ) && $m['eligibility'] ? $m['eligibility']['label'] : '',
				'coaches'         => isset( $m['coaches'] ) ? implode( ', ', array_column( $m['coaches'], 'name' ) ) : '',
			);
		}
		if ( in_array( 'credentials', $scopes, true ) ) {
			$creds = array();
			foreach ( (array) ( isset( $u['certs'] ) ? $u['certs'] : array() ) as $prog => $lvl ) {
				if ( $lvl ) {
					$creds[] = array( 'program' => $prog, 'level' => self::level_name( $prog, $lvl ) );
				}
			}
			$m['certifications'] = $creds;
			$m['nccp']           = BCP_Access::nccp_of( $u );
			$m['evaluator']      = ! empty( $u['evaluatorPrograms'] );
			$m['clubManagerOf']  = ! empty( $u['clubManagerOf'] ) ? $u['clubManagerOf'] : null;
			$f                  += array(
				'certifications'  => implode( ', ', array_column( $creds, 'level' ) ),
				'nccp_number'     => $m['nccp'],
				'club_manager_of' => (string) $m['clubManagerOf'],
			);
		}
		return array( 'member' => $m, 'fields' => $f );
	}

	/**
	 * Look up a scanned card. Doesn't check who is asking: callers decide which scopes to request.
	 *
	 * @return array|WP_Error
	 */
	public static function lookup( $code, $scopes, $via = 'php', $actor = '' ) {
		$token = self::token_from( $code );
		$card  = self::card_for_token( $token );
		if ( ! $card ) {
			self::log( '', '', $token ? 'unknown' : 'bad_code', $via, $actor );
			return new WP_Error( 'bcp_card_unknown', 'This isn’t a valid Boxing Canada participant card.', array( 'status' => 404 ) );
		}
		$u = self::member( $card['userId'] );
		if ( ! $u ) {
			self::log( $card['id'], $card['userId'], 'unknown', $via, $actor );
			return new WP_Error( 'bcp_card_unknown', 'This card’s registered participant is no longer on record.', array( 'status' => 404 ) );
		}
		if ( ! empty( $card['revokedAt'] ) ) {
			self::log( $card['id'], $u['id'], 'revoked', $via, $actor );
			return new WP_Error( 'bcp_card_revoked', 'This card has been cancelled or replaced. Ask the registered participant for their current card.', array( 'status' => 410 ) );
		}
		$p = self::profile( $u, $scopes );
		self::log( $card['id'], $u['id'], $p['member']['status'], $via, $actor );
		$result = array(
			'valid'  => true,
			'card'   => array( 'id' => $card['id'], 'issuedAt' => $card['issuedAt'] ),
			'member' => $p['member'],
			'fields' => $p['fields'],
			'scopes' => array_values( array_unique( array_merge( array( 'membership' ), (array) $scopes ) ) ),
			'checkedAt' => gmdate( 'c' ),
		);
		do_action( 'bcp_card_scanned', $result, $via, $actor );
		return $result;
	}

	/* ------------------------------------------------------------------
	 * Who is scanning
	 * ------------------------------------------------------------------ */

	/** Scopes the signed-in person may see when they scan, or array() for the public view. */
	public static function scanner_scopes() {
		$c = BCP_Access::context();
		$s = isset( self::SCANNER_SCOPES[ $c['role'] ] ) ? self::SCANNER_SCOPES[ $c['role'] ] : array();
		// Staff of other plugins (for example tournament check-in volunteers) can be given this capability.
		if ( ! $s && get_current_user_id() && current_user_can( 'bcp_scan_cards' ) ) {
			$s = array( 'membership', 'identity', 'competition' );
		}
		return (array) apply_filters( 'bcp_card_scanner_scopes', $s, $c, get_current_user_id() );
	}

	private static function actor_label() {
		$c = BCP_Access::context();
		if ( $c['id'] ) {
			return 'member:' . $c['id'];
		}
		return get_current_user_id() ? 'wp:' . get_current_user_id() : 'public';
	}

	private static function ip_hash() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
		return substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 16 );
	}

	private static function limited( $key, $max, $window ) {
		$k = 'bcp_cardrl_' . md5( $key );
		$n = (int) get_transient( $k );
		set_transient( $k, $n + 1, $window );
		return $n >= $max;
	}

	public static function log( $card_id, $member_id, $result, $via, $actor ) {
		global $wpdb;
		$wpdb->insert(
			self::log_table(),
			array(
				'at'        => current_time( 'mysql', true ),
				'card_id'   => substr( (string) $card_id, 0, 64 ),
				'member_id' => substr( (string) $member_id, 0, 64 ),
				'result'    => substr( (string) $result, 0, 20 ),
				'via'       => substr( (string) $via, 0, 20 ),
				'actor'     => substr( (string) $actor, 0, 190 ),
				'ip_hash'   => self::ip_hash(),
			)
		);
	}

	/** Keep scan records for 13 months. */
	public static function trim_log() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::log_table() . ' WHERE at < %s', gmdate( 'Y-m-d H:i:s', time() - 395 * DAY_IN_SECONDS ) ) );
	}

	/* ------------------------------------------------------------------
	 * Connected apps (other websites)
	 * ------------------------------------------------------------------ */

	public static function apps() {
		return (array) get_option( 'bcp_card_apps', array() );
	}

	/** Create an app key. Returns [ app, key ]: the key is shown once and only its hash is kept. */
	public static function create_app( $name, $scopes ) {
		$key  = 'bcpk_' . strtolower( self::new_token() ) . strtolower( substr( self::new_token(), 0, 14 ) );
		$apps = self::apps();
		$app  = array(
			'id'        => 'app-' . strtolower( wp_generate_password( 8, false ) ),
			'name'      => sanitize_text_field( $name ),
			'scopes'    => array_values( array_intersect( (array) $scopes, array_keys( self::SCOPES ) ) ),
			'hash'      => hash( 'sha256', $key ),
			'prefix'    => substr( $key, 0, 10 ),
			'createdAt' => gmdate( 'c' ),
			'lastUsedAt' => null,
		);
		$apps[] = $app;
		update_option( 'bcp_card_apps', $apps, false );
		return array( $app, $key );
	}

	public static function delete_app( $id ) {
		update_option( 'bcp_card_apps', array_values( array_filter( self::apps(), function ( $a ) use ( $id ) { return $a['id'] !== $id; } ) ), false );
	}

	private static function app_for_request( WP_REST_Request $req ) {
		$key = (string) $req->get_header( 'x_bcp_key' );
		if ( ! $key ) {
			$auth = (string) $req->get_header( 'authorization' );
			if ( preg_match( '/^Bearer\s+(bcpk_[a-z0-9]+)$/i', trim( $auth ), $m ) ) {
				$key = $m[1];
			}
		}
		if ( ! $key ) {
			return null;
		}
		$hash = hash( 'sha256', $key );
		$apps = self::apps();
		foreach ( $apps as $i => $a ) {
			if ( hash_equals( $a['hash'], $hash ) ) {
				if ( empty( $a['lastUsedAt'] ) || strtotime( $a['lastUsedAt'] ) < time() - 300 ) {
					$apps[ $i ]['lastUsedAt'] = gmdate( 'c' );
					update_option( 'bcp_card_apps', $apps, false );
				}
				return $a;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------------
	 * REST API
	 * ------------------------------------------------------------------ */

	public static function routes() {
		$ns = BCP_REST::NS;
		$r  = function ( $path, $methods, $cb ) use ( $ns ) {
			register_rest_route( $ns, $path, array( 'methods' => $methods, 'callback' => array( __CLASS__, $cb ), 'permission_callback' => '__return_true' ) );
		};
		$r( '/cards/verify', 'POST', 'rest_verify' );
		$r( '/cards/mine', 'POST', 'rest_mine' );
		$r( '/cards/issue', 'POST', 'rest_issue' );
		$r( '/cards/revoke', 'POST', 'rest_revoke' );
		$r( '/cards/printed', 'POST', 'rest_printed' );
		$r( '/cards/scans', 'GET', 'rest_scans' );
		$r( '/cards/signin', 'POST', 'rest_signin' );
	}

	/* ------------------------------------------------------------------
	 * Signing in with a membership card. The card says who you are; you still prove it's you, with your
	 * password or a 6-digit code emailed to you, because a card (or a photo of it) can be in other hands.
	 * POST cards/signin { code, step: 'lookup' | 'email' | 'finish', password?, emailCode? }
	 * ------------------------------------------------------------------ */

	private static function signin_limited( $what, $max ) {
		$key = 'bcp_cardsignin_' . md5( $what );
		$n   = (int) get_transient( $key );
		set_transient( $key, $n + 1, 15 * MINUTE_IN_SECONDS );
		return $n >= $max;
	}

	private static function mask_email( $email ) {
		$email = (string) $email;
		$at    = strpos( $email, '@' );
		if ( false === $at ) {
			return '';
		}
		$name = substr( $email, 0, $at );
		$dom  = substr( $email, $at + 1 );
		$dot  = strrpos( $dom, '.' );
		return substr( $name, 0, 1 ) . str_repeat( '•', max( 2, min( 6, strlen( $name ) - 1 ) ) ) . '@' . substr( $dom, 0, 1 ) . '•••' . ( false !== $dot ? substr( $dom, $dot ) : '' );
	}

	public static function rest_signin( WP_REST_Request $req ) {
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
		$step = sanitize_key( (string) $req->get_param( 'step' ) );
		if ( self::signin_limited( 'ip|' . $ip, 40 ) ) {
			return self::err( 'bcp_limit', 'Too many attempts. Wait 15 minutes and try again.', 429 );
		}
		$card = self::card_for_token( self::token_from( (string) $req->get_param( 'code' ) ) );
		if ( ! $card ) {
			return self::err( 'bcp_card', 'This isn’t a Boxing Canada participant card.', 404 );
		}
		if ( ! empty( $card['revokedAt'] ) ) {
			return self::err( 'bcp_card_replaced', 'This card was replaced and can’t be used to sign in. Use your newest card, or sign in with your email and password.', 403 );
		}
		$u = self::member( $card['userId'] );
		if ( ! $u ) {
			return self::err( 'bcp_card', 'This card isn’t linked to a registered participant any more.', 404 );
		}
		$wp    = BCP_Accounts::wp_user_for( $u );
		$email = isset( $u['email'] ) && is_email( $u['email'] ) ? $u['email'] : '';
		if ( ! $wp || in_array( $u['status'], array( 'invited', 'lapsed' ), true ) ) {
			// Not activated yet: offer to email a new activation link to the address on file (shown masked).
			if ( 'activate' === $step && $email ) {
				if ( self::signin_limited( 'activate|' . $card['id'], 3 ) ) {
					return self::err( 'bcp_limit', 'An activation email was already sent several times. Check your email (and junk mail), or wait 15 minutes.', 429 );
				}
				BCP_REST::send_activation( $u );
				return array( 'sent' => true, 'email' => self::mask_email( $email ) );
			}
			return new WP_Error( 'bcp_not_activated', $email ? 'Your portal account hasn’t been activated yet. We can email you a new activation link.' : 'Your portal account hasn’t been activated yet, and there’s no email address on your membership. Ask your PTSO to add your email, then try again.', array( 'status' => 403, 'canResend' => (bool) $email, 'email' => self::mask_email( $email ), 'firstName' => $u['firstName'] ) );
		}
		if ( 'approved' !== $u['status'] ) {
			return self::err( 'bcp_status', 'pending' === $u['status'] ? 'Your account is waiting for approval by a PTSO or Boxing Canada administrator.' : 'This account isn’t active. Contact your PTSO.', 403 );
		}
		if ( 'lookup' === $step ) {
			return array( 'firstName' => $u['firstName'], 'lastInitial' => mb_substr( (string) $u['lastName'], 0, 1 ), 'email' => self::mask_email( $email ), 'canEmail' => '' !== $email );
		}
		$code_key = 'bcp_cardcode_' . $card['id'];
		if ( 'email' === $step ) {
			if ( ! $email ) {
				return self::err( 'bcp_no_email', 'There’s no email address on your account. Sign in with your password, or ask your PTSO to add your email.', 400 );
			}
			if ( self::signin_limited( 'email|' . $card['id'], 3 ) ) {
				return self::err( 'bcp_limit', 'A code was already sent several times. Check your email (and junk mail), or wait 15 minutes.', 429 );
			}
			$code = str_pad( (string) wp_rand( 0, 999999 ), 6, '0', STR_PAD_LEFT );
			set_transient( $code_key, array( 'hash' => wp_hash_password( $code ), 'tries' => 0 ), 10 * MINUTE_IN_SECONDS );
			$fr   = isset( $u['lang'] ) && 'fr' === $u['lang'];
			$body = $fr
				? "Bonjour {$u['firstName']},\n\nVotre code de connexion au portail de Boxe Canada est : {$code}\n\nIl est valide pendant 10 minutes. Si vous n’avez pas essayé de vous connecter avec votre carte de participant, ignorez ce courriel et remplacez votre carte sous Ma carte.\n\nBoxe Canada"
				: "Hi {$u['firstName']},\n\nYour Boxing Canada portal sign-in code is: {$code}\n\nIt works for 10 minutes. If you didn’t try to sign in with your participant card, ignore this email and replace your card under My card.\n\nBoxing Canada";
			BCP_REST::send_mail( array( 'to' => $email, 'userId' => $u['id'], 'kind' => 'card_signin', 'subject' => $fr ? 'Votre code de connexion Boxe Canada' : 'Your Boxing Canada sign-in code', 'body' => $body ) );
			return array( 'sent' => true, 'email' => self::mask_email( $email ) );
		}
		if ( 'finish' !== $step ) {
			return self::err( 'bcp_step', 'Unknown step.', 400 );
		}
		if ( self::signin_limited( 'finish|' . $card['id'], 8 ) ) {
			return self::err( 'bcp_limit', 'Too many attempts. Wait 15 minutes and try again.', 429 );
		}
		$pass  = (string) $req->get_param( 'password' );
		$ecode = preg_replace( '/\D/', '', (string) $req->get_param( 'emailCode' ) );
		$ok    = false;
		if ( '' !== $pass ) {
			$ok = wp_check_password( $pass, $wp->user_pass, $wp->ID );
		} elseif ( '' !== $ecode ) {
			$saved = get_transient( $code_key );
			if ( is_array( $saved ) && $saved['tries'] < 5 ) {
				$ok = wp_check_password( $ecode, $saved['hash'] );
				if ( $ok ) {
					delete_transient( $code_key );
				} else {
					$saved['tries']++;
					set_transient( $code_key, $saved, 10 * MINUTE_IN_SECONDS );
				}
			}
		}
		if ( ! $ok ) {
			return self::err( 'bcp_login', '' !== $pass ? 'That password isn’t right.' : 'That code isn’t right, or it has expired. Ask for a new one.', 403 );
		}
		wp_clear_auth_cookie();
		wp_set_current_user( $wp->ID );
		wp_set_auth_cookie( $wp->ID, true, is_ssl() );
		do_action( 'wp_login', $wp->user_login, $wp );
		self::log( $card['id'], $u['id'], 'signin', 'signin', 'Signed in to the portal (' . ( '' !== $pass ? 'password' : 'emailed code' ) . ')' );
		return array( 'ok' => true, 'userId' => $u['id'] );
	}

	private static function err( $code, $msg, $status ) {
		return new WP_Error( $code, $msg, array( 'status' => $status ) );
	}

	/**
	 * POST cards/verify { code, scopes? }
	 *  - with an app key: the app's scopes (narrowed by "scopes" if given);
	 *  - signed in to the portal: the scanner's scopes;
	 *  - otherwise: the public answer only.
	 */
	public static function rest_verify( WP_REST_Request $req ) {
		$code = (string) $req->get_param( 'code' );
		$want = $req->get_param( 'scopes' );
		$app  = self::app_for_request( $req );
		if ( false === $app ) {
			return self::err( 'bcp_bad_key', 'This app key isn’t valid. Create a new one under Tools › Boxing Canada Portal › Connected apps.', 401 );
		}
		if ( $app ) {
			if ( self::limited( 'app' . $app['id'], 1200, MINUTE_IN_SECONDS ) ) {
				return self::err( 'bcp_rate', 'Too many lookups. Try again in a minute.', 429 );
			}
			$scopes = $app['scopes'];
			$via    = 'app';
			$actor  = 'app:' . $app['id'] . '|' . $app['name'];   // name kept so the history still reads well after the app is removed
		} else {
			$scopes = self::scanner_scopes();
			$via    = 'portal';
			$actor  = self::actor_label();
			if ( ! $scopes ) {
				if ( self::limited( 'pub' . self::ip_hash(), 30, 10 * MINUTE_IN_SECONDS ) ) {
					return self::err( 'bcp_rate', 'Too many checks from this device. Try again in a few minutes.', 429 );
				}
			} elseif ( self::limited( 'usr' . $actor, 600, MINUTE_IN_SECONDS ) ) {
				return self::err( 'bcp_rate', 'Too many lookups. Try again in a minute.', 429 );
			}
		}
		if ( is_array( $want ) && $scopes ) {
			$scopes = array_values( array_intersect( $scopes, $want ) );
		}
		$res = self::lookup( $code, $scopes ? $scopes : array(), $via, $actor );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ! $scopes ) {
			$res = self::public_answer( $res );
		}
		$out = new WP_REST_Response( $res );
		$out->header( 'Cache-Control', 'no-store' );
		return $out;
	}

	/** What anyone may learn from a card: current or not, type, and (if allowed) first name and last initial. */
	public static function public_answer( $res ) {
		$s = BCP_Plugin::settings();
		$u = self::member( $res['member']['id'] );
		$m = $res['member'];
		$o = array(
			'valid'  => true,
			'public' => true,
			'member' => array(
				'current'        => $m['current'],
				'status'         => $m['status'],
				'membershipType' => $m['membershipType'],
				'roleLabel'      => $m['roleLabel'],
				'expiresOn'      => $m['expiresOn'],
			),
		);
		if ( 'login' === $s['card_public_view'] ) {
			$o['member'] = array( 'current' => null, 'status' => 'sign_in_required' );
		} elseif ( 'status_name' === $s['card_public_view'] && $u ) {
			$o['member']['displayName'] = $u['firstName'] . ' ' . mb_substr( $u['lastName'], 0, 1 ) . '.';
		}
		return $o;
	}

	private static function admin_scope_ok( $member_id ) {
		$c = BCP_Access::context();
		if ( 'nsoadmin' === $c['role'] ) {
			return true;
		}
		if ( 'ptso' === $c['role'] ) {
			$u = self::member( $member_id );
			return $u && $u['province'] === $c['province'];
		}
		return false;
	}

	/** POST cards/mine: the signed-in member's own card (issued on first request). */
	public static function rest_mine() {
		$c = BCP_Access::context();
		if ( ! $c['id'] ) {
			return self::err( 'bcp_signin', 'Sign in to see your participant card.', 401 );
		}
		if ( self::non_member( $c['doc'] ) ) {
			return self::err( 'bcp_guest', 'You aren’t a Boxing Canada registered participant, so there’s no participant card for this account.', 403 );
		}
		$card = self::issue( $c['id'], $c['id'] );
		return array( 'card' => $card, 'url' => self::card_url( $card['token'] ), 'phoneUrl' => self::phone_url( $card['token'] ) );
	}

	/** POST cards/issue { userIds: [...] }: cards for members who don't have one yet. */
	public static function rest_issue( WP_REST_Request $req ) {
		$c = BCP_Access::context();
		if ( ! BCP_Access::is_admin( $c ) ) {
			return self::err( 'bcp_forbidden', 'Only PTSO and Boxing Canada administrators issue cards.', 403 );
		}
		$ids = array_slice( (array) $req->get_param( 'userIds' ), 0, 12000 );
		$n   = 0;
		$skipped = 0;
		$cards   = array();
		foreach ( $ids as $id ) {
			$id = (string) $id;
			$m = self::member( $id );
			if ( ! self::admin_scope_ok( $id ) || ! $m || self::non_member( $m ) ) {
				$skipped++;
				continue;
			}
			if ( ! self::active_card_of( $id ) ) {
				$card    = self::issue( $id, $c['id'] );
				$cards[] = array( 'id' => $card['id'], 'userId' => $id, 'token' => $card['token'], 'url' => self::card_url( $card['token'] ) );
				$n++;
			}
		}
		return array( 'issued' => $n, 'skipped' => $skipped, 'cards' => $cards );
	}

	/** POST cards/revoke { cardId, reason, reissue }: cancel a card (lost, stolen, damaged) and usually issue a new one. */
	public static function rest_revoke( WP_REST_Request $req ) {
		$c    = BCP_Access::context();
		$card = BCP_Store::get( self::COLL, (string) $req->get_param( 'cardId' ) );
		if ( ! $card ) {
			return self::err( 'bcp_missing', 'Card not found.', 404 );
		}
		$reason = sanitize_text_field( (string) $req->get_param( 'reason' ) );
		$own    = $c['id'] && $card['userId'] === $c['id'];
		if ( ! $own && ! ( BCP_Access::is_admin( $c ) && self::admin_scope_ok( $card['userId'] ) ) ) {
			return self::err( 'bcp_forbidden', 'You can’t cancel this card.', 403 );
		}
		if ( '' === $reason ) {
			return self::err( 'bcp_reason', 'Give a reason, for example “Lost”.', 400 );
		}
		self::revoke( $card['id'], $c['id'], $reason );
		$new = $req->get_param( 'reissue' ) ? self::issue( $card['userId'], $c['id'] ) : null;
		if ( ! $own ) {
			BCP_REST::notify( $card['userId'], 'Your participant card was cancelled (' . $reason . ').' . ( $new ? ' A new card is ready under My card.' : '' ), 'DASHBOARD' );
		}
		return array( 'ok' => true, 'newCard' => $new );
	}

	/** POST cards/printed { cardIds }: record that cards were printed. */
	public static function rest_printed( WP_REST_Request $req ) {
		$c = BCP_Access::context();
		if ( ! BCP_Access::is_admin( $c ) || 'nsoadmin' !== $c['role'] ) {
			return self::err( 'bcp_forbidden', 'Only Boxing Canada prints cards.', 403 );
		}
		$n = 0;
		foreach ( array_slice( (array) $req->get_param( 'cardIds' ), 0, 12000 ) as $id ) {
			$card = BCP_Store::get( self::COLL, (string) $id );
			if ( $card && self::admin_scope_ok( $card['userId'] ) && empty( $card['revokedAt'] ) ) {
				$card['printedAt'] = gmdate( 'Y-m-d\TH:i:s' );
				BCP_Store::put( self::COLL, $card['id'], $card, get_current_user_id() );
				$n++;
			}
		}
		return array( 'marked' => $n );
	}

	/** GET cards/scans?userId=: recent scans of a member's cards (administrators), or of your own. */
	public static function rest_scans( WP_REST_Request $req ) {
		global $wpdb;
		$c   = BCP_Access::context();
		$uid = (string) $req->get_param( 'userId' );
		if ( ! ( $c['id'] && $c['id'] === $uid ) && ! ( BCP_Access::is_admin( $c ) && self::admin_scope_ok( $uid ) ) ) {
			return self::err( 'bcp_forbidden', 'You can’t see this registered participant’s scans.', 403 );
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT at, card_id, result, via, actor FROM ' . self::log_table() . ' WHERE member_id = %s ORDER BY id DESC LIMIT 50', $uid ), ARRAY_A );
		foreach ( $rows as &$r ) {
			$who = $r['actor'];
			if ( 0 === strpos( $who, 'app:' ) ) {
				$r['who'] = false !== strpos( $who, '|' ) ? substr( $who, strpos( $who, '|' ) + 1 ) : 'A connected app';
			} elseif ( 0 === strpos( $who, 'member:' ) ) {
				$m        = self::member( substr( $who, 7 ) );
				$r['who'] = $m ? $m['firstName'] . ' ' . $m['lastName'] : 'A registered participant';
			} elseif ( 0 === strpos( $who, 'wp:' ) ) {
				$wpu      = get_userdata( (int) substr( $who, 3 ) );
				$r['who'] = $wpu ? $wpu->display_name : 'Website user';
			} elseif ( 0 === strpos( $who, 'plugin:' ) ) {
				$r['who'] = substr( $who, 7 );
			} else {
				$r['who'] = 'Someone not signed in';
			}
			unset( $r['actor'] );
		}
		return array( 'scans' => $rows );
	}

	/* ------------------------------------------------------------------
	 * Scripts other plugins can use
	 * ------------------------------------------------------------------ */

	/**
	 * Registers "bcp-card-scanner": a camera QR scanner any plugin on this website can enqueue.
	 * window.BCPCardScanner.open({ onCode: function (text) {…}, title: '…' }) opens the camera and
	 * calls onCode with what was scanned (pass it to bcp_card_lookup() on your server).
	 * BCPCardScanner.attach(button, onCode) does the same when the button is clicked.
	 */
	public static function register_scripts() {
		wp_register_script( 'bcp-jsqr', BCP_URL . 'assets/js/vendor/jsQR.js', array(), '1.4.0', true );
		wp_register_script( 'bcp-card-scanner', BCP_URL . 'assets/js/card-scanner.js', array( 'bcp-jsqr' ), BCP_VERSION, true );
	}

	/* ------------------------------------------------------------------
	 * The page a phone camera opens
	 * ------------------------------------------------------------------ */

	public static function scan_page() {
		if ( ! isset( $_GET['mc'] ) ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		$site    = BCP_Frontend::site_lang();
		$fr      = isset( $_GET['lang'] ) ? 'fr' === $_GET['lang'] : ( $site ? 'fr' === $site : ( isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) && 0 === stripos( (string) $_SERVER['HTTP_ACCEPT_LANGUAGE'], 'fr' ) ) );
		$code    = sanitize_text_field( wp_unslash( $_GET['mc'] ) );
		$scopes  = self::scanner_scopes();
		$c       = BCP_Access::context();
		$limited = ! $scopes && self::limited( 'pub' . self::ip_hash(), 30, 10 * MINUTE_IN_SECONDS );
		$res     = $limited ? new WP_Error( 'bcp_rate', '' ) : self::lookup( $code, $scopes, 'page', self::actor_label() );
		$self    = ! is_wp_error( $res ) && $c['id'] && $c['id'] === $res['member']['id'];
		if ( $self && ! $scopes ) {
			$scopes = array( 'membership', 'identity' );
			$res    = array_merge( $res, self::profile( self::member( $c['id'] ), $scopes ) );
		}
		$view = is_wp_error( $res ) ? null : ( $scopes ? $res : self::public_answer( $res ) );
		include BCP_DIR . 'templates/card-scan.php';
		exit;
	}

	/* ------------------------------------------------------------------
	 * The member's card on their phone (?bcpcard=TOKEN-KEY), its web app
	 * manifest (?bcpcard_manifest=TOKEN-KEY) and its offline worker (?bcpcard_sw=1)
	 * ------------------------------------------------------------------ */

	public static function phone_card() {
		if ( isset( $_GET['bcpcard_sw'] ) ) {
			nocache_headers();
			header( 'Content-Type: application/javascript; charset=utf-8' );
			header( 'Service-Worker-Allowed: ' . wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
			echo self::phone_worker(); // phpcs:ignore WordPress.Security.EscapeOutput
			exit;
		}
		$is_manifest = isset( $_GET['bcpcard_manifest'] );
		if ( ! $is_manifest && ! isset( $_GET['bcpcard'] ) ) {
			return;
		}
		$code = sanitize_text_field( wp_unslash( $is_manifest ? $_GET['bcpcard_manifest'] : $_GET['bcpcard'] ) );
		$card = self::card_from_phone_code( $code );
		$site = BCP_Frontend::site_lang();
		$fr   = isset( $_GET['lang'] ) ? 'fr' === $_GET['lang'] : ( $site ? 'fr' === $site : ( isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) && 0 === stripos( (string) $_SERVER['HTTP_ACCEPT_LANGUAGE'], 'fr' ) ) );
		if ( $is_manifest ) {
			if ( ! $card ) {
				status_header( 404 );
				exit;
			}
			header( 'Content-Type: application/manifest+json; charset=utf-8' );
			header( 'Cache-Control: no-cache' );
			echo wp_json_encode( array(
				'name'             => $fr ? 'Carte de participant Boxe Canada' : 'Boxing Canada participant card',
				'short_name'       => $fr ? 'Carte BC' : 'BC Card',
				'start_url'        => add_query_arg( array( 'bcpcard' => $code, 'lang' => $fr ? 'fr' : 'en' ), home_url( '/' ) ),
				'scope'            => home_url( '/?bcpcard' ),
				'display'          => 'standalone',
				'orientation'      => 'portrait',
				'background_color' => '#F5F6F8',
				'theme_color'      => '#C8102E',
				'icons'            => array(
					array( 'src' => BCP_URL . 'assets/img/card-app-192.png', 'sizes' => '192x192', 'type' => 'image/png' ),
					array( 'src' => BCP_URL . 'assets/img/card-app-512.png', 'sizes' => '512x512', 'type' => 'image/png' ),
				),
			), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			exit;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		$u     = $card ? self::member( $card['userId'] ) : null;
		$state = ! $card || ! $u ? 'invalid' : ( ! empty( $card['revokedAt'] ) ? 'replaced' : 'ok' );
		$m     = 'ok' === $state ? self::profile( $u, array( 'identity' ) )['member'] : null;
		$history = 'ok' === $state ? self::membership_history( $u ) : array();
		if ( 'invalid' === $state ) {
			status_header( 404 );
		}
		include BCP_DIR . 'templates/card-phone.php';
		exit;
	}

	/** Network first so the card is always current; the last copy when there's no connection. */
	private static function phone_worker() {
		return <<<'JS'
const CACHE = 'bc-phone-card-1';
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
const cardOf = url => (url.searchParams.get('bcpcard') || '');
self.addEventListener('fetch', e => {
  const url = new URL(e.request.url);
  if (e.request.method !== 'GET' || !url.searchParams.has('bcpcard')) return;
  const key = url.origin + url.pathname + '?bcpcard=' + cardOf(url) + (url.searchParams.get('lang') === 'fr' ? '&lang=fr' : '');
  e.respondWith((async () => {
    const cache = await caches.open(CACHE);
    try {
      const res = await Promise.race([
        fetch(e.request, { cache: 'no-store' }),
        new Promise((_, rej) => setTimeout(() => rej(new Error('slow')), 6000)),
      ]);
      if (res.ok) await cache.put(key, res.clone());
      return res;
    } catch (err) {
      const hit = await cache.match(key);
      if (hit) return hit;
      // the other language, or any saved card, beats an error page at the door
      for (const k of await cache.keys()) if (cardOf(new URL(k.url)) === cardOf(url)) return cache.match(k);
      return new Response('<!doctype html><meta name=viewport content="width=device-width"><p style="font:18px system-ui;padding:24px">No connection, and this card hasn’t been saved on this phone yet. / Pas de connexion, et cette carte n’a pas encore été enregistrée sur ce téléphone.</p>', { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
    }
  })());
});
JS;
	}
}

/**
 * Look up a scanned membership card from another plugin on this website.
 *
 *     $r = bcp_card_lookup( $scanned_text, array( 'identity', 'contact' ), 'Committees' );
 *     if ( ! is_wp_error( $r ) && $r['member']['current'] ) { $name = $r['fields']['full_name']; … }
 *
 * $code is what the QR code holds (the card's link) or just its token. $scopes picks the details:
 * membership (always), identity, contact, competition, credentials. The caller is responsible for
 * checking that the person using its screen may see them. Every lookup is logged with $source.
 *
 * @return array|WP_Error valid, card, member (nested details), fields (flat, for forms), scopes, checkedAt.
 */
function bcp_card_lookup( $code, $scopes = array( 'identity' ), $source = 'plugin' ) {
	return BCP_Cards::lookup( $code, (array) $scopes, 'plugin', 'plugin:' . sanitize_text_field( (string) $source ) );
}
