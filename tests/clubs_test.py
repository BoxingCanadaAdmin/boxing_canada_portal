"""Clubs: a directory everyone can browse; PTSOs edit their province's clubs, Boxing Canada edits all (fictional clubs)."""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); delete_option("bcp_tab_access"); delete_option("bcp_hidden_tabs"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
    ' foreach(array("u-b1","u-b2") as $i){ $u=BCP_Store::get("s_users",$i); if($u){ $u["club"]="Riverside Boxing Club"; $u["province"]="ON"; BCP_Store::put("s_users",$i,$u);} }')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def clubs(): return json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_clubs")));'))
def login(b, who):
    ctx = b.new_context(viewport={'width': 1366, 'height': 950})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(800)
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='Clubs', exact=True).click(); p.wait_for_timeout(500)
    return ctx, p, errs
with sync_playwright() as pw:
    b = pw.chromium.launch(); allerr = []
    ctx, p, e = login(b, 'claire.vance@example.ca'); allerr += e   # PTSO Ontario
    check('No clubs yet' in p.inner_text('main'), 'the list starts empty')
    check('Riverside Boxing Club' in p.inner_text('main') and '2 registered participants' in p.inner_text('main'), 'clubs members name but that aren’t listed are suggested')
    p.get_by_role('button', name='Add a club').click(); dlg = p.locator('[role=dialog]').last
    check(dlg.get_by_label(re.compile('^Province or territory')).is_disabled() and dlg.get_by_label(re.compile('^Province or territory')).input_value() == 'ON', 'a PTSO adds clubs in their own province')
    dlg.get_by_label(re.compile('^Club name')).fill('Lakeshore Boxing Academy'); dlg.get_by_label('City or town').fill('Kingston')
    dlg.get_by_label('Email').fill('hello@lakeshore.example'); dlg.get_by_label('Website').fill('lakeshore.example')
    for k in ['Children', 'Teens', 'Competition', 'Para boxing']: dlg.get_by_label(k, exact=True).check()
    dlg.get_by_label('Notes').fill('Classes in English and French.')
    dlg.get_by_role('button', name='Add club').click(); p.wait_for_timeout(1500)
    c = clubs()
    check(len(c) == 1 and c[0]['name'] == 'Lakeshore Boxing Academy' and c[0]['province'] == 'ON' and set(c[0]['programs']) == {'children', 'teens', 'competition', 'para'}, 'the club is saved with its programs')
    p.locator('li', has_text='Riverside Boxing Club').get_by_role('button', name='Add', exact=True).click(); dlg = p.locator('[role=dialog]').last
    check(dlg.get_by_label(re.compile('^Club name')).input_value() == 'Riverside Boxing Club', 'a suggested club opens with its name filled in')
    dlg.get_by_label('Adults', exact=True).check(); dlg.get_by_role('button', name='Add club').click(); p.wait_for_timeout(1200)
    check(len(clubs()) == 2 and p.locator('li', has_text='Riverside Boxing Club').count() == 0, 'adding it takes it off the suggestions')
    p.get_by_role('button', name='Add a club').click(); dlg = p.locator('[role=dialog]').last
    dlg.get_by_label(re.compile('^Club name')).fill('Riverside Boxing'); dlg.get_by_role('button', name='Add club').click(); p.wait_for_timeout(400)
    check('already listed' in dlg.inner_text(), 'the same club can’t be listed twice in a province'); dlg.get_by_role('button', name='Cancel').click()
    nonce = p.evaluate('BCP_WP.nonce')
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/write', data=json.dumps({'ops': [{'c': 's_clubs', 'id': 'club-x', 'data': {'id': 'club-x', 'name': 'Elsewhere BC', 'province': 'BC', 'programs': []}}]}), headers={'Content-Type': 'application/json', 'X-WP-Nonce': nonce})
    print(r.status, r.text()[:200]); check(not any(x['id'] == 'club-x' for x in clubs()), 'a PTSO can’t add a club in another province (server refuses)')
    ctx.close()
    ctx, p, e = login(b, 'philippe.stlaurent@example.ca'); allerr += e   # NSO
    p.get_by_role('button', name='Add a club').click(); dlg = p.locator('[role=dialog]').last
    dlg.get_by_label(re.compile('^Club name')).fill('Club de boxe Rive-Sud'); dlg.get_by_label(re.compile('^Province or territory')).select_option('QC'); dlg.get_by_label('Women only', exact=True).check()
    dlg.get_by_role('button', name='Add club').click(); p.wait_for_timeout(1200)
    check(len(clubs()) == 3, 'Boxing Canada adds clubs in any province')
    check(p.get_by_role('button', name=re.compile('^Edit ')).count() == 3, 'and can edit every club')
    ctx.close()
    ctx, p, e = login(b, 'claire.vance@example.ca'); allerr += e
    check(p.get_by_role('button', name='Edit Club de boxe Rive-Sud').count() == 0 and p.get_by_role('button', name='Edit Lakeshore Boxing Academy').count() == 1 and 'Club de boxe Rive-Sud' not in p.inner_text('main'), 'a PTSO sees their province by default and can’t edit other provinces')
    p.get_by_role('button', name='All', exact=True).click(); p.wait_for_timeout(300)
    check('Club de boxe Rive-Sud' in p.inner_text('main') and p.get_by_role('button', name='Edit Club de boxe Rive-Sud').count() == 0, 'they can browse other provinces without editing them')
    p.get_by_role('button', name='Edit Lakeshore Boxing Academy').click(); dlg = p.locator('[role=dialog]').last
    dlg.get_by_role('button', name='Remove club').click(); dlg.get_by_role('button', name='Remove', exact=True).click(); p.wait_for_timeout(1200)
    check(len(clubs()) == 2, 'a club is removed only after confirming')
    ctx.close()
    ctx, p, e = login(b, 'marc.belanger@example.ca'); allerr += e   # coach
    t = p.inner_text('main')
    check('Riverside Boxing Club' in t and p.get_by_role('button', name='Add a club').count() == 0 and p.get_by_role('button', name=re.compile('^Edit ')).count() == 0, 'members see the list but can’t change it')
    p.get_by_role('button', name='All', exact=True).click(); p.get_by_role('group', name='Programs offered').get_by_role('button', name='Women only').click(); p.wait_for_timeout(300)
    t = p.inner_text('main')
    check('Club de boxe Rive-Sud' in t and 'Riverside Boxing Club' not in t, 'filtering by program works')
    ctx.close()
    check(not allerr, 'no page errors ' + '; '.join(allerr[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
