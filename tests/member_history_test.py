"""Members and Approvals tabs; membership history; season history counts people (one person on two Trackie numbers counts once)."""
import json, os, re, subprocess, sys, tempfile
from playwright.sync_api import sync_playwright
from navhelp import open_section, section_button
HERE = os.path.dirname(os.path.abspath(__file__))
WPCLI = os.path.join(HERE, 'wpcli.php')
BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'
def php(code): return subprocess.run(['php', WPCLI, code], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins(); update_option("bcp_db_version","6"); delete_option("bcp_member_nos_done"); delete_option("bcp_member_no_next");'
    # an older season doc in the old format (keyed by member #), with Liam under his person number 7499
    ' BCP_Store::put("s_seasons","season-2023",array("id"=>"season-2023","year"=>"2023","members"=>array("ON-2023-RM-M-7499-70001"=>array("Recreational","ON","M"),"ON-2023-CS-F-1111-70002"=>array("Senior","ON","F"))),0);'
    # a pending account (Approvals tab) and a same-name, different-DOB pair
    ' $p=BCP_Store::get("s_users","u-b3"); $p["id"]="u-pend"; $p["firstName"]="Penny"; $p["lastName"]="Pending"; $p["email"]="penny@example.ca"; $p["status"]="pending"; unset($p["trackie"]); BCP_Store::put("s_users","u-pend",$p);'
    ' $q=BCP_Store::get("s_users","u-b4"); $q["id"]="u-dobx"; $q["email"]="sofia.typo@example.ca"; $q["dob"]="1999-05-19"; $q["status"]="invited"; unset($q["trackie"]); BCP_Store::put("s_users","u-dobx",$q);')
import urllib.request; urllib.request.urlopen(BASE + '/portal/?subtabs=off').read()
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
users = {u['id']: u for u in json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_users")));').strip())}
liam = users['u-b1']
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errors = []; p.on('pageerror', lambda e: errors.append(str(e)))
    p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1000)
    nav = p.locator('nav[aria-label="Sections"]')
    open_section(p, 'Registered Participants', exact=True); p.wait_for_timeout(400)
    check(nav.get_by_role('button', name='Registered Participants', exact=True).count() == 1 and nav.locator('button', has_text=re.compile(r'^Approvals')).count() == 1, 'separate Members and Approvals tabs')
    open_section(p, re.compile(r'^Approvals')); p.wait_for_timeout(600)
    t = p.inner_text('main')
    check('Penny Pending' in t and 'Accounts awaiting approval' in t and 'National Registered Participant Directory' not in t, 'Approvals tab: pending accounts, no directory')
    open_section(p, 'Registered Participants', exact=True); p.wait_for_timeout(600)
    t = p.inner_text('main')
    check('National Registered Participant Directory' in t and 'Accounts awaiting approval' not in t, 'Members tab: directory, no approvals')
    # a 2026 Trackie file where Liam is on two Trackie numbers (one new), plus a Coach row
    tm = liam['trackie']['MEMBER #']
    head = ['MEMBER #', 'FIRST NAME', 'LAST NAME', 'INDIVIDUAL EMAIL', 'DATE OF BIRTH', 'GENDER', 'PTSO', 'MEMBERSHIP TYPE', 'SEASON YEAR', 'NSO EXPIRY']
    rows = [[tm, liam['firstName'], liam['lastName'], liam['email'], liam['dob'], 'M', 'ON', 'Senior', '2026', '2026-12-31'],
            ['ON-2026-CH-M-77777-990001', liam['firstName'], liam['lastName'], 'liam.second@example.ca', liam['dob'], 'M', 'ON', 'Coach', '2026', '2026-12-31']]
    csv = os.path.join(tempfile.mkdtemp(), 't.csv'); open(csv, 'w').write('\n'.join(','.join('"%s"' % v for v in r) for r in [head] + rows) + '\n')
    p.get_by_role('button', name='Import from Trackie').click()
    dlg = p.locator('[role="dialog"]').last
    dlg.locator('input[type=file][accept=".csv,text/csv"]').set_input_files(csv); p.wait_for_timeout(800)
    dlg.get_by_role('button', name=re.compile(r'^Import')).click()
    p.wait_for_selector('text=Import complete', timeout=30000)
    check('2. Saving to the server' in p.locator('[role="dialog"]').last.inner_text(), 'import shows its progress steps')
    p.locator('[role="dialog"]').last.get_by_role('button', name='Done').click(); p.wait_for_timeout(500)
    seasons = {s['year']: s for s in json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_seasons")));').strip())}
    s26 = seasons.get('2026', {}).get('members', {})
    liam_keys = [k for k in s26 if 'liam' in k]
    check(len(liam_keys) == 1 and 'Senior' in s26[liam_keys[0]][0] and 'Coach' in s26[liam_keys[0]][0] and len(s26[liam_keys[0]][3].split()) == 2, f'one person on two Trackie numbers is one entry with both memberships ({liam_keys})')
    check(tm not in s26, 'old member #-keyed entry replaced')
    # membership history
    p.get_by_placeholder('Search name, ID, email, club or NCCP #').fill('Liam Tremblay'); p.wait_for_timeout(400)
    p.locator('tr', has_text='Liam Tremblay').first.get_by_role('button', name='History').click()
    h = p.locator('[role="dialog"]').last.inner_text()
    check('2026' in h and '2023' in h and 'Recreational' in h, 'history shows 2026 and the older 2023 season (matched by person number)')
    check('Registered under 2 Trackie numbers' in h, 'history flags two Trackie numbers in one season')
    p.screenshot(path=SHOTS + 'member_history.png')
    p.keyboard.press('Escape'); p.wait_for_timeout(300)
    # duplicates: same name, different DOB
    p.reload(); p.wait_for_selector('nav[aria-label="Sections"]'); p.wait_for_timeout(800)
    open_section(p, 'Registered Participants', exact=True); p.wait_for_timeout(500)
    p.locator('main').get_by_role('button', name='Review').first.click()
    dd = p.locator('[role="dialog"]').last.inner_text()
    check('different date of birth' in dd and 'Sofia' in dd, 'same name, different date of birth listed for checking')
    p.wait_for_timeout(400); p.screenshot(path=SHOTS + 'duplicates_table.png')
    check(not errors, 'no page errors: ' + '; '.join(errors[:3]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
