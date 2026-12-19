"""Import committees from the Committee app (Formal Voting plugin tables) onto the Boxing Canada page."""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__))
WPCLI = os.path.join(HERE, 'wpcli.php')
BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'
os.makedirs(SHOTS, exist_ok=True)
SETUP = r'''
BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins();
global $wpdb; $p = $wpdb->prefix . "fv_";
$wpdb->query("DROP TABLE IF EXISTS {$p}committees"); $wpdb->query("DROP TABLE IF EXISTS {$p}members");
$wpdb->query("CREATE TABLE {$p}committees (id INTEGER PRIMARY KEY, name TEXT, name_fr TEXT DEFAULT '', visibility TEXT DEFAULT 'closed')");
$wpdb->query("CREATE TABLE {$p}members (id INTEGER PRIMARY KEY, committee_id INTEGER, email TEXT, name TEXT, province TEXT DEFAULT '', role TEXT DEFAULT 'member')");
foreach (array(array(1,"Medical Committee"),array(2,"Hall of Fame Committee"),array(3,"Boxing Canada Member Meetings")) as $c) $wpdb->insert("{$p}committees", array("id"=>$c[0],"name"=>$c[1]));
foreach (array(array(1,"medical@boxingcanada.example","Dr. Elena Rostova","chair"),array(1,"new.doc@example.ca","Sam Doctor","member"),array(2,"hof@example.ca","Pat Famer","chair"),array(2,"sec@example.ca","Lee Writer","secretary"),array(3,"delegate@example.ca","Del Egate","member")) as $m) $wpdb->insert("{$p}members", array("committee_id"=>$m[0],"email"=>$m[1],"name"=>$m[2],"role"=>$m[3]));
'''
subprocess.run(['php', WPCLI, SETUP], check=True)
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)

with sync_playwright() as pw:
    b = pw.chromium.launch()
    ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    errors = []
    def login(ident):
        ctx.clear_cookies()
        r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': ident, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
        assert r.ok, r.text()
    def open_portal():
        p = ctx.new_page()
        p.on('pageerror', lambda e: errors.append(str(e)))
        p.goto(BASE + '/portal/?subtabs=off')
        p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000)
        p.wait_for_timeout(1500)
        return p

    login('claire.vance@example.ca')
    p = open_portal()
    st = p.evaluate("fetch(window.BCP_WP.rest+'committees',{headers:{'X-WP-Nonce':window.BCP_WP.nonce}}).then(r=>r.status)")
    check(st == 403, f'PTSO cannot read committees ({st})')
    p.close()

    login('philippe.stlaurent@example.ca')
    p = open_portal()
    p.locator('nav[aria-label="Sections"] button', has_text='Boxing Canada & PTSOs').first.click()
    p.wait_for_timeout(800)
    p.get_by_role('button', name='Edit this page').click()
    p.get_by_role('button', name='Import committees from the Committee app').click()
    p.wait_for_selector('text=Hall of Fame Committee')
    dlg = p.locator('[role="dialog"]').last
    txt = dlg.inner_text()
    check('On this page: registered participants will be replaced' in txt, 'existing Medical Committee recognised')
    boxes = dlg.locator('input[type=checkbox]')
    states = [boxes.nth(i).is_checked() for i in range(boxes.count())]
    check(states == [False, True, True], f'member meetings unticked by default {states}')
    p.screenshot(path=SHOTS + 'committee_import.png')
    dlg.get_by_role('button', name='Import 2 committees').click()
    p.wait_for_timeout(500)
    p.get_by_role('button', name='Save & publish').click()
    p.wait_for_timeout(2500)
    main = p.inner_text('main')
    check('Hall of Fame Committee' in main and 'Pat Famer' in main and 'Lee Writer' in main, 'Hall of Fame added with members')
    check('Sam Doctor' in main, 'Medical Committee gets new member')
    check('Del Egate' not in main, 'member meetings not imported')
    check('hof@example.ca' in main, 'NSO sees contacts')
    p.screenshot(path=SHOTS + 'committee_import_after.png', full_page=True)
    p.close()

    # re-import is idempotent: no duplicate groups
    p = open_portal()
    p.locator('nav[aria-label="Sections"] button', has_text='Boxing Canada & PTSOs').first.click()
    p.wait_for_timeout(800)
    p.get_by_role('button', name='Edit this page').click()
    p.get_by_role('button', name='Import committees from the Committee app').click()
    p.wait_for_selector('text=Hall of Fame Committee')
    p.locator('[role="dialog"]').last.get_by_role('button', name='Import 2 committees').click()
    p.wait_for_timeout(300)
    p.get_by_role('button', name='Save & publish').click()
    p.wait_for_timeout(2500)
    main = p.inner_text('main')
    check(main.count('Hall of Fame Committee') == 1 and main.count('Sam Doctor') == 1, 're-import makes no duplicates')
    p.close()

    ctx.clear_cookies()
    p = ctx.new_page(); p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_timeout(2500)
    btn = p.locator('nav[aria-label="Sections"] button', has_text='Boxing Canada & PTSOs')
    if btn.count():
        btn.first.click(); p.wait_for_timeout(800)
        pub = p.inner_text('body')
        check('Pat Famer' in pub and 'hof@example.ca' not in pub, 'public sees names but not imported emails')
    else:
        print('SKIP public view not reachable')
    p.close()
    check(not errors, 'no page errors: ' + '; '.join(errors[:3]))
    b.close()
print('FAILED' if fails else 'ALL PASSED')
sys.exit(1 if fails else 0)
