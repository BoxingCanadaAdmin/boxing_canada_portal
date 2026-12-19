"""Possible duplicates: a parent and child sharing an email are not listed (fictional people)."""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
def row(first, last, dob, mno, typ):
    return 'array("MEMBER #"=>"%s","FIRST NAME"=>"%s","LAST NAME"=>"%s","DATE OF BIRTH"=>"%s","GENDER"=>"M","MEMBERSHIP TYPE"=>"%s","SEASON YEAR"=>"2027","NSO EXPIRY"=>"2027-12-31")' % (mno, first, last, dob, typ)
def rec(id, first, last, dob, mid, email, r, extra=''):
    return ('BCP_Store::put("s_users","%s",array_merge(array("id"=>"%s","firstName"=>"%s","lastName"=>"%s","role"=>"boxer","gender"=>"M","dob"=>"%s","province"=>"ON","email"=>"%s","membershipId"=>"%s","status"=>"invited","certs"=>array(),"evaluatorPrograms"=>array(),"trackie"=>%s)%s));'
            % (id, id, first, last, dob, email, mid, r, extra))
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
    # a parent and child with the same name and email, years apart: not a duplicate
    + rec('u-fa1', 'Alder', 'Brookfield', '1980-03-14', '51001', 'brookfield.family@example.ca', row('Alder', 'Brookfield', '1980-03-14', 'ON-2027-CH-M-51001-130001', 'Coach'))
    + rec('u-fa2', 'Alder', 'Brookfield', '2012-09-02', '51002', 'brookfield.family@example.ca', row('Alder', 'Brookfield', '2012-09-02', 'ON-2027-CJ-M-51002-130002', 'Junior B'))
    # a parent's record that holds the child's registration (left as it is earlier), and the parent's own record
    + rec('u-fm1', 'Morrow', 'Testaline', '1977-08-18', '52001', 'testaline@example.ca', row('Robin', 'Testaline', '2013-04-19', 'ON-2027-CJ-M-52001-130003', 'Junior B'), ', array("mergeChecked"=>array("at"=>"2026-12-14T20:00:00Z","by"=>"u-s1"))')
    + rec('u-fm2', 'Morrow', 'Testaline', '1977-08-18', '52002', 'testaline@example.ca', row('Morrow', 'Testaline', '1977-08-18', 'ON-2027-CH-M-52002-130004', 'Coach'))
    # one person, date of birth typed wrong by a day: still listed
    + rec('u-ft1', 'Quinlan', 'Ostrava', '1990-05-10', '53001', 'q.ostrava@example.ca', row('Quinlan', 'Ostrava', '1990-05-10', 'ON-2027-CS-M-53001-130005', 'Senior'))
    + rec('u-ft2', 'Quinlan', 'Ostrava', '1990-05-11', '53002', 'quinlan.o@example.ca', row('Quinlan', 'Ostrava', '1990-05-11', 'ON-2027-CS-M-53002-130006', 'Senior')))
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
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='Registered Participants', exact=True).click(); p.wait_for_timeout(800)
    check('possible duplicate account' in p.inner_text('main'), 'duplicates banner shown')
    p.locator('main').get_by_role('button', name='Review').first.click(); p.wait_for_timeout(500)
    dd = p.locator('[role="dialog"]').last; t = dd.inner_text()
    check('Quinlan Ostrava' in t, 'a date of birth off by a day is still listed')
    check('Alder Brookfield' not in t, 'a parent and child with the same name and email are not listed')
    check('Morrow Testaline' not in t, 'a parent’s record holding the child’s registration is not paired with the parent’s own record')
    dd.get_by_role('button', name='Done').click(); p.wait_for_timeout(300)
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(1000)
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='NSO Uploads').click(); p.wait_for_timeout(500)
    try: p.get_by_role('tablist', name='Sections').get_by_role('tab', name='Merged records').click(timeout=8000)
    except Exception: p.screenshot(path='/tmp/df.png'); print(p.inner_text('main')[:800]); raise
    p.wait_for_timeout(500)
    sec = p.locator('section', has_text='Merged records').first
    g = sec.get_by_role('tablist', name='Merged record groups').get_by_role('tab').all_inner_texts(); print(g)
    check('Left as it is (1)' in g, 'records left as they are can be revisited')
    sec.get_by_role('tab', name='Left as it is (1)').click(); p.wait_for_timeout(300)
    check(sec.get_by_role('button', name='Leave as it is').count() == 0, 'no “Leave as it is” button on that tab')
    sec.get_by_role('button', name='Give to Robin').click(); p.wait_for_timeout(1500)
    r = get('u-fm1')
    check((r['firstName'], r['dob']) == ('Robin', '2013-04-19'), 'the record becomes the child’s (%s %s)' % (r['firstName'], r['dob']))
    check(not errs, 'no page errors ' + '; '.join(errs[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
