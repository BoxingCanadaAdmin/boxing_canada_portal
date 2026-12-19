"""A page left open past the WordPress nonce lifetime still saves: the portal fetches a fresh nonce."""
import json, sys
from playwright.sync_api import sync_playwright
BASE = 'http://localhost:8080'
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context()
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000)
    st = p.evaluate("fetch(window.BCP_WP.rest+'sync?since=0',{headers:{'X-WP-Nonce':'0123456789'}}).then(r=>r.json()).then(j=>j.code)")
    check(st == 'rest_cookie_invalid_nonce', f'an expired token is refused ({st})')
    old = p.evaluate("window.BCP_WP.nonce = '0123456789'")
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='Registered Participants', exact=True).click(); p.wait_for_timeout(800)
    # make a change: add an administrator (saves a user and an email)
    p.get_by_role('button', name='Add administrator').click()
    dlg = p.locator('[role="dialog"]').last
    dlg.get_by_role('button', name='Someone new').click()
    dlg.get_by_label('First name').fill('Nonce'); dlg.get_by_label('Last name').fill('Tester'); dlg.get_by_label('Email').fill('nonce.tester@example.ca')
    dlg.get_by_role('button', name='Add and send activation email').click()
    p.wait_for_timeout(3000)
    new = p.evaluate('window.BCP_WP.nonce')
    check(new != '0123456789', 'a fresh token was fetched')
    body = p.inner_text('body')
    check('Cookie check failed' not in body and 'sign-in has expired' not in body, 'no error shown')
    users = ctx.request.get(BASE + '/wp-json/bcp/v1/sync?since=0', headers={'X-WP-Nonce': new}).json()
    check(any(d['c'] == 's_users' and (d.get('data') or {}).get('email') == 'nonce.tester@example.ca' for d in users['docs']), 'the change was saved')
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
