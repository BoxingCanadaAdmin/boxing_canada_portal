"""Members & Approvals › National Member Directory: a Card button per member shows (and issues) their card."""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__))
WPCLI = os.path.join(HERE, 'wpcli.php')
BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'
subprocess.run(['php', WPCLI, 'BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins();'], check=True)
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000}, accept_downloads=True)
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errors = []; p.on('pageerror', lambda e: errors.append(str(e)))
    p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1000)
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='Registered Participants', exact=True).click(); p.wait_for_timeout(800)
    p.get_by_placeholder('Search name, ID, email, club or NCCP #').fill('Tyler Okafor'); p.wait_for_timeout(500)
    row = p.locator('tr', has_text='Tyler Okafor').first
    row.get_by_role('button', name='Card', exact=True).click()
    dlg = p.locator('[role="dialog"]').last
    check('doesn’t have a card yet' in dlg.inner_text(), 'member without a card can be issued one')
    dlg.get_by_role('button', name='Issue a card').click()
    p.wait_for_selector('[role="dialog"] svg[aria-label^="Boxing Canada participant card"]', timeout=15000)
    check('Tyler Okafor' in dlg.locator('svg').first.get_attribute('aria-label'), 'card shown in the directory')
    p.screenshot(path=SHOTS + 'member_card_button.png')
    with p.expect_download(timeout=60000) as dl:
        dlg.get_by_role('button', name='Card printer (PDF)').click()
    check(dl.value.suggested_filename.endswith('.pdf'), 'card printer PDF from the directory')
    p.wait_for_timeout(1500)
    check('printed' in dlg.inner_text(), 'marked as printed')
    check(not errors, 'no page errors: ' + '; '.join(errors[:3]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
