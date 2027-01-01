"""National Overview > Clubs (every club, most registrations first, week by week) and My Club for the people who run one (fictional people)."""
import json, os, subprocess, sys, tempfile
from playwright.sync_api import sync_playwright
from navhelp import open_section, phone_open, phone_choose, all_sections
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = os.environ.get('BCP_BASE', 'http://localhost:8080')
SHOTS = os.path.join(HERE, 'screenshots') + '/'; os.makedirs(SHOTS, exist_ok=True)
def php(c):
    with tempfile.NamedTemporaryFile('w', suffix='.php', delete=False) as f: f.write('<?php ' + c)
    return subprocess.run(['php', WPCLI, f'require "{f.name}";'], capture_output=True, text=True, check=True).stdout
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
A, B, C = 'Lakeside Test Boxing', 'Harbour Test Gym', 'Prairie Test Boxing Club'
def members(year, plan, club=True):
    """plan: (club, province, how many, first week); two (or rate) register each week; every fifth holds two registrations."""
    out = {}; n = 0
    import datetime
    for name, prov, count, first, *rate in plan:
        for i in range(count):
            n += 1; who = ''.join(chr(97 + int(d)) for d in str(n)); day = datetime.date(year - 1, 9, 1) + datetime.timedelta(days=7 * (first - 1 + i // (rate[0] if rate else 2)))
            v = ['Senior  Coach' if i % 5 == 0 else 'Recreational', prov, 'F' if i % 3 == 0 else 'M', f'{prov}-T-{n}', day.isoformat()]
            out[f'n:week {who}|1991-01-{n % 28 + 1:02d}'] = v + ([name] if club else [])
    return out
seasons = {'2025': members(2025, [(A, 'NS', 420, 1, 10), (C, 'SK', 400, 1)]), '2026': members(2026, [(A.upper(), 'NS', 30, 1), (B, 'NS', 390, 1)]),
           '2027': members(2027, [(A, 'NS', 20, 1, 4), (B, 'NS', 8, 2), (C, 'SK', 12, 1, 4), ('Unattached', 'SK', 3, 1)])}
club = lambda i, n, p, aka: dict(id=f'club-w{i}', name=n, aka=aka, province=p, city='', address='', postal='', website='', email='', phone='', headCoach='', programs=[], otherPrograms='', notes='')
CLUBS = [club(1, 'Lakeside Academy', 'NS', [A]), club(2, 'Quiet Test Gym', 'SK', [])]
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\' OR option_name LIKE \'%bcp_clubreg_%\'"); delete_option("bcp_tab_access"); delete_option("bcp_hidden_tabs"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
    " foreach(json_decode('" + json.dumps(seasons) + "', true) as $y=>$m) BCP_Store::put('s_seasons','season-'.$y,array('id'=>'season-'.$y,'year'=>(string)$y,'members'=>$m));"
    " foreach(json_decode('" + json.dumps(CLUBS) + "', true) as $c) BCP_Store::put('s_clubs',$c['id'],$c);")
users = json.loads(php('echo wp_json_encode(array_values(array_map(function($u){return array("id"=>$u["id"],"email"=>$u["email"]??"","role"=>$u["role"],"mgr"=>$u["clubManagerOf"]??"","province"=>$u["province"]??"","status"=>$u["status"]??"");}, BCP_Store::all("s_users"))));'))
coach = next(u for u in users if u['role'] == 'coach' and u['status'] == 'approved' and u['email'])
boxer = next(u for u in users if u['role'] == 'boxer' and u['status'] == 'approved' and u['email'])
def setmgr(i, name, prov): php(f'$u=BCP_Store::get("s_users","{i}"); $u["clubManagerOf"]="{name}"; $u["province"]="{prov}"; BCP_Store::put("s_users","{i}",$u);')
setmgr(coach['id'], 'Lakeside Academy', 'NS')
errs = []
def login(b, who, w=1366, h=950):
    ctx = b.new_context(viewport={'width': w, 'height': h}); ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); p.on('pageerror', lambda e: errs.append(str(e))); p.goto(BASE + '/portal/')
    p.wait_for_selector('nav[aria-label="Sections"]' if w > 767 else '#bcu-phone [data-do=menu]', timeout=30000); p.wait_for_timeout(1200); return ctx, p
API = "async () => { const r = await fetch(BCP_WP.rest + 'club-registrations', { headers: { 'X-WP-Nonce': BCP_WP.nonce } }); return [r.status, await r.json()]; }"
rows = lambda p: p.locator('#club-registrations tbody tr').evaluate_all('l => l.map(r => [...r.cells].map(c => c.innerText.trim()))')
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx, p = login(b, 'philippe.stlaurent@example.ca')
    subs = p.locator('[role=tablist] [role=tab]').all_inner_texts(); check('Clubs' in subs and subs[subs.index('Clubs') - 1] == 'Weekly, by province', 'Clubs follows Weekly, by province ' + str(subs))
    p.get_by_role('tab', name='Clubs', exact=True).click(); p.wait_for_timeout(500); r = rows(p); names = [x[1].split('\n')[0] for x in r]; regs = [int(x[3]) if x[3].isdigit() else -1 for x in r]
    print(r[:6]); check(regs == sorted(regs, reverse=True) and len(r) >= 4, 'most registrations first')
    lake = next(x for x in r if x[1].startswith('Lakeside Academy')); check(lake[3] == '24' and lake[4] == '20', 'a club counts its other spellings; a Senior and Coach is two registrations ' + str(lake))
    check(any('Quiet Test Gym' in n for n in names) and not any('Unattached' in n for n in names), 'a listed club without registrations is there, “Unattached” isn’t a club')
    check('not in the Clubs list' in next(x for x in r if 'Harbour' in x[1])[1], 'clubs only named in Trackie are marked')
    check('Registrations without a club' in p.locator('#club-registrations').inner_text(), 'registrations without a club are mentioned'); p.screenshot(path=SHOTS + 'club_registrations.png')
    p.locator('#club-registrations').get_by_role('button', name='SK').click(); p.wait_for_timeout(300); check({x[2] for x in rows(p)} == {'SK'} and rows(p)[0][1].startswith('Prairie'), 'filter by province')
    p.locator('#club-registrations').get_by_role('button', name='All', exact=True).click(); p.get_by_role('button', name='Lakeside Academy').click(); p.wait_for_timeout(600); d = p.locator('[role=dialog]')
    t = d.inner_text(); check('24' in t and '2026 season at the same week' in t and d.locator('[aria-label=Legend] li').count() == 3, 'a club’s weeks, three seasons over each other'); p.screenshot(path=SHOTS + 'club_weeks.png')
    d.locator('summary').click(); wk = d.locator('details tbody tr').evaluate_all('l => l.map(r => [...r.cells].slice(2).map(c => c.innerText.trim()))'); check(wk[0] == ['5 +5', '3 +3', '12 +12'] and wk[7] == ['24 +0', '20 +3', '96 +12'], 'week by week ' + str([wk[0], wk[7]]))
    last2026 = [int(x[1].split()[0]) for x in wk]; ctx.close()
    ctx, p = login(b, coach['email']); tabs = all_sections(p); check('My Club' in tabs, 'the club’s manager has My Club at the top level ' + str(tabs))
    s, j = p.evaluate(API); c = j['clubs'][0] if s == 200 else {}; reg = {x['year']: x for x in c.get('seasons', [])}
    check(s == 200 and len(j['clubs']) == 1 and c['name'] == 'Lakeside Academy' and set(reg) == {2025, 2026, 2027}, 'the server sends their club only ' + str(sorted(reg)))
    run = []; n = 0
    for v in reg[2026]['regs']['weekly']: n += v; run.append(n)
    check(run == last2026 and reg[2027]['people'] == 20 and sum(reg[2027]['regs']['weekly']) == 24 and reg[2027]['types'] == {'Senior': 4, 'Coach': 4, 'Recreational': 16}, 'with the same numbers as Boxing Canada sees')
    check('Week' not in json.dumps(j) and 'NS-T' not in json.dumps(j), 'and no names or numbers of people')
    open_section(p, 'My Club', exact=True); p.wait_for_timeout(900); t = p.inner_text('main'); check('24' in t and 'Registrations by season' in t and 'Senior' in t, 'My Club shows the weeks and the categories'); p.screenshot(path=SHOTS + 'my_club.png', full_page=True); ctx.close()
    ctx, p = login(b, boxer['email']); check(p.evaluate(API)[0] == 403 and 'My Club' not in all_sections(p), 'other participants don’t have it'); ctx.close()
    php(f'$c=BCP_Store::get("s_clubs","club-w2"); $c["contactIds"]=array("{boxer["id"]}"); BCP_Store::put("s_clubs","club-w2",$c);')
    ctx, p = login(b, boxer['email'], 390, 844); s, j = p.evaluate(API); check(s == 200 and [x['name'] for x in j['clubs']] == ['Quiet Test Gym'], 'a club’s named contact has it'); phone_open(p, 'My Club'); p.wait_for_timeout(900)
    check('Quiet Test Gym' in p.inner_text('main') and p.evaluate('document.documentElement.scrollWidth <= innerWidth'), 'on a phone without sideways scrolling'); p.screenshot(path=SHOTS + 'my_club_phone.png', full_page=True); ctx.close()
    setmgr(coach['id'], A, 'NS'); ctx, p = login(b, coach['email']); s, j = p.evaluate(API); check(s == 200 and j['clubs'][0]['seasons'][-1]['people'] == 20, 'a manager whose club isn’t listed still sees its numbers'); ctx.close()
    ctx, p = login(b, 'philippe.stlaurent@example.ca'); p.context.add_cookies([{'name': 'btm_lang', 'value': 'fr', 'url': BASE}]); p.reload(); p.wait_for_timeout(2500)
    p.get_by_role('tab', name='Clubs', exact=True).click(); p.wait_for_timeout(500); t = p.locator('#club-registrations').inner_text(); check('Inscriptions par club' in t and '2026 à la semaine' in t and 'Choose' not in t, 'in French')
    p.get_by_role('button', name='Lakeside Academy').click(); p.wait_for_timeout(600); f = p.locator('[role=dialog]').inner_text(); check('saison 2027 (en cours)' in f and 'season' not in f and 'Week' not in f, 'the club’s weeks too'); p.screenshot(path=SHOTS + 'club_weeks_fr.png'); ctx.close()
    ctx, p = login(b, 'philippe.stlaurent@example.ca', 390, 844); phone_choose(p, 'Clubs'); p.wait_for_timeout(600)
    check(p.locator('#club-registrations').is_visible() and p.evaluate('document.documentElement.scrollWidth <= innerWidth'), 'the list on a phone'); p.screenshot(path=SHOTS + 'club_registrations_phone.png'); ctx.close()
    check(not errs, 'no page errors ' + '; '.join(errs[:2])); b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
