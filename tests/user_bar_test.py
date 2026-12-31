"""Portal header: the user bar (name, ID, access type, bell, Scan card, My card, My profile, Sign Out) above the main tabs,
and warning banners with a "Dismiss warning" button that hides them until the next day or the next sign-in."""
import json, os, subprocess
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots'); os.makedirs(SHOTS, exist_ok=True)
def wp(code): return subprocess.run(['php', WPCLI, code], capture_output=True, text=True, check=True).stdout
wp('BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins(); global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'bcp_login_%\' OR option_name LIKE \'_transient_bcp_login%\'");')
os.environ['BCP_SCREEN_FX'] = os.path.join(HERE, 'fixtures', 'screening-demo.json')
wp('foreach (json_decode(file_get_contents(getenv("BCP_SCREEN_FX")), true) as $x) { BCP_Store::put("s_screening", $x["id"], $x); }')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def login(ctx, who):
    ctx.clear_cookies()
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}); assert r.ok, r.text()
def portal(ctx, errs):
    p = ctx.new_page(); p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', state='attached', timeout=30000); p.wait_for_timeout(1500)
    later = p.get_by_role('button', name='Later')
    if later.count(): later.click(); p.wait_for_timeout(300)
    return p

with sync_playwright() as pw:
    b = pw.chromium.launch(); errs = []
    ctx = b.new_context(viewport={'width': 1360, 'height': 900})
    # ---- desktop, NSO administrator ----
    login(ctx, 'BC-NSO-0001'); p = portal(ctx, errs)
    hdr = p.locator('header.sticky')
    ident = hdr.locator('[data-testid="user-identity"]').inner_text()
    check('ID BC-NSO-0001' in ident, 'the user bar shows the name and participant ID: ' + ident.replace('\n', ' | '))
    check(hdr.get_by_text('NSO Administrator', exact=False).count() >= 1, 'the user bar shows the type of access')
    for name in ['My profile', 'Sign Out', 'Scan card']:
        check(hdr.get_by_role('button', name=name).is_visible(), name + ' is in the user bar')
    check(hdr.locator('button[aria-label^="Notifications"]').is_visible(), 'the bell is in the user bar')
    check(hdr.locator('nav[aria-label="Sections"]').is_visible(), 'the main tabs sit in the same sticky header')
    check(p.locator('main [data-testid="user-identity"]').count() == 0 and 'BC-NSO-0001,' not in p.locator('main').inner_text(), 'the separate scrolling name line is gone')
    order = p.evaluate("""() => { const h = document.querySelector('header.sticky'); const id = h.querySelector('[data-testid=user-identity]').getBoundingClientRect().top; const nav = h.querySelector('nav[aria-label=Sections]').getBoundingClientRect().top; return id < nav; }""")
    check(order, 'the user bar is above the main tabs')
    p.screenshot(path=os.path.join(SHOTS, 'user-bar-desktop.png'))
    bell = hdr.locator('button[aria-label^="Notifications"]'); bell.click(); p.wait_for_timeout(300)
    mar = p.get_by_role('button', name='Mark all read')
    check(mar.count() == 1, 'the bell dropdown offers Mark all read')
    if mar.count(): mar.click(); p.wait_for_timeout(400)
    check(p.get_by_text('Mark all read').count() == 0 and p.locator('header .font-display', has_text='Notifications').count() == 0, 'Mark all read closes the dropdown')
    p.mouse.wheel(0, 1500); p.wait_for_timeout(400)
    check(hdr.locator('[data-testid="user-identity"]').is_visible(), 'the user bar stays visible while scrolling')
    p.close()

    # ---- a coach with a screening warning: Dismiss warning ----
    login(ctx, 'marc.belanger@example.ca'); p = portal(ctx, errs)
    ban = p.locator('main [role="status"]', has_text='Screening Policy:')
    check(ban.count() == 1, 'the screening warning shows')
    if p.locator('[role="tablist"]').count():
        check(p.evaluate("""() => { const t = document.querySelector('main [role=tablist]'); const b = [...document.querySelectorAll('main [role=status]')].find(x => x.textContent.includes('Screening Policy:')); return !t || !b || t.getBoundingClientRect().top < b.getBoundingClientRect().top; }"""), 'warnings sit under the sub-tabs')
    p.screenshot(path=os.path.join(SHOTS, 'user-bar-warning.png'))
    ban.get_by_role('button', name='Dismiss warning').click(); p.wait_for_timeout(300)
    check(ban.count() == 0, 'Dismiss warning hides it')
    p.reload(); p.wait_for_selector('nav[aria-label="Sections"]', state='attached'); p.wait_for_timeout(1500)
    if p.get_by_role('button', name='Later').count(): p.get_by_role('button', name='Later').click()
    check(p.locator('main [role="status"]', has_text='Screening Policy:').count() == 0, 'it stays hidden after reloading the same day')
    # a new day brings it back
    p.evaluate("""() => { for (const k of Object.keys(localStorage)) if (k.startsWith('bcp.dismiss.')) { const v = JSON.parse(localStorage[k]); v.day = '2000-01-01'; localStorage[k] = JSON.stringify(v); } }""")
    p.reload(); p.wait_for_selector('nav[aria-label="Sections"]', state='attached'); p.wait_for_timeout(1500)
    if p.get_by_role('button', name='Later').count(): p.get_by_role('button', name='Later').click()
    check(p.locator('main [role="status"]', has_text='Screening Policy:').count() == 1, 'it comes back the next day')
    p.locator('main [role="status"]', has_text='Screening Policy:').get_by_role('button', name='Dismiss warning').click(); p.wait_for_timeout(300)
    p.close()
    # a new sign-in brings it back (session ends without signing out)
    login(ctx, 'marc.belanger@example.ca'); p = portal(ctx, errs)
    check(p.locator('main [role="status"]', has_text='Screening Policy:').count() == 1, 'it comes back at the next sign-in')
    p.close()

    # ---- phone: actions fold into the account menu ----
    m = b.new_context(viewport={'width': 390, 'height': 844}, is_mobile=True, has_touch=True)
    login(m, 'BC-NSO-0001'); q = portal(m, errs)
    h = q.locator('#bcu-phone')
    check(h.locator('button[aria-label^="Notifications"]').is_visible() and h.get_by_role('button', name='Your account').is_visible(), 'on a phone the bell and the account menu show')
    check(not h.get_by_role('button', name='Sign Out').is_visible(), 'the other actions are folded away')
    hh = q.evaluate("document.getElementById('bcu-phone').offsetHeight")
    check(hh < 120 and not q.locator('header.sticky').is_visible(), f'the sticky header stays compact on a phone ({hh}px)')
    q.screenshot(path=os.path.join(SHOTS, 'user-bar-phone.png'))
    h.get_by_role('button', name='Your account').click(); q.wait_for_timeout(300)
    menu = q.locator('#bcu-over')
    check(all(menu.get_by_role('button', name=n, exact=True).count() == 1 for n in ['Scan card', 'My card', 'My profile', 'Sign Out']), 'the account menu holds Scan card, My card, My profile and Sign Out')
    q.screenshot(path=os.path.join(SHOTS, 'user-bar-phone-menu.png'))
    menu.get_by_role('button', name='My card').click(); q.wait_for_timeout(1200)
    check(q.get_by_role('dialog').count() == 1, 'My card opens from the menu')
    b.close()
    check(not errs, 'no page errors: ' + '; '.join(errs[:3]))
print('FAILED: %d' % len(fails) if fails else 'ALL PASS'); raise SystemExit(1 if fails else 0)
