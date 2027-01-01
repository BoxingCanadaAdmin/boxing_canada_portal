<?php
/**
 * Boxing Canada (WordPress sidebar, boxing glove icon): settings, coach evaluations,
 * updates, administrator accounts, data and backups.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCP_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_bcp_action', array( __CLASS__, 'handle' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BCP_FILE ), array( __CLASS__, 'links' ) );
		add_action( 'admin_init', array( __CLASS__, 'old_location' ) );
		add_action( 'admin_footer', array( __CLASS__, 'portal_link_new_tab' ) );
	}

	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => 'bcp' ), $args ), admin_url( 'admin.php' ) );
	}

	/** The settings used to live under Tools: send old links and bookmarks to the new place. */
	public static function old_location() {
		global $pagenow;
		if ( 'tools.php' === $pagenow && isset( $_GET['page'] ) && 'bcp' === $_GET['page'] ) {
			wp_safe_redirect( self::url( isset( $_GET['bcp_msg'] ) ? array( 'bcp_msg' => rawurlencode( sanitize_text_field( wp_unslash( $_GET['bcp_msg'] ) ) ) ) : array() ) );
			exit;
		}
	}

	/** A boxing glove, drawn in one colour so WordPress can tint it to match the admin colour scheme. */
	public static function icon() {
		return 'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( BCP_DIR . 'assets/img/glove.svg' ) );
	}

	/** "Open the portal" in the sidebar opens in a new tab. */
	public static function portal_link_new_tab() {
		echo "<script>document.querySelectorAll('#toplevel_page_bcp a[href^=\"http\"]').forEach(function(a){if(a.href.indexOf('wp-admin')<0){a.target='_blank';a.rel='noopener';}});</script>"; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">Settings</a>' );
		return $links;
	}

	public static function menu() {
		// '1.01': top of the admin menu, above Dashboard (Tournaments 1.02, Committees 1.03).
		add_menu_page( 'Boxing Canada Portal', 'Boxing Canada Portal', 'manage_options', 'bcp', array( __CLASS__, 'page' ), self::icon(), '1.01' );
		add_submenu_page( 'bcp', 'Boxing Canada Portal', 'Settings', 'manage_options', 'bcp', array( __CLASS__, 'page' ) );
		add_submenu_page( 'bcp', 'Open the portal', 'Open the portal ↗', 'manage_options', BCP_REST::portal_url() );
	}

	private static function seed_file() {
		return BCP_DIR . 'data/demo-seed.json';
	}

	/** Reference data for a portal with no members yet. */
	private static function empty_dataset() {
		$seed  = json_decode( file_get_contents( self::seed_file() ), true );
		$empty = array();
		foreach ( $seed as $k => $v ) {
			$empty[ $k ] = is_array( $v ) && array_keys( $v ) === range( 0, count( $v ) - 1 ) ? array() : $v;
		}
		$empty['programs']        = $seed['programs'];
		$empty['version']         = $seed['version'];
		$empty['nccp']            = array( 'records' => array(), 'imports' => array() );
		$empty['logos']           = array();
		$empty['membershipLinks'] = array();
		$empty['safeSport']       = array();
		// Organization pages keep their structure, without the demo people.
		$orgs = array();
		foreach ( (array) $seed['orgProfiles'] as $k => $o ) {
			$orgs[ $k ] = array_merge( (array) $o, array( 'people' => array() ) );
		}
		$empty['orgProfiles'] = $orgs;
		return $empty;
	}

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'bcp_action' );
		$do  = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
		$msg = '';
		switch ( $do ) {
			case 'settings':
				$page_id = isset( $_POST['page_id'] ) ? (int) $_POST['page_id'] : 0;
				BCP_Plugin::update_settings(
					array(
						'test_mode'   => empty( $_POST['test_mode'] ) ? 0 : 1,
						'email_mode'    => in_array( isset( $_POST['email_mode'] ) ? $_POST['email_mode'] : '', array( 'hold', 'redirect', 'live' ), true ) ? sanitize_key( $_POST['email_mode'] ) : 'hold',
						'email_test_to' => sanitize_text_field( wp_unslash( isset( $_POST['email_test_to'] ) ? $_POST['email_test_to'] : '' ) ),
						'email_live_to' => sanitize_text_field( wp_unslash( isset( $_POST['email_live_to'] ) ? $_POST['email_live_to'] : '' ) ),
						'email_copy_to' => sanitize_text_field( wp_unslash( isset( $_POST['email_copy_to'] ) ? $_POST['email_copy_to'] : '' ) ),
						'email_scope'   => empty( $_POST['email_scope_site'] ) ? 'portal' : 'site',
						'from_name'   => sanitize_text_field( wp_unslash( isset( $_POST['from_name'] ) ? $_POST['from_name'] : 'Boxing Canada' ) ),
						'page_id'     => $page_id,
					)
				);
				if ( ! empty( $_POST['front_page'] ) && $page_id ) {
					update_option( 'show_on_front', 'page' );
					update_option( 'page_on_front', $page_id );
				}
				$msg = 'Settings saved.';
				break;

			case 'sections':
				$shown  = isset( $_POST['show'] ) && is_array( $_POST['show'] ) ? wp_unslash( $_POST['show'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- keys checked against the known lists below
				$hidden = array();
				foreach ( BCP_REST::ROLE_TABS as $role => $tabs ) {
					$hidden[ $role ] = array();
					foreach ( $tabs as $t ) {
						if ( empty( $shown[ $role ][ $t ] ) ) {
							$hidden[ $role ][] = $t;
						}
					}
				}
				BCP_REST::save_tab_access( $hidden );
				$msg = 'Sections saved. People see the change the next time they open the portal.';
				break;

			case 'my_committees':
				BCP_Plugin::update_settings( array( 'my_committees' => empty( $_POST['my_committees'] ) ? 0 : 1 ) );
				$msg = empty( $_POST['my_committees'] ) ? 'My Committees is hidden for everyone.' : 'My Committees shows to people who are on a committee.';
				break;

			case 'view_as':
				BCP_Plugin::update_settings( array( 'view_as' => empty( $_POST['view_as'] ) ? 0 : 1 ) );
				$msg = empty( $_POST['view_as'] ) ? '“View as” is off.' : '“View as” is on.';
				break;

			case 'cards':
				$view = isset( $_POST['card_public_view'] ) ? sanitize_key( $_POST['card_public_view'] ) : 'status_name';
				BCP_Plugin::update_settings( array( 'card_public_view' => in_array( $view, array( 'status_name', 'status', 'login' ), true ) ? $view : 'status_name' ) );
				$msg = 'Participant card settings saved.';
				break;

			case 'card_app_add':
				$name   = sanitize_text_field( wp_unslash( isset( $_POST['app_name'] ) ? $_POST['app_name'] : '' ) );
				$scopes = array_map( 'sanitize_key', (array) ( isset( $_POST['app_scopes'] ) ? $_POST['app_scopes'] : array() ) );
				if ( '' === $name ) {
					$msg = 'Give the app a name.';
					break;
				}
				list( , $key ) = BCP_Cards::create_app( $name, $scopes );
				set_transient( 'bcp_new_app_key_' . get_current_user_id(), array( $name, $key ), 10 * MINUTE_IN_SECONDS );
				$msg = 'App added. Copy its key now: it won’t be shown again.';
				break;

			case 'card_app_delete':
				BCP_Cards::delete_app( sanitize_key( wp_unslash( isset( $_POST['app_id'] ) ? $_POST['app_id'] : '' ) ) );
				$msg = 'App removed. Its key stops working immediately.';
				break;

			case 'demo':
				if ( empty( $_POST['confirm'] ) ) {
					$msg = 'Tick the confirmation box to replace all portal data.';
					break;
				}
				BCP_Accounts::delete_demo_logins();
				BCP_Store::wipe();
				BCP_Store::import_dataset( json_decode( file_get_contents( self::seed_file() ), true ) );
				BCP_Coach_Eval::migrate();
				$n = BCP_Accounts::create_demo_logins();
				BCP_Plugin::update_settings( array( 'test_mode' => 1 ) );
				$msg = "Demo data loaded (fictional people only). $n demo sign-in accounts use the password " . BCP_DEMO_PASSWORD . '. Test mode is on.';
				break;

			case 'empty':
				if ( empty( $_POST['confirm'] ) ) {
					$msg = 'Tick the confirmation box to replace all portal data.';
					break;
				}
				BCP_Accounts::delete_demo_logins();
				BCP_Store::wipe();
				BCP_Store::import_dataset( self::empty_dataset() );
				BCP_Coach_Eval::migrate();
				$msg = 'The portal is now empty, apart from reference data such as the certification pathways. Next, link your WordPress account as an NSO Administrator below.';
				break;

			case 'export':
				$data = BCP_Store::export_dataset();
				nocache_headers();
				header( 'Content-Type: application/json; charset=utf-8' );
				header( 'Content-Disposition: attachment; filename="boxing-canada-portal-backup-' . gmdate( 'Y-m-d-His' ) . '.json"' );
				echo wp_json_encode( $data );
				exit;

			case 'import':
				if ( empty( $_POST['confirm'] ) || empty( $_FILES['backup']['tmp_name'] ) ) {
					$msg = 'Choose a backup file and tick the confirmation box.';
					break;
				}
				$data = json_decode( file_get_contents( $_FILES['backup']['tmp_name'] ), true );
				if ( ! is_array( $data ) || empty( $data['users'] ) || ! isset( $data['version'] ) ) {
					$msg = 'That file isn’t a Boxing Canada portal backup.';
					break;
				}
				BCP_Store::wipe();
				BCP_Store::import_dataset( $data );
				BCP_Coach_Eval::migrate();
				$msg = 'Backup restored. Existing WordPress sign-in accounts stay linked to their registered participants.';
				break;

			case 'evaluations':
				$cc   = sanitize_email( wp_unslash( isset( $_POST['eval_cc'] ) ? $_POST['eval_cc'] : '' ) );
				$from = sanitize_email( wp_unslash( isset( $_POST['eval_from_email'] ) ? $_POST['eval_from_email'] : '' ) );
				$doms = array_filter( array_map( function ( $d ) { return preg_replace( '/[^a-z0-9.\-]/', '', strtolower( trim( $d ) ) ); }, explode( ',', wp_unslash( isset( $_POST['intake_senders'] ) ? $_POST['intake_senders'] : '' ) ) ) );
				$prod = sanitize_text_field( wp_unslash( isset( $_POST['intake_product'] ) ? $_POST['intake_product'] : '' ) );
				$chg  = array( 'eval_cc' => $cc, 'eval_from_email' => $from, 'intake_senders' => implode( ', ', $doms ), 'intake_product' => $prod );
				if ( ! empty( $_POST['new_key'] ) ) {
					$chg['intake_key'] = wp_generate_password( 32, false );
				}
				BCP_Plugin::update_settings( $chg );
				$msg = ! empty( $_POST['new_key'] ) ? 'Saved. The inbound email address changed: update it in your inbound-email service.' : 'Coach evaluation settings saved.';
				break;

			case 'mail_log_clear':
				BCP_Mail_Guard::clear();
				$msg = 'Email log cleared.';
				break;

			case 'update_now':
				$log = BCP_Updater::self_update( true );
				$msg = ! $log ? 'Nothing to install: you have the latest version (' . BCP_VERSION . '), or updates are blocked (see Updates below).' : ( $log['ok'] ? "Updated to {$log['to']}." : "The update failed: {$log['message']}" );
				break;

			case 'updates':
				$was = BCP_Plugin::settings();
				BCP_Plugin::update_settings( array( 'auto_update' => empty( $_POST['auto_update'] ) ? 0 : 1, 'update_prereleases' => empty( $_POST['update_prereleases'] ) ? 0 : 1 ) );
				if ( ! empty( $_POST['check_now'] ) || (int) $was['update_prereleases'] !== ( empty( $_POST['update_prereleases'] ) ? 0 : 1 ) ) {
					$r   = BCP_Updater::check_now();
					$st  = BCP_Updater::status();
					$msg = $st['error'] ? 'Couldn’t check GitHub: ' . $st['error'] : ( $r && version_compare( $r['version'], BCP_VERSION, '>' ) ? "Version {$r['version']} is available. " . ( ! empty( $_POST['auto_update'] ) ? 'It will install automatically within 12 hours, or install it now under Dashboard › Updates.' : 'Install it under Dashboard › Updates.' ) : 'You have the latest version (' . BCP_VERSION . ').' );
				} else {
					$msg = 'Update settings saved.';
				}
				break;

			case 'link_me':
				$me  = wp_get_current_user();
				$doc = BCP_Accounts::portal_user_for_wp( $me->ID );
				if ( $doc ) {
					$msg = 'Your account is already linked to ' . $doc['membershipId'] . '.';
					break;
				}
				$id  = 'u-' . strtolower( wp_generate_password( 8, false ) );
				$doc = array(
					'id'               => $id,
					'firstName'        => sanitize_text_field( wp_unslash( $_POST['first'] ) ),
					'lastName'         => sanitize_text_field( wp_unslash( $_POST['last'] ) ),
					'role'             => 'nsoadmin',
					'gender'           => 'M',
					'dob'              => '',
					'province'         => sanitize_text_field( wp_unslash( $_POST['province'] ) ),
					'email'            => $me->user_email,
					'membershipId'     => BCP_Accounts::new_membership_id( 'nsoadmin' ),
					'status'           => 'approved',
					'selectedCoachIds' => array(),
					'club'             => '',
					'certs'            => (object) array(),
					'evaluatorPrograms' => array(),
					'_o'               => count( BCP_Store::all( 's_users' ) ),
				);
				BCP_Store::put( 's_users', $id, $doc );
				update_user_meta( $me->ID, 'bcp_user_id', $id );
				$msg = 'You’re now an NSO Administrator in the portal (' . $doc['membershipId'] . '). Open the portal to continue.';
				break;

			case 'link_user':
				$wp  = get_user_by( 'email', sanitize_email( wp_unslash( $_POST['wp_email'] ) ) );
				$doc = BCP_Accounts::find_member( sanitize_text_field( wp_unslash( $_POST['member'] ) ) );
				if ( ! $wp || ! $doc ) {
					$msg = 'Couldn’t find that WordPress user or portal registered participant.';
					break;
				}
				update_user_meta( $wp->ID, 'bcp_user_id', $doc['id'] );
				$msg = "Linked {$wp->user_email} to {$doc['firstName']} {$doc['lastName']} ({$doc['membershipId']}).";
				break;
		}
		wp_safe_redirect( self::url( array( 'bcp_msg' => rawurlencode( $msg ) ) ) );
		exit;
	}

	public static function page() {
		$s     = BCP_Plugin::settings();
		$count = BCP_Store::count();
		$me    = BCP_Accounts::portal_user_for_wp( get_current_user_id() );
		$url   = BCP_REST::portal_url();
		$msg   = isset( $_GET['bcp_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['bcp_msg'] ) ) : '';
		$form  = function ( $do, $inner, $button, $class = 'button button-primary', $multipart = false ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $multipart ? ' enctype="multipart/form-data"' : '' ) . '>';
			wp_nonce_field( 'bcp_action' );
			echo '<input type="hidden" name="action" value="bcp_action"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
			echo $inner; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts below.
			echo '<p><button class="' . esc_attr( $class ) . '">' . esc_html( $button ) . '</button></p></form>';
		};
		$provinces = array( 'AB', 'BC', 'MB', 'NB', 'NL', 'NS', 'NT', 'NU', 'ON', 'PE', 'QC', 'SK', 'YT' );
		?>
		<div class="wrap">
			<h1><img src="<?php echo esc_url( BCP_URL . 'assets/img/icon.png' ); ?>" alt="" style="width:32px;height:32px;vertical-align:middle;margin-right:8px">Boxing Canada Portal</h1>
			<p style="margin-top:0">
				<?php foreach ( array( 'settings' => 'Settings', 'sections' => 'Sections', 'view-as' => 'View as', 'evaluations' => 'Coach evaluations', 'email-log' => 'Email log', 'cards' => 'Participant cards', 'updates' => 'Updates', 'accounts' => 'Administrator accounts', 'data' => 'Data & backups' ) as $bcp_k => $bcp_l ) : ?>
					<a href="#bcp-<?php echo esc_attr( $bcp_k ); ?>" class="button button-small"><?php echo esc_html( $bcp_l ); ?></a>
				<?php endforeach; ?>
			</p>
			<?php if ( $msg ) : ?><div class="notice notice-info"><p><?php echo esc_html( $msg ); ?></p></div><?php endif; ?>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $url ); ?>" target="_blank">Open the portal</a>
				&nbsp; <?php echo esc_html( number_format_i18n( $count ) ); ?> records stored.
				<?php if ( $s['test_mode'] ) : ?><strong style="color:#b32d2e">&nbsp; Test mode is on: fictional data only.</strong><?php endif; ?>
				<?php $bcp_mm = BCP_Mail_Guard::mode(); ?>
				<strong style="color:<?php echo 'live' === $bcp_mm ? '#007017' : '#996800'; ?>">&nbsp; Email: <?php echo esc_html( 'live' === $bcp_mm ? 'live, sent to registered participants' : ( 'redirect' === $bcp_mm ? 'sent to test addresses only' : 'held, nothing is sent to members' ) ); ?>.</strong>
			</p>

			<h2 id="bcp-settings">Settings</h2>
			<?php
			$pages = get_pages();
			$opts  = '';
			foreach ( $pages as $p ) {
				$opts .= '<option value="' . (int) $p->ID . '"' . selected( $s['page_id'], $p->ID, false ) . '>' . esc_html( $p->post_title ) . '</option>';
			}
			$form(
				'settings',
				'<table class="form-table"><tr><th>Portal page</th><td><select name="page_id">' . $opts . '</select><p><label><input type="checkbox" name="front_page" value="1"' . checked( (int) get_option( 'page_on_front' ), (int) $s['page_id'], false ) . '> Make it this site’s home page (recommended for portal.boxingcanada.org)</label></p></td></tr>'
				. '<tr><th>Test mode</th><td><label><input type="checkbox" name="test_mode" value="1"' . checked( $s['test_mode'], 1, false ) . '> Show demo sign-in cards and quick role switching, and use the demo date (' . esc_html( BCP_DEMO_DATE ) . ')</label><p class="description">Turn off before real registered participants use the portal. With test mode off, the portal uses today’s date.</p></td></tr>'
				. '<tr><th>Email</th><td>'
				. '<label><input type="radio" name="email_mode" value="hold"' . checked( $s['email_mode'], 'hold', false ) . '> <strong>Hold all emails.</strong> Nothing is sent to members; each email is kept in the email log below so you can read it.</label><br>'
				. '<label><input type="radio" name="email_mode" value="redirect"' . checked( $s['email_mode'], 'redirect', false ) . '> <strong>Send to test addresses instead.</strong> Each email goes to the addresses below, with the real recipient noted at the top.</label><br>'
				. '<label><input type="radio" name="email_mode" value="live"' . checked( $s['email_mode'], 'live', false ) . '> <strong>Live:</strong> send emails to the registered participants they are for (account activation, parent/guardian links, coach evaluations).</label>'
				. '<p>Test addresses <input type="text" class="regular-text" name="email_test_to" placeholder="you@boxingcanada.org, colleague@boxingcanada.org" value="' . esc_attr( $s['email_test_to'] ) . '"></p>'
				. '<p>Testers <input type="text" class="large-text" name="email_live_to" placeholder="tester@example.ca, another@example.ca" value="' . esc_attr( $s['email_live_to'] ) . '"></p>'
				. '<p class="description">Limited testing: emails addressed to these people are sent to them for real, even while emails are held or sent to the test addresses. Everyone else stays held or redirected. Separate addresses with commas.</p>'
				. '<p>Copy testers’ emails to <input type="text" class="regular-text" name="email_copy_to" placeholder="you@boxingcanada.org" value="' . esc_attr( $s['email_copy_to'] ) . '"></p>'
				. '<p class="description">Every email sent to a tester is also sent to these addresses as a hidden copy (Bcc), so you can see exactly what testers receive.</p>'
				. '<p><label><input type="checkbox" name="email_scope_site" value="1"' . checked( $s['email_scope'], 'site', false ) . '> Apply to every email this website sends (WordPress password resets, other plugins), not only the portal’s</label></p>'
				. '<p class="description">Emails addressed only to this website’s administrators or to the test addresses always go through. Keep “Hold” while real participant data is loaded and checked. Use an email-delivery plugin (SMTP) for reliable delivery when you go live.</p>'
				. '<p>Sender name <input type="text" name="from_name" value="' . esc_attr( $s['from_name'] ) . '"></p></td></tr></table>',
				'Save settings'
			);
			?>

			<h2 id="bcp-sections">Sections by type of access</h2>
			<p>Tick a box to show that section of the portal to that type of registered participant; untick it to hide it. A dash means that type of registered participant never has that section. People see the change the next time they open the portal.</p>
			<p>Coach Evaluators and Club Auditors are user types given on top of a person’s registration, whatever that registration is in Trackie. Someone with several types sees every section that any of their types allows, so to hide a section from them, untick it for all of their types.</p>
			<?php
			$bcp_hidden = BCP_REST::hidden_tabs();
			$bcp_grid   = '<style>.bcp-grid{border-collapse:collapse;background:#fff}.bcp-grid th,.bcp-grid td{border:1px solid #c3c4c7;padding:6px 8px;text-align:center}.bcp-grid th.bcp-role{text-align:left;white-space:nowrap}.bcp-grid thead th{vertical-align:bottom;height:170px;padding:6px 2px}.bcp-grid thead th span{writing-mode:vertical-rl;transform:rotate(180deg);white-space:nowrap;font-weight:600}.bcp-grid td.bcp-na{color:#a7aaad;background:#f6f7f7}.bcp-grid tbody tr:hover td,.bcp-grid tbody tr:hover th{background:#f0f6fc}</style>'
				. '<div style="overflow-x:auto"><table class="bcp-grid"><thead><tr><th class="bcp-role">Type of access</th>';
			foreach ( BCP_REST::TAB_NAMES as $bcp_t => $bcp_l ) {
				$bcp_grid .= '<th><span>' . esc_html( $bcp_l ) . '</span></th>';
			}
			$bcp_grid .= '</tr></thead><tbody>';
			foreach ( BCP_REST::ROLE_LABELS as $bcp_r => $bcp_rl ) {
				$bcp_grid .= '<tr><th class="bcp-role">' . esc_html( $bcp_rl ) . '</th>';
				foreach ( BCP_REST::TAB_NAMES as $bcp_t => $bcp_l ) {
					if ( ! in_array( $bcp_t, BCP_REST::ROLE_TABS[ $bcp_r ], true ) ) {
						$bcp_grid .= '<td class="bcp-na">–</td>';
						continue;
					}
					$bcp_grid .= '<td><input type="checkbox" name="show[' . esc_attr( $bcp_r ) . '][' . esc_attr( $bcp_t ) . ']" value="1" aria-label="' . esc_attr( $bcp_rl . ': ' . $bcp_l ) . '"' . checked( ! in_array( $bcp_t, $bcp_hidden[ $bcp_r ], true ), true, false ) . '></td>';
				}
				$bcp_grid .= '</tr>';
			}
			$bcp_grid .= '</tbody></table></div><p class="description">Club Manager shows only for registered participants who manage a club, My Club only for the managers and contacts of a club, My Evaluation Assignments only for evaluators, and Club Audits only for administrators, club auditors, and the managers and contacts of audited clubs. Coach Programs and Officials Programs are view only for everyone but administrators: the pathway, and a person’s own officiating qualifications. Judging practice opens the Competitions plugin’s page and follows these boxes there too; someone given a judge level in Competitions keeps it even if their type isn’t ticked, unless they are an Official. Hall of Fame and National champions open the Boxing Canada Hall of Fame plugin’s pages, which anyone can also see on the website. This controls what people see in the portal’s menu; it doesn’t change who is allowed to read the data behind it.</p>';
			$form( 'sections', $bcp_grid, 'Save sections' );
			?>

			<h2 id="bcp-my-committees">My Committees</h2>
			<?php
			$form(
				'my_committees',
				'<p><label><input type="checkbox" name="my_committees" value="1"' . checked( $s['my_committees'], 1, false ) . '> Show the My Committees tab</label></p>'
				. '<p class="description">Ticked: the tab appears in the portal, whatever the type of access, for anyone who is named to a committee in the Boxing Canada Committees plugin, with the email of their portal account. It lists their committees with the current projects and the meetings. Unticked: nobody sees the tab. People see the change the next time they open the portal.</p>',
				'Save My Committees'
			);
			?>

			<h2 id="bcp-view-as">View as a registered participant</h2>
			<?php BCP_View_As::admin_section( $form ); ?>

			<h2 id="bcp-evaluations">Coach evaluations</h2>
			<p>Square sends each order email to info@boxingcanada.org. Forward those emails to an inbound-email service (Postmark, Mailgun or SendGrid) that posts them to the address below. The portal reads the coach’s name, NCCP # and level, matches the registered participant, and adds the request to <strong>Coach Programs</strong> for an evaluator to be assigned. NSO administrators can also paste an order email in the portal.</p>
			<?php
			$form(
				'evaluations',
				'<table class="form-table"><tr><th>Inbound email address (webhook)</th><td><input type="text" readonly class="large-text code" value="' . esc_attr( BCP_Coach_Eval::intake_url() ) . '" onclick="this.select()"><p class="description">Keep this address private: anyone who has it can add orders for review. <label><input type="checkbox" name="new_key" value="1"> Make a new address</label></p></td></tr>'
				. '<tr><th>Accept emails from</th><td><input type="text" class="regular-text" name="intake_senders" value="' . esc_attr( $s['intake_senders'] ) . '"><p class="description">Domains that must appear in the sender or the forwarded message. Other emails are kept for review without creating a request.</p></td></tr>'
				. '<tr><th>Evaluation product name</th><td><input type="text" class="large-text" name="intake_product" value="' . esc_attr( $s['intake_product'] ) . '"><p class="description">Words that appear in the order email for the evaluation product; separate alternatives with |. Orders for other products (merchandise, memberships) are recorded but ignored. Update this if you rename the product in Square.</p></td></tr>'
				. '<tr><th>Evaluation emails sent from</th><td><input type="email" class="regular-text" name="eval_from_email" value="' . esc_attr( $s['eval_from_email'] ) . '" placeholder="' . esc_attr( get_option( 'admin_email' ) ) . '"><p class="description">For example coach@boxingcanada.org. Your email-delivery (SMTP) service must be allowed to send from it. Replies go to the evaluator.</p></td></tr>'
				. '<tr><th>Copy evaluation emails to</th><td><input type="email" class="regular-text" name="eval_cc" value="' . esc_attr( $s['eval_cc'] ) . '"></td></tr></table>',
				'Save coach evaluation settings'
			);
			?>

			<h2 id="bcp-email-log">Email log</h2>
			<p>Emails held or redirected by the setting above, newest first (the last <?php echo (int) BCP_Mail_Guard::LOG_MAX; ?>).</p>
			<?php
			$bcp_log = BCP_Mail_Guard::entries();
			if ( ! $bcp_log ) {
				echo '<p><em>No emails held or redirected yet.</em></p>';
			} else {
				echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th style="width:150px">When (UTC)</th><th style="width:100px">What happened</th><th>Would have gone to</th><th>Subject</th></tr></thead><tbody>';
				foreach ( array_slice( $bcp_log, 0, 50 ) as $e ) {
					echo '<tr><td>' . esc_html( $e['at'] ) . '</td><td>' . esc_html( ucfirst( $e['result'] ) ) . '</td><td>' . esc_html( $e['to'] ) . '</td><td><details><summary>' . esc_html( $e['subject'] ) . ' <span style="color:#646970">(' . esc_html( $e['source'] ) . ')</span></summary><pre style="white-space:pre-wrap;max-width:700px">' . esc_html( $e['body'] ) . '</pre></details></td></tr>';
				}
				echo '</tbody></table>';
				$form( 'mail_log_clear', '', 'Clear the email log', 'button' );
			}
			?>

			<h2 id="bcp-cards">Participant cards</h2>
			<p>Each registered participant’s card has a QR code with a private link. Scanning it with a phone camera shows whether the card belongs to a current registered participant. Signed-in officials, medical staff and administrators see the membership details. Members see their card under <strong>My card</strong> in the portal; administrators issue and print cards under <strong>Members &amp; Approvals › Membership cards</strong>.</p>
			<?php
			$pv = $s['card_public_view'];
			$form(
				'cards',
				'<table class="form-table"><tr><th>When someone who isn’t signed in scans a card</th><td>'
				. '<label><input type="radio" name="card_public_view" value="status_name"' . checked( $pv, 'status_name', false ) . '> Show current or not, membership type and expiry, and the first name and last initial (so they can match it to the printed name)</label><br>'
				. '<label><input type="radio" name="card_public_view" value="status"' . checked( $pv, 'status', false ) . '> Show current or not, membership type and expiry, without the name</label><br>'
				. '<label><input type="radio" name="card_public_view" value="login"' . checked( $pv, 'login', false ) . '> Show only that the card is valid, and ask them to sign in</label></td></tr>'
				. '<tr><th>Scanning for other plugins’ staff</th><td><p class="description" style="margin-top:0">WordPress users who aren’t portal registered participants (for example tournament check-in volunteers) see competition details when they scan if they have the <code>bcp_scan_cards</code> capability. Plugins on this website can also call <code>bcp_card_lookup()</code>: see INSTALL.md, section 8.</p></td></tr></table>',
				'Save card settings'
			);
			$new_key = get_transient( 'bcp_new_app_key_' . get_current_user_id() );
			if ( $new_key ) {
				delete_transient( 'bcp_new_app_key_' . get_current_user_id() );
				echo '<div class="notice notice-warning inline"><p><strong>Key for ' . esc_html( $new_key[0] ) . '</strong> (copy it now, it won’t be shown again):</p><p><input type="text" readonly class="large-text code" value="' . esc_attr( $new_key[1] ) . '" onclick="this.select()"></p></div>';
			}
			?>
			<h3>Connected apps</h3>
			<p>Apps on <em>other</em> websites (for example a tournament system) look up scanned cards with their own key, at <code><?php echo esc_html( rest_url( BCP_REST::NS . '/cards/verify' ) ); ?></code>. Each app receives only the details you tick. Every lookup is logged on the member’s card history.</p>
			<table class="widefat striped" style="max-width:900px"><thead><tr><th>App</th><th>Details it receives</th><th>Key starts with</th><th>Last used</th><th></th></tr></thead><tbody>
			<?php
			$apps = BCP_Cards::apps();
			if ( ! $apps ) {
				echo '<tr><td colspan="5">No connected apps yet.</td></tr>';
			}
			foreach ( $apps as $a ) {
				echo '<tr><td>' . esc_html( $a['name'] ) . '</td><td>' . esc_html( implode( ', ', array_merge( array( 'membership' ), $a['scopes'] ) ) ) . '</td><td><code>' . esc_html( $a['prefix'] ) . '…</code></td><td>' . esc_html( $a['lastUsedAt'] ? human_time_diff( strtotime( $a['lastUsedAt'] ) ) . ' ago' : 'Never' ) . '</td><td>';
				$form( 'card_app_delete', '<input type="hidden" name="app_id" value="' . esc_attr( $a['id'] ) . '">', 'Remove', 'button button-link-delete' );
				echo '</td></tr>';
			}
			?>
			</tbody></table>
			<?php
			$boxes = '';
			foreach ( BCP_Cards::SCOPES as $k => $label ) {
				$boxes .= '<label style="display:block"><input type="checkbox" name="app_scopes[]" value="' . esc_attr( $k ) . '"' . ( 'membership' === $k ? ' checked disabled' : checked( 'identity' === $k, true, false ) ) . '> <strong>' . esc_html( $k ) . '</strong>: ' . esc_html( $label ) . '</label>';
			}
			$form( 'card_app_add', '<h4>Add an app</h4><p><input type="text" name="app_name" class="regular-text" placeholder="App name, for example Tournament Manager"></p>' . $boxes, 'Create key', 'button' );
			?>

			<h2 id="bcp-updates">Updates</h2>
			<?php
			$st  = BCP_Updater::status();
			$rel = $st['release'];
			$upd = '<p>Installed version: <strong>' . esc_html( BCP_VERSION ) . '</strong>. Updates come from the releases of <a href="https://github.com/' . esc_attr( BCP_Updater::REPO ) . '/releases" target="_blank">' . esc_html( BCP_Updater::REPO ) . '</a>.';
			if ( $st['checked'] ) {
				$upd .= ' Last checked ' . esc_html( human_time_diff( $st['checked'] ) ) . ' ago: ' . ( $st['error'] ? '<span style="color:#b32d2e">' . esc_html( $st['error'] ) . '</span>' : ( $rel ? 'latest release ' . esc_html( $rel['version'] ) . ( $rel['prerelease'] ? ' (pre-release)' : '' ) . ( version_compare( $rel['version'], BCP_VERSION, '>' ) ? ' <strong>is available</strong>' : '' ) : 'no releases yet' ) ) . '.';
			}
			$upd .= '</p><table class="form-table"><tr><th>Automatic updates</th><td><label><input type="checkbox" name="auto_update" value="1"' . checked( $s['auto_update'], 1, false ) . '> Install new releases automatically</label><p class="description">WordPress checks twice a day and installs in the background. Portal data is kept; any data changes in a release run on the next page load. Take a backup before major releases.</p></td></tr>'
				. '<tr><th>Pre-releases</th><td><label><input type="checkbox" name="update_prereleases" value="1"' . checked( $s['update_prereleases'], 1, false ) . '> Also install pre-releases (for a test site, not portal.boxingcanada.org)</label></td></tr>'
				. '<tr><th></th><td><label><input type="checkbox" name="check_now" value="1" checked> Check GitHub now</label></td></tr></table>';
			$diag = '<ul style="margin:0 0 1em">';
			foreach ( BCP_Updater::diagnostics() as $d ) {
				$diag .= '<li>' . array( 'ok' => '✅', 'warn' => '⚠️', 'bad' => '❌' )[ $d[0] ] . ' ' . esc_html( $d[1] ) . '</li>';
			}
			echo '<h3>How updates install on this site</h3>' . $diag . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
			if ( $rel && version_compare( $rel['version'], BCP_VERSION, '>' ) ) {
				$form( 'update_now', '<p>Version <strong>' . esc_html( $rel['version'] ) . '</strong> is available.</p>', 'Update now' );
			}
			$form( 'updates', $upd, 'Save update settings' );
			?>

			<h2 id="bcp-accounts">Your administrator account</h2>
			<?php if ( $me ) : ?>
				<p>Your WordPress account is linked to <strong><?php echo esc_html( $me['firstName'] . ' ' . $me['lastName'] ); ?></strong> (<?php echo esc_html( $me['membershipId'] ); ?>, <?php echo esc_html( $me['role'] ); ?>).</p>
			<?php else : ?>
				<p>Your WordPress account isn’t linked to a portal member yet. Create an NSO Administrator member for yourself:</p>
				<?php
				$po = '';
				foreach ( $provinces as $p ) {
					$po .= '<option' . selected( 'ON', $p, false ) . '>' . esc_html( $p ) . '</option>';
				}
				$u = wp_get_current_user();
				$form( 'link_me', '<p><input name="first" placeholder="First name" value="' . esc_attr( $u->first_name ) . '" required> <input name="last" placeholder="Last name" value="' . esc_attr( $u->last_name ) . '" required> <select name="province">' . $po . '</select></p>', 'Make me an NSO Administrator' );
				?>
			<?php endif; ?>
			<h3>Link another WordPress user to a member</h3>
			<?php $form( 'link_user', '<p><input name="wp_email" type="email" placeholder="WordPress user’s email" required> <input name="member" placeholder="Participant ID or participant email" required></p>', 'Link', 'button' ); ?>

			<h2 id="bcp-data">Data</h2>
			<p>Download a backup before any change below. Backups contain personal and medical information: store them securely.</p>
			<?php $form( 'export', '', 'Download backup (JSON)', 'button' ); ?>
			<table class="widefat" style="max-width:900px"><tbody>
				<tr><td style="width:50%"><strong>Load demo data</strong><br>Replaces everything with the fictional demo data and creates demo sign-in accounts (password <?php echo esc_html( BCP_DEMO_PASSWORD ); ?>).
					<?php $form( 'demo', '<label><input type="checkbox" name="confirm" value="1"> Yes, replace all portal data</label>', 'Load demo data', 'button' ); ?></td>
				<td><strong>Start with an empty portal</strong><br>Deletes all members and records, keeping reference data such as the certification pathways. Use this before going live.
					<?php $form( 'empty', '<label><input type="checkbox" name="confirm" value="1"> Yes, delete all portal data</label>', 'Empty the portal', 'button' ); ?></td></tr>
				<tr><td colspan="2"><strong>Restore a backup</strong><br>
					<?php $form( 'import', '<input type="file" name="backup" accept="application/json,.json"> <label><input type="checkbox" name="confirm" value="1"> Yes, replace all portal data</label>', 'Restore backup', 'button', true ); ?></td></tr>
			</tbody></table>
		</div>
		<?php
	}
}
