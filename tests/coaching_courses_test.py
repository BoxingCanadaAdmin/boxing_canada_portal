"""Coaching Courses (Chris, Dec 29 2026): the coach's tab is "Coaching Courses", with no "Request an evaluation" sub-tab;
a Trained level shows a "Request an Evaluation" button that opens the store. Officials keep "Certification & Evaluations"."""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); update_option("bcp_hidden_tabs", array(), false); delete_option("bcp_tab_access"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();')
# Marc's Certification report: Competition Introduction "Trained"
php('$r = BCP_Store::get("s_nccp", "5512093"); $r = is_array($r) && isset($r["data"]) ? $r["data"] : $r; if (!is_array($r)) { echo "no record"; exit(1); } $r["certs"] = array("Comp-Int" => array("status" => "trained", "date" => "2026-11-01")); BCP_Store::put("s_nccp", "5512093", $r);')
fails, errs = [], []; SHOTS = os.environ.get('SHOTS')
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def open_as(b, login):
    ctx = b.new_context(viewport={'width': 1400, 'height': 900})
    assert ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': login, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}).ok
    p = ctx.new_page(); p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', state='attached', timeout=20000); p.wait_for_timeout(1000)
    return ctx, p
with sync_playwright() as pw:
    b = pw.chromium.launch()
    ctx, p = open_as(b, 'marc.belanger@example.ca')
    nav = p.locator('nav[aria-label="Sections"]').inner_text()
    check('Coaching Courses' in nav and 'Certification & Evaluations' not in nav, 'the coach’s tab is called Coaching Courses')
    open_section(p, 'Coaching Courses'); p.wait_for_timeout(1000)
    tabs = [t.strip() for t in p.get_by_role('tablist', name='Sections').get_by_role('tab').all_inner_texts()]; print(tabs)
    check(not any(t.lower() == 'request an evaluation' for t in tabs) and len(tabs) >= 2, 'no "Request an evaluation" sub-tab')
    check('My NCCP transcript' not in tabs, 'no "My NCCP transcript" sub-tab')
    lk = p.get_by_role('link', name=re.compile('View my NCCP record in The Locker'))
    check(lk.count() == 1 and lk.get_attribute('href') == 'https://thelocker.coach.ca/account/detail/5512093' and lk.get_attribute('target') == '_blank', 'a button at the bottom of the pathway opens the coach’s own record in The Locker')
    check(p.locator('ol li[data-status="trained"]').get_by_role('link', name='Request an Evaluation').count() == 0, 'while an evaluation for that level is under way, no button')
    ctx.close()
    php('foreach (BCP_Store::all("s_evalRequests") as $id => $d) { if (($d["requesterId"] ?? "") === "u-c1" && in_array($d["status"], array("paid","assigned","not_ready","in_progress"), true)) { $d["status"] = "cancelled"; BCP_Store::put("s_evalRequests", $id, $d); } }')
    ctx, p = open_as(b, 'marc.belanger@example.ca'); open_section(p, 'Coaching Courses'); p.wait_for_timeout(1000)
    box = p.locator('ol li[data-status="trained"]')
    check(box.count() == 1 and '🥊 Trained' in ' '.join(box.inner_text().split()), 'Competition Introduction shows 🥊 Trained')
    btn = box.get_by_role('link', name='Request an Evaluation')
    check(btn.count() == 1 and 'square.site' in (btn.get_attribute('href') or '') and btn.get_attribute('target') == '_blank', 'with a "Request an Evaluation" button that opens the store')
    check(p.locator('ol li:not([data-status="trained"])').get_by_role('link', name='Request an Evaluation').count() == 0, 'no button on levels that aren’t Trained')
    chart = p.locator('table').filter(has_text='“Trained”').first
    check(chart.get_by_role('link', name='Request an Evaluation').count() == 0, 'the checklist doesn’t offer it while tasks are still missing')
    if SHOTS: p.screenshot(path=SHOTS + '/coaching-courses.png')
    ctx.close()
    ctx, p = open_as(b, 'grace.okafor@example.ca')
    check('Certification & Evaluations' in p.locator('nav[aria-label="Sections"]').inner_text(), 'officials keep Certification & Evaluations')
    ctx.close()
    check(not errs, 'no page errors ' + '; '.join(errs[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
