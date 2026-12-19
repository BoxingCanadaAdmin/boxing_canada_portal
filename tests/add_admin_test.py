"""Add NSO and PTSO administrators from Members & Approvals."""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__))
WPCLI = os.path.join(HERE, 'wpcli.php')
BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'
os.makedirs(SHOTS, exist_ok=True)
subprocess.run(['php', WPCLI, 'BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins();'], check=True)
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def users():
    out = subprocess.run(['php', WPCLI, 'echo wp_json_encode(array_values(BCP_Store::all("s_users")));'], capture_output=True, text=True).stdout
    return json.loads(out[out.index('['):])
def outbox():
    out = subprocess.run(['php', WPCLI, 'echo wp_json_encode(array_values(BCP_Store::all("s_outbox")));'], capture_output=True, text=True).stdout
    return json.loads(out[out.index('['):])

with sync_playwright() as pw:
    b = pw.chromium.launch()
    ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    errors = []
    def login(ident):
        ctx.clear_cookies()
        r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': ident, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
        assert r.ok, r.text()
    def open_users():
        p = ctx.new_page()
        p.on('pageerror', lambda e: errors.append(str(e)))
        p.goto(BASE + '/portal/?subtabs=off')
        p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000)
        p.wait_for_timeout(1200)
        p.locator('nav[aria-label="Sections"]').get_by_role('button', name='Registered Participants', exact=True).click()
        p.wait_for_timeout(800)
        return p
    def wait_saved(p):
        p.wait_for_timeout(1500)
        p.wait_for_function("!document.body.innerText.includes('Saving')", timeout=20000)
        p.wait_for_timeout(500)

    login('philippe.stlaurent@example.ca')
    p = open_users()
    check('Administrators' in p.inner_text('main'), 'Administrators section shown to NSO')
    # 1. someone new as PTSO admin for Manitoba
    p.get_by_role('button', name='Add administrator').click()
    dlg = p.locator('[role="dialog"]').last
    dlg.locator('select').first.select_option('ptso')
    dlg.locator('select').nth(1).select_option('MB')
    dlg.get_by_role('button', name='Someone new').click()
    dlg.get_by_label('First name').fill('Mona'); dlg.get_by_label('Last name').fill('Admin'); dlg.get_by_label('Email').fill('mona.admin@example.ca')
    p.screenshot(path=SHOTS + 'add_admin_new.png')
    dlg.get_by_role('button', name='Add and send activation email').click()
    wait_saved(p)
    u = next((x for x in users() if x.get('email') == 'mona.admin@example.ca'), None)
    check(u and u['role'] == 'ptso' and u['province'] == 'MB' and u['status'] == 'invited' and u.get('activation', {}).get('code'), 'new PTSO admin created and invited')
    mail = [m for m in outbox() if m.get('userId') == (u or {}).get('id')]
    check(mail and 'PTSO Administrator' in mail[0]['body'], 'admin activation email queued')
    # 2. existing coach becomes NSO admin and keeps coach role
    coach = next(x for x in users() if x['role'] == 'coach' and x['status'] == 'approved' and x.get('email'))
    p.get_by_role('button', name='Add administrator').click()
    dlg = p.locator('[role="dialog"]').last
    dlg.get_by_label('Find the registered participant').fill(coach['email'])
    dlg.locator('ul button').first.click()
    txt = dlg.inner_text()
    check('keep their coach membership' in txt, 'shows that coach membership is kept')
    p.screenshot(path=SHOTS + 'add_admin_member.png')
    dlg.get_by_role('button', name='Make NSO Administrator').click()
    wait_saved(p)
    c2 = next(x for x in users() if x['id'] == coach['id'])
    check(c2['role'] == 'nsoadmin' and 'coach' in (c2.get('roles') or []), f"coach is NSO admin and keeps coach ({c2['role']}, {c2.get('roles')})")
    main = p.inner_text('main')
    check('Mona Admin' in main and 'Not activated yet' in main, 'administrators list shows the new admin')
    p.close()

    # 3. PTSO adds for own province; other province refused by the server
    login('claire.vance@example.ca')
    p = open_users()
    p.get_by_role('button', name='Add administrator').click()
    dlg = p.locator('[role="dialog"]').last
    check(dlg.locator('select').first.is_disabled(), 'PTSO cannot choose NSO')
    dlg.get_by_role('button', name='Someone new').click()
    dlg.get_by_label('First name').fill('Otto'); dlg.get_by_label('Last name').fill('Ontario'); dlg.get_by_label('Email').fill('otto.on@example.ca')
    dlg.get_by_role('button', name='Add and send activation email').click()
    wait_saved(p)
    o = next((x for x in users() if x.get('email') == 'otto.on@example.ca'), None)
    check(o and o['role'] == 'ptso' and o['province'] == 'ON', 'PTSO added own-province administrator')
    res = p.evaluate("""fetch(window.BCP_WP.rest+'write',{method:'POST',headers:{'X-WP-Nonce':window.BCP_WP.nonce,'Content-Type':'application/json'},body:JSON.stringify({ops:[{c:'s_users',id:'u-hack1',data:{id:'u-hack1',firstName:'X',lastName:'Y',email:'x@y.ca',role:'ptso',province:'BC',status:'invited'}}]})}).then(r=>r.json())""")
    check(res['results'][0]['status'] == 'denied', 'PTSO cannot add an administrator for another province')
    p.close()
    check(not errors, 'no page errors: ' + '; '.join(errors[:3]))
    b.close()
print('FAILED' if fails else 'ALL PASSED')
sys.exit(1 if fails else 0)
