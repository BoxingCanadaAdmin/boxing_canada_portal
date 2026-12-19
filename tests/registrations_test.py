"""Members vs registrations on the National Overview and the PTSO Provincial Overview; PTSOs see only their province's season history."""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__))
WPCLI = os.path.join(HERE, 'wpcli.php')
BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'
os.makedirs(SHOTS, exist_ok=True)
subprocess.run(['php', WPCLI, 'BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins();'
                ' BCP_Store::put("s_seasons","season-2024",array("id"=>"season-2024","year"=>2024,"members"=>array("A1"=>array("Senior  Coach","ON","F"),"A2"=>array("Official","ON","M"),"A3"=>array("Senior","BC","M"))),0);'], check=True)
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)

with sync_playwright() as pw:
    b = pw.chromium.launch()
    ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    errors = []
    def login(ident):
        ctx.clear_cookies()
        r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': ident, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
        assert r.ok, r.text()
    def open_portal():
        p = ctx.new_page()
        p.on('pageerror', lambda e: errors.append(str(e)))
        p.goto(BASE + '/portal/?subtabs=off')
        p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000)
        p.wait_for_timeout(1500)
        return p

    login('philippe.stlaurent@example.ca')
    p = open_portal()
    txt = p.inner_text('main')
    check('Registered Participants (current)' in txt and 'Registrations (current)' in txt, 'NSO tiles show members and registrations')
    check('Registered Participants and Registrations' in txt and 'Total registrations' in txt, 'NSO breakdown separates members and registrations')
    check('registered participants · ' in txt and ' registrations' in txt, 'province cards show members and registrations')
    p.select_option('select[aria-label="Which registered participants to show"]', '2024')
    p.wait_for_timeout(500)
    txt = p.inner_text('main')
    check('2024 season' in txt, 'NSO season 2024 selectable')
    p.screenshot(path=SHOTS + 'registrations_nso.png', full_page=False)
    p.close()

    login('claire.vance@example.ca')
    p = open_portal()
    nav = p.inner_text('nav[aria-label="Sections"]')
    check('Provincial Overview' in nav, 'PTSO tab is called Provincial Overview')
    p.locator('nav[aria-label="Sections"] button', has_text='Provincial Overview').first.click()
    p.wait_for_timeout(800)
    txt = p.inner_text('main')
    check('Registered Participants and Registrations' in txt and 'Athlete Record Books' in txt, 'PTSO sees members/registrations above record books')
    check('By province and territory' not in txt and 'Women’s share by province' not in txt, 'PTSO sees only their province')
    p.screenshot(path=SHOTS + 'registrations_ptso.png', full_page=False)
    sync = p.evaluate("fetch(window.BCP_WP.rest+'sync?since=0',{headers:{'X-WP-Nonce':window.BCP_WP.nonce}}).then(r=>r.json())")
    seasons = [d for d in sync['docs'] if d['c'] == 's_seasons']
    check(len(seasons) == 1, 'PTSO receives season history')
    if seasons:
        provs = {v[1] for v in seasons[0]['data']['members'].values()}
        check(len(provs) == 1, f'PTSO season history limited to own province: {provs}')
    p.close()
    check(not errors, 'no page errors: ' + '; '.join(errors[:3]))
    b.close()
print('FAILED' if fails else 'ALL PASSED')
sys.exit(1 if fails else 0)
