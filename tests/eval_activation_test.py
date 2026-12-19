"""Coach evaluations: the evaluator can send a coach who hasn't activated their account a fresh activation email."""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins(); BCP_Mail_Guard::clear(); BCP_Plugin::update_settings(array("email_mode"=>"hold"));'
    ' $u=BCP_Store::get("s_users","u-c4"); $u["status"]="invited"; $u["activation"]=array("code"=>"OLDCODE9","createdAt"=>"2026-11-01T09:00:00","expiresAt"=>"2026-11-15T09:00:00"); BCP_Store::put("s_users","u-c4",$u);')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def login(b, who):
    ctx = b.new_context(viewport={'width': 1366, 'height': 900})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(800)
    return ctx, p, errs
with sync_playwright() as pw:
    b = pw.chromium.launch()
    ctx, p, errs = login(b, 'sarah.lin@example.ca')
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='My Evaluation Assignments').click(); p.wait_for_timeout(600)
    p.get_by_role('button', name='Priya Shah').first.click() if p.get_by_role('button', name='Priya Shah').count() else p.locator('button', has_text='Priya Shah').first.click()
    p.wait_for_timeout(600)
    body = p.inner_text('main')
    check('Priya hasn’t activated their portal account yet' in body and 'priya.shah@example.ca' in body, 'the evaluator sees that the coach hasn’t activated, and where the email goes')
    p.get_by_role('button', name='Send activation email').click(); p.wait_for_timeout(1500)
    u = json.loads(php('echo json_encode(BCP_Store::get("s_users","u-c4"));'))
    log = json.loads(php('echo json_encode(BCP_Mail_Guard::entries());'))
    check(u['activation']['code'] != 'OLDCODE9' and log and 'priya.shah@example.ca' in log[0]['to'] and u['activation']['code'] in log[0]['body'], 'a fresh activation email goes to the coach (held here by the email settings)')
    check('Activation email sent to priya.shah@example.ca' in p.inner_text('body') and p.get_by_role('button', name='Send again').count() == 1, 'the evaluator is told it was sent')
    p.locator('button', has_text='All evaluations').first.click() if p.locator('button', has_text='All evaluations').count() else None
    nonce = p.evaluate('BCP_WP.nonce')
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/activate/send', data=json.dumps({'userId': 'u-c5'}), headers={'Content-Type': 'application/json', 'X-WP-Nonce': nonce})
    check(r.status == 400 and 'already activated' in r.json()['message'], 'nothing is sent to a coach who has already activated')
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/activate/send', data=json.dumps({'userId': 'u-b7'}), headers={'Content-Type': 'application/json', 'X-WP-Nonce': nonce})
    check(r.status == 403, 'an evaluator can’t send activation emails to members they aren’t evaluating')
    check(not errs, 'no page errors ' + '; '.join(errs[:2]))
    ctx.close()
    ctx, p, errs = login(b, 'marc.belanger@example.ca')
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/activate/send', data=json.dumps({'userId': 'u-c4'}), headers={'Content-Type': 'application/json', 'X-WP-Nonce': p.evaluate('BCP_WP.nonce')})
    check(r.status == 403, 'other coaches can’t send it')
    ctx.close()
    ctx, p, errs = login(b, 'philippe.stlaurent@example.ca')
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/activate/send', data=json.dumps({'userId': 'u-c4'}), headers={'Content-Type': 'application/json', 'X-WP-Nonce': p.evaluate('BCP_WP.nonce')})
    check(r.status == 200, 'Boxing Canada administrators can send it too')
    ctx.close(); b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
