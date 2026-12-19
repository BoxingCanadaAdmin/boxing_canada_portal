"""Course completion emails after a Locker Events import: list, edit text, preview, send, log."""
import json, os, subprocess, sys, tempfile, datetime
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__))
WPCLI = os.path.join(HERE, 'wpcli.php')
BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'
os.makedirs(SHOTS, exist_ok=True)
subprocess.run(['php', WPCLI, 'BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins(); delete_option("bcp_mail_log");'], check=True)
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def store(c):
    out = subprocess.run(['php', WPCLI, f'echo wp_json_encode(array_values(BCP_Store::all("{c}")));'], capture_output=True, text=True).stdout
    return json.loads(out[out.index('['):])
def maillog():
    out = subprocess.run(['php', WPCLI, 'echo wp_json_encode(get_option("bcp_mail_log", array()));'], capture_output=True, text=True).stdout
    return json.loads(out[out.index('['):])

# A fictional Locker "Events - Detail" report. The demo site's reference date is 2026-10-24.
head = ['Sport','Context','Eventid','Event','Event Date','Event Municipality','Event Region','Event Postal Code','Nccp#','First Name','Last Name','Gender','Municipality','Region','Postal Code','Age Attended','Gender Identity','Gender Detail']
rows = [
  ['Boxing','Inst-Beg','9000001','Boxing Instruction - Beginners Module','2026-10-10','','AB','','6702215','Tyler','Okafor','M','','AB','','','',''],
  ['Boxing','Comp-Int','9000002','Module Compétition - Introduction, Boxe','2026-10-05','','QC','','7770001','Julie','Tremblay','F','','QC','','','',''],
  ['Boxing','Inst-Beg','9000003','Instruction Beginners Evaluation','2026-10-12','','ON','','7770002','Sam','Evaluated','M','','ON','','','',''],
  ['Boxing','Inst-Beg','9000004','Boxing Instruction - Beginners Module','2025-01-10','','ON','','7770003','Old','Course','M','','ON','','','',''],
]
csv = os.path.join(tempfile.mkdtemp(), 'Events_-_Detail_test.csv')
with open(csv, 'w', encoding='utf-8') as f:
    f.write('﻿' + '\n'.join(','.join('"%s"' % v for v in r) for r in [head] + rows) + '\n')

with sync_playwright() as pw:
    b = pw.chromium.launch()
    ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    errors = []
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page()
    p.on('pageerror', lambda e: errors.append(str(e)))
    p.goto(BASE + '/portal/?subtabs=off')
    p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000)
    p.wait_for_timeout(1200)
    p.locator('nav[aria-label="Sections"] button', has_text='NSO Uploads').first.click()
    p.wait_for_timeout(800)
    p.locator('label', has_text='Upload Locker reports').locator('input[type=file]').set_input_files(csv)
    p.wait_for_selector('text=Send congratulations emails?', timeout=10000)
    t0 = p.locator('[role="dialog"]').last.inner_text()
    check('2 coaches completed' in t0 and '(2 new in this upload)' in t0, 'the import result offers the congratulations emails: ' + t0[-260:].replace('\n', ' '))
    p.locator('[role="dialog"]').last.get_by_role('button', name='Not now').click(); p.wait_for_timeout(400)
    # importing again (nothing new) still offers the ones not emailed yet
    p.locator('label', has_text='Upload Locker reports').locator('input[type=file]').set_input_files(csv)
    p.wait_for_selector('text=Send congratulations emails?', timeout=10000)
    t1 = p.locator('[role="dialog"]').last.inner_text()
    check('2 coaches completed' in t1 and 'new in this upload' not in t1, 'a later import still offers the coaches not emailed yet')
    p.locator('[role="dialog"]').last.get_by_role('button', name='Choose who gets the email').click(); p.wait_for_timeout(500)
    dlg = p.locator('[role="dialog"]').last
    txt = dlg.inner_text()
    check('Tyler Okafor' in txt and 'Julie Tremblay' in txt, 'new IB and CI completions listed')
    check('Sam Evaluated' not in txt, 'evaluations are not courses')
    check('Old Course' not in txt, 'old courses outside the window')
    check('Registered Participant (NCCP #)' in txt, 'member email found by NCCP #')
    check('No email on file' in txt, 'coach without email flagged')
    # Julie: French course -> French by default
    julie_lang = dlg.locator('tr', has_text='Julie Tremblay').locator('select').input_value()
    check(julie_lang == 'fr', f'French course defaults to French ({julie_lang})')
    dlg.locator('tr', has_text='Julie Tremblay').locator('input[type=email]').fill('julie.t@example.ca')
    dlg.locator('tr', has_text='Julie Tremblay').locator('input[type=email]').blur()
    p.wait_for_timeout(500)
    # preview
    dlg.locator('tr', has_text='Julie Tremblay').get_by_role('button', name='Preview').click()
    pv = p.locator('[role="dialog"]').last
    pvt = pv.inner_text()
    check('Bonjour Julie' in pvt and 'Compétition-Introduction' in pvt and 'Sondage' in pvt, 'French CI preview')
    check(pv.locator('a', has_text='Option d’évaluation à distance').count() == 1, 'links rendered')
    check(pv.locator('ul li').count() >= 8, 'lists rendered')
    p.screenshot(path=SHOTS + 'course_email_preview.png')
    pv.get_by_role('button', name='Close', exact=True).last.click()
    # select both and send
    dlg.locator('input[aria-label="Select all"]').check()
    dlg.get_by_role('button', name='Send 2 emails').click()
    p.locator('[role="dialog"]').last.get_by_role('button', name='Send now').click()
    p.wait_for_timeout(3000)
    out = [m for m in store('s_outbox') if m.get('kind') == 'coach_course']
    check(len(out) == 2, f'2 course emails queued ({len(out)})')
    log = [l for l in maillog() if 'coach' in l.get('subject', '').lower()]
    to = sorted(l['to'] for l in log)
    check(any('julie.t@example.ca' in t for t in to) and len(log) == 2, f'both emails reached the mail step: {to}')
    j = next((m for m in out if m['to'] == 'julie.t@example.ca'), {})
    check(j.get('subject') == 'Félicitations, coach!' and '<ul' in j.get('html', '') and j.get('replyTo') == 'coach@boxingcanada.org', 'French email with HTML and reply-to')
    recs = {r['no']: r for r in store('s_nccp')}
    check('9000002' in (recs['7770001'].get('courseMail') or {}) and recs['7770001'].get('email') == 'julie.t@example.ca', 'sent logged on the Locker record, email remembered')
    p.wait_for_timeout(300)
    check('No course completions waiting' in dlg.inner_text(), 'list empty after sending')
    dlg.get_by_role('button', name='Done').click()
    p.wait_for_timeout(500)
    p.locator('label', has_text='Upload Locker reports').locator('input[type=file]').set_input_files(csv)
    p.wait_for_selector('text=Imported from The Locker', timeout=10000); p.wait_for_timeout(500)
    check('Send congratulations emails?' not in p.locator('[role="dialog"]').last.inner_text(), 'once emailed, a later import doesn’t offer them again')
    p.locator('[role="dialog"]').last.get_by_role('button', name='Done').click(); p.wait_for_timeout(300)

    # edit the text, then the change shows in preview
    check(p.locator('section', has=p.get_by_role('heading', name='Course Completion Emails')).count() == 0, 'not on NSO Uploads any more')
    p.locator('nav[aria-label="Sections"] button', has_text='Coach Programs').first.click(); p.wait_for_timeout(800)
    sec = p.locator('section', has=p.get_by_role('heading', name='Course Completion Emails'))
    check(sec.count() == 1, 'Course Completion Emails is on the Coach Programs tab')
    sec.get_by_role('button', name='Edit email text').click()
    tm = p.locator('[role="dialog"]').last
    body = tm.locator('textarea')
    body.fill('Hi {coachFirst},\n\nThanks for taking {courseName}!\n\n- one\n  - sub\n- two')
    p.wait_for_timeout(1500)
    prev = tm.inner_text()
    check('Thanks for taking Instruction Beginner!' in prev, 'edited text shows in preview with fill-ins')
    p.screenshot(path=SHOTS + 'course_email_templates.png')
    tm.get_by_role('button', name='Send me a test').click()
    p.wait_for_timeout(2500)
    tests = [m for m in store('s_outbox') if m.get('kind') == 'coach_course' and m['subject'].startswith('[TEST]')]
    check(tests and tests[0]['to'] == 'philippe.stlaurent@example.ca' and 'Thanks for taking' in tests[0]['body'], 'test email to myself with new text')
    tm.get_by_role('button', name='Go back to the original text').click()
    p.wait_for_timeout(1200)
    check('Congratulations on successfully completing' in tm.inner_text(), 'reset to original text')
    tm.get_by_role('button', name='Done').click()
    progs = store('s_programs')
    p.close()

    # a PTSO can't send these
    ctx.clear_cookies()
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'claire.vance@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000)
    n0 = len(maillog())
    p.evaluate("""fetch(window.BCP_WP.rest+'write',{method:'POST',headers:{'X-WP-Nonce':window.BCP_WP.nonce,'Content-Type':'application/json'},body:JSON.stringify({ops:[{c:'s_outbox',id:'mail-x1',data:{id:'mail-x1',kind:'coach_course',to:'victim@example.com',subject:'hi',body:'spam',_nso:1}}]})}).then(r=>r.json())""")
    p.wait_for_timeout(500)
    check(len(maillog()) == n0, 'PTSO cannot send course emails to outside addresses')
    p.close()
    check(not errors, 'no page errors: ' + '; '.join(errors[:3]))
    b.close()
print('FAILED' if fails else 'ALL PASSED')
sys.exit(1 if fails else 0)
