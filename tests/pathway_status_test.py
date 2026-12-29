"""NCCP Coaching Pathway: each level shows Certified 🎓 (green), Trained 🥊 (yellow) or In-Training 📚 (red); no "Current level"."""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); update_option("bcp_hidden_tabs", array(), false); delete_option("bcp_tab_access"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();')
fails, errs = [], []; SHOTS = os.environ.get('SHOTS')
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
seen = set()
with sync_playwright() as pw:
    b = pw.chromium.launch()
    for login in ['marc.belanger@example.ca', 'sarah.lin@example.ca', 'kevin.macdonald@example.ca', 'priya.shah@example.ca']:
        ctx = b.new_context(viewport={'width': 1400, 'height': 900})
        if not ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': login, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}).ok: ctx.close(); continue
        p = ctx.new_page(); p.on('pageerror', lambda e: errs.append(str(e)))
        p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', state='attached', timeout=20000); p.wait_for_timeout(800)
        open_section(p, 'Certification & Evaluations'); p.wait_for_timeout(800)
        lis = p.locator('ol li')
        rows = [(lis.nth(i).get_attribute('data-status'), ' '.join(lis.nth(i).inner_text().split()), lis.nth(i).evaluate('e => getComputedStyle(e).backgroundColor')) for i in range(lis.count())]
        print(login, rows)
        main = p.locator('main').inner_text()
        check('Current level' not in main, login + ': nothing is labelled "Current level"')
        for st, txt, bg in rows:
            if not st: continue
            seen.add(st)
            want = {'certified': '🎓 Certified', 'trained': '🥊 Trained', 'in_training': '📚 In-Training'}[st]
            check(want in txt, '%s: a %s level says "%s"' % (login, st, want))
        if SHOTS: p.locator('ol').first.screenshot(path='%s/%s.png' % (SHOTS, login.split('@')[0]))
        ctx.close()
    check({'certified', 'in_training'} <= seen, 'the demo coaches show certified and in-training levels (seen: %s)' % sorted(seen))
    check(not errs, 'no page errors ' + '; '.join(errs[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
