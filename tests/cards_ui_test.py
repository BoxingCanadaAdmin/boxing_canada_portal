"""Membership cards in the real portal (WordPress test site): My card, scanning with a
(fake) camera that shows a card's QR code, and the administrators' card screen.

    python3 tests/cards_ui_test.py
Needs ffmpeg (to make the fake camera video) and Playwright's Chromium.
"""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright

HERE = os.path.dirname(os.path.abspath(__file__))
WPCLI = os.path.join(HERE, 'wpcli.php')
BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'
os.makedirs(SHOTS, exist_ok=True)
errors, fails = [], 0


def wp(code):
    return subprocess.run(['php', WPCLI, code], capture_output=True, text=True, check=True).stdout


def check(cond, msg):
    global fails
    print(('PASS ' if cond else 'FAIL ') + msg)
    fails += 0 if cond else 1


wp('BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins(); global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'_transient%bcp_%\'");')
# Liam's card, made on the server, and a fake camera video that shows its QR code.
url = wp('echo BCP_Cards::card_url(BCP_Cards::issue("u-b1", "u-b1")["token"]);').strip()
qr_png = os.path.join(SHOTS, '_qr.png')
subprocess.run(['node', '-e', '''
const q = require(process.argv[1]); const c = q(0, 'M'); c.addData(process.argv[2]); c.make();
const n = c.getModuleCount(), s = 12, m = 4, size = (n + 2 * m) * s; const px = Buffer.alloc(size * size, 255);
for (let r = 0; r < n; r++) for (let k = 0; k < n; k++) if (c.isDark(r, k)) for (let y = 0; y < s; y++) for (let x = 0; x < s; x++) px[((r + m) * s + y) * size + (k + m) * s + x] = 0;
process.stdout.write(Buffer.concat([Buffer.from(`P5 ${size} ${size} 255\\n`), px]));
''', os.path.join(HERE, '..', 'plugin', 'boxing-canada-portal', 'assets', 'js', 'vendor', 'qrcode.js'), url], check=True, stdout=open(qr_png + '.pgm', 'wb'))
video = os.path.join(SHOTS, '_qr.y4m')
subprocess.run(['ffmpeg', '-loglevel', 'error', '-y', '-loop', '1', '-i', qr_png + '.pgm', '-vf', 'scale=480:480,pad=640:480:80:0:white,format=yuv420p', '-t', '2', '-r', '10', video], check=True)


def login(ctx, ident):
    ctx.clear_cookies()
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': ident, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    assert r.ok, r.text()


def portal(ctx):
    p = ctx.new_page()
    p.on('console', lambda m: errors.append(f'{m.type}: {m.text}') if m.type == 'error' and 'status of 404' not in m.text else None)  # 404: the unknown card we paste on purpose
    p.on('pageerror', lambda e: errors.append(f'pageerror: {e}'))
    p.goto(BASE + '/portal/?subtabs=off')
    p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000)
    p.wait_for_timeout(1200)
    return p


with sync_playwright() as pw:
    b = pw.chromium.launch(args=['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream', '--use-file-for-fake-video-capture=' + video])
    ctx = b.new_context(viewport={'width': 1360, 'height': 900}, accept_downloads=True, permissions=['camera'])

    # ---- A boxer: My card ----
    login(ctx, 'BC-2025-8821')
    p = portal(ctx)
    p.get_by_role('button', name='My card').click()
    p.wait_for_selector('div[role="dialog"] svg path', timeout=10000)
    dlg = p.locator('div[role="dialog"]')
    svg = dlg.locator('svg').first.inner_html()
    check('Liam Tremblay' in svg and 'BC-2025-8821' in svg and 'Scan Membership Info' in svg, 'My card shows the name, membership ID and QR code')
    check('2026-12-31' not in svg and 'Dec' not in svg, 'no expiry date printed on the card')
    check(p.get_by_role('button', name='Scan card').count() == 0, 'boxers have no Scan card button')
    dlg.screenshot(path=SHOTS + 'card-01-my-card.png')
    with p.expect_download() as d:
        dlg.get_by_role('button', name='Save image').click()
    path = d.value.path()
    check(d.value.suggested_filename == 'boxing-canada-card-BC-2025-8821.png' and open(path, 'rb').read(4) == b'\x89PNG' and os.path.getsize(path) > 20000, 'Save image downloads a PNG of the card')
    d.value.save_as(SHOTS + 'card-02-saved-image.png')
    dlg.get_by_role('button', name='Lost your card or shared it by mistake?').click()
    check(dlg.get_by_text('stop working right away').count() == 1, 'replacing asks for confirmation on the page (no browser dialog)')
    dlg.get_by_role('button', name='Keep this card').click()
    dlg.get_by_role('button', name='Close').first.click()
    p.get_by_role('button', name='FR').first.click()
    p.get_by_role('button', name=re.compile('Ma carte|My card')).click()
    p.wait_for_selector('div[role="dialog"] svg path', timeout=10000)
    p.wait_for_timeout(400)
    check('Ma carte de participant' in dlg.inner_text(), 'My card in French')
    dlg.screenshot(path=SHOTS + 'card-03-my-card-fr.png')
    p.keyboard.press('Escape')
    p.get_by_role('button', name='EN').first.click()
    p.close()

    # ---- An official scans Liam's card with the camera ----
    login(ctx, 'BC-OFF-2207')
    p = portal(ctx)
    p.get_by_role('button', name='Scan card').click()
    p.wait_for_selector('div[role="dialog"] >> text=Participant card check', timeout=15000)
    dlg = p.locator('div[role="dialog"]', has_text='Participant card check')
    t = dlg.inner_text()
    check('Current registered participant' in t and 'Liam Tremblay' in t and 'BC-2025-8821' in t and 'Eligible to Compete' in t, 'camera scan finds Liam: current, with competition details')
    check('liam.tremblay@example.ca' not in t, 'officials don’t see contact details')
    dlg.screenshot(path=SHOTS + 'card-04-official-scan.png')
    p.close()
    # Paste a link instead (laptop camera that sees no code, or a USB scanner that types).
    b2 = pw.chromium.launch(args=['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream'])
    c2 = b2.new_context(viewport={'width': 1360, 'height': 900}, permissions=['camera'])
    login(c2, 'BC-OFF-2207')
    p = portal(c2)
    p.get_by_role('button', name='Scan card').click()
    p.locator('input[placeholder="Or paste the card link"]').fill(BASE + '/?mc=' + 'Z' * 26)
    p.wait_for_timeout(400)
    p.screenshot(path=SHOTS + 'card-04b-scanner.png')
    p.keyboard.press('Enter')
    p.wait_for_selector('div[role="dialog"] >> text=This isn’t a valid Boxing Canada participant card.', timeout=10000)
    check(True, 'a pasted unknown link shows “not a valid card”')
    b2.close()

    # ---- The page a phone camera opens ----
    mctx = b.new_context(viewport={'width': 390, 'height': 844}, is_mobile=True)
    m = mctx.new_page()
    m.goto(url)
    check('Current registered participant' in m.inner_text('body') and 'Liam T.' in m.inner_text('body'), 'phone scan page for someone not signed in')
    m.screenshot(path=SHOTS + 'card-05-phone-public.png', full_page=True)
    login(mctx, 'BC-MED-3310')
    m.goto(url)
    m.screenshot(path=SHOTS + 'card-06-phone-medical.png', full_page=True)
    check('Annual Medical valid until' in m.inner_text('body'), 'phone scan page for signed-in medical staff')
    m.goto(BASE + '/portal/?subtabs=off')
    m.wait_for_timeout(2500)
    m.screenshot(path=SHOTS + 'card-07-mobile-header.png')

    # ---- NSO administrator: issue, print, replace ----
    login(ctx, 'BC-NSO-0001')
    p = portal(ctx)
    p.locator('nav[aria-label="Sections"] button', has_text='Registered Participants').first.click()
    p.wait_for_timeout(600)
    sec = p.locator('section', has_text='Participant cards').first
    check('1 of' in sec.inner_text(), 'one member has a card so far')
    sec.get_by_role('button', name='Manage cards').click()
    sec.locator('select[aria-label="Province"]').select_option('NB')
    p.wait_for_timeout(300)
    btn = sec.get_by_role('button', name=re.compile(r'Issue cards \(\d+ without one\)'))
    n = int(re.search(r'\((\d+)', btn.inner_text()).group(1))
    btn.click()
    p.wait_for_function('() => !document.body.innerText.match(/Issue cards \\((?!0 )\\d+ without one\\)/)', timeout=20000)
    check(n > 0 and sec.get_by_text(re.compile(r'^Issued ')).count() >= min(n, 50), f'{n} New Brunswick cards issued')
    sec.screenshot(path=SHOTS + 'card-08-admin-cards.png')
    p.evaluate('window.print = () => {}')
    p.evaluate('() => { const o = HTMLIFrameElement.prototype; }')
    sec.get_by_role('button', name=re.compile(r'Print cards \(\d+\)')).click()
    p.wait_for_function('() => [...document.querySelectorAll("iframe")].some(f => f.contentDocument && f.contentDocument.querySelector(".page svg"))', timeout=15000)
    html = p.evaluate('() => [...document.querySelectorAll("iframe")].map(f => f.contentDocument && f.contentDocument.documentElement.outerHTML).find(h => h && h.includes("class=\\"page\\""))')
    pages = html.count('class="page"')
    check(pages == (n + 7) // 8 and html.count('class="cell"') == n, f'print sheet: {n} cards on {pages} letter pages, 8 per page')
    sheet = b.new_page(viewport={'width': 816, 'height': 1056})
    sheet.set_content(html)
    sheet.wait_for_timeout(800)
    sheet.pdf(path=SHOTS + 'card-09-print-sheet.pdf', format='Letter', print_background=True, prefer_css_page_size=True)
    sheet.screenshot(path=SHOTS + 'card-09-print-sheet.png')
    sheet.close()
    p.wait_for_timeout(1500)
    check(sec.get_by_text(re.compile(r'^Printed ')).count() >= min(n, 50), 'printed cards are marked printed')
    sec.locator('select[aria-label="Province"]').select_option('ON')
    sec.locator('input[aria-label="Search registered participants for cards"]').fill('Liam Tremblay')
    p.wait_for_timeout(300)
    sec.get_by_role('button', name='Scans').first.click()
    hist = p.locator('div[role="dialog"]', has_text='Card scans')
    hist.get_by_text('Elena').first.wait_for(timeout=8000) if hist.get_by_text('Elena').count() else p.wait_for_timeout(1500)
    check('Phone camera' in hist.inner_text() and 'Portal scanner' in hist.inner_text(), 'scan history lists the phone and portal scans')
    hist.screenshot(path=SHOTS + 'card-10-scan-history.png')
    hist.get_by_role('button', name='Close', exact=True).last.click()
    sec.get_by_role('button', name='Replace').first.click()
    rep = p.locator('div[role="dialog"]', has_text='Replace Liam Tremblay')
    rep.screenshot(path=SHOTS + 'card-11-replace.png')
    rep.get_by_role('button', name='Cancel old card and issue a new one').click()
    p.wait_for_timeout(1500)
    check(wp('echo is_wp_error(bcp_card_lookup("%s")) ? "gone" : "still";' % url).strip() == 'gone', 'replacing cancels the old card')
    p.close()
    b.close()

print('\nconsole errors:', len(errors))
for e in errors[:20]:
    print(' ', e[:300])
print('%d failure(s)' % fails)
sys.exit(1 if fails or errors else 0)
