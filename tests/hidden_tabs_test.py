"""Sections not open yet are hidden from everyone except NSO Administrators."""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); update_option("bcp_hidden_tabs", array("EVENTS","SANCTIONS","SAFESPORT","DOCS"), false); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def open_as(b, login):
    ctx = b.new_context(viewport={'width': 1366, 'height': 800})
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': login, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(800)
    return ctx, p, errs
def tabs(p): return [t.strip() for t in p.locator('nav[aria-label="Sections"] button').all_inner_texts()]
allerrs = []
try:
    with sync_playwright() as pw:
        b = pw.chromium.launch()
        ctx, p, e = open_as(b, 'claire.vance@example.ca'); allerrs += e; t = tabs(p); print('PTSO', t)
        check(not any(x in t for x in ['PTSO Sanction Approvals', 'Competition Events', 'Safe Sport', 'Document Library']), 'a PTSO Administrator doesn’t see Sanction Approvals, Competition Events, Safe Sport or the Document Library')
        check(p.locator('main').inner_text().strip() != '' and 'Members' in t, 'and opens on a section that is still there')
        ctx.close()
        ctx, p, e = open_as(b, 'marc.belanger@example.ca'); allerrs += e; t = tabs(p); print('coach', t)
        check(not any(x in t for x in ['Competition Events', 'Event Sanction Requests', 'Safe Sport', 'Documents']), 'a coach doesn’t see them either')
        check('Sanctioned Events & Pending Sanctions' not in p.locator('main').inner_text(), 'nor the sanctions box on the coach dashboard')
        ctx.close()
        ctx, p, e = open_as(b, 'grace.okafor@example.ca'); allerrs += e; t = tabs(p); print('official', t)
        check('Assigned Events & Bouts' not in t and len(t) > 0, 'an official doesn’t see Assigned Events & Bouts, and has a page to land on')
        ctx.close()
        ctx, p, e = open_as(b, 'philippe.stlaurent@example.ca'); allerrs += e; t = tabs(p); print('NSO', t)
        check(all(any(y.startswith(x) for y in t) for x in ['Competition Events', 'Sanction Approvals', 'Safe Sport', 'Document Library']), 'NSO Administrators still see everything')
        p.locator('nav[aria-label="Sections"]').get_by_role('button', name='NSO Uploads').click(); p.wait_for_timeout(500)
        p.get_by_role('tablist', name='Sections').get_by_role('tab', name='Hidden sections').click(); p.wait_for_timeout(400)
        sec = p.locator('section', has_text='Sections not open yet').first
        check(sec.get_by_text('Hidden', exact=True).count() == 4, 'the Hidden sections page shows the four hidden sections')
        sec.locator('label', has_text='Safe Sport').locator('input').uncheck(); sec.get_by_role('button', name='Save').click(); p.wait_for_timeout(1200)
        check(php('echo json_encode(BCP_REST::hidden_tabs());').strip() == '["EVENTS","SANCTIONS","DOCS"]', 'opening Safe Sport is saved')
        ctx.close()
        ctx, p, e = open_as(b, 'marc.belanger@example.ca'); t = tabs(p)
        check('Safe Sport' in t and 'Competition Events' not in t, 'and coaches see Safe Sport again, the rest stays hidden')
        r = ctx.request.post(BASE + '/wp-json/bcp/v1/settings/hidden-tabs', data=json.dumps({'tabs': []}), headers={'Content-Type': 'application/json', 'X-WP-Nonce': p.evaluate('BCP_WP.nonce')})
        check(r.status == 403, 'only NSO Administrators can change it')
        ctx.close()
        check(not allerrs, 'no page errors ' + '; '.join(allerrs[:2]))
        b.close()
finally:
    php('update_option("bcp_hidden_tabs", array(), false);')  # other tests use every section
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
