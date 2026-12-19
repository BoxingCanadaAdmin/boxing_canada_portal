"""Administrators can activate a member's portal account for them without any email: a link to pass on, or a password."""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins(); BCP_Mail_Guard::clear(); BCP_Plugin::update_settings(array("email_mode"=>"hold"));'
    ' foreach (array("u-c4","u-b7") as $id) { $u=BCP_Store::get("s_users",$id); $u["status"]="invited"; $u["activation"]=array("code"=>"OLDCODE9","createdAt"=>"2026-11-01T09:00:00","expiresAt"=>"2026-11-15T09:00:00"); BCP_Store::put("s_users",$id,$u); }')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def user(i): return json.loads(php('echo json_encode(BCP_Store::get("s_users","%s"));' % i))
def login(b, who, pw='Password123!'):
    ctx = b.new_context(viewport={'width': 1366, 'height': 900})
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who, 'password': pw}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_timeout(1500)
    return ctx, p, errs, r
def api(ctx, p, path, body):
    return ctx.request.post(BASE + '/wp-json/bcp/v1/' + path, data=json.dumps(body), headers={'Content-Type': 'application/json', 'X-WP-Nonce': p.evaluate('BCP_WP.nonce')})
with sync_playwright() as pw:
    b = pw.chromium.launch()
    ctx, p, errs, _ = login(b, 'philippe.stlaurent@example.ca')
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='Registered Participants').click(); p.wait_for_timeout(600)
    p.get_by_placeholder('Search name, ID, email, club or NCCP #').fill('Priya'); p.wait_for_timeout(400)
    row = p.locator('tr', has_text='Priya Shah')
    check(row.get_by_role('button', name='Activate', exact=True).count() == 1, 'the member directory offers Activate for a member who hasn’t activated')
    row.get_by_role('button', name='Activate', exact=True).click(); p.wait_for_timeout(300)
    p.get_by_role('button', name='Create activation link').click(); p.wait_for_timeout(1200)
    link = p.get_by_label('Activation link').input_value()
    u = user('u-c4')
    check(u['activation']['code'] != 'OLDCODE9' and link.endswith('#activate-' + u['activation']['code']), 'a fresh activation link is shown to the administrator')
    check(not json.loads(php('echo json_encode(BCP_Mail_Guard::entries());')), 'no email is sent or held for it')
    p.get_by_role('button', name='Done').click(); p.wait_for_timeout(300)
    # the member uses the link and chooses their own password
    m = b.new_context(); r = m.request.post(BASE + '/wp-json/bcp/v1/activate', data=json.dumps({'code': u['activation']['code'], 'password': 'PriyaOwn123'}), headers={'Content-Type': 'application/json'})
    check(r.status == 200 and user('u-c4')['status'] == 'approved', 'the member activates with that link and their own password'); m.close()
    # activate now with a password
    p.get_by_placeholder('Search name, ID, email, club or NCCP #').fill(''); p.get_by_placeholder('Search name, ID, email, club or NCCP #').fill(user('u-b7')['lastName']); p.wait_for_timeout(400)
    row = p.locator('tr', has_text=user('u-b7')['firstName'])
    row.get_by_role('button', name='Activate', exact=True).click(); p.wait_for_timeout(300)
    p.get_by_text('Activate now with a password I choose').click()
    p.get_by_label('Password', exact=True).fill('short'); p.get_by_role('button', name='Activate now').click(); p.wait_for_timeout(800)
    check('at least 8 characters' in p.inner_text('[role=dialog]'), 'a short password is refused')
    p.get_by_role('button', name='Suggest one').click(); pw1 = p.get_by_label('Password', exact=True).input_value()
    p.get_by_role('button', name='Activate now').click(); p.wait_for_timeout(1500)
    dlg = p.inner_text('[role=dialog]')
    b7 = user('u-b7')
    check(len(pw1) == 12 and pw1 in dlg and 'account is active' in dlg and b7['status'] == 'approved' and b7.get('activatedBy'), 'the account is active at once and the sign-in details are shown')
    check(not json.loads(php('echo json_encode(BCP_Mail_Guard::entries());')), 'still no email')
    check(not errs, 'no page errors ' + '; '.join(errs[:2]))
    r = api(ctx, p, 'activate/admin', {'userId': 'u-b7', 'mode': 'link'})
    check(r.status == 400 and 'already activated' in r.json()['message'], 'an activated account can’t be activated again')
    ctx.close()
    m, mp, _, r = login(b, b7['email'], pw1)
    check(r.status == 200, 'the member signs in with the password the administrator chose'); m.close()
    # who may do it
    php('$u=BCP_Store::get("s_users","u-c5"); $u["status"]="invited"; BCP_Store::put("s_users","u-c5",$u);')
    ctx, p, errs, _ = login(b, 'sarah.lin@example.ca')
    check(api(ctx, p, 'activate/admin', {'userId': 'u-c5', 'mode': 'link'}).status == 403, 'a coach or evaluator can’t do it'); ctx.close()
    ptso = json.loads(php('echo json_encode(array_values(array_filter(BCP_Store::all("s_users"), function($u){return $u["role"]==="ptso" && $u["status"]==="approved";}))[0]);'))
    other = json.loads(php('echo json_encode(array_values(array_filter(BCP_Store::all("s_users"), function($u){return $u["role"]==="boxer" && $u["province"]!=="%s";}))[0]);' % ptso['province']))
    php('$u=BCP_Store::get("s_users","%s"); $u["status"]="invited"; BCP_Store::put("s_users","%s",$u);' % (other['id'], other['id']))
    ctx, p, errs, _ = login(b, ptso['email'])
    check(api(ctx, p, 'activate/admin', {'userId': other['id'], 'mode': 'link'}).status == 403, 'a PTSO administrator can’t activate members of another province'); ctx.close()
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
