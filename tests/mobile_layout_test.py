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
MENU = '[data-testid=section-menu]'
with sync_playwright() as pw:
    b = pw.chromium.launch()
    for who, login, w, h in WHO:
        ctx = b.new_context(viewport={'width': w, 'height': h}, is_mobile=True, has_touch=True)
        ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': login, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
        p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
        p.goto(BASE + '/portal/'); p.wait_for_selector(MENU, timeout=20000); p.wait_for_timeout(800)
        items = p.locator('[role=menu] [role=menuitem]')
        p.locator(MENU).click(); p.wait_for_timeout(200); n = items.count(); check(n >= 6, f'{who}: the section menu lists the sections ({n})'); p.keyboard.press('Escape')
        bad, seen = [], 0
        for i in range(n):
            p.locator(MENU).click(); p.wait_for_timeout(150); label = items.nth(i).inner_text().split('\n')[0]
            if 'Calendar' in label: p.keyboard.press('Escape'); continue   # a page of its own
            items.nth(i).click(); p.wait_for_timeout(350)
            tabs = p.locator('main [role=tablist] [role=tab]:visible')
            for t in range(max(1, tabs.count())):
                if tabs.count(): tabs.nth(t).click(); p.wait_for_timeout(200)
                seen += 1; bad += [f'{label} {t + 1}: {x}' for x in p.evaluate(PROBLEMS)]
        check(not bad, f'{who}: {seen} screens fit {w} pixels {bad[:6]}')
        check(not errs, f'{who}: no page errors {errs[:2]}')
        ctx.close()
    # signed out: the sign-in form comes before the livestreams, and nothing makes the phone zoom
    ctx = b.new_context(viewport={'width': 390, 'height': 844}, is_mobile=True, has_touch=True); p = ctx.new_page()
    p.goto(BASE + '/portal/'); f = p.get_by_label('Email address or Boxing Canada Participant ID'); f.wait_for(timeout=20000); p.wait_for_timeout(500)
    check(not p.evaluate(PROBLEMS) and f.bounding_box()['y'] < 700, f"signed out: the sign-in form is on the first screen {p.evaluate(PROBLEMS)[:4]}")
    b.close()
print('ALL PASSED' if not fails else f'{len(fails)} FAILED'); raise SystemExit(1 if fails else 0)
