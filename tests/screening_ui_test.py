"""Screening Policy in the browser: the sign-in reminder, answering the questions, uploading into a requirement's
box, and an NSO Administrator approving it from the review queue."""
import json, os, subprocess, tempfile
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__))
WPCLI = os.path.join(HERE, 'wpcli.php')
BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots'); os.makedirs(SHOTS, exist_ok=True)
subprocess.run(['php', WPCLI, 'BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins(); global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'_transient%bcp_login%\'");'], check=True)
os.environ['BCP_SCREEN_FX'] = os.path.join(HERE, 'fixtures', 'screening-demo.json')
subprocess.run(['php', WPCLI, 'foreach (json_decode(file_get_contents(getenv("BCP_SCREEN_FX")), true) as $x) { BCP_Store::put("s_screening", $x["id"], $x); }'], check=True)  # a Level 3 coach partway through, and a staff member who hasn't answered yet
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
pdf = os.path.join(tempfile.mkdtemp(), 'epic-full.pdf')
open(pdf, 'wb').write(b'%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n')

def signin(pw, login):
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': login, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); p.errors = []
    p.on('pageerror', lambda e: p.errors.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(1500)
    return b, p

with sync_playwright() as pw:
    # A coach in screening
    b, p = signin(pw, 'marc.belanger@example.ca')
    dlg = p.locator('[role="dialog"]', has_text='Screening: what you still need to do')
    check(dlg.count() == 1, 'the sign-in reminder lists what is outstanding')
    txt = dlg.inner_text() if dlg.count() else ''
    check('Enhanced Police Information Check' in txt and 'Level 3' in txt, 'the reminder names the risk level and the missing E-PIC')
    p.screenshot(path=os.path.join(SHOTS, 'screening-reminder.png'))
    dlg.get_by_role('button', name='Go to My Screening').click(); p.wait_for_timeout(800)
    body = p.locator('main').inner_text()
    check('My Screening' in body and 'Step 2: Send your documents' in body, 'My Screening opens with the requirements')
    check('Only the first page arrived' in body, 'the note on a returned document is shown')
    check('Vulnerable Sector Check' in body and 'Second letter of reference' in body, 'Level 3 asks for a VSC and a second reference')
    check(p.locator('a', has_text='Order an E-PIC').count() == 1, 'the E-PIC has a link to order one')
    p.screenshot(path=os.path.join(SHOTS, 'screening-member.png'), full_page=True)
    card = p.locator('li', has_text='Enhanced Police Information Check (E-PIC)').first
    card.locator('input[type=file]').set_input_files(pdf)
    p.wait_for_selector('text=file sent to Boxing Canada for review', timeout=15000)
    p.wait_for_timeout(2500)
    check('waiting for review' in card.inner_text(), 'the requirement shows it is waiting for review')
    # answers: a committee member with no other duties is Level 1
    p.get_by_role('button', name='Change answers').click(); p.wait_for_timeout(300)
    check(p.get_by_text('Your answers place you at').count() == 1, 'the questions show the level the answers point to')
    p.get_by_role('button', name='Cancel').click()
    p.reload(); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(1500)
    check(p.locator('[role="dialog"]', has_text='Screening: what you still need to do').count() == 0, 'the reminder is not repeated within the same sign-in')
    check(not p.errors, 'no page errors (member): ' + '; '.join(p.errors))
    b.close()

    # The NSO Administrator (also in screening as staff, questions not answered)
    b, p = signin(pw, 'philippe.stlaurent@example.ca')
    dlg = p.locator('[role="dialog"]', has_text='Screening: what you still need to do')
    check(dlg.count() == 1 and 'Answer a few questions' in dlg.inner_text(), 'staff in screening are asked to answer the questions')
    dlg.get_by_role('button', name='Later').click(); p.wait_for_timeout(300)
    p.locator('nav[aria-label="Sections"] button', has_text='Screening').first.click(); p.wait_for_timeout(1000)
    main = p.locator('main').inner_text()
    check('Level 3: High risk' in main and 'Questions not answered yet' in main, 'the overview groups people by risk level')
    p.screenshot(path=os.path.join(SHOTS, 'screening-overview.png'), full_page=True)
    p.get_by_role('tab', name='Review queue').click(); p.wait_for_timeout(500)
    q = p.locator('section#s-review')
    check('Screening Disclosure Form' in q.inner_text() and 'Enhanced Police Information Check' in q.inner_text(), 'the review queue lists what was sent')
    p.screenshot(path=os.path.join(SHOTS, 'screening-queue.png'), full_page=True)
    card = q.locator('li', has_text='Enhanced Police Information Check (E-PIC)').first
    card.get_by_role('button', name='✓ Approve').click(); p.wait_for_timeout(200)
    card.locator('input[type=date]').fill('2026-11-30')
    card.get_by_role('button', name='Approve', exact=True).click(); p.wait_for_timeout(2500)
    check('Enhanced Police Information Check' not in q.inner_text(), 'an approved document leaves the queue')
    p.get_by_role('tab', name='People').click(); p.wait_for_timeout(500)
    p.screenshot(path=os.path.join(SHOTS, 'screening-people.png'), full_page=True)
    p.locator('tr', has_text='Marc Bélanger').first.click(); p.wait_for_timeout(500)
    m = p.locator('[role="dialog"]').last
    check('valid until Nov 30, 2029' in m.inner_text(), 'the E-PIC is valid three years from the date on the check')
    m.locator('select').first.select_option('2'); p.wait_for_timeout(500)
    check('Vulnerable Sector Check' not in m.inner_text(), 'setting Level 2 drops the Level 3 requirements')
    p.screenshot(path=os.path.join(SHOTS, 'screening-person.png'), full_page=True)
    check(not p.errors, 'no page errors (admin): ' + '; '.join(p.errors))
    b.close()
print('ALL PASSED' if not fails else '%d FAILED' % len(fails))
raise SystemExit(1 if fails else 0)
