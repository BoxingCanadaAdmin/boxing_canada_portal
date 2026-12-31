"""Phones (390 and 393 pixels wide): on every section a boxer, coach, official and coach evaluator can open, nothing is wider
than the screen, nothing scrolls sideways, no field is small enough to make an iPhone zoom in, and buttons are tall enough to tap."""
import json, os, re, subprocess
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); update_option("bcp_hidden_tabs", array(), false); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins();')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
# what is wrong with the screen as it stands: a list of plain sentences
PROBLEMS = r'''() => {
  const out = [], W = innerWidth, name = e => (e.getAttribute('aria-label') || e.innerText || e.placeholder || e.className || e.tagName).toString().trim().replace(/\s+/g, ' ').slice(0, 40);
  const shown = e => { const r = e.getBoundingClientRect(); return r.width > 2 && r.height > 2 && e.checkVisibility({ visibilityProperty: true }); };
  if (document.documentElement.scrollWidth > W) out.push('the page is ' + document.documentElement.scrollWidth + ' wide');
  document.querySelectorAll('main *, [role=dialog] *').forEach(e => {
    if (!shown(e)) return; const s = getComputedStyle(e);
    if (/auto|scroll/.test(s.overflowX) && e.scrollWidth > e.clientWidth + 2) out.push('scrolls sideways: ' + name(e));
    if (/^(INPUT|SELECT|TEXTAREA)$/.test(e.tagName) && !/^(checkbox|radio|file|range|color)$/.test(e.type) && parseFloat(s.fontSize) < 16) out.push('field text under 16 pixels: ' + name(e));
    if (e.matches('button.btn, [role=tab]') && e.getBoundingClientRect().height < 36) out.push('button too low: ' + name(e));
  });
  return [...new Set(out)];
}'''
WHO = [('boxer', 'liam.tremblay@example.ca', 390, 844), ('coach', 'marc.belanger@example.ca', 393, 852), ('official', 'jeanluc.picard@example.ca', 390, 844), ('coach evaluator', 'tyler.okafor@example.ca', 393, 852)]
MENU = '#bcu-phone [data-do=menu]'
ROW = '#bcu-over .bcu-ph-list .bcu-ph-row:not(.is-group)'; SHEET = '#bcu-over .bcu-ph-sheet .bcu-ph-row'
def choose(p, i):
    """The first choice of the row under the bar, when it is the sub-tabs ("Show"): takes the i-th; returns how many there are."""
    c = p.locator('#bcu-phone [data-do=c0]')
    if not c.count() or p.locator('main [data-bcu=choice][role=tablist]').count() == 0: return 1
    c.click(); n = p.locator(SHEET).count(); p.locator(SHEET).nth(i).click(); p.wait_for_timeout(250); return n
with sync_playwright() as pw:
    b = pw.chromium.launch()
    for who, login, w, h in WHO:
        ctx = b.new_context(viewport={'width': w, 'height': h}, is_mobile=True, has_touch=True)
        ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': login, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
        p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
        p.goto(BASE + '/portal/'); p.wait_for_selector(MENU, timeout=20000); p.wait_for_timeout(800)
        check(not p.locator('.bcu-appbar').is_visible() and p.locator('#bcu-phone [data-do=account]').count() == 1, f'{who}: one bar, with the account')
        p.locator(MENU).click(); n = p.locator(ROW).count(); check(n >= 6, f'{who}: the menu lists the sections ({n})')
        check(p.locator('#bcu-over .bcu-ph-apps button').count() >= 1, f'{who}: and the other apps'); p.keyboard.press('Escape')
        bad, seen, tall = [], 0, 0
        for i in range(n):
            p.locator(MENU).click(); label = p.locator(ROW).nth(i).inner_text().split('\n')[0]
            if 'Calendar' in label: p.keyboard.press('Escape'); continue   # a page of its own
            p.locator(ROW).nth(i).click(); p.wait_for_timeout(350)
            t, k = 0, 1
            while t < k:
                k = max(k, choose(p, t)); t += 1; seen += 1
                tall = max(tall, p.locator('#bcu-phone').bounding_box()['height'])
                bad += [f'{label} {t}: {x}' for x in p.evaluate(PROBLEMS)]
        check(not bad, f'{who}: {seen} screens fit {w} pixels {bad[:6]}')
        check(tall <= 116, f'{who}: never more than the bar and one row of choices ({tall})')
        p.locator('#bcu-phone [data-do=account]').click(); acc = p.locator('#bcu-over').inner_text()
        check('Français' in acc and 'Sign Out' in acc, f'{who}: the account menu has the language and Sign Out'); p.keyboard.press('Escape')
        check(not errs, f'{who}: no page errors {errs[:2]}')
        ctx.close()
    # National Overview: the number tiles are for wider screens
    for w, shown in ((390, False), (1366, True)):
        ctx = b.new_context(viewport={'width': w, 'height': 844}); ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
        p = ctx.new_page(); p.goto(BASE + '/portal/'); p.get_by_test_id('overview-tiles').wait_for(state='attached', timeout=20000); p.wait_for_timeout(500)
        check(p.get_by_test_id('overview-tiles').is_visible() == shown, f'National Overview at {w} pixels: number tiles {"shown" if shown else "left out"}'); ctx.close()
    # Gender balance: on phones, each row is a name, a graph wide enough to read and the women's share, nothing else
    for w in (360, 390, 1366):
        ctx = b.new_context(viewport={'width': w, 'height': 844}); ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
        p = ctx.new_page(); p.goto(BASE + '/portal/'); p.wait_for_selector(MENU if w < 768 else 'main [role=tab]', state='visible', timeout=20000); p.wait_for_timeout(800)
        if w < 768: p.locator('#bcu-phone [data-do=c0]').click(); p.locator(SHEET, has_text='Gender balance').click()
        else: p.locator('main [role=tab]', has_text='Gender balance').click()
        p.wait_for_timeout(400)
        rows = p.evaluate("""() => [...document.querySelectorAll('main li')].filter(e => e.checkVisibility() && e.querySelector('[role=img]')).map(e => ({ bar: e.querySelector('[role=img]').getBoundingClientRect().width, end: ((e.querySelector('button') || e).lastElementChild.innerText || '').trim() }))""")
        if w < 768: check(len(rows) > 5 and all(r['bar'] >= 75 and re.fullmatch(r'<?\d+%', r['end']) for r in rows), f'Gender balance at {w} pixels: a graph and only the percentage in each row {rows[:3]}')
        else: check(any('/' in r['end'] for r in rows) and any(' of ' in r['end'] for r in rows), f'Gender balance at {w} pixels: still the shares and counts {rows[:2]}')
        ctx.close()
    # By province: every card stays inside its panel, nothing sticks out of a card, and phones keep room for the graphs
    for w in (360, 390, 768):
        ctx = b.new_context(viewport={'width': w, 'height': 844}); ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
        p = ctx.new_page(); p.goto(BASE + '/portal/'); p.wait_for_selector(MENU if w < 768 else 'main [role=tab]', state='visible', timeout=20000); p.wait_for_timeout(800)
        if w < 768: p.locator('#bcu-phone [data-do=c0]').click(); p.locator(SHEET, has_text='By province').first.click()
        else: p.locator('main [role=tab]:visible', has_text='By province').first.click()
        p.wait_for_timeout(400)
        cards = p.evaluate("""() => [...document.querySelectorAll('main .grid > div.rounded-md.border')].filter(e => e.checkVisibility() && e.querySelector('ul')).map(e => ({ over: Math.round(e.getBoundingClientRect().right - e.parentElement.parentElement.getBoundingClientRect().right), spill: e.scrollWidth - e.clientWidth, bar: Math.round(Math.min(...[...e.querySelectorAll('li > span.block')].map(x => x.getBoundingClientRect().width))) }))""")
        check(len(cards) > 5 and all(c['over'] <= 0 and c['spill'] <= 0 and c['bar'] >= (50 if w < 768 else 40) for c in cards), f'By province at {w} pixels: the cards fit, with room for the graphs {cards[:2]}')
        ctx.close()
    # signed out: the sign-in form comes before the livestreams, and nothing makes the phone zoom
    ctx = b.new_context(viewport={'width': 390, 'height': 844}, is_mobile=True, has_touch=True); p = ctx.new_page()
    p.goto(BASE + '/portal/'); f = p.get_by_label('Email address or Boxing Canada Participant ID'); f.wait_for(timeout=20000); p.wait_for_timeout(500)
    check(not p.evaluate(PROBLEMS) and f.bounding_box()['y'] < 700, f"signed out: the sign-in form is on the first screen {p.evaluate(PROBLEMS)[:4]}")
    b.close()
print('ALL PASSED' if not fails else f'{len(fails)} FAILED'); raise SystemExit(1 if fails else 0)
