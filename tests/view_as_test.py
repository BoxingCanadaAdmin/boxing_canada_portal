"""An NSO Administrator opens the portal as a registered participant: only looking unless changes are turned on, never with
the administrator's own rights, and nobody else can do it."""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins(); delete_option("bcp_view_as_log"); BCP_Plugin::update_settings(array("email_mode"=>"hold","view_as"=>1));'
    ' require_once ABSPATH."wp-admin/includes/user.php"; $u=BCP_Store::get("s_users","u-c4"); $w=BCP_Accounts::wp_user_for($u); if ($w) { wp_delete_user($w->ID); } $u["status"]="invited"; BCP_Store::put("s_users","u-c4",$u);')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def user(i): return json.loads(php('echo json_encode(BCP_Store::get("s_users","%s"));' % i))
def log(): return json.loads(php('echo json_encode(BCP_View_As::entries());'))
def ctx_for(b, who, **kw):
    ctx = b.new_context(viewport=kw.pop('viewport', {'width': 1366, 'height': 900}))
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    assert r.status == 200, r.text()
    return ctx
def page(ctx, q=''):
    p = ctx.new_page(); p.errs = []; p.on('pageerror', lambda e: p.errs.append(str(e)))
    p.goto(BASE + '/portal/' + q); p.wait_for_timeout(1800); return p
def call(p, path, body=None, h=None, method=None):
    return p.evaluate('''async ([path, body, h, method]) => { const r = await fetch(BCP_WP.rest + path, { method: method || (body ? 'POST' : 'GET'), headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': BCP_WP.nonce, ...h }, body: body ? JSON.stringify(body) : undefined }); let j = null; try { j = await r.json(); } catch (e) {} return { s: r.status, j }; }''', [path, body, h or {}, method])
V = lambda i, c='0', r='': {'X-BCP-View-As': i, 'X-BCP-View-Changes': c, 'X-BCP-View-Role': r}
b1 = user('u-b1'); name = b1['firstName'] + ' ' + b1['lastName']
with sync_playwright() as pw:
    b = pw.chromium.launch()
    adm = ctx_for(b, 'philippe.stlaurent@example.ca'); p = page(adm, '?subtabs=off')
    open_section(p, 'Registered Participants'); p.wait_for_timeout(500)
    p.get_by_placeholder('Search name, ID, email, club or NCCP #').fill(b1['membershipId']); p.wait_for_timeout(400)
    with adm.expect_page() as pi: p.locator('tr', has_text=name).get_by_role('button', name='View as', exact=True).click()
    v = pi.value; v.errs = []; v.on('pageerror', lambda e: v.errs.append(str(e))); v.wait_for_timeout(2000)
    bar = v.get_by_test_id('view-as-bar')
    check(name in bar.inner_text() and 'Viewing only' in bar.inner_text(), 'View as opens a new tab with a bar naming the person')
    check(name in v.get_by_test_id('user-identity').inner_text(), 'the page is that person’s own portal')
    if len(sys.argv) > 1: v.screenshot(path=sys.argv[1])

    # exactly what they see themselves
    own = ctx_for(b, b1['email']); o = page(own)
    tabs = lambda q: [t.strip() for t in q.locator('nav[aria-label="Sections"] > div').first.locator('button').all_inner_texts()]
    check(tabs(v) == tabs(o) and len(tabs(o)) > 1, 'the same sections as when they sign in themselves: %s' % tabs(v))
    norm = lambda r: sorted(json.dumps(d, sort_keys=True) for d in r['j']['docs'])
    mine, seen = call(o, 'sync?since=0'), call(v, 'sync?since=0', None, V('u-b1'))
    check(norm(mine) == norm(seen) and seen['j']['role'] == 'boxer', 'the same records, no more and no less (%d)' % len(seen['j']['docs']))
    check(o.evaluate('[JSON.stringify(BCP_WP.apps), JSON.stringify(BCP_WP.links)]') == v.evaluate('[JSON.stringify(BCP_WP.apps), JSON.stringify(BCP_WP.links)]'), 'the same apps and links')
    check(len(call(p, 'sync?since=0')['j']['docs']) > len(seen['j']['docs']), 'the administrator’s own tab still has everything')

    # only viewing
    ops = {'ops': [{'c': 's_users', 'id': 'u-b1', 'data': {**{k: x for k, x in b1.items() if k != 'password'}, 'phone': '555-0100'}}]}
    before = user('u-b1')
    r = call(v, 'write', ops, V('u-b1'))
    check(r['s'] == 200 and r['j']['results'][0]['status'] == 'denied' and user('u-b1') == before, 'a change is refused while only viewing')
    check(call(v, 'write', ops, {'X-BCP-View-As': 'u-b1'})['j']['results'][0]['status'] == 'denied', 'also when the request doesn’t say whether changes are on')
    check(call(v, 'write', {'ops': [{'c': 's_notifications', 'id': 'x', 'data': {}}]}, V('u-b1'))['j']['results'][0]['status'] == 'skip', 'marking a notification read is left out quietly')
    cards = php('echo count(BCP_Store::all("s_cards"));')
    call(v, 'cards/mine', {}, V('u-b1'))
    check(cards == php('echo count(BCP_Store::all("s_cards"));'), 'opening My card makes no new card while only viewing')
    check(call(v, 'files', {'requestId': 'x'}, V('u-b1'))['s'] == 403, 'uploads are refused while only viewing')
    for path, body in [('passkeys/list', None), ('passkeys/add/options', {}), ('me/role', {'role': 'coach'}), ('logout', {}), ('admin/password', {'userId': 'u-b2', 'password': 'Hacked1234'})]:
        check(call(v, path, body, V('u-b1', '1'))['s'] == 403, path + ' isn’t available while viewing, even with changes on')

    # with changes
    v.get_by_role('button', name='Turn on changes').click(); v.wait_for_timeout(200)
    v.get_by_role('dialog').get_by_role('button', name='Turn on changes').click(); v.wait_for_timeout(2200)
    check('Changes are on' in v.get_by_test_id('view-as-bar').inner_text(), 'changes can be turned on, after a warning')
    direct = call(o, 'write', {'ops': [{'c': 's_users', 'id': 'u-b2', 'data': {**user('u-b2'), 'club': 'X'}}]})['j']['results'][0]['status']
    check(call(v, 'write', {'ops': [{'c': 's_users', 'id': 'u-b2', 'data': {**user('u-b2'), 'club': 'X'}}]}, V('u-b1', '1'))['j']['results'][0]['status'] == direct == 'denied', 'with changes on they still can’t change someone else’s record')
    newc = [c for c in ['u-c1', 'u-c2', 'u-c5'] if c not in b1.get('selectedCoachIds', [])][0]
    rq = {'id': 'rel-vt', 'boxerId': 'u-b1', 'coachId': newc, 'type': 'start', 'status': 'pending_coach', 'requestedBy': 'u-b1', 'otherCoaches': [], 'at': '2026-10-24T10:00:00Z', 'pendingCoachAt': '2026-10-24T10:00:00Z', 'note': '', 'history': []}
    r = call(v, 'write', {'ops': [{'c': 's_coachRequests', 'id': 'rel-vt', 'data': rq}]}, V('u-b1', '1'))
    check(r['j']['results'][0]['status'] == 'ok', 'a change of their own is saved: ' + json.dumps(r['j']['results'][0])[:120])
    L = log(); aid = int(php('echo BCP_Accounts::wp_user_for(BCP_Store::get("s_users","u-s1"))->ID;'))
    check(any(x['what'] == 'saved' and x['detail'] == 's_coachRequests/rel-vt' and x['by'] == aid for x in L) and {'view', 'changes'} <= {x['what'] for x in L}, 'the log has who viewed, turned on changes and saved')
    check(not v.errs, 'no page errors ' + '; '.join(v.errs[:2]))

    # not activated yet
    n = page(adm, '?view_as=u-c4')
    check('haven’t activated' in n.get_by_test_id('view-as-bar').inner_text() and len(tabs(n)) > 1, 'someone who hasn’t activated can be viewed')
    check(user('u-c4')['status'] == 'invited' and php('echo BCP_Accounts::wp_user_for(BCP_Store::get("s_users","u-c4")) ? 1 : 0;') == '0', 'and stays not activated, with no website account made')
    check(n.evaluate('fetch(BCP_WP.rest + "sync?since=0", {headers: {"X-WP-Nonce": BCP_WP.nonce, "X-BCP-View-As": "u-c4"}}).then(r => r.json()).then(j => j.role)') == 'coach', 'with their own role')

    # who can't
    check(call(p, 'sync?since=0', None, V('u-s1'))['s'] == 403, 'an NSO Administrator can’t be viewed')
    for who in ('u-c1', 'u-p1'):
        c = ctx_for(b, user(who)['email']); q = page(c, '?view_as=u-b2')
        check(q.get_by_test_id('view-as-bar').count() == 0 and q.evaluate('BCP_WP.portalUserId') == who and call(q, 'sync?since=0', None, V('u-b2'))['s'] == 403, who + ' can’t view as anyone'); c.close()
    anon = b.new_context(); q = page(anon, '?view_as=u-b2')
    check(q.evaluate('BCP_WP.portalUserId') is None and call(q, 'sync?since=0', None, V('u-b2'))['s'] == 403, 'nobody can while signed out'); anon.close()
    php('BCP_Plugin::update_settings(array("view_as"=>0));')
    q = page(adm, '?view_as=u-b1')
    check(q.get_by_test_id('view-as-bar').count() == 0 and call(q, 'sync?since=0', None, V('u-b1'))['s'] == 403 and not q.evaluate('BCP_WP.canViewAs'), 'turned off in Settings, it stops at once')
    php('BCP_Plugin::update_settings(array("view_as"=>1));')

    # leaving, and a phone in French
    v.get_by_role('button', name='Stop viewing').click(); adm.pages[0].wait_for_timeout(1500)
    check(v.is_closed() or 'view_as' not in v.url, 'Stop viewing leaves it')
    check(call(p, 'sync?since=0')['j']['role'] == 'nsoadmin', 'the administrator is still signed in as themselves')
    ph = ctx_for(b, 'philippe.stlaurent@example.ca', viewport={'width': 390, 'height': 800}); q = page(ph, '?view_as=u-b1')
    q.evaluate("localStorage.setItem('bc-lang','fr')"); q.reload(); q.wait_for_timeout(1800)
    check('Vous voyez le portail en tant que ' + name in q.get_by_test_id('view-as-bar').inner_text() and q.evaluate('document.documentElement.scrollWidth') <= 390, 'the bar is in French and fits a phone')
    if len(sys.argv) > 2: q.screenshot(path=sys.argv[2])
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
