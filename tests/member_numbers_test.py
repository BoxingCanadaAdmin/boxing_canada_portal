"""Permanent member numbers: renumbering, sign-in with old IDs, Trackie matching by person number / name + DOB, duplicate merge."""
import json, os, subprocess, sys, tempfile
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__))
WPCLI = os.path.join(HERE, 'wpcli.php')
BASE = 'http://localhost:8080'
def php(code):
    return subprocess.run(['php', WPCLI, code], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins(); update_option("bcp_db_version","6"); delete_option("bcp_member_nos_done"); delete_option("bcp_member_no_next");'
    # a member with no Trackie record, and a duplicate pair (same person, renewed under another email, never activated)
    ' $u=BCP_Store::get("s_users","u-b1"); $d=$u; $d["id"]="u-dup1"; $d["email"]="liam.new@example.ca"; $d["status"]="invited"; $d["membershipId"]="BC-2026-7777"; $d["trackie"]["MEMBER #"]="ON-2027-CH-M-7499-999001"; $d["trackie"]["SEASON YEAR"]="2027"; BCP_Store::put("s_users","u-dup1",$d);'
    ' $n=BCP_Store::get("s_users","u-b2"); unset($n["trackie"]); $n["id"]="u-notrackie"; $n["firstName"]="Nora"; $n["lastName"]="Plain"; $n["email"]="nora.plain@example.ca"; $n["membershipId"]="BC-2026-5555"; BCP_Store::put("s_users","u-notrackie",$n);')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
import urllib.request
urllib.request.urlopen(BASE + '/portal/?subtabs=off').read()  # runs the one-time renumbering
users = {u['id']: u for u in json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_users")));').strip())}
check(users['u-b1']['membershipId'] == '7499' and 'BC-2025-8821' in users['u-b1'].get('legacyIds', []), 'member keeps Trackie person number, old ID kept')
check(users['u-dup1']['membershipId'] not in ('7499', '') and users['u-dup1']['membershipId'].isdigit(), f"duplicate gets its own number ({users['u-dup1']['membershipId']})")
check(users['u-notrackie']['membershipId'].startswith('900'), f"no Trackie record: number from 900001 ({users['u-notrackie']['membershipId']})")
check(all(u['membershipId'].isdigit() for u in users.values()), 'every member has a digits-only number')
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    for ident in ['BC-2025-8821', '7499']:
        ctx.clear_cookies()
        r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': ident, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
        check(r.ok, f'sign in with {ident}')
    ctx.clear_cookies()
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errors = []; p.on('pageerror', lambda e: errors.append(str(e)))
    p.goto(BASE + '/portal/?subtabs=off')
    try: p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000)
    except Exception: p.screenshot(path='/tmp/mn.png'); print(errors, p.inner_text('body')[:500]); raise
    p.wait_for_timeout(1000)
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='Registered Participants', exact=True).click(); p.wait_for_timeout(800)
    # Trackie import: Maya renewed with a new member # and a new email -> matched by person number, no new account
    maya = users['u-b2']; tm = maya['trackie']['MEMBER #'].split('-'); tm[1] = '2027'; tm[-1] = '999555'
    head = ['MEMBER #', 'FIRST NAME', 'LAST NAME', 'INDIVIDUAL EMAIL', 'DATE OF BIRTH', 'GENDER', 'PTSO', 'MEMBERSHIP TYPE', 'SEASON YEAR', 'NSO EXPIRY']
    rows = [['-'.join(tm), maya['firstName'], maya['lastName'], 'maya.renewed@example.ca', maya['dob'], 'F', 'ON', 'Senior', '2027', '2027-08-31'],
            ['ON-2027-CS-M-88888-999556', users['u-b3']['firstName'], users['u-b3']['lastName'], 'ethan.other@example.ca', users['u-b3']['dob'], 'M', 'ON', 'Senior', '2027', '2027-08-31']]
    csv = os.path.join(tempfile.mkdtemp(), 'trackie.csv')
    open(csv, 'w').write('\n'.join(','.join('"%s"' % v for v in r) for r in [head] + rows) + '\n')
    p.get_by_role('button', name='Import from Trackie').click()
    dlg = p.locator('[role="dialog"]').last
    dlg.locator('input[type=file][accept=".csv,text/csv"]').set_input_files(csv); p.wait_for_timeout(800)
    t = dlg.inner_text()
    import re
    m = re.search(r'Match existing registered participants\s*(\d+)', t) or re.search(r'(\d+)\s*Match existing registered participants', t)
    nums = re.findall(r'(\d+)\s*\n?\s*(?:Rows in file|Match existing registered participants|New to the portal)', t)
    check('New to the portal' in t and re.search(r'New to the portal\s*\n?\s*0|0\s*\n?\s*New to the portal', t) is not None, 'renewals matched: by person number and by name + date of birth (none new)')
    dlg.get_by_role('button', name=re.compile(r'^Import')).click()
    p.wait_for_selector('text=Import complete', timeout=30000)
    check('2. Saving to the server' in p.locator('[role="dialog"]').last.inner_text(), 'import shows its progress steps')
    p.locator('[role="dialog"]').last.get_by_role('button', name='Done').click(); p.wait_for_timeout(500)
    us = json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_users")));').strip())
    m2 = next(u for u in us if u['id'] == 'u-b2')
    check(m2['trackie']['MEMBER #'] == '-'.join(tm) and m2['membershipId'] == users['u-b2']['membershipId'], 'matched member updated, number unchanged')
    check(len(us) == len(users), 'no duplicate accounts created')
    # duplicates review + merge
    p.reload(); p.wait_for_selector('nav[aria-label="Sections"]'); p.wait_for_timeout(1000)
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='Registered Participants', exact=True).click(); p.wait_for_timeout(800)
    p.get_by_placeholder('Search name, ID, email, club or NCCP #').fill('Liam')
    p.wait_for_timeout(300)
    check('possible duplicate account' in p.inner_text('main'), 'duplicates banner shown')
    p.locator('main').get_by_role('button', name='Review').first.click()
    dd = p.locator('[role="dialog"]').last
    grp = dd.locator('div.rounded-md', has_text='Liam').first
    grp.get_by_role('button', name='Merge into the kept account').click(); p.wait_for_timeout(2500)
    us = {u['id']: u for u in json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_users")));').strip())}
    check('u-dup1' not in us, 'duplicate removed')
    k = us['u-b1']
    check(k['trackie']['MEMBER #'] == 'ON-2027-CH-M-7499-999001' and k['membershipId'] == '7499', 'kept account has the newer Trackie record and its number')
    check(users['u-dup1']['membershipId'] in k.get('legacyIds', []), 'merged account’s number kept for sign-in')
    check(not errors, 'no page errors: ' + '; '.join(errors[:3]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
