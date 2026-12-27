"""My card, and a participant's card in the directory: the "Card printer (PDF)" button is for NSO Administrators only; everyone keeps Save image and Print."""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
subprocess.run(['php', WPCLI, 'BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins(); global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'bcp_login_%\' OR option_name LIKE \'_transient_bcp_login%\'");'], check=True)
seed = json.load(open(os.path.join(HERE, '..', 'plugin', 'boxing-canada-portal', 'data', 'demo-seed.json')))
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
with sync_playwright() as pw:
    b = pw.chromium.launch(); errors = []
    for role in ['nsoadmin', 'ptso', 'coach', 'boxer']:
        who = next(u for u in seed['users'] if u['role'] == role and u.get('status') == 'approved' and u.get('email'))
        ctx = b.new_context(viewport={'width': 1400, 'height': 1000}, accept_downloads=True)
        r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who['email'], 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}); assert r.ok, r.text()
        p = ctx.new_page(); p.on('pageerror', lambda e: errors.append(str(e)))
        p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', state='attached', timeout=20000); p.wait_for_timeout(1000)
        if p.get_by_role('button', name='Later').count(): p.get_by_role('button', name='Later').first.click()
        p.get_by_role('button', name='My card').click()
        dlg = p.get_by_role('dialog', name='My participant card')
        dlg.get_by_role('button', name='Save image').wait_for(timeout=15000)
        check(dlg.get_by_role('button', name='Print', exact=True).count() == 1, role + ': Save image and Print show')
        btn = dlg.get_by_role('button', name='Card printer (PDF)')
        if role == 'nsoadmin':
            check(btn.is_visible(), role + ': Card printer (PDF) shows')
            with p.expect_download(timeout=60000) as dl: btn.click()
            check(dl.value.suggested_filename.endswith('.pdf'), role + ': the PDF downloads')
        else:
            check(btn.count() == 0, role + ': no Card printer (PDF)')
        if role in ('nsoadmin', 'ptso'):
            dlg.get_by_role('button', name='Close').last.click()
            open_section(p, 'Registered Participants', exact=True); p.wait_for_timeout(800)
            boxer = next(u for u in seed['users'] if u['role'] == 'boxer' and u.get('status') == 'approved' and u['province'] == who['province']) if role == 'ptso' else next(u for u in seed['users'] if u['role'] == 'boxer' and u.get('status') == 'approved')
            p.get_by_placeholder('Search name, ID, email, club or NCCP #').fill(boxer['membershipId']); p.wait_for_timeout(500)
            p.locator('tr').get_by_role('button', name='Card', exact=True).first.click(timeout=8000)
            dlg = p.get_by_role('dialog').last
            if dlg.get_by_role('button', name='Issue a card').count(): dlg.get_by_role('button', name='Issue a card').click()
            dlg.get_by_role('button', name='Save image').wait_for(timeout=15000)
            check(dlg.get_by_role('button', name='Print on paper').count() == 1, role + ' directory: Save image and Print on paper show')
            check(dlg.get_by_role('button', name='Card printer (PDF)').count() == (role == 'nsoadmin'), role + ' directory: Card printer (PDF) ' + ('shows' if role == 'nsoadmin' else 'is hidden'))
        ctx.close()
    check(not errors, 'no page errors: ' + '; '.join(errors[:3]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
