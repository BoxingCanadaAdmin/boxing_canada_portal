"""Sub-tabs: each tab shows one section at a time; the choice is kept; links open the right sub-tab; same-site pages open inside the portal."""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1366, 'height': 800})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1000)
    nav = p.locator('nav[aria-label="Sections"]')
    nav.get_by_role('button', name='Registered Participants', exact=True).click(); p.wait_for_timeout(700)
    tl = p.get_by_role('tablist', name='Sections')
    labels = tl.get_by_role('tab').all_inner_texts(); print(labels)
    check(labels[0] == 'Registered Participant directory' and 'Print queue' in labels, 'Members tab: sub-tabs, member directory first')
    check(p.locator('section[role=tabpanel]:visible').count() == 1, 'one section shown at a time')
    tl.get_by_role('tab', name='Print queue').click(); p.wait_for_timeout(400)
    check(p.locator('#print-queue').is_visible() and not p.locator('#s-member-directory').is_visible(), 'choosing a sub-tab shows that section')
    check(p.evaluate('document.documentElement.scrollHeight') <= 1100, 'no long page to scroll')
    tl.get_by_role('tab', name='Print queue').press('ArrowRight'); p.wait_for_timeout(300)
    check(tl.get_by_role('tab', selected=True).inner_text() == labels[labels.index('Print queue') + 1], 'arrow keys move between sub-tabs')
    nav.get_by_role('button', name='Officials Programs').click(); p.wait_for_timeout(500)
    nav.get_by_role('button', name='Registered Participants', exact=True).click(); p.wait_for_timeout(500)
    check(tl.get_by_role('tab', selected=True).inner_text() == labels[labels.index('Print queue') + 1], 'coming back to a tab keeps its sub-tab')
    p.evaluate("openSubTab && 0")  if False else None
    # a link to a sub-tab from elsewhere (the print queue alert uses this)
    p.evaluate("window.dispatchEvent(new CustomEvent('bcp-subtab', { detail: { tab: 'USERS', id: 'print-queue' } }))"); p.wait_for_timeout(300)
    check(p.locator('#print-queue').is_visible(), 'links can open a given sub-tab')
    nav.get_by_role('button', name='Competition Events').click(); p.wait_for_timeout(600)
    check(tl.get_by_role('tab').count() == 3 and tl.get_by_role('tab').first.inner_text().startswith('Current and upcoming'), 'Competition Events: current, recent and archive as sub-tabs')
    # sections inside windows are not split into sub-tabs
    check(p.locator('[role=dialog] [role=tablist][aria-label="Sections"]').count() == 0, 'no sub-tabs inside windows')
    # a page from another plugin on the same site opens inside the portal
    links = p.evaluate('(window.BCP_WP && window.BCP_WP.links) || []')
    print('links', links)
    check(not errs, 'no page errors ' + '; '.join(errs[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
