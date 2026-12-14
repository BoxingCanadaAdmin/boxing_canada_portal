"""NSO Uploads: a file picked while the page redraws is still imported, and the page says when it's saved.

Safari keeps its file picker open a while. Before 0.5.79 the upload cards were rebuilt at every redraw (new
data arrives every few seconds), so the input the file was picked in was gone and the file was ignored with
no message. This test keeps the original input, forces redraws, then delivers the file to it.
"""
import json, os, subprocess, tempfile
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__))
WPCLI = os.path.join(HERE, 'wpcli.php')
BASE = 'http://localhost:8080'
subprocess.run(['php', WPCLI, 'BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins();'], check=True)
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
head = ['Sport','Context','Moduleid','Module','Nccp#','First Name','Last Name','Gender','Municipality','Region','Postal Code','Last Achieved','Gender Identity','Gender Detail']
rows = [['Multi-sport','General','213','Teaching and Learning','6702215','Tyler','Okafor','M','Edmonton' + ' ' * 92,'AB','T5R5X3','2026-12-09','M','']]
csv = os.path.join(tempfile.mkdtemp(), 'Multi-Sport - Detail 2026-12-14.csv')
with open(csv, 'w', encoding='utf-8', newline='') as f:
    f.write('﻿' + '\r\n'.join(','.join('"%s"' % v for v in r) + ',' for r in [head] + rows) + '\r\n')

with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errors = []
    p.on('pageerror', lambda e: errors.append(str(e)))
    p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(1000)
    p.locator('nav[aria-label="Sections"] button', has_text='NSO Uploads').first.click(); p.wait_for_timeout(800)
    inp = p.locator('label', has_text='Upload Locker reports').locator('input[type=file]')
    old = inp.element_handle()
    # redraws while the picker would be open: open and close the notification bell, and wait for a poll
    p.evaluate('() => { window.__orig = document.querySelector("label input[type=file]"); }')
    for _ in range(3):
        p.locator('button', has_text='🔔').first.click(); p.wait_for_timeout(300); p.keyboard.press('Escape'); p.wait_for_timeout(300)
    p.wait_for_timeout(6000)
    same = p.evaluate('() => window.__orig === document.querySelector("label input[type=file]")')
    check(same, 'the upload button is not rebuilt when the page redraws')
    old.set_input_files(csv)
    p.wait_for_selector('text=Imported from The Locker', timeout=15000)
    check(True, 'the file picked in the original input was imported')
    p.wait_for_selector('text=✓ Saved to the portal', timeout=20000)
    check(True, 'the result says when the upload is saved')
    p.wait_for_selector('text=now in Upload history', timeout=10000)
    check(True, 'a “Saved” notice appears')
    p.locator('[role="dialog"]').last.get_by_role('button', name='Done').last.click(); p.wait_for_timeout(500)
    hist = p.locator('table').first.inner_text()
    check('Multi-Sport - Detail 2026-12-14.csv' in hist, 'the file is in Upload history')
    p.reload(); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(1000)
    p.locator('nav[aria-label="Sections"] button', has_text='NSO Uploads').first.click(); p.wait_for_timeout(800)
    check('Multi-Sport - Detail 2026-12-14.csv' in p.locator('table').first.inner_text(), 'still in Upload history after reloading (saved on the server)')
    # a file that isn't a report says so
    bad = os.path.join(tempfile.mkdtemp(), 'notes.csv'); open(bad, 'w').write('a,b\n1,2\n')
    inp.set_input_files(bad); p.wait_for_timeout(800)
    check(p.get_by_text('isn’t a Locker').count() > 0, 'a file that isn’t a report says so')
    check(not errors, 'no page errors: ' + '; '.join(errors))
print('ALL PASSED' if not fails else '%d FAILED' % len(fails))
raise SystemExit(1 if fails else 0)
