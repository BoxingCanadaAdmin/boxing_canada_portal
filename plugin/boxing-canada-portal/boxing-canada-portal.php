<?php
/**
 * Plugin Name:       Boxing Canada Portal
 * Plugin URI:        https://github.com/BoxingCanadaAdmin/boxing_canada_portal
 * Update URI:        https://github.com/BoxingCanadaAdmin/boxing_canada_portal
 * Description:       The Boxing Canada National Portal: Digital Record Books, medical forms, sanctions, events, travel passes, coach relationships, club managers, certification and Safe Sport. Add the [boxing_canada_portal] shortcode to a page, or use the page the plugin creates on activation.
 * Version:           0.41.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Boxing Canada
 * License:           GPL-2.0-or-later
 * Text Domain:       boxing-canada-portal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BCP_VERSION', '0.41.0' );
define( 'BCP_DB_VERSION', '8' ); // 8: Safe Sport Training from any Locker report on the Safe Sport requirements // 7: permanent member numbers (Trackie person number) // 6: Sport Integrity Canada Safe Sport alternative on the Safe Sport requirements
define( 'BCP_FILE', __FILE__ );
define( 'BCP_DIR', plugin_dir_path( __FILE__ ) );
define( 'BCP_URL', plugin_dir_url( __FILE__ ) );
define( 'BCP_DEMO_DATE', '2026-10-24' );
define( 'BCP_DEMO_PASSWORD', 'Password123!' );

require_once BCP_DIR . 'includes/class-bcp-store.php';
require_once BCP_DIR . 'includes/class-bcp-access.php';
require_once BCP_DIR . 'includes/class-bcp-accounts.php';
require_once BCP_DIR . 'includes/class-bcp-rest.php';
require_once BCP_DIR . 'includes/class-bcp-view-as.php';
require_once BCP_DIR . 'includes/class-bcp-ring-events.php';
require_once BCP_DIR . 'includes/class-bcp-passkeys.php';
require_once BCP_DIR . 'includes/class-bcp-french.php';
require_once BCP_DIR . 'includes/class-bcp-push.php';
require_once BCP_DIR . 'includes/class-bcp-coach-eval.php';
require_once BCP_DIR . 'includes/class-bcp-cards.php';
require_once BCP_DIR . 'includes/class-bcp-clubs.php';
require_once BCP_DIR . 'includes/class-bcp-leader-photos.php';
require_once BCP_DIR . 'includes/class-bcp-club-audits.php';
require_once BCP_DIR . 'includes/class-bcp-bout-finder.php';
require_once BCP_DIR . 'includes/class-bcp-club-registrations.php';
require_once BCP_DIR . 'includes/class-bcp-mail-guard.php';
require_once BCP_DIR . 'includes/class-bcp-trackie-sync.php';
require_once BCP_DIR . 'includes/class-bcp-books.php';
require_once BCP_DIR . 'includes/class-bcp-book-batch.php';
require_once BCP_DIR . 'includes/class-bcp-updater.php';
require_once BCP_DIR . 'includes/class-bcp-frontend.php';
require_once BCP_DIR . 'includes/class-bcp-admin.php';

register_activation_hook( __FILE__, array( 'BCP_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'BCP_Plugin', 'deactivate' ) );

/**
 * Bootstraps the plugin.
 */
class BCP_Plugin {

	/** Settings with their defaults. */
	public static function defaults() {
		return array(
			'test_mode'   => 1,   // Demo sign-in cards, quick role switching, fixed demo date.
			'send_emails' => 0,   // Old on/off switch, replaced by email_mode (kept so older settings still read).
			// Email safety: hold (nothing sent, kept in the email log), redirect (sent to email_test_to instead) or live.
			'email_mode'    => 'hold',
			'email_test_to' => '',
			'email_live_to' => '',   // testers: these addresses get their own emails for real while everyone else is held or redirected
			'email_copy_to' => '',   // limited testing: a copy of every email sent to a tester
			'email_scope'   => 'site', // site: every email from this website; portal: only the portal's own emails.
			'my_committees' => 1, // My Committees: shows to everyone the Committees plugin names to a committee. 0 hides the tab for all.
			'view_as'     => 1,   // NSO Administrators can open the portal as any registered participant (testing before launch).
			'page_id'     => 0,   // Page that shows the portal.
			'from_name'   => 'Boxing Canada',
			// Coach evaluations.
			'intake_key'      => '',                       // Secret in the inbound-email webhook URL.
			'intake_senders'  => 'squareup.com, square.site, boxingcanada.org',
			'intake_product'  => 'Coach Evaluation Request|Demande d’évaluation de l’entraîneur|Demande d\'évaluation de l\'entraîneur', // Words that identify the evaluation product; | separates alternatives.
			'eval_from_email' => '',                       // For example coach@boxingcanada.org (your SMTP service must allow it).
			'eval_cc'         => 'coach@boxingcanada.org', // Copied on evaluation emails to coaches.
			// Updates from the GitHub repository's releases.
			'auto_update'        => 1, // Install new releases automatically (WordPress checks twice a day).
			'update_prereleases' => 0, // Also follow pre-releases (for a test site).
			// Membership cards: what someone who isn't signed in sees when they scan a card.
			// status_name: current or not, type, first name and last initial; status: without the name; login: nothing until they sign in.
			'card_public_view'   => 'status_name',
		);
	}

	public static function settings() {
		return wp_parse_args( get_option( 'bcp_settings', array() ), self::defaults() );
	}

	public static function update_settings( $changes ) {
		update_option( 'bcp_settings', array_merge( self::settings(), $changes ) );
	}

	public static function activate() {
		BCP_Store::install();
		BCP_Accounts::register_role();
		$s = self::settings();
		if ( ! $s['page_id'] || ! get_post( $s['page_id'] ) ) {
			$page_id = wp_insert_post(
				array(
					'post_title'   => 'Portal',
					'post_name'    => 'portal',
					'post_content' => '[boxing_canada_portal]',
					'post_status'  => 'publish',
					'post_type'    => 'page',
				)
			);
			if ( $page_id && ! is_wp_error( $page_id ) ) {
				self::update_settings( array( 'page_id' => $page_id ) );
			}
		}
		// First activation: start with the fictional demo data so the portal can be tried straight away.
		if ( 0 === BCP_Store::count() ) {
			BCP_Store::import_dataset( json_decode( file_get_contents( BCP_DIR . 'data/demo-seed.json' ), true ) );
			BCP_Accounts::create_demo_logins();
		}
		BCP_Coach_Eval::migrate();
		if ( ! wp_next_scheduled( 'bcp_daily' ) ) {
			wp_schedule_event( time() + 300, 'daily', 'bcp_daily' );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'bcp_daily' );
		wp_clear_scheduled_hook( 'bcp_self_update' );
		wp_unschedule_hook( 'bcp_book_read' );
		BCP_Trackie_Sync::deactivate();
		BCP_Push::deactivate();
	}

	public static function init() {
		if ( get_option( 'bcp_db_version' ) !== BCP_DB_VERSION ) {
			BCP_Store::install();
			BCP_Coach_Eval::migrate();
		}
		if ( ! get_option( 'bcp_member_nos_done' ) ) {
			BCP_Accounts::assign_member_numbers();
		}
		self::migrate_email_settings();
		BCP_Mail_Guard::init();
		add_action( 'wp_login', array( 'BCP_Accounts', 'on_login' ), 5, 2 );
		BCP_REST::init();
		BCP_View_As::init();
		BCP_Ring_Events::init();
		BCP_Passkeys::init();
		BCP_Push::init();
		BCP_Coach_Eval::init();
		BCP_Cards::init();
		BCP_Clubs::init();
		BCP_Leader_Photos::init();
		BCP_Club_Audits::init();
		BCP_Bout_Finder::init();
		BCP_Club_Registrations::init();
		BCP_Trackie_Sync::init();
		BCP_Books::init();
		BCP_Book_Batch::init();
		BCP_Updater::init();
		BCP_Frontend::init();
		BCP_Admin::init();
		add_action( 'bcp_daily', array( 'BCP_Store', 'daily_maintenance' ) );
		add_action( 'wp_head', array( __CLASS__, 'phone_footer' ) );
	}

	/** Phones show no footer: the portal hides its own, this hides the website theme's (Events, Calendar, Governance). */
	public static function phone_footer() {
		echo "<style>@media (max-width:767px){.bc-foot{display:none}}</style>\n";
	}

	/**
	 * 0.5.2 replaced the email on/off switch with hold / redirect / live. A site that was sending keeps sending;
	 * otherwise emails are held. A site that also runs the Tournament App keeps that plugin's emails flowing
	 * (portal emails only) until an administrator chooses otherwise.
	 */
	private static function migrate_email_settings() {
		$stored = get_option( 'bcp_settings', array() );
		if ( ! is_array( $stored ) || isset( $stored['email_mode'] ) ) {
			return;
		}
		if ( ! $stored ) {   // new installation: the defaults (hold, whole website) apply
			return;
		}
		self::update_settings(
			array(
				'email_mode'  => empty( $stored['send_emails'] ) ? 'hold' : 'live',
				'email_scope' => defined( 'BTM_VERSION' ) ? 'portal' : 'site',
			)
		);
	}

	/** Today's date for the portal: the fixed demo date in test mode, otherwise today in the site's time zone. */
	public static function ref_date() {
		$s = self::settings();
		return $s['test_mode'] ? BCP_DEMO_DATE : wp_date( 'Y-m-d' );
	}
}

add_action( 'plugins_loaded', array( 'BCP_Plugin', 'init' ) );
