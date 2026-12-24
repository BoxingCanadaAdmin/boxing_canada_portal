"""Every sanction request approved in the portal creates its event in Competitions (the other plugin, 1.323.0 or later).
RING_PLUGIN_DIR=/path/to/boxing-tournament-manager python3 tests/sanction_event_test.py"""
import json, os, shutil, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
RING = os.environ.get('RING_PLUGIN_DIR')
if not RING: sys.exit('Set RING_PLUGIN_DIR to the boxing-tournament-manager folder.')
DEST = os.path.join(HERE, '.wordpress/site/wp-content/plugins/boxing-tournament-manager')
def php(c):
    r = subprocess.run(['php', WPCLI, c], capture_output=True, text=True)
    if r.returncode: sys.exit(r.stdout[-1500:] + r.stderr[-1500:])
    return r.stdout
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
RESET = 'deactivate_plugins("boxing-tournament-manager/boxing-tournament-manager.php"); global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\' OR option_name LIKE \'bcp_ring_%\'"); update_option("bcp_hidden_tabs", array(), false); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
php(RESET); shutil.rmtree(DEST, ignore_errors=True); shutil.copytree(RING, DEST)
php('$r = activate_plugin("boxing-tournament-manager/boxing-tournament-manager.php"); if (is_wp_error($r)) { echo $r->get_error_message(); exit(1); }')
# s-1: waiting, made before the change (answered No). s-2: approved long ago without the tournament software.
php('global $wpdb; $wpdb->query("DELETE FROM " . BTM_DB::tournaments_table()); delete_option("btm_sanction_events"); delete_option(BTM_Organizers::OPT); $s = BCP_Store::get("s_sanctions", "s-1"); $s["info"]["useTournamentApp"] = false; $s["info"]["weightClasses"][] = "Novice Men 60 kg"; BCP_Store::put("s_sanctions", "s-1", $s, 0);')
events = lambda: json.loads(php('echo wp_json_encode(array_map(function($r) { $t = BTM_DB::get($r["id"]); $o = current(BTM_Organizers::admins_of($r["id"])); return array("name" => $r["name"], "ages" => $t["data"]->settings->ageCategories, "org" => $o ? get_userdata($o)->user_email : ""); }, BTM_DB::list_tournaments()));'))
sanction = lambda i: json.loads(php('echo wp_json_encode(BCP_Store::get("s_sanctions", "%s"));' % i))
with sync_playwright() as pw:
    b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None); errors = []
    ctx = b.new_context(viewport={'width': 1280, 'height': 950})
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}); assert r.ok, r.text()
    p = ctx.new_page(); p.on('pageerror', lambda e: errors.append(str(e)))
    p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1500)
    open_section(p, 'Sanction Approvals'); p.wait_for_timeout(600)
    row = p.locator('tr', has_text='Kanata Fight Night')
    row.get_by_role('button', name='Approve & Create Event').click(); p.wait_for_timeout(3500)
    ev = events(); s = sanction('s-1')
    check([e['name'] for e in ev] == ['Kanata Fight Night'], 'approving creates the event in Competitions: ' + str([e['name'] for e in ev]))
    check(ev and ev[0]['org'] != '' and 'Novice' in ev[0]['ages'], 'with the applicant as organizer and the added category: ' + str(ev))
    check(s['status'] == 'approved' and '#t' in s.get('tournamentUrl', ''), 'and the request links to it')
    link = row.get_by_role('link', name='Open in Competitions'); link.wait_for(timeout=15000); check(link.is_visible(), 'the link shows in the list')
    n = p.evaluate('BCP_WP.nonce')
    for sid in ('s-1', 's-2'):   # saving approved requests again
        php('$c = BCP_Store::get("s_sanctions", "%s"); $n = $c; $n["office"]["additional"] = "x"; do_action("bcp_after_write", "s_sanctions", "%s", $c, $n, null);' % (sid, sid))
    check(len(events()) == 1, 'saving a request approved earlier creates nothing')
    p.get_by_role('button', name='New Sanction Request').first.click(); p.wait_for_timeout(500)
    check(p.get_by_text('integrated tournament software').count() == 0, 'the form no longer asks about the tournament software')
    check(not errors, 'no page errors ' + str(errors)); b.close()
php(RESET)
print('\nFAILED: %d' % len(fails) if fails else '\nall sanction event tests passed'); sys.exit(1 if fails else 0)
