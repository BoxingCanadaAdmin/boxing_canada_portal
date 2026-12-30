"""Registrations by season on each PTSO's page (from the Membership Report, then Trackie) and on each club (from Trackie; fictional people)."""
import csv, json, os, subprocess, sys, tempfile
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'; os.makedirs(SHOTS, exist_ok=True)
def php(c):
    with tempfile.NamedTemporaryFile('w', suffix='.php', delete=False) as f: f.write('<?php ' + c)
    return subprocess.run(['php', WPCLI, f'require "{f.name}";'], capture_output=True, text=True, check=True).stdout
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
CLUBS = ['Saint John Harbour Boxing', 'Fredericton Test Boxing Club']
def person(i): return ('Pat' + chr(97 + i % 26) + chr(97 + i // 26), 'Season', '1990-%02d-%02d' % (i % 12 + 1, i % 28 + 1))
def members(n, with_club):
    out = {}
    for i in range(n):
        f, l, d = person(i); v = ['Senior  Coach' if i % 10 == 0 else 'Senior', 'NB', 'F' if i % 3 == 0 else 'M', f'NB-X-{i}', '2025-10-01']
        out[f'n:{f.lower()} {l.lower()}|{d}'] = v + ([CLUBS[0].upper() if i < 40 else CLUBS[1]] if with_club else [])
    return out
seasons = {'2025': members(224, True), '2026': members(195, False), '2027': members(30, True)}
club = lambda i, n, p, aka: dict(id=f'club-h{i}', name=n, aka=aka, province=p, city='', address='', postal='', website='', email='', phone='', headCoach='', programs=[], otherPrograms='', notes='')
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); delete_option("bcp_tab_access"); delete_option("bcp_hidden_tabs"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
    " foreach(json_decode('" + json.dumps(seasons) + "', true) as $y=>$m) BCP_Store::put('s_seasons','season-'.$y,array('id'=>'season-'.$y,'year'=>(string)$y,'members'=>$m));"
    " foreach(json_decode('" + json.dumps([club(1, 'Harbour Boxing Saint John', 'NB', [CLUBS[0]]), club(2, CLUBS[1], 'NB', []), club(3, 'Quiet Test Gym', 'NB', [])]) + "', true) as $c) BCP_Store::put('s_clubs',$c['id'],$c);")
# The same season exported again, now that the portal keeps the club.
CSV = os.path.join(tempfile.mkdtemp(), 'nb-2026.csv')
with open(CSV, 'w', newline='') as f:
    w = csv.writer(f); w.writerow(['MEMBER #', 'FIRST NAME', 'LAST NAME', 'DATE OF BIRTH', 'GENDER', 'PTSO', 'MEMBERSHIP TYPE', 'SEASON YEAR', 'NSO EXPIRY', 'CLUB NAME', 'REGISTRATION DATE'])
    for i in range(195): a, b, d = person(i); w.writerow([f'NB-X-{i}', a, b, d, 'M', 'NB', 'Senior', '2026', '2026-08-31', CLUBS[0] if i < 25 else CLUBS[1], '2025-10-01'])
errs = []
def login(b, who, w=1366, h=950):
    ctx = b.new_context(viewport={'width': w, 'height': h})
    if who: ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); p.on('pageerror', lambda e: errs.append(str(e))); p.goto(BASE + '/portal/?subtabs=off')
    if who: p.wait_for_selector('nav[aria-label="Sections"]' if w > 767 else '[data-testid=section-menu]', timeout=30000)
    p.wait_for_timeout(1200); return ctx, p
def menu(p, name): p.locator('[data-testid=section-menu]').click(); p.wait_for_timeout(200); p.locator('[role=menu] [role=menuitem]').filter(has_text=name).first.click(); p.wait_for_timeout(500)
def org(p, code):
    if p.viewport_size['width'] < 1024: p.get_by_label('Organization', exact=True).select_option(code)
    else: p.locator('nav:is([aria-label="Organizations"], [aria-label="Organismes"]) li button', has=p.get_by_text(code, exact=True)).first.click()
    p.wait_for_timeout(500)
cols = lambda p: p.locator('[data-testid="season-columns"] li').evaluate_all('l => l.map(x => x.title)')
hist = lambda p, name: p.locator('article', has=p.get_by_role('heading', name=name, exact=True)).locator('[data-testid="club-history"]')
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx, p = login(b, 'philippe.stlaurent@example.ca')
    open_section(p, 'Boxing Canada & PTSOs'); p.wait_for_timeout(500)
    check(p.locator('[data-testid="season-columns"]').count() == 0, 'Boxing Canada’s own page has no PTSO history')
    org(p, 'NB'); c = cols(p)
    check(c[0] == '2019: 498' and '2025: 224' in c and '2026: 195' in c and len(c) == 9 and c[-1].startswith('2027: '), 'a PTSO’s page shows every season and the one under way ' + str(c))
    p.get_by_role('button', name='Show registrations by category').click(); t = p.locator('table').last.inner_text()
    check('2024' not in t.split('\n')[0] and 'Non-Competitive Sparring' in t and '215' in t, 'categories, without the season that can’t be relied on')
    p.screenshot(path=SHOTS + 'ptso_history.png', full_page=True)
    org(p, 'NS'); p.get_by_role('button', name='Show registrations by category').click(); check('499' in p.locator('table').last.inner_text(), 'Nova Scotia 2026 adds up to the report’s total')
    org(p, 'PE'); check('2025: 0' in cols(p), 'a season without registrations shows as 0')
    org(p, 'NU'); check(p.locator('[data-testid="season-columns"]').count() == 0, 'no history, no empty section')
    open_section(p, 'Clubs', exact=True); p.wait_for_timeout(500)
    x = hist(p, 'Harbour Boxing Saint John').inner_text(); check('2025' in x and '40' in x and '2026' not in x, 'a club counts its other spellings; a season imported without clubs is left out ' + repr(x))
    check('no numbers yet for: 2026.' in p.inner_text('main'), 'and the page says which season to import again')
    open_section(p, 'Registered Participants', exact=True); p.wait_for_timeout(400); p.get_by_role('button', name='Import from Trackie').first.click()
    p.get_by_label('Trackie export file (.csv)').set_input_files(CSV); p.wait_for_timeout(600); p.get_by_role('button', name='Import 195 registered participants').click()
    p.get_by_role('button', name='Done').click(timeout=60000)
    open_section(p, 'Clubs', exact=True); p.wait_for_timeout(500)
    x = hist(p, 'Harbour Boxing Saint John').inner_text().split(); check(x[x.index('2026') + 1] == '25' and '2027 so far 30' in ' '.join(x), 'after importing the season again the club has its number')
    check('no numbers yet for' not in p.inner_text('main') and '0' in hist(p, 'Quiet Test Gym').inner_text().split(), 'nothing left to import; a club nobody named shows 0')
    p.screenshot(path=SHOTS + 'club_history.png', full_page=True)
    p.get_by_role('button', name='Registrations by season: Harbour Boxing Saint John').click(); p.wait_for_timeout(600); d = p.locator('[role=dialog]')
    check('Senior' in d.inner_text() and 'Coach' in d.inner_text() and cols(p)[:2] == ['2025: 40', '2026: 25'], 'a club’s seasons by category'); p.screenshot(path=SHOTS + 'club_history_modal.png'); ctx.close()
    ctx, p = login(b, 'claire.vance@example.ca'); open_section(p, 'Clubs', exact=True); p.wait_for_timeout(500)
    p.get_by_role('button', name='All', exact=True).click(); p.wait_for_timeout(300); check(hist(p, 'Harbour Boxing Saint John').count() == 0, 'a PTSO doesn’t see other provinces’ club numbers')
    open_section(p, 'Boxing Canada & PTSOs'); org(p, 'NB'); check(cols(p)[-1] == '2026: 195', 'nor another PTSO’s season under way'); ctx.close()
    ctx, p = login(b, 'marc.belanger@example.ca', 390, 844); menu(p, 'Boxing Canada & PTSOs'); org(p, 'ON')
    check(cols(p)[0] == '2019: 2,626', 'participants see the PTSO history ' + str(cols(p))); p.get_by_role('button', name='Show registrations by category').click()
    check(p.evaluate('document.documentElement.scrollWidth <= innerWidth'), 'no sideways scrolling on a phone')
    p.locator('[data-testid="season-columns"]').scroll_into_view_if_needed(); p.screenshot(path=SHOTS + 'ptso_history_phone.png', full_page=True)
    menu(p, 'Clubs'); p.get_by_label('Province or territory').first.select_option('NB'); p.wait_for_timeout(300); check(p.locator('article').count() == 3 and p.locator('[data-testid="club-history"]').count() == 0, 'participants don’t see club numbers'); ctx.close()
    ctx, p = login(b, None); p.get_by_role('button', name='FR', exact=True).first.click() if p.get_by_role('button', name='FR', exact=True).count() else p.get_by_role('button', name='Français').first.click()
    p.wait_for_timeout(500); p.get_by_role('button', name='Boxe Canada et OPTS').or_(p.get_by_role('button', name='Boxing Canada & PTSOs')).first.click(); p.wait_for_timeout(500); org(p, 'QC')
    p.get_by_role('button', name='Afficher les inscriptions par catégorie').click(); t = p.inner_text('body')
    check('Inscriptions par saison' in t and 'Pas de chiffres fiables par catégorie pour : 2024.' in t and 'Rapport sur les adhésions' in t and 'Récréatif' in t and '1,657' not in t, 'visitors see it, in French'); p.screenshot(path=SHOTS + 'ptso_history_fr.png', full_page=True); ctx.close()
    check(not errs, 'no page errors ' + '; '.join(errs[:2])); b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
