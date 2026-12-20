"""Automatic Trackie import (Members › Automatic import): settings, schedule, fetching, importing, the screen.

    php -S localhost:8080 -t tests/.wordpress/site tests/router.php    # leave running
    python3 tests/trackie_sync_test.py
A must-use plugin stands in for Trackie: https://trackie.test/export.csv answers with a made-up export when the
request carries the API key, and 401 otherwise. It is removed at the end.
"""
import json, os, subprocess, sys, urllib.request, http.cookiejar
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from navhelp import open_section

HERE = os.path.dirname(os.path.abspath(__file__))
WPCLI = os.path.join(HERE, 'wpcli.php')
BASE = 'http://localhost:8080'
MU = os.path.join(HERE, '.wordpress', 'site', 'wp-content', 'mu-plugins')
fails = []


def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok:
        fails.append(msg)


def php(code):
    return subprocess.run(['php', WPCLI, code], capture_output=True, text=True).stdout.strip()


# Reset the demo data and the login throttle.
php('BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR . "data/demo-seed.json"), true)); delete_option("bcp_trackie_sync"); delete_option("bcp_trackie_sync_log"); delete_option("bcp_trackie_sync_secret"); delete_option("bcp_trackie_sync_lock"); wp_clear_scheduled_hook("bcp_trackie_sync"); global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'");')
liam = json.loads(php('$u = BCP_Store::find("s_users", function ($x) { return !empty($x["trackie"]["MEMBER #"]); }); echo wp_json_encode($u);'))
head = ['MEMBER #', 'FIRST NAME', 'LAST NAME', 'INDIVIDUAL EMAIL', 'DATE OF BIRTH', 'GENDER', 'PTSO', 'MEMBERSHIP TYPE', 'SEASON YEAR', 'NSO EXPIRY', 'CLUB NAME', 'LANGUAGE']
t = liam['trackie']
rows = [
    [t['MEMBER #'], liam['firstName'], liam['lastName'], liam['email'], liam['dob'], 'M', liam['province'], t.get('MEMBERSHIP TYPE', 'Senior'), t.get('SEASON YEAR', '2026'), t.get('NSO EXPIRY', '2027-08-31'), 'Renamed Boxing Club', ''],
    ['QC-2027-CH-F-88888-900001', 'Élodie', 'Synctest', 'elodie.synctest@example.com', '1999-05-06', 'F', 'QC', 'Coach', '2027', '2027-08-31', 'Club de boxe Mont-Royal', 'French'],
    ['ON-2023-SR-M-88889-900002', 'Old', 'Lapsed', 'old.lapsed@example.com', '1980-01-01', 'M', 'ON', 'Senior', '2023', '2023-08-31', '', ''],
]
csv = '﻿' + '\n'.join(','.join('"%s"' % v for v in r) for r in [head] + rows) + '\n'
os.makedirs(MU, exist_ok=True)
mu = os.path.join(MU, 'fake-trackie.php')
open(mu, 'w').write('''<?php
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( 0 !== strpos( $url, 'https://trackie.test/' ) ) { return $pre; }
	if ( ! isset( $args['headers']['X-Api-Key'] ) || 'k-123' !== $args['headers']['X-Api-Key'] ) {
		return array( 'headers' => array(), 'body' => 'no', 'response' => array( 'code' => 401, 'message' => 'Unauthorized' ), 'cookies' => array(), 'filename' => null );
	}
	return array( 'headers' => array( 'content-type' => 'text/csv' ), 'body' => %s, 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
}, 10, 3 );
add_filter( 'http_request_host_is_external', function ( $ok, $host ) { return 'trackie.test' === $host ? true : $ok; }, 10, 2 );
''' % ("'" + csv.replace('\\', '\\\\').replace("'", "\\'") + "'"))


def session(login):
    cj = http.cookiejar.CookieJar()
    op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj))
    def call(path, body=None, nonce=None):
        req = urllib.request.Request(BASE + '/wp-json/bcp/v1/' + path, data=None if body is None else json.dumps(body).encode(), headers={'Content-Type': 'application/json', **({'X-WP-Nonce': nonce} if nonce else {})}, method='POST' if body is not None else 'GET')
        try:
            with op.open(req) as r:
                return r.status, json.loads(r.read() or b'null')
        except urllib.error.HTTPError as e:
            return e.code, json.loads(e.read() or b'null')
    st, res = call('login', {'login': login, 'password': 'Password123!'})
    # The portal page carries the REST nonce for this sign-in.
    html = op.open(BASE + '/portal/').read().decode()
    import re
    m = re.search(r'"nonce":"([a-f0-9]+)"', html)
    n = m.group(1) if m else None
    return lambda path, body=None: call(path, body, n)


try:
    nso = session('BC-NSO-0001')
    st, r = nso('trackie-sync')
    check(st == 200 and r['freq'] == 'off' and not r['hasSecret'], 'NSO Administrator reads the settings: off by default')
    boxer = session(liam['email'])
    st, r = boxer('trackie-sync')
    check(st in (401, 403), 'a member can’t read the settings (%s)' % st)
    st, r = nso('trackie-sync', {'freq': 'daily', 'url': 'http://trackie.test/export.csv'})
    check(st == 400, 'a plain http:// address is refused')
    st, r = nso('trackie-sync', {'freq': 'daily', 'hour': 4, 'url': 'https://trackie.test/export.csv', 'auth': 'header', 'header_name': 'X-Api-Key', 'secret': 'k-123', 'create_new': True})
    check(st == 200 and r['freq'] == 'daily' and r['hasSecret'] and 'k-123' not in json.dumps(r), 'settings saved; the key is stored but never sent back')
    check(bool(r['next']), 'the daily import is scheduled (%s)' % r['next'])
    raw = php('echo get_option("bcp_trackie_sync_secret");')
    check(raw.startswith('g1:') and 'k-123' not in raw, 'the key is stored encrypted')
    hr = php('$t = wp_next_scheduled("bcp_trackie_sync"); $d = new DateTime("@$t"); $d->setTimezone(wp_timezone()); echo $d->format("H:i");')
    check(hr == '04:00', 'daily import set for 04:00 site time (%s)' % hr)

    st, r = nso('trackie-sync/run', {'test': True})
    e = r['entry']
    check(e['ok'] and e['sum']['rows'] == 3 and e['sum']['matched'] == 1, 'Test connection reads the export without changing anything: %s' % json.dumps(e.get('sum', e)))
    check(php('echo BCP_Store::find("s_users", function ($x) { return "elodie.synctest@example.com" === ($x["email"] ?? ""); }) ? 1 : 0;') == '0', 'nothing created by the test')

    st, r = nso('trackie-sync/run', {})
    s = r['entry'].get('sum', {})
    check(r['entry']['ok'] and s.get('updated') == 1 and s.get('created') == 1 and s.get('pastOnly') == 1, 'Import now: 1 updated, 1 added, 1 lapsed kept for history (%s)' % json.dumps(s))
    new = json.loads(php('echo wp_json_encode(BCP_Store::find("s_users", function ($x) { return "elodie.synctest@example.com" === ($x["email"] ?? ""); }));'))
    check(new and new['role'] == 'coach' and new['membershipId'] == '88888' and new['status'] == 'invited' and new['province'] == 'QC', 'new member: coach, number 88888, invited, Québec')
    mail = json.loads(php('echo wp_json_encode(BCP_Store::find("s_outbox", function ($m) { return "elodie.synctest@example.com" === ($m["to"] ?? ""); }));'))
    check(mail and mail['kind'] == 'activation' and new['activation']['code'] in mail['body'] and mail['subject'].startswith('Bienvenue'), 'activation email queued, in French')
    club = php('$u = BCP_Store::get("s_users", BCP_Store::safe_id("%s")); echo $u["trackie"]["CLUB NAME"];' % liam['id'])
    check(club == 'Renamed Boxing Club', 'existing member’s Trackie record refreshed')

    rev = php('echo BCP_Store::current_rev();')
    st, r = nso('trackie-sync/run', {})
    s = r['entry'].get('sum', {})
    check(s.get('unchanged') == 2 and s.get('updated') == 0 and s.get('created') == 0, 'second run: nothing changed (%s)' % json.dumps(s))
    check(php('echo BCP_Store::current_rev();') == rev, 'second run saved no records')

    # A field changed in the portal is kept and held for review, as in the browser import.
    php('$u = BCP_Store::get("s_users", BCP_Store::safe_id("%s")); $u["trackie"]["CLUB NAME"] = "Portal Club"; $u["trackieEdits"] = array("CLUB NAME" => array("at" => "x", "by" => "x", "was" => "Renamed Boxing Club")); BCP_Store::put("s_users", BCP_Store::safe_id($u["id"]), $u);' % liam['id'])
    st, r = nso('trackie-sync/run', {})
    held = json.loads(php('$u = BCP_Store::get("s_users", BCP_Store::safe_id("%s")); echo wp_json_encode(array($u["trackie"]["CLUB NAME"], $u["trackieHeld"]["CLUB NAME"]["trackie"] ?? null));' % liam['id']))
    check(held == ['Portal Club', 'Renamed Boxing Club'], 'portal edit kept, Trackie value held for review (%s)' % held)

    # Wrong key: the run fails, is logged, and NSO Administrators are notified once.
    nso('trackie-sync', {'secret': 'wrong'})
    nso('trackie-sync/run', {})
    st, r = nso('trackie-sync/run', {})
    check(not r['entry']['ok'] and 'refused' in r['entry']['error'], 'wrong key: run fails with a clear message (%s)' % r['entry'].get('error'))
    n = php('echo count(array_filter(BCP_Store::all("s_notifications"), function ($x) { return "role:nsoadmin" === $x["to"] && false !== strpos($x["text"], "Trackie"); }));')
    check(n == '1', 'NSO Administrators notified once, not on every failed run (%s)' % n)

    # The scheduled hook runs the same import.
    nso('trackie-sync', {'secret': 'k-123'})
    php('do_action("bcp_trackie_sync");')
    st, r = nso('trackie-sync')
    check(r['log'][0]['trigger'] == 'schedule' and r['log'][0]['ok'], 'scheduled run logged')
    check(len(r['log']) >= 6, 'runs kept in the log')

    st, r = nso('trackie-sync', {'freq': 'off'})
    check(r['freq'] == 'off' and not r['next'], 'turned off: nothing scheduled')
    nso('trackie-sync', {'freq': 'weekly', 'weekday': 3, 'hour': 22})
    wd = php('$t = wp_next_scheduled("bcp_trackie_sync"); $d = new DateTime("@$t"); $d->setTimezone(wp_timezone()); echo $d->format("w H:i");')
    check(wd == '3 22:00', 'weekly on Wednesday at 22:00 (%s)' % wd)

    # The screen.
    try:
        from playwright.sync_api import sync_playwright
    except ImportError:
        sync_playwright = None
        print('SKIP screen check: Playwright is not installed')
    if sync_playwright:
        with sync_playwright() as pw:
            exe = '/usr/bin/google-chrome' if os.path.exists('/usr/bin/google-chrome') else None
            b = pw.chromium.launch(executable_path=exe) if exe else pw.chromium.launch()
            ctx = b.new_context(viewport={'width': 1300, 'height': 1000})
            ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'BC-NSO-0001', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
            p = ctx.new_page(); errors = []; p.on('pageerror', lambda e: errors.append(str(e)))
            p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=60000); p.wait_for_timeout(1500)
            open_section(p, 'Registered Participants', exact=True); p.wait_for_timeout(800)
            p.get_by_role('button', name='Automatic import').click()
            p.wait_for_selector('text=Recent imports', timeout=20000)
            dlg = p.locator('[role="dialog"]').last
            txt = dlg.inner_text()
            check('Once a week' in txt and 'Scheduled' in txt and 'Wednesday' in dlg.locator('select').nth(1).input_value().replace('3', 'Wednesday'), 'the screen shows the schedule and the run log')
            dlg.locator('select').first.select_option('hourly')
            dlg.get_by_role('button', name='Save').click(); p.wait_for_timeout(1500)
            check(php('echo get_option("bcp_trackie_sync")["freq"];') == 'hourly', 'frequency changed from the screen')
            os.makedirs(os.path.join(HERE, 'screenshots'), exist_ok=True)
            p.screenshot(path=os.path.join(HERE, 'screenshots', 'trackie-auto-import.png'))
            check(not errors, 'no page errors: ' + '; '.join(errors[:3]))
            b.close()
finally:
    os.remove(mu)
    php('delete_option("bcp_trackie_sync"); delete_option("bcp_trackie_sync_secret"); delete_option("bcp_trackie_sync_log"); wp_clear_scheduled_hook("bcp_trackie_sync");')

print('FAILED: %d' % len(fails) if fails else 'ALL PASSED')
sys.exit(1 if fails else 0)
