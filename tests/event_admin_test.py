"""NSO Event Administrator: managing every event in Competitions is given separately from being an NSO or PTSO Administrator
of the portal, by NSO Administrators only.
RING_PLUGIN_DIR=/path/to/boxing-tournament-manager python3 tests/event_admin_test.py"""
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
RESET = 'deactivate_plugins("boxing-tournament-manager/boxing-tournament-manager.php"); global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); update_option("bcp_hidden_tabs", array(), false); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
php(RESET)
shutil.rmtree(DEST, ignore_errors=True); shutil.copytree(RING, DEST)
php('$r = activate_plugin("boxing-tournament-manager/boxing-tournament-manager.php"); if (is_wp_error($r)) { echo $r->get_error_message(); exit(1); }')
php('global $wpdb; $wpdb->query("DELETE FROM " . BTM_DB::tournaments_table()); delete_option(BTM_Organizers::OPT); BTM_DB::create("Someone Else Cup", array("athletes" => array()), array("status" => "Setup"));')
TID = php('foreach (BTM_DB::list_tournaments() as $r) echo $r["id"];').strip()
user = lambda **k: next(u for u in json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_users")));')) if all(u.get(a) == v for a, v in k.items()))
NSO, PTSO, COACH = 'philippe.stlaurent@example.ca', 'claire.vance@example.ca', 'marc.belanger@example.ca'
with sync_playwright() as pw:
    b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None); errors = []
    def portal(who):
        php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'");')
        ctx = b.new_context(viewport={'width': 1280, 'height': 1000})
        r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}); assert r.ok, r.text()
        p = ctx.new_page(); p.on('pageerror', lambda e: errors.append(str(e)))
        p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1200)
        return p
    def events(who):
        """Names of the events the person can list in Competitions, and the status of opening someone else's."""
        p = portal(who); h = {'X-WP-Nonce': p.evaluate('BCP_WP.nonce')}
        l = p.context.request.get(BASE + '/wp-json/btm/v1/tournaments', headers=h); o = p.context.request.get(BASE + '/wp-json/btm/v1/tournaments/' + TID, headers=h)
        got = [x['name'] for x in l.json()] if l.ok else l.status, o.status
        p.context.close()
        return got
    def write(p, doc):
        return p.evaluate("d => fetch(BCP_WP.rest+'write',{method:'POST',headers:{'X-WP-Nonce':BCP_WP.nonce,'Content-Type':'application/json'},body:JSON.stringify({ops:[{c:'s_users',id:d.id,data:d}]})}).then(r=>r.json())", doc)
    def saved(p): p.wait_for_timeout(1500); p.wait_for_function("!document.body.innerText.includes('Saving')", timeout=20000); p.wait_for_timeout(500)
    WP_NSO = lambda: php('echo wp_json_encode(BTM_Organizers::nso_names());')

    check(events(NSO) == ([], 403), 'an NSO Administrator does not manage every event: ' + str(events(NSO)))
    check(events(PTSO) == ([], 403), 'nor does a PTSO Administrator')
    check('Philippe' not in WP_NSO(), 'and is not listed as an administrator of every event')

    # an NSO Administrator without the access still creates events, and manages those
    p = portal(NSO); h = {'X-WP-Nonce': p.evaluate('BCP_WP.nonce'), 'Content-Type': 'application/json'}
    r = p.context.request.post(BASE + '/wp-json/btm/v1/tournaments', data=json.dumps({'name': 'Mine Cup', 'data': {'athletes': []}}), headers=h)
    check(r.ok and events(NSO) == (['Mine Cup'], 403), f'they manage the event they create ({r.status}), and only that')

    # added with the option
    open_section(p, 'Registered Participants', exact=True); p.get_by_role('button', name='Add administrator').click()
    d = p.locator('[role="dialog"]').last; opt = d.get_by_label('Also make them an NSO Event Administrator')
    check(opt.count() == 1 and not opt.is_checked(), 'Add an administrator offers the option, not ticked')
    d.get_by_label('Find the registered participant').fill(COACH); d.locator('ul button').first.click(); opt.check()
    p.screenshot(path=SHOTS + 'event-admin-option.png')
    d.get_by_role('button', name='Make NSO Administrator').click(); saved(p)
    c = user(email=COACH)
    check(c['role'] == 'nsoadmin' and c.get('eventAdmin') is True, 'the coach is an NSO Administrator and an NSO Event Administrator')
    names, st = events(COACH)
    check(sorted(names) == ['Mine Cup', 'Someone Else Cup'] and st == 200, f'and manages every event: {names} {st}')
    check('Marc' in WP_NSO(), 'and is listed as an administrator of every event')

    # someone new, for a PTSO, without it
    p.get_by_role('button', name='Add administrator').click(); d = p.locator('[role="dialog"]').last
    d.locator('select').first.select_option('ptso'); d.locator('select').nth(1).select_option('MB'); d.get_by_role('button', name='Someone new').click()
    d.get_by_label('First name').fill('Mona'); d.get_by_label('Last name').fill('Admin'); d.get_by_label('Email').fill('mona.admin@example.ca')
    check(d.get_by_label('Also make them an NSO Event Administrator').count() == 1, 'the option is there for PTSO Administrators and new people')
    d.get_by_role('button', name='Add and send activation email').click(); saved(p)
    check('eventAdmin' not in user(email='mona.admin@example.ca'), 'left unticked, they do not get the access')

    # the list: given and taken away
    box = p.get_by_label('NSO Event Administrator: Claire Vance'); box.scroll_into_view_if_needed(); box.check(); saved(p)
    p.screenshot(path=SHOTS + 'event-admin-list.png')
    check(user(email=PTSO).get('eventAdmin') is True and events(PTSO)[1] == 200, 'ticked in the list, the PTSO Administrator manages every event')

    # a PTSO Administrator can neither give it nor take it away
    q = portal(PTSO); open_section(q, 'Registered Participants', exact=True)
    check(q.get_by_label('NSO Event Administrator: Claire Vance').count() == 0 and 'NSO Event Administrator' in q.inner_text('main'), 'a PTSO Administrator sees who has it, without a box to tick')
    q.get_by_role('button', name='Add administrator').click()
    check(q.get_by_label('Also make them an NSO Event Administrator').count() == 0, 'and is not offered the option')
    write(q, {'id': 'u-x1', 'firstName': 'X', 'lastName': 'Y', 'email': 'x@y.ca', 'role': 'ptso', 'province': 'ON', 'status': 'invited', 'eventAdmin': True})
    check('eventAdmin' not in user(id='u-x1'), 'the server ignores a PTSO Administrator giving it')
    me = user(email=PTSO); me.pop('eventAdmin'); write(q, me)
    check(user(email=PTSO).get('eventAdmin') is True, 'or taking it away')
    q.context.close()
    q = portal('liam.tremblay@example.ca'); me = user(email='liam.tremblay@example.ca'); write(q, {**me, 'eventAdmin': True})
    check('eventAdmin' not in user(id=me['id']), 'nobody can give it to themselves'); q.context.close()

    box.uncheck(); saved(p)
    check('eventAdmin' not in user(email=PTSO) and events(PTSO) == ([], 403), 'unticked, they lose it')
    c = user(email=COACH); c['role'] = 'coach'; c.pop('roles', None); write(p, c)
    check('eventAdmin' not in user(email=COACH) and events(COACH)[1] == 403, 'it ends when the person is no longer an administrator')
    check(not errors, 'no page errors ' + str(errors))
    b.close()
php(RESET)
print('\nFAILED: %d' % len(fails) if fails else '\nall event administrator tests passed'); sys.exit(1 if fails else 0)
