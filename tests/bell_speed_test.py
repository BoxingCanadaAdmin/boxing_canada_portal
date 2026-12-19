"""Notification bell stays quick: the page doesn't rebuild all its data while nothing changes, Mark all read is
saved and kept after a reload, and a change made elsewhere still shows up.

    python3 tests/bell_speed_test.py
Before 0.5.91 every check for changes (every 5 s) rebuilt all the data, because the server always sends the last
few changes again; at the live site's size that froze the page for most of a second each time.
"""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();')
php('for ($i=0;$i<5;$i++) BCP_Store::put("s_notifications","n-bell$i",array("id"=>"n-bell$i","to"=>"u-s1","text"=>"Bell test $i","at"=>"2026-12-1{$i}T10:00:00Z","readBy"=>array()));')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def unread(p): return int(re.search(r'(\d+) unread', p.locator('button[aria-label^="Notifications"]').get_attribute('aria-label')).group(1))
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1366, 'height': 800})
    ctx.add_init_script("(() => { const sc = window.structuredClone; window.__clones = 0; window.structuredClone = x => { window.__clones++; return sc(x); }; })()")
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(3000)
    before = unread(p)
    check(before >= 5, f'bell shows the new notifications ({before} unread)')
    c0 = p.evaluate('window.__clones'); p.wait_for_timeout(12000); c1 = p.evaluate('window.__clones')
    check(c1 == c0, f'no data rebuilds while nothing changes ({c1 - c0} in 12 s, should be 0)')
    bell = p.locator('button[aria-label^="Notifications"]')
    bell.click(); p.get_by_role('button', name='Mark all read').click(); p.wait_for_timeout(300)
    after = unread(p)
    check(after <= before - 5, f'Mark all read clears them at once ({before} → {after})')
    p.wait_for_timeout(2500)
    saved = json.loads(php('echo wp_json_encode(array_map(function($n){return $n["readBy"];}, array_filter(BCP_Store::all("s_notifications"), function($n){return strpos($n["id"],"n-bell")===0;})));'))
    check(all('u-s1' in r for r in saved.values()), 'marked read on the server')
    c0 = p.evaluate('window.__clones'); p.wait_for_timeout(7000)
    check(p.evaluate('window.__clones') == c0 and unread(p) == after, 'own save doesn’t trigger a rebuild, and stays read')
    php('BCP_Store::put("s_notifications","n-bell-new",array("id"=>"n-bell-new","to"=>"u-s1","text"=>"Arrived from elsewhere","at"=>"2026-12-19T10:00:00Z","readBy"=>array()));')
    p.wait_for_timeout(7000)
    check(unread(p) == after + 1, 'a notification added elsewhere still appears within a few seconds')
    p.reload(); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(2000)
    check(unread(p) == after + 1, 'after a reload, read ones stay read')
    check(not errs, 'no page errors ' + '; '.join(errs[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
