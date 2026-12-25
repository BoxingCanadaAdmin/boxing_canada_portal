"""Create New Event opens the Competitions app (the other plugin on the website, 1.322.0 or later), where administrators
create the event and choose its age categories. A PTSO Administrator administers the events they create, and no others; an NSO
Event Administrator every event (event_admin_test.py: who has that access).
RING_PLUGIN_DIR=/path/to/boxing-tournament-manager python3 tests/create_event_test.py"""
import json, os, shutil, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'; os.makedirs(SHOTS, exist_ok=True)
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
php(RESET)
shutil.rmtree(DEST, ignore_errors=True); shutil.copytree(RING, DEST)
php('$r = activate_plugin("boxing-tournament-manager/boxing-tournament-manager.php"); if (is_wp_error($r)) { echo $r->get_error_message(); exit(1); }')
php('global $wpdb; $wpdb->query("DELETE FROM " . BTM_DB::tournaments_table()); delete_option(BTM_Organizers::OPT); BTM_DB::create("Someone Else Cup", array("athletes" => array()), array("status" => "Setup"));')
users = json.loads(php('echo wp_json_encode(array_map(function($u) { return array($u["id"], $u["role"], $u["email"]); }, array_values(BCP_Store::all("s_users"))));'))
email = lambda role: next(u[2] for u in users if u[1] == role)
php('$u = BCP_Store::get("s_users", "%s"); $u["eventAdmin"] = true; BCP_Store::put("s_users", $u["id"], $u);' % next(u[0] for u in users if u[1] == 'nsoadmin'))
with sync_playwright() as pw:
    b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None); errors = []
    def portal(who):
        ctx = b.new_context(viewport={'width': 1280, 'height': 950})
        r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}); assert r.ok, r.text()
        p = ctx.new_page(); p.on('pageerror', lambda e: errors.append(str(e)))
        p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1500)
        return p
    for role in ('ptso', 'nsoadmin'):
        p = portal(email(role)); open_section(p, 'Competition Events')
        link = p.get_by_role('link', name='Create New Event'); link.wait_for(timeout=15000)
        check(p.get_by_role('button', name='Create New Event').count() == 0, f'{role}: the portal no longer opens its own form')
        link.click(); m = p.locator('.btm-modal'); m.wait_for(timeout=20000)
        check('/tournament-app/' in p.url and 'What are you organizing?' in m.inner_text(), f'{role}: Create New Event opens the Competitions app at the new event window')
        ages = m.locator('.btm-newages-l label').all_inner_texts()
        check([a.split()[0] for a in ages] == ['Elite', 'U23', 'U19', 'U17', 'U15', 'U13', 'Masters', 'Para'], f'{role}: age categories offered: ' + ', '.join(a.strip() for a in ages))
        m.get_by_label('U13').uncheck(); m.get_by_label('Another age category').fill('Novice'); m.get_by_label('Another age category').press('Enter')
        m.get_by_label('Another age category').fill('youth'); m.get_by_role('button', name='Add', exact=True).click()
        check(m.locator('.btm-newages-l label').count() == 9, 'an added category appears, and Youth is the U19 already there')
        m.locator('input[name=btm-newmode][value="0"]').check(); m.locator('.btm-modal-input').fill(role + ' Cup')
        p.screenshot(path=SHOTS + f'create-event-{role}.png')
        m.get_by_role('button', name='Create', exact=True).click(); p.wait_for_timeout(3000)
        row = json.loads(php('foreach (BTM_DB::list_tournaments() as $r) if ($r["name"] === "%s Cup") { $x = BTM_DB::get($r["id"]); $o = current(BTM_Organizers::admins_of($r["id"])); echo wp_json_encode(array("id" => $r["id"], "ages" => $x["data"]->settings->ageCategories, "org" => $o ? get_userdata($o)->user_email : "")); }' % role) or 'null')
        check(row and row['ages'] == ['Elite', 'U23', 'U19', 'U17', 'U15', 'Masters', 'Para', 'Novice'], f'{role}: the event has the chosen categories: ' + str(row and row['ages']))
        check(row and row['org'] == (email(role) if role == 'ptso' else ''), f'{role}: ' + ('they administer the event they created' if role == 'ptso' else 'administers every event, so is not listed on it'))
        check(role + ' Cup' in p.locator('body').inner_text(), f'{role}: the event is open in the app')
        n = p.evaluate('BTM_CONFIG.nonce'); api = lambda method, path, body=None: p.context.request.fetch(BASE + '/wp-json/' + p.evaluate('BTM_CONFIG.restUrl').split('/wp-json/')[1] + path, method=method, headers={'X-WP-Nonce': n, 'Content-Type': 'application/json'}, data=body)
        names = [x['name'] for x in api('GET', 'tournaments').json()]
        want = [role + ' Cup'] if role == 'ptso' else ['Someone Else Cup', 'nsoadmin Cup', 'ptso Cup']
        check(sorted(names) == want, f'{role}: sees ' + ('only their own events: ' if role == 'ptso' else 'every event: ') + str(names))
        other = php('foreach (BTM_DB::list_tournaments() as $r) if ($r["name"] === "Someone Else Cup") echo $r["id"];')
        check(api('GET', 'tournaments/' + other).status == (403 if role == 'ptso' else 200) and api('DELETE', 'tournaments/' + str(row['id'])).status == 403, f'{role}: ' + ('cannot open another organizer’s event' if role == 'ptso' else 'opens every event') + f', and cannot delete events')
        # adding a boxer: U23 is offered the Elite weights
        w = lambda a: p.evaluate('a => BTMEngine.weightClassesFor(a)', a)
        check(w('U23') == w('Elite') and len(w('U23')) == 20 and 'M46kg' in w('U17'), 'U23 has the Elite weight classes')
        p.context.close()
    p = portal(email('coach')); n = p.evaluate('BCP_WP.nonce')
    r = p.context.request.post(BASE + '/wp-json/btm/v1/tournaments', data=json.dumps({'name': 'Nope'}), headers={'X-WP-Nonce': n, 'Content-Type': 'application/json'})
    check(r.status == 403, f'a coach cannot create an event ({r.status})')
    j = p.context.request.get(BASE + '/wp-json/bcp/v1/ring-events', headers={'X-WP-Nonce': n}).json()
    check(j['createUrl'] == '', 'and gets no link to create one')
    check(not errors, 'no page errors ' + str(errors))
    b.close()
php(RESET)
print('\nFAILED: %d' % len(fails) if fails else '\nall create event tests passed'); sys.exit(1 if fails else 0)
