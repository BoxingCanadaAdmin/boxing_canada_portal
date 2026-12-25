"""Searching for a registered participant ignores accents and capitals, both ways (fictional people)."""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
def user(i, first, last): return 'BCP_Store::put("s_users","u-ac%d",array("id"=>"u-ac%d","firstName"=>"%s","lastName"=>"%s","role"=>"boxer","gender"=>"F","dob"=>"2000-01-01","province"=>"QC","club"=>"Zyx Montréal","email"=>"ac%d@example.ca","membershipId"=>"7800%d","status"=>"approved"),0);' % (i, i, first, last, i, i)
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
    + user(1, 'Zoé', 'Lévesquette') + user(2, 'ZÉLIE', 'Zœurbier') + user(3, 'Marc', 'Zagnette'))
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
with sync_playwright() as pw:
    b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None); ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(1000)
    open_section(p, 'Registered Participants'); box = p.get_by_placeholder('Search name, ID, email, club or NCCP #')
    for q, who in [('levesquette', 'Lévesquette'), ('Lévesquette', 'Lévesquette'), ('ZOE LEV', 'Lévesquette'), ('zelie', 'Zœurbier'), ('zoeurbier', 'Zœurbier'), ('Zagnétte', 'Zagnette'), ('zyx montreal', 'Zagnette'), ('78001', 'Lévesquette')]:
        box.fill(q); p.wait_for_timeout(350)
        check(p.locator('tbody tr', has_text=who).count() == 1, 'directory: "%s" finds %s' % (q, who))
    box.fill('levesquettx'); p.wait_for_timeout(350); check(p.locator('tbody tr', has_text='Lévesquette').count() == 0, 'and nothing else matches')
    check(not errs, 'no page errors ' + '; '.join(errs[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
