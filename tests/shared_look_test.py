"""Boxing Canada's shared look (0.5.96): the "You are here" line and page title, the grey switch for a page's parts,
and Boxing Canada's dark site header (logo, site name, the apps from the bcu_apps filter, English / Français) on every screen."""
import json, os, re, subprocess
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
MU = os.path.join(HERE, '.wordpress', 'site', 'wp-content', 'mu-plugins')
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); update_option("bcp_hidden_tabs", array(), false); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();')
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
crumbs = lambda p: [t.strip() for t in p.locator('nav[aria-label="You are here"] > *:not([aria-hidden])').all_inner_texts()]
def main(p, name): p.locator('nav[aria-label="Sections"] > div').first.get_by_role('button', name=re.compile('^' + re.escape(name))).click(); p.wait_for_timeout(500)
allerrs = []
os.makedirs(MU, exist_ok=True)
extra = os.path.join(MU, 'bcu-test-app.php')
try:
    with sync_playwright() as pw:
        b = pw.chromium.launch()
        ctx, p, e = open_as(b, 'philippe.stlaurent@example.ca'); allerrs += e
        bar = p.locator('.bcu-appbar')
        check(bar.count() == 1, 'the dark site header is there')
        check('Online Services' in bar.locator('.bcu-name').text_content(), 'with the site name')
        check(bar.locator('.bcu-apps a[aria-current="page"]').inner_text().strip() == 'Member Portal', 'and the Member Portal underlined')
        check(p.locator('header.bc-head').count() == 0, 'the website header is left out')
        main(p, 'Participants')
        c = crumbs(p); print('crumbs', c)
        check(c[:2] == ['Participants', 'Registered Participants'] and len(c) == 3, 'You are here: main tab › section › part of the page')
        check(p.locator('[data-testid="page-head"] h2').inner_text().strip() == 'Registered Participants', 'the section is the page title')
        tl = p.get_by_role('tablist', name='Sections')
        check(tl.count() == 1 and 'rounded-lg' in (tl.get_attribute('class') or ''), 'the parts of the page are a grey switch')
        tl.get_by_role('tab', name='Print queue').click(); p.wait_for_timeout(400)
        check(crumbs(p)[-1] == 'Print queue', 'the last step follows the part being shown')
        p.locator('nav[aria-label="You are here"]').get_by_role('button', name='Registered Participants', exact=True).click(); p.wait_for_timeout(400)
        check(tl.locator('[aria-selected="true"]').inner_text().strip() == 'Registered Participant directory', 'the section step opens the section at its first part')
        p.locator('nav[aria-label="You are here"]').get_by_role('button', name='Participants', exact=True).click(); p.wait_for_timeout(400)
        check(p.locator('[data-testid="group-sections"] button[aria-current="page"]').count() == 1, 'the main-tab step goes back to the main tab')
        ctx.close()
        ctx, p, e = open_as(b, 'philippe.stlaurent@example.ca'); allerrs += e
        bar = p.locator('.bcu-appbar')
        bar.locator('.bcu-lang button[lang="fr"]').click(); p.wait_for_timeout(600)
        check(bar.locator('.bcu-apps a[aria-current="page"]').inner_text().strip() == 'Portail des membres', 'in French: Portail des membres')
        check('Services en ligne' in bar.locator('.bcu-name').text_content(), 'and the French site name')
        check(any(c['name'] == 'btm_lang' and c['value'] == 'fr' for c in ctx.cookies()), 'the website remembers French (btm_lang)')
        bar.locator('.bcu-lang button[lang="en"]').click(); p.wait_for_timeout(300)
        ctx.close()
        ctx = b.new_context(); p = ctx.new_page(); p.goto(BASE + '/portal/'); p.wait_for_timeout(3000)
        check(p.locator('.bcu-appbar').count() == 1, 'signed out, the sign-in page has the dark header too')
        ctx.close()
        ctx, p, e = open_as(b, 'liam.tremblay@example.ca'); allerrs += e
        check(p.locator('[data-testid="page-head"] h2').count() == 1, 'a boxer sees a page title too')
        ctx.close()
finally:
    if os.path.exists(extra): os.remove(extra)
check(not allerrs, 'no page errors ' + '; '.join(allerrs[:3]))
print('ALL PASSED' if not fails else 'FAILED')
raise SystemExit(1 if fails else 0)
