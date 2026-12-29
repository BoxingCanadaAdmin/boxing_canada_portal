"""Merged records (NSO Uploads): give a record back to the person whose Trackie registration it holds (fictional people)."""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section, section_button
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
    open_section(p, 'NSO Uploads'); p.wait_for_timeout(500)
    p.get_by_role('tablist', name='Sections').get_by_role('tab', name='Merged records').click(); p.wait_for_timeout(500)
    sec = p.locator('section', has_text='Merged records').first
    g = sec.get_by_role('tablist', name='Merged record groups').get_by_role('tab').all_inner_texts(); print(g)
    check(g == ['Ready to fix (2)', 'Has certifications (1)', 'Needs a decision (1)'], 'records are grouped: ready to fix, with certifications, needing a decision')
    check('Shawn Fairweather' in sec.inner_text() and 'Jordan Fairweather has their own record (#36743)' in sec.inner_text(), 'each row shows both people and the other record')
    check('They are not duplicates' in sec.inner_text() and 'Only one participant can activate a portal account with an email' in sec.inner_text(), 'the page says what the records are, and that a shared email is separate')
    check('This becomes Dana Quill’s record, participant number 41002 (now 41001)' in sec.inner_text() and 'The participant number stays 36741' in sec.inner_text(), 'each row says what giving the record does')
    sec.get_by_role('button', name='Fix all 2').click(); p.wait_for_timeout(2500)
    j = get('u-mj'); r = get('u-mr')
    check((j['firstName'], j['lastName'], j['dob'], j['membershipId'], j['role'], j.get('roles')) == ('Shawn', 'Fairweather', '1971-02-28', '36741', 'official', None), 'Fix all: the record becomes Shawn’s (name, birth date, official only) (%s)' % [j['firstName'], j['dob'], j['role'], j.get('roles')])
    check((r['firstName'], r['dob'], r['gender'], r['membershipId'], r['role'], r.get('legacyIds')) == ('Dana', '1980-05-05', 'F', '41002', 'coach', ['41001']), 'and Dana’s, with her own member number (the old one is kept for sign-in) (%s)' % [r['firstName'], r['membershipId'], r.get('legacyIds')])
    check(j['mergeFix']['before']['name'] == 'Jordan Fairweather' and get('u-mj2')['firstName'] == 'Jordan', 'what the record said before is kept; Jordan’s own record is untouched')
    check('✓ No merged records' not in sec.inner_text() and 'Ready to fix (0)' in sec.inner_text(), 'the fixed ones leave the list')
    sec.get_by_role('tab', name='Has certifications (1)').click(); p.wait_for_timeout(300)
    check('Certifications that stay on it:' in sec.inner_text(), 'certifications are shown')
    sec.get_by_role('button', name='Give to Kim').click(); p.wait_for_timeout(1500)
    k = get('u-mk')
    check(k['firstName'] == 'Kim' and k['certs'] == {'prog-coach': 'lv-cc'}, 'a record with certifications can be given to the Trackie person, keeping them')
    sec.get_by_role('tab', name='Needs a decision (1)').click(); p.wait_for_timeout(300)
    check('Sam Ostby has no record of their own' in sec.inner_text(), 'it says why a record needs a decision')
    check('their name comes off the portal' in sec.inner_text() and 'the next import that adds new participants gives them their own record' in sec.inner_text(), 'and what happens to the person whose name comes off')
    sec.get_by_role('button', name='Leave as it is').click(); p.wait_for_timeout(1500)
    s = get('u-ms')
    check(s['firstName'] == 'Sam' and s.get('mergeChecked'), '“Leave as it is” changes nothing and takes it off the list')
    check('Needs a decision (0)' in sec.inner_text() and 'Left as it is (1)' in sec.inner_text() and '3 fixed so far' in sec.inner_text(), 'nothing left to decide; the one left as it is can be revisited')
    p.reload(); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(1000)
    open_section(p, 'NSO Uploads'); p.wait_for_timeout(500)
    p.get_by_role('tablist', name='Sections').get_by_role('tab', name='Merged records').click(); p.wait_for_timeout(500)
    check(sec.get_by_role('tab', name='Left as it is (1)').get_attribute('aria-selected') == 'true', 'it opens on the group that has records')
    if os.environ.get('SHOT'): p.screenshot(path=os.environ['SHOT'])
    check(not errs, 'no page errors ' + '; '.join(errs[:2]))
    b.close()
# A mixed record can be swallowing the other person's own Trackie row (matched by participant number). Once it is given
# to the Trackie person, the next import gives the person whose name came off their own record.
php('BCP_Store::put("s_users","u-mq",array("id"=>"u-mq","firstName"=>"Dan","lastName"=>"Quux","role"=>"coach","gender"=>"M","dob"=>"1980-02-02","province"=>"ON","email"=>"q@example.ca","membershipId"=>"75110","legacyIds"=>array("63248"),"status"=>"invited","certs"=>array(),"evaluatorPrograms"=>array(),"trackie"=>%s));'
    ' BCP_Plugin::update_settings(array("email_mode"=>"hold")); BCP_Trackie_Sync::import(array(%s, %s));' % (row('Dan', 'Quux', '1980-02-02', 'ON-2027-CH-M-75110-1', 'Coach'), row('Sol', 'Quux', '2012-03-03', 'ON-2027-CJ-M-63248-2', 'Junior B'), row('Dan', 'Quux', '1980-02-02', 'ON-2027-CH-M-75110-1', 'Coach')))
qx = json.loads(php('echo json_encode(array_values(array_map(function($u){ return array($u["firstName"], $u["membershipId"]); }, array_filter(BCP_Store::all("s_users"), function($u){ return $u["lastName"] === "Quux"; }))));'))
check(sorted(qx) == [['Dan', '75110'], ['Sol', '63248']], 'after a fix, the next import gives the other person their own record and number (%s)' % qx)
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
