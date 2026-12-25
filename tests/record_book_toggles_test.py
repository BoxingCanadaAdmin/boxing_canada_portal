"""Record Book: Bout History and Concussion Screenings share the Bout History sub-tab; each has its own Show / Hide button,
and showing the screenings keeps Bout History on screen."""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section, section_button
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1366, 'height': 900})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1000)
    open_section(p, 'Registered Participants', exact=True); p.wait_for_timeout(700)
    p.get_by_role('textbox', name='Search registered participants').first.fill('Liam Tremblay'); p.wait_for_timeout(700)
    p.get_by_role('button', name='Open Record Book').first.click(); p.wait_for_timeout(900)
    tl = p.get_by_role('tablist', name='Sections')
    tabs = tl.get_by_role('tab').all_inner_texts(); print(tabs)
    check(tabs[0] == 'Bout History' and not any('Concussion' in t for t in tabs), 'screenings are not a sub-tab of their own')
    bh = p.locator('h3', has_text='Bout History')
    check(bh.is_visible(), 'Bout History shown')
    scat_btn = p.locator('#s-bout-history').get_by_role('button', name='Show', exact=True)
    check(scat_btn.count() == 1, 'collapsed screenings bar with Show')
    scat_btn.click(); p.wait_for_timeout(500)
    check(bh.is_visible() and p.locator('h3', has_text='Concussion Screenings (SCAT6)').is_visible(), 'showing screenings keeps Bout History on screen')
    check(tl.get_by_role('tab', selected=True).inner_text() == 'Bout History', 'still on the Bout History sub-tab')
    p.locator('section', has=p.locator('h3', has_text='Bout History')).get_by_role('button', name='Hide').click(); p.wait_for_timeout(400)
    check(not bh.is_visible() and p.locator('#s-bout-history').get_by_text('Bout History', exact=True).is_visible(), 'Bout History can be hidden to a bar')
    p.locator('#s-bout-history').get_by_role('button', name='Show', exact=True).first.click(); p.wait_for_timeout(400)
    check(bh.is_visible(), 'and shown again')
    tl.get_by_role('tab', name='Pre-Bout Questionnaires').click(); p.wait_for_timeout(400)
    check(not p.locator('h3', has_text='Concussion Screenings (SCAT6)').is_visible(), 'screenings stay with Bout History, not on other sub-tabs')
    check(not errs, 'no page errors ' + str(errs[:2]))
    # The boxer's own Record Book: the button that starts a screening is red whether the screenings are hidden or shown.
    ctx = b.new_context(viewport={'width': 1366, 'height': 900})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'liam.tremblay@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); p.goto(BASE + '/portal/')
    run = p.get_by_role('button', name='Run SCAT6 screening')
    def red(): return run.evaluate('e => getComputedStyle(e).backgroundColor')
    for state, other in (('hidden', 'Show'), ('shown', 'Hide')):
        run.wait_for(timeout=20000); p.wait_for_timeout(500); run.scroll_into_view_if_needed()
        if os.environ.get('SHOT'): p.screenshot(path=f"{os.environ['SHOT']}-{state}.png")
        check(run.locator('xpath=..').get_by_role('button', name=other, exact=True).count() == 1 and red() == 'rgb(200, 16, 46)', f'boxer: Run SCAT6 screening is red with screenings {state} ({red()})')
        if other == 'Show': run.locator('xpath=..').get_by_role('button', name='Show', exact=True).click()
    b.close()
print('FAILURES:', fails) if fails else print('ALL PASS'); sys.exit(1 if fails else 0)
