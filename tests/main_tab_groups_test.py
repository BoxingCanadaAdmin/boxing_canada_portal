"""Administrators' main tabs come in five groups (Overview, Participants, Competition, Programs, Resources); everyone else keeps one main tab per section."""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); update_option("bcp_hidden_tabs", array(), false); delete_option("bcp_tab_access"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def open_as(b, login, vp=(1366, 800)):
    ctx = b.new_context(viewport={'width': vp[0], 'height': vp[1]})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': login, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', state='attached', timeout=20000); p.wait_for_timeout(1000)
    return ctx, p, errs
clean = lambda xs: [re.sub(r'\d+$', '', x.strip()).strip() for x in xs]
def main_tabs(p): return clean(p.locator('nav[aria-label="Sections"] > div').first.locator('button').all_inner_texts())
def group_row(p): return clean(p.locator('[data-testid="group-sections"] button').all_inner_texts())
def main(p, name): p.locator('nav[aria-label="Sections"] > div').first.get_by_role('button', name=re.compile('^' + re.escape(name))).click(); p.wait_for_timeout(500)
def sec(p, name): p.locator('[data-testid="group-sections"]').get_by_role('button', name=re.compile('^' + re.escape(name))).click(); p.wait_for_timeout(500)
allerrs = []
with sync_playwright() as pw:
    b = pw.chromium.launch()
    ctx, p, e = open_as(b, 'philippe.stlaurent@example.ca'); allerrs += e
    t = main_tabs(p); print('NSO', t)
    check(t[:5] == ['National Overview', 'Participants', 'Competition', 'Programs', 'Resources'] and len(t) == 5, 'an NSO Administrator has five main tabs, the first keeping its own name')
    check(group_row(p) == [], 'National Overview has no row of sections under it')
    main(p, 'Resources'); r = group_row(p); print('Resources', r)
    check([x for x in r if x not in ('Hall of Fame', 'National champions')] == ['Safe Sport', 'Document Library', 'Clubs', 'Boxing Canada & PTSOs'], 'Resources holds Safe Sport, Document Library, Clubs and Boxing Canada & PTSOs')
    p.screenshot(path='/tmp/shots/nso-resources.png')
    main(p, 'Participants'); r = group_row(p); print('Participants', r)
    check(r == ['Registered Participants', 'Approvals', 'Screening'], 'Participants holds Registered Participants, Approvals and Screening')
    check(p.get_by_role('tablist', name='Sections').count() == 1, 'the section still has its own sub-tabs under the row')
    p.screenshot(path='/tmp/shots/nso-participants.png')
    main(p, 'Competition'); r = group_row(p); print('Competition', r)
    check(r == ['Competition Events', 'Bout Finder', 'Sanction Approvals', 'International Travel Passes', 'Calendar'], 'Competition holds Events, Bout Finder, Sanction Approvals, Travel Passes and Calendar')
    main(p, 'Programs'); r = group_row(p); print('Programs', r)
    check(r[:4] == ['Coach Programs', 'Officials Programs', 'Safe Sport Programs', 'NSO Uploads'], 'Programs holds Coach, Officials and Safe Sport Programs and NSO Uploads')
    sec(p, 'NSO Uploads'); main(p, 'Resources'); sec(p, 'Clubs'); main(p, 'Programs')
    check(p.locator('[data-testid="group-sections"] button[aria-current="page"]').inner_text().startswith('NSO Uploads'), 'a main tab opens on the section last used in it')
    main(p, 'Resources')
    check(p.locator('[data-testid="group-sections"] button[aria-current="page"]').inner_text().startswith('Clubs'), 'and Resources reopens on Clubs')
    ctx.close()
    ctx, p, e = open_as(b, 'claire.vance@example.ca'); allerrs += e
    t = main_tabs(p); print('PTSO', t)
    check(t == ['Provincial Overview', 'Participants', 'Competition', 'Programs', 'Resources'], 'a PTSO Administrator has the same five main tabs')
    check(group_row(p)[:2] == ['PTSO Sanction Approvals', 'International Travel Passes'] or 'PTSO Sanction Approvals' in group_row(p), 'and still opens on Sanction Approvals, inside Competition')
    main(p, 'Programs'); check(group_row(p) == ['Coach Programs', 'Officials Programs', 'Club Audits'], 'PTSO Programs holds Coach Programs, Officials Programs and Club Audits only')
    ctx.close()
    ctx, p, e = open_as(b, 'marc.belanger@example.ca'); allerrs += e
    t = main_tabs(p); print('coach', t)
    check('My Boxers' in t and 'Resources' not in t and group_row(p) == [], 'a coach keeps one main tab per section')
    ctx.close()
    ctx, p, e = open_as(b, 'philippe.stlaurent@example.ca', (390, 844)); allerrs += e
    menu = p.get_by_role('button', name=re.compile('National Overview')).first; menu.click(); p.wait_for_timeout(300)
    items = clean(p.get_by_role('menuitem').all_inner_texts()); print('phone menu', items)
    check([x.replace('✓', '').strip() for x in items] == ['National Overview', 'Participants', 'Competition', 'Programs', 'Resources'], 'on a phone the menu lists the five main tabs')
    p.get_by_role('menuitem', name=re.compile('Resources')).click(); p.wait_for_timeout(500)
    check(p.locator('[data-testid="group-sections"]').is_visible() and len([x for x in group_row(p) if x not in ('Hall of Fame', 'National champions')]) == 4,  # Hall of Fame and National champions: only with their plugin
          'and the row of sections shows on a phone too')
    p.screenshot(path='/tmp/shots/phone-resources.png')
    ctx.close()
    check(not allerrs, 'no page errors ' + '; '.join(allerrs[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
