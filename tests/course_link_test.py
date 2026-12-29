"""Course completion emails: finding the registered participant of a coach by hand (lapsed, or registered as a boxer), changing it, undoing it. Fictional people."""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = os.environ.get('BASE', 'http://localhost:8080')
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
def get(c, i):
    out = php(f'echo "@@".wp_json_encode(BCP_Store::get("{c}","{i}"));'); return json.loads(out.split('@@')[1])
def user(i, first, last, role, typ, expiry, email, nccp=''):
    return f'BCP_Store::put("s_users","u-cl{i}",array("id"=>"u-cl{i}","firstName"=>"{first}","lastName"=>"{last}","role"=>"{role}","gender"=>"F","dob"=>"1990-01-01","province"=>"ON","email"=>"{email}","membershipId"=>"77100{i}","status"=>"invited","certs"=>array(),"evaluatorPrograms"=>array(),"trackie"=>array("MEMBERSHIP TYPE"=>"{typ}","NSO EXPIRY"=>"{expiry}","NCCP #"=>"{nccp}")));'
def locker(no, first, last, evs=1):
    e = ','.join(f'array("eventId"=>"98000{n}","context"=>"Inst-Beg","event"=>"Boxing Instruction - Beginners Module","date"=>"2026-10-1{n}")' for n in range(evs))
    return f'BCP_Store::put("s_nccp","{no}",array("no"=>"{no}","firstName"=>"{first}","lastName"=>"{last}","region"=>"ON","modules"=>array(),"events"=>array({e}),"pd"=>array(),"certs"=>array()));'
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
    + user(1, 'Samantha', 'Zquill', 'boxer', 'Senior', '2025-08-31', 'cl1@example.ca') + user(2, 'Robin', 'Zqember', 'boxer', 'Senior', '2027-08-31', 'cl2@example.ca')
    + user(3, 'Robin', 'Zqother', 'coach', 'Coach', '2027-08-31', 'cl3@example.ca', '555') + user(4, 'Nadia', 'Zqtrackie', 'coach', 'Coach', '2027-08-31', 'cl4@example.ca', '7780004')
    + locker('7780001', 'Sam', 'Zqwill', 2) + locker('7780002', 'Robin', 'Zqember') + locker('7780004', 'Nadia', 'Zqtrackie'))
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(1000)
    open_section(p, 'Coach Programs')
    sec = p.locator('section', has=p.get_by_role('heading', name='Course Completion Emails')); sec.wait_for()
    row = lambda t: sec.locator('tbody tr', has_text=t)
    sam = row('Sam Zqwill')
    check(sam.count() == 2 and 'No registered participant found' in sam.first.inner_text() and sam.first.get_by_role('button', name='Send', exact=True).is_disabled(), 'a coach who isn’t found says so and can’t be emailed')
    n = row('Nadia').inner_text()
    check('Registered Participant (NCCP #)' in n and row('Nadia').get_by_role('button', name='Change').count() == 0, 'found by the NCCP # in Trackie: nothing to link')
    check('matched by name' in row('Robin').inner_text() and row('Robin').get_by_role('button', name='Change').count() == 1, 'a match by name alone can be changed')
    # an email typed and emptied again must not hide the one that comes with the link
    box = sam.first.locator('input[type=email]'); box.fill('x'); box.fill(''); box.blur()
    sam.first.get_by_role('button', name='Find participant').click()
    dlg = p.get_by_role('dialog').last; find = dlg.get_by_label(re.compile('Find the registered participant'))
    find.fill('nobody-by-this-name'); check('isn’t here until they renew' in dlg.inner_text(), 'nobody found: says why someone may be missing')
    find.fill('zquill'); p.wait_for_timeout(300)
    opt = dlg.locator('label:has(input[type=radio])')
    t = opt.first.get_by_test_id('match-membership').inner_text()
    check(opt.count() == 1 and 'Senior' in t and 'not renewed, expired Aug 31, 2025' in t, 'a boxer who hasn’t renewed is found, with what they are registered as: ' + t)
    p.screenshot(path=os.path.join(HERE, 'screenshots', 'course_link_window.png'))
    opt.first.click(); dlg.get_by_role('button', name='Match to Samantha Zquill').click(); p.wait_for_timeout(2500)
    check(get('s_users', 'u-cl1').get('nccpLinked') == '7780001', 'the link is saved on the participant')
    vals = [sam.nth(i).locator('input[type=email]').input_value() for i in range(2)]
    check(vals == ['cl1@example.ca'] * 2 and 'linked by hand' in sam.first.inner_text() and 'Samantha Zquill' in sam.first.inner_text(), f'both of their courses get the email {vals}')
    check(sam.first.get_by_role('button', name='Send', exact=True).is_enabled(), 'and can be sent')
    p.screenshot(path=os.path.join(HERE, 'screenshots', 'course_link_list.png'))
    sam.first.get_by_role('button', name='Send', exact=True).click(); p.get_by_role('dialog').last.get_by_role('button', name='Send now').click(); p.wait_for_timeout(2500)
    mail = json.loads(php('echo "@@".wp_json_encode(array_values(BCP_Store::all("s_outbox")));').split('@@')[1])
    m = [x for x in mail if x.get('kind') == 'coach_course']
    check(len(m) == 1 and m[0]['to'] == 'cl1@example.ca' and m[0]['userId'] == 'u-cl1', 'the email goes to the linked participant')
    sam.first.get_by_role('button', name='Unlink').click(); p.wait_for_timeout(2500)
    check('nccpLinked' not in get('s_users', 'u-cl1') and 'No registered participant found' in sam.first.inner_text(), 'Unlink undoes it')
    # changing a name match to someone who has another NCCP # in Trackie
    row('Robin').get_by_role('button', name='Change').click(); dlg = p.get_by_role('dialog').last
    dlg.get_by_label(re.compile('Find the registered participant')).fill('zqother'); p.wait_for_timeout(300)
    dlg.locator('label:has(input[type=radio])', has_text='Zqother').click()
    check('has NCCP # 555 in Trackie' in dlg.inner_text(), 'another NCCP # in Trackie is pointed out first')
    dlg.get_by_role('button', name='Match to Robin Zqother').click(); p.wait_for_timeout(2500)
    check(row('Robin').locator('input[type=email]').input_value() == 'cl3@example.ca', 'the changed participant’s email is used')
    p.reload(); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(1000); open_section(p, 'Coach Programs'); sec.wait_for()
    check(row('Robin').locator('input[type=email]').input_value() == 'cl3@example.ca', 'still linked after signing back in')
    p.set_viewport_size({'width': 390, 'height': 844}); p.wait_for_timeout(500)
    row('Sam Zqwill').first.scroll_into_view_if_needed(); p.screenshot(path=os.path.join(HERE, 'screenshots', 'course_link_phone.png'))
    check(p.evaluate('document.documentElement.scrollWidth') <= 390, 'no sideways scrolling on a phone')
    check(not errs, 'no page errors ' + '; '.join(errs[:3])); b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
