"""Merged records (NSO Uploads): give a record back to the person whose Trackie registration it holds (fictional people)."""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
def rec(id, first, last, dob, mid, row, extra=''):
    return ('BCP_Store::put("s_users","%s",array_merge(array("id"=>"%s","firstName"=>"%s","lastName"=>"%s","role"=>"boxer","gender"=>"M","dob"=>"%s","province"=>"ON","email"=>"family.%s@example.ca","membershipId"=>"%s","status"=>"invited","certs"=>array(),"evaluatorPrograms"=>array(),"trackie"=>%s)%s));'
            % (id, id, first, last, dob, last.lower(), mid, row, extra))
def row(first, last, dob, mno, typ, g='M'):
    return 'array("MEMBER #"=>"%s","FIRST NAME"=>"%s","LAST NAME"=>"%s","DATE OF BIRTH"=>"%s","GENDER"=>"%s","MEMBERSHIP TYPE"=>"%s","SEASON YEAR"=>"2027","NSO EXPIRY"=>"2027-12-31")' % (mno, first, last, dob, g, typ)
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
    + rec('u-mj', 'Jordan', 'Fairweather', '2006-07-22', '36741', row('Shawn', 'Fairweather', '1971-02-28', 'ON-2027-OF-M-36741-111776', 'Official'), ', array("roles"=>array("official","boxer"))')
    + rec('u-mj2', 'Jordan', 'Fairweather', '2006-07-22', '36743', row('Jordan', 'Fairweather', '2006-07-22', 'ON-2027-OF-M-36743-111774', 'Official  Senior'))
    + rec('u-mr', 'Riley', 'Quill', '2012-01-01', '41001', row('Dana', 'Quill', '1980-05-05', 'ON-2027-CH-F-41002-120001', 'Coach', 'F'))
    + rec('u-mr2', 'Riley', 'Quill', '2012-01-01', '41003', row('Riley', 'Quill', '2012-01-01', 'ON-2027-CJ-M-41003-120002', 'Junior B'))
    + rec('u-mk', 'Pat', 'Norland', '2005-03-03', '42001', row('Kim', 'Norland', '1975-09-09', 'ON-2027-CH-F-42002-120003', 'Coach', 'F'), ', array("certs"=>array("prog-coach"=>"lv-cc"))')
    + rec('u-mk2', 'Pat', 'Norland', '2005-03-03', '42003', row('Pat', 'Norland', '2005-03-03', 'ON-2027-CS-M-42003-120004', 'Senior'))
    + rec('u-ms', 'Sam', 'Ostby', '2001-04-04', '43001', row('Alex', 'Ostby', '1999-12-12', 'ON-2027-CS-M-43002-120005', 'Senior')))
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def get(i): return json.loads(php('echo json_encode(BCP_Store::get("s_users","%s"));' % i))
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(1000)
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='NSO Uploads').click(); p.wait_for_timeout(500)
    p.get_by_role('tablist', name='Sections').get_by_role('tab', name='Merged records').click(); p.wait_for_timeout(500)
    sec = p.locator('section', has_text='Merged records').first
    g = sec.get_by_role('tablist', name='Merged record groups').get_by_role('tab').all_inner_texts(); print(g)
    check(g == ['Ready to fix (2)', 'Has certifications (1)', 'Needs a decision (1)'], 'records are grouped: ready to fix, with certifications, needing a decision')
    check('Shawn Fairweather' in sec.inner_text() and 'Jordan Fairweather has their own record (#36743)' in sec.inner_text(), 'each row shows both people and the other record')
    sec.get_by_role('button', name='Fix all 2').click(); p.wait_for_timeout(2500)
    j = get('u-mj'); r = get('u-mr')
    check((j['firstName'], j['lastName'], j['dob'], j['membershipId'], j['role'], j.get('roles')) == ('Shawn', 'Fairweather', '1971-02-28', '36741', 'official', None), 'Fix all: the record becomes Shawn’s (name, birth date, official only) (%s)' % [j['firstName'], j['dob'], j['role'], j.get('roles')])
    check((r['firstName'], r['dob'], r['gender'], r['membershipId'], r['role'], r.get('legacyIds')) == ('Dana', '1980-05-05', 'F', '41002', 'coach', ['41001']), 'and Dana’s, with her own member number (the old one is kept for sign-in) (%s)' % [r['firstName'], r['membershipId'], r.get('legacyIds')])
    check(j['mergeFix']['before']['name'] == 'Jordan Fairweather' and get('u-mj2')['firstName'] == 'Jordan', 'what the record said before is kept; Jordan’s own record is untouched')
    check('✓ No merged records' not in sec.inner_text() and 'Ready to fix (0)' in sec.inner_text(), 'the fixed ones leave the list')
    sec.get_by_role('tab', name='Has certifications (1)').click(); p.wait_for_timeout(300)
    check('Certifications:' in sec.inner_text(), 'certifications are shown')
    sec.get_by_role('button', name='Give to Kim').click(); p.wait_for_timeout(1500)
    k = get('u-mk')
    check(k['firstName'] == 'Kim' and k['certs'] == {'prog-coach': 'lv-cc'}, 'a record with certifications can be given to the Trackie person, keeping them')
    sec.get_by_role('tab', name='Needs a decision (1)').click(); p.wait_for_timeout(300)
    check('Sam Ostby has no record of their own' in sec.inner_text(), 'it says why a record needs a decision')
    sec.get_by_role('button', name='Leave as it is').click(); p.wait_for_timeout(1500)
    s = get('u-ms')
    check(s['firstName'] == 'Sam' and s.get('mergeChecked'), '“Leave as it is” changes nothing and takes it off the list')
    check('Needs a decision (0)' in sec.inner_text() and 'Left as it is (1)' in sec.inner_text() and '3 fixed so far' in sec.inner_text(), 'nothing left to decide; the one left as it is can be revisited')
    check(not errs, 'no page errors ' + '; '.join(errs[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
