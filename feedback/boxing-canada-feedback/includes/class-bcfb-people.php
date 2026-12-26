<?php
/**
 * Asking people for feedback: by hand from the form's Send page, or by itself when something happens in another
 * Boxing Canada plugin (an evaluation is passed, a course is finished, a competition is over). A person gets a message in
 * the Member Portal, an email, or both, with a link of their own. Emails go through the Portal's email switch
 * (hold, test addresses, live), so nothing reaches real people before that is opened.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCFB_People {

	const GOOGLE = '~https?://forms\.gle/gbDNnog19d82gDSa6~';   // the survey in the Portal's course completion emails before this plugin

	/** Invitations made during this request, sent at its end: the congratulations email may still take the link along. */
	private static $new = array();

	public static function init() {
		add_action( 'bcfb_hourly', array( __CLASS__, 'hourly' ) );
		add_action( 'init', function () {
			if ( ! wp_next_scheduled( 'bcfb_hourly' ) ) {
				wp_schedule_event( time() + 300, 'hourly', 'bcfb_hourly' );
			}
		} );
		add_action( 'shutdown', array( __CLASS__, 'send_new' ), 5 );
		// Member Portal
		add_action( 'bcp_after_write', array( __CLASS__, 'portal_saved' ), 20, 4 );
		add_filter( 'bcp_outbox_mail', array( __CLASS__, 'portal_mail' ), 10, 2 );
		add_filter( 'bcp_member_links', array( __CLASS__, 'portal_menu' ), 30, 2 );
		// Learning
		add_action( 'bcl_course_finished', array( __CLASS__, 'course_finished' ), 10, 2 );
		add_filter( 'bcl_feedback_url', array( __CLASS__, 'course_url' ), 10, 3 );
		// any other plugin: do_action( 'bcfb_ask', 'trigger', $person, $about )
		add_action( 'bcfb_ask', function ( $trigger, $person, $about = array() ) {
			self::ask( $trigger, $person, $about );
		}, 10, 3 );
	}

	/** When a form can be sent by itself: key => [ English, French, the plugin it needs is here ]. More with the filter bcfb_triggers. */
	public static function triggers() {
		$portal = class_exists( 'BCP_Store' );
		return (array) apply_filters( 'bcfb_triggers', array(
			'coach_evaluation' => array( 'A coach passes an evaluation', 'Un entraîneur réussit une évaluation', $portal ),
			'coach_course'     => array( 'The course completion email goes to a coach', 'Le courriel de fin de cours est envoyé à un entraîneur', $portal ),
			'official_course'  => array( 'An officials course is recorded', 'Un cours d’officiels est enregistré', $portal ),
			'learning_course'  => array( 'Someone finishes an online course', 'Une personne termine un cours en ligne', class_exists( 'BCL_DB' ) ),
			'competition'      => array( 'A competition is over (its boxers, coaches and officials)', 'Une compétition est terminée (ses boxeurs, entraîneurs et officiels)', $portal && method_exists( 'BCP_Ring_Events', 'people' ) ),
		) );
	}

	/* ------------------------------------------------ people */

	/** A person from a Portal record. */
	public static function from_portal( $doc ) {
		$l = strtolower( (string) ( $doc['lang'] ?? ( $doc['trackie']['LANGUAGE'] ?? ( $doc['trackie']['PREFERRED LANGUAGE'] ?? '' ) ) ) );
		$w = method_exists( 'BCP_Accounts', 'wp_user_for' ) ? BCP_Accounts::wp_user_for( $doc ) : null;
		return array( 'portal_id' => (string) $doc['id'], 'user_id' => $w ? $w->ID : 0, 'name' => trim( ( $doc['firstName'] ?? '' ) . ' ' . ( $doc['lastName'] ?? '' ) ), 'email' => (string) ( $doc['email'] ?? '' ), 'lang' => $l ? ( 0 === strpos( $l, 'fr' ) ? 'fr' : 'en' ) : '' );
	}

	public static function from_wp( $user_id ) {
		$doc = BCFB_Access::portal_doc( $user_id );
		if ( $doc ) {
			return array( 'user_id' => $user_id ) + self::from_portal( $doc );
		}
		$u = get_userdata( $user_id );
		return $u ? array( 'user_id' => $user_id, 'name' => $u->display_name, 'email' => $u->user_email ) : array();
	}

	private static function portal_user( $id ) {
		return class_exists( 'BCP_Store' ) && $id ? BCP_Store::get( 's_users', BCP_Store::safe_id( $id ) ) : null;
	}

	/* ------------------------------------------------ invitations */

	/** The open form that is sent by itself for this, or null. The newest one when there are several. */
	public static function form_for( $trigger ) {
		foreach ( BCFB_DB::forms() as $f ) {
			if ( in_array( $trigger, (array) $f->settings['auto'], true ) && ! BCFB_DB::closed( $f ) ) {
				return $f;
			}
		}
		return null;
	}

	/**
	 * Invites a person because something happened. Once per person and thing.
	 *
	 * @param array $person { portal_id, user_id, email, name, lang }, what is known.
	 * @param array $about  { key, en, fr, once }: what it is about; once: a reference that is asked about only once.
	 * @return object|null The invitation.
	 */
	public static function ask( $trigger, $person, $about = array() ) {
		$f = self::form_for( $trigger );
		return $f ? self::invite( $f, $person, $about, $trigger ) : null;
	}

	public static function invite( $form, $person, $about = array(), $source = 'hand' ) {
		global $wpdb;
		$person += array( 'portal_id' => '', 'user_id' => 0, 'email' => '', 'name' => '', 'lang' => '' );
		$email   = strtolower( sanitize_email( $person['email'] ) );
		$who     = $person['portal_id'] ? 'p:' . $person['portal_id'] : ( $person['user_id'] ? 'u:' . (int) $person['user_id'] : 'm:' . $email );
		if ( 'm:' === $who ) {
			return null;
		}
		$key    = isset( $about['key'] ) && '' !== (string) $about['key'] ? BCFB_DB::subject( $form->id, (string) $about['key'], $about['en'] ?? $about['key'], $about['fr'] ?? '' ) : '';
		$dedupe = substr( md5( $who . '|' . ( $about['once'] ?? $key ) ) . '|' . $who, 0, 150 );
		$get    = $wpdb->prepare( 'SELECT * FROM ' . BCFB_DB::t( 'invites' ) . ' WHERE form_id = %d AND dedupe = %s', $form->id, $dedupe ); // phpcs:ignore
		$i      = $wpdb->get_row( $get ); // phpcs:ignore
		if ( $i ) {
			return $i;
		}
		$wait = 'hand' === $source || 'self' === $source ? 0 : (int) $form->settings['wait'];
		$had  = $wpdb->suppress_errors( true );   // two requests at once: the second finds the first one's row
		$new  = $wpdb->insert( BCFB_DB::t( 'invites' ), array(
			'form_id' => $form->id, 'token' => BCFB_DB::token(), 'dedupe' => $dedupe, 'name' => mb_substr( sanitize_text_field( $person['name'] ), 0, 190 ), 'email' => $email, 'lang' => in_array( $person['lang'], array( 'en', 'fr' ), true ) ? $person['lang'] : '',
			'user_id' => (int) $person['user_id'], 'portal_id' => (string) $person['portal_id'], 'about' => $key, 'source' => substr( $source, 0, 40 ), 'state' => 'self' === $source ? 'self' : 'waiting', 'send_after' => 'self' === $source ? '2000-01-01 00:00:00' : gmdate( 'Y-m-d H:i:s', time() + $wait * DAY_IN_SECONDS ),   // 'self': no trace of when they answered
		) );
		$wpdb->suppress_errors( $had );
		$i = $wpdb->get_row( $get ); // phpcs:ignore
		if ( $new && ! $wait && 'waiting' === $i->state ) {
			self::$new[] = (int) $i->id;
		}
		return $i;
	}

	public static function by_token( $token ) {
		global $wpdb;
		return is_string( $token ) && preg_match( '/^[a-f0-9]{20}$/', $token ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . BCFB_DB::t( 'invites' ) . ' WHERE token = %s', $token ) ) : null; // phpcs:ignore
	}

	/** Forms the person was asked to fill in and hasn't yet: [ { invite, form } ]. */
	public static function waiting_for( $user_id ) {
		global $wpdb;
		$doc = BCFB_Access::portal_doc( $user_id );
		$out = array();
		foreach ( $user_id ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . BCFB_DB::t( 'invites' ) . " WHERE done = 0 AND state = 'sent' AND ( user_id = %d OR ( portal_id <> '' AND portal_id = %s ) ) ORDER BY id DESC LIMIT 50", $user_id, $doc ? $doc['id'] : '' ) ) : array() as $i ) { // phpcs:ignore
			$f = BCFB_DB::form( (int) $i->form_id );
			if ( $f && ! BCFB_DB::closed( $f ) ) {
				$out[] = array( 'invite' => $i, 'form' => $f );
			}
		}
		return $out;
	}

	public static function send_new() {
		global $wpdb;
		$list      = self::$new;
		self::$new = array();
		foreach ( $list as $id ) {
			$i = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . BCFB_DB::t( 'invites' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore
			if ( $i ) {
				self::send( $i );
			}
		}
	}

	/** Sends an invitation (or a reminder), in the ways the form uses. Returns { portal, email }: what went out. */
	public static function send( $i, $remind = false ) {
		global $wpdb;
		$f    = BCFB_DB::form( (int) $i->form_id );
		$sent = array( 'portal' => false, 'email' => false );
		if ( ! $f || $i->done || BCFB_DB::closed( $f ) ) {
			return $sent;
		}
		$set = $remind ? array( 'reminded_at' => BCFB_DB::now() ) : array( 'state' => 'sent', 'sent_at' => BCFB_DB::now() );
		// one request takes it; a second one at the same moment finds it taken
		if ( ! $remind && ! $wpdb->update( BCFB_DB::t( 'invites' ), $set, array( 'id' => $i->id, 'state' => 'waiting' ) ) ) {
			return $sent;
		}
		$s     = $f->settings;
		$about = BCFB_DB::subjects( $f->id )[ $i->about ] ?? array( 'en' => '', 'fr' => '' );
		$url   = BCFB_Page::form_url( $f, array( 'i' => $i->token ) );
		if ( $s['by_portal'] && $i->portal_id && class_exists( 'BCP_Store' ) ) {
			$id = 'nt-' . strtolower( wp_generate_password( 10, false ) );
			BCP_Store::put( 's_notifications', $id, array(
				'id'     => $id,
				'to'     => $i->portal_id,
				'text'   => ( $remind ? 'Reminder: we’d still like your feedback' : 'We’d like your feedback' ) . ': ' . $s['title'] . ( $about['en'] ? ' (' . $about['en'] . ')' : '' ),
				'textFr' => ( $remind ? 'Rappel : votre avis nous intéresse toujours' : 'Votre avis nous intéresse' ) . ' : ' . $s['title_fr'] . ( $about['fr'] ? ' (' . $about['fr'] . ')' : '' ),
				'tab'    => 'DASHBOARD',
				'url'    => $url,
				'at'     => gmdate( 'Y-m-d\TH:i:s\Z' ),
				'readBy' => array(),
				'_o'     => -time(),
			) );
			$sent['portal'] = true;
		}
		if ( $s['by_email'] && is_email( $i->email ) && ( $remind || ! $i->mailed ) ) {
			list( $subject, $body ) = self::words( $f, $i, $about, $remind );
			$sent['email']          = self::mail( $i->email, $subject, $body );
			$set['mailed']          = $i->mailed || $sent['email'] ? 1 : 0;
		}
		$wpdb->update( BCFB_DB::t( 'invites' ), $set, array( 'id' => $i->id ) );
		return $sent;
	}

	/** The email in the person's language, or in both when it isn't known. */
	private static function words( $f, $i, $about, $remind ) {
		$s    = $f->settings;
		$url  = BCFB_Page::form_url( $f, array( 'i' => $i->token ) );
		$both = '' === $i->lang;
		$sub  = array();
		$body = array();
		foreach ( $both ? array( 'en', 'fr' ) : array( $i->lang ) as $l ) {
			$x     = 'fr' === $l ? '_fr' : '';
			$title = $s[ 'title' . $x ] ? $s[ 'title' . $x ] : $s['title'];
			$fill  = array( '{name}' => $i->name, '{form}' => $title, '{about}' => $about[ $l ] ? $about[ $l ] : $title, '{link}' => add_query_arg( 'lang', $l, $url ) );
			$hi    = 'fr' === $l ? ( $i->name ? 'Bonjour ' . $i->name . ',' : 'Bonjour,' ) : ( $i->name ? 'Hi ' . $i->name . ',' : 'Hello,' );
			$std   = 'fr' === $l
				? "$hi\n\nNous aimerions connaître votre avis : {about}. Cela ne prend que quelques minutes et nous aide à améliorer nos programmes.\n\n{link}\n\n" . ( $s['anonymous'] ? 'Vos réponses sont anonymes.' : 'Vos réponses seront transmises avec votre nom.' ) . " Ce lien vous est réservé.\n\nMerci!\nBoxe Canada"
				: "$hi\n\nWe’d like to hear what you think: {about}. It only takes a few minutes and helps us improve our programs.\n\n{link}\n\n" . ( $s['anonymous'] ? 'Your answers are anonymous.' : 'Your answers are sent with your name.' ) . " This link is just for you.\n\nThank you!\nBoxing Canada";
			$own   = $s[ 'mail_body' . $x ];
			if ( $own && false === strpos( $own, '{link}' ) ) {
				$own .= "\n\n{link}";
			}
			$body[] = strtr( $own ? $own : $std, $fill );
			$t      = strtr( $s[ 'mail_subject' . $x ] ? $s[ 'mail_subject' . $x ] : ( 'fr' === $l ? 'Votre avis : {about}' : 'Your feedback: {about}' ), $fill );
			$sub[]  = ( $remind ? ( 'fr' === $l ? 'Rappel : ' : 'Reminder: ' ) : '' ) . $t;
		}
		return array( implode( ' / ', $sub ), implode( "\n\n----------------------------------------\n\n", $body ) );
	}

	private static function mail( $to, $subject, $body ) {
		$from = get_option( 'admin_email' );
		if ( class_exists( 'BCP_Plugin' ) ) {
			$p    = BCP_Plugin::settings();
			$from = is_email( $p['eval_from_email'] ?? '' ) ? $p['eval_from_email'] : $from;
		}
		$guard = class_exists( 'BCP_Mail_Guard' );
		if ( $guard ) {
			BCP_Mail_Guard::$portal = true;   // held, redirected or sent, as set for the Portal
		}
		$ok = wp_mail( $to, wp_strip_all_tags( $subject ), $body, array( 'From: Boxing Canada / Boxe Canada <' . $from . '>' ) );
		if ( $guard ) {
			BCP_Mail_Guard::$portal = false;
		}
		return (bool) $ok;
	}

	/** hold, redirect or live: what the Portal does with emails now. */
	public static function mail_mode() {
		return class_exists( 'BCP_Mail_Guard' ) ? BCP_Mail_Guard::mode() : 'live';
	}

	/* ------------------------------------------------ every hour */

	public static function hourly() {
		global $wpdb;
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . BCFB_DB::t( 'invites' ) . " WHERE state = 'waiting' AND send_after <= %s ORDER BY id LIMIT 200", BCFB_DB::now() ) ) as $i ) { // phpcs:ignore
			self::send( $i );
		}
		self::competitions();
		if ( get_transient( 'bcfb_tidied' ) ) {
			return;
		}
		set_transient( 'bcfb_tidied', 1, DAY_IN_SECONDS );
		foreach ( BCFB_DB::forms() as $f ) {
			BCFB_Files::tidy( $f->id );
		}
	}

	/** Competitions that ended in the last three days, each once. */
	private static function competitions() {
		$f = self::form_for( 'competition' );
		if ( ! $f || ! class_exists( 'BTM_DB' ) || ! method_exists( 'BTM_DB', 'list_tournaments' ) || ! class_exists( 'BCP_Ring_Events' ) || ! method_exists( 'BCP_Ring_Events', 'people' ) ) {
			return;
		}
		$asked = (array) get_option( 'bcfb_competitions', array() );
		foreach ( BTM_DB::list_tournaments() as $r ) {
			$s   = is_object( $r['summary'] ) ? $r['summary'] : (object) array();
			$end = substr( (string) ( ! empty( $s->end ) ? $s->end : ( $s->start ?? '' ) ), 0, 10 );
			if ( empty( $r['published'] ) || in_array( (int) $r['id'], $asked, true ) || '' === $end || $end >= wp_date( 'Y-m-d' ) || $end < wp_date( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ) ) {
				continue;
			}
			$asked[] = (int) $r['id'];
			update_option( 'bcfb_competitions', array_slice( $asked, -500 ), false );   // first, so that a crash never asks twice
			foreach ( BCP_Ring_Events::people( (int) $r['id'] ) as $doc ) {
				self::ask( 'competition', self::from_portal( $doc ), array( 'key' => 'event-' . $r['id'], 'en' => $r['name'], 'fr' => $r['name'] ) );
			}
		}
	}

	/* ------------------------------------------------ the Member Portal */

	/** A certified coach evaluation, for the person and what it is about; null when it isn't one (or a test the coach doesn't know of). */
	private static function evaluation( $r ) {
		if ( ! is_array( $r ) || 'completed' !== ( $r['status'] ?? '' ) || 'certified' !== ( $r['outcome']['result'] ?? '' ) || ( ! empty( $r['test'] ) && empty( $r['coachInvolved'] ) ) ) {
			return null;
		}
		$doc = self::portal_user( $r['requesterId'] ?? '' );
		if ( ! $doc ) {
			return null;
		}
		$l    = class_exists( 'BCP_Coach_Eval' ) ? BCP_Coach_Eval::level( $r['levelId'] ) : null;
		$name = function ( $lang ) use ( $l, $r ) {
			return $l ? BCP_Coach_Eval::level_name( $l, $lang ) : (string) $r['levelId'];
		};
		return array( self::from_portal( $doc ), array( 'key' => 'evaluation-' . $r['levelId'], 'en' => 'Coach evaluation: ' . $name( 'en' ), 'fr' => 'Évaluation d’entraîneur : ' . $name( 'fr' ), 'once' => 'evaluation:' . $r['id'] ) );
	}

	public static function portal_saved( $coll, $id, $old, $new ) {
		if ( 's_evalRequests' === $coll && 'completed' !== ( $old['status'] ?? '' ) ) {
			$e = self::evaluation( $new );
			if ( $e ) {
				self::ask( 'coach_evaluation', $e[0], $e[1] );
			}
		}
		if ( 's_offCourses' === $coll && 'recorded' === ( $new['status'] ?? '' ) && 'recorded' !== ( $old['status'] ?? '' ) ) {
			$name = (string) ( ! empty( $new['name'] ) ? $new['name'] : 'Officials course' );
			foreach ( (array) ( $new['officials'] ?? array() ) as $o ) {
				$doc = self::portal_user( $o['userId'] ?? '' );
				if ( $doc ) {
					self::ask( 'official_course', self::from_portal( $doc ), array( 'key' => ! empty( $new['typeKey'] ) ? 'officials-' . $new['typeKey'] : 'officials-course', 'en' => $name, 'fr' => $name, 'once' => 'officials:' . $new['id'] ) );
				}
			}
		}
	}

	/**
	 * The Portal's own emails take the link along: the congratulations after an evaluation, and the course completion
	 * email (in place of the Google survey it had).
	 */
	public static function portal_mail( $mail, $ops = array() ) {
		$kind = $mail['kind'] ?? '';
		if ( empty( $mail['to'] ) ) {
			return $mail;
		}
		if ( 'eval_outcome' === $kind && class_exists( 'BCP_Store' ) ) {
			$rid = (string) ( $mail['requestId'] ?? '' );
			$e   = self::evaluation( BCP_Store::get( 's_evalRequests', BCP_Store::safe_id( $rid ) ) );
			foreach ( $e ? array() : (array) $ops as $op ) {   // the evaluation is saved in the same request, maybe after this email
				if ( 's_evalRequests' === ( $op['c'] ?? '' ) && BCP_Store::safe_id( $rid ) === BCP_Store::safe_id( (string) ( $op['id'] ?? '' ) ) && is_array( $op['data'] ?? null ) ) {
					$e = self::evaluation( $op['data'] );
				}
			}
			$f = $e ? self::form_for( 'coach_evaluation' ) : null;
			if ( ! $f || ! $f->settings['by_email'] || $f->settings['wait'] ) {
				return $mail;
			}
			$i = self::invite( $f, $e[0], $e[1], 'coach_evaluation' );
			return $i && ! $i->mailed && ! $i->done ? self::append( $mail, $f, $i, 'fr' === $e[0]['lang'] ) : $mail;
		}
		if ( 'coach_course' === $kind ) {
			$f = self::form_for( 'coach_course' );
			if ( ! $f || ! $f->settings['by_email'] ) {
				return $mail;
			}
			$c    = (string) ( $mail['course'] ?? '' );
			$name = array( 'IB' => array( 'Course: Instruction Beginner', 'Cours : Instruction – Débutants' ), 'CI' => array( 'Course: Competition Introduction', 'Cours : Compétition – Introduction' ) )[ $c ] ?? array( 'Coaching course', 'Cours d’entraîneur' );
			$fr   = 'fr' === ( $mail['lang'] ?? '' );
			$key  = 'course-' . ( $c ? strtolower( $c ) : 'coach' );
			$i    = null;
			if ( 0 !== strpos( (string) $mail['subject'], '[TEST' ) ) {
				$i = self::invite( $f, array( 'portal_id' => (string) ( $mail['userId'] ?? '' ), 'email' => $mail['to'], 'lang' => $fr ? 'fr' : 'en' ), array( 'key' => $key, 'en' => $name[0], 'fr' => $name[1], 'once' => 'course:' . ( $mail['nccp'] ?? '' ) . ':' . ( $mail['eventId'] ?? '' ) ), 'coach_course' );
				if ( ! $i || $i->done ) {
					return $mail;
				}
			}
			$url  = BCFB_Page::form_url( $f, array_filter( array( 'i' => $i ? $i->token : '', 'about' => $i ? '' : BCFB_DB::subject( $f->id, $key, $name[0], $name[1] ), 'lang' => $fr ? 'fr' : 'en' ) ) );
			$hits = 0;
			foreach ( array( 'body' => $url, 'html' => esc_url( $url ) ) as $k => $u ) {
				if ( ! empty( $mail[ $k ] ) ) {
					$mail[ $k ] = preg_replace_callback( self::GOOGLE, function () use ( $u ) { return $u; }, $mail[ $k ], -1, $n );
					$hits      += $n;
				}
			}
			if ( ! $hits ) {
				return self::append( $mail, $f, $i, $fr, $url );
			}
			self::mailed( $i );
		}
		return $mail;
	}

	private static function append( $mail, $f, $i, $fr, $url = '' ) {
		$url  = $url ? $url : BCFB_Page::form_url( $f, array( 'i' => $i->token, 'lang' => $fr ? 'fr' : 'en' ) );
		$text = $fr ? 'Votre avis compte. Dites-nous comment cela s’est passé (quelques minutes)' : 'Your feedback matters. Tell us how it went (a few minutes)';
		$mail['body'] = rtrim( (string) ( $mail['body'] ?? '' ) ) . "\n\n" . $text . ( $fr ? ' : ' : ': ' ) . $url;
		if ( ! empty( $mail['html'] ) ) {
			$mail['html'] .= '<div style="max-width:640px;margin:0 auto;padding:4px 12px 24px;font-family:Arial,sans-serif;font-size:15px"><p><a href="' . esc_url( $url ) . '" style="color:#C8102E;font-weight:bold">' . esc_html( $text ) . '</a></p></div>';
		}
		self::mailed( $i );
		return $mail;
	}

	private static function mailed( $i ) {
		global $wpdb;
		if ( $i ) {
			$wpdb->update( BCFB_DB::t( 'invites' ), array( 'mailed' => 1 ), array( 'id' => $i->id ) );
		}
	}

	/** "Feedback" in the person's Portal menu while something waits for them. */
	public static function portal_menu( $links, $user_id ) {
		if ( self::waiting_for( $user_id ) ) {
			$links[] = array( 'key' => 'feedback', 'label' => 'Feedback', 'labelFr' => 'Rétroaction', 'url' => add_query_arg( 'embed', 1, BCFB_Page::url() ) );
		}
		return $links;
	}

	/* ------------------------------------------------ Learning */

	private static function course_about( $course ) {
		$s = (array) $course->settings;
		return array( 'key' => 'learning-' . $course->id, 'en' => (string) $s['title'], 'fr' => (string) ( $s['title_fr'] ? $s['title_fr'] : $s['title'] ) );
	}

	public static function course_finished( $course, $user_id ) {
		self::ask( 'learning_course', self::from_wp( (int) $user_id ), self::course_about( $course ) );
	}

	/** For the button on the last page of a course: the person's own link, or '' when there is no form or they answered it. */
	public static function course_url( $url, $course, $user_id ) {
		$f = self::form_for( 'learning_course' );
		$i = $f ? self::invite( $f, self::from_wp( (int) $user_id ), self::course_about( $course ), 'learning_course' ) : null;
		return $i && ! $i->done ? BCFB_Page::form_url( $f, array( 'i' => $i->token ) ) : $url;
	}
}
