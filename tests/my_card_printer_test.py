"""Only NSO Administrators can print participant cards: My card, a card in the directory, and Manage cards. Everyone keeps Save image."""
import json, os, re, subprocess, sys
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
        check(dlg.get_by_role('button', name='Print', exact=True).count() == (role == 'nsoadmin'), role + ': Print ' + ('shows' if role == 'nsoadmin' else 'is hidden, Save image shows'))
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
            check(dlg.get_by_role('button', name='Print on paper').count() == (role == 'nsoadmin'), role + ' directory: Print on paper ' + ('shows' if role == 'nsoadmin' else 'is hidden, Save image shows'))
            check(dlg.get_by_role('button', name='Card printer (PDF)').count() == (role == 'nsoadmin'), role + ' directory: Card printer (PDF) ' + ('shows' if role == 'nsoadmin' else 'is hidden'))
            dlg.get_by_role('button', name='Close').last.click()
            p.get_by_role('button', name='Manage cards').click(); p.wait_for_timeout(500)
            sec = p.locator('section', has=p.get_by_label('Search registered participants for cards')).last
            p.get_by_label('Search registered participants for cards').fill(boxer['membershipId']); p.wait_for_timeout(400)
            nso = role == 'nsoadmin'
            check(sec.get_by_text('Print layout').count() == nso and sec.get_by_role('button', name='Download card links (CSV)').count() == nso and sec.get_by_role('button', name=re.compile(r'^(PDF$|Print|Download PDF)')).count() > 0 if nso else sec.get_by_text('Print layout').count() + sec.get_by_role('button', name=re.compile(r'^(PDF$|Print|Download)')).count() == 0, role + ' Manage cards: printing ' + ('shows' if nso else 'is hidden'))
            check(sec.get_by_role('button', name='Replace').count() > 0, role + ' Manage cards: Replace shows')
        ctx.close()
    check(not errors, 'no page errors: ' + '; '.join(errors[:3]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
