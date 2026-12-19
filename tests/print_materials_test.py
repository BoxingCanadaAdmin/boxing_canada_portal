"""Members › Print: Record Book stickers (by membership and NEED BOXING BOOK), mailing label, card; prints are logged."""
import json, os, re, subprocess, sys, tempfile
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__))
WPCLI = os.path.join(HERE, 'wpcli.php')
BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'
def php(code): return subprocess.run(['php', WPCLI, code], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins();'
    # fictional members: a boxer+official who needs books; a boxer with no answer; a coach
    ' $set=function($id,$t){ $u=BCP_Store::get("s_users",$id); $u["trackie"]=array_merge(isset($u["trackie"])?(array)$u["trackie"]:array(),$t); BCP_Store::put("s_users",$id,$u); };'
    ' $set("u-b1", array("MEMBER #"=>"ON-2026-CS-M-7499-112233","MEMBERSHIP TYPE"=>"Senior  Official","NEED BOXING BOOK"=>"Yes","CLUB NAME"=>"Club de boxe Les Champions de Saint-Jean-sur-Richelieu","ADDRESS"=>"4560, boulevard du Séminaire Nord","ADDRESS 2"=>"app. 1207","CITY"=>"Saint-Jean-sur-Richelieu","PROVINCE/TERRITORY/STATE"=>"Quebec","POSTAL CODE"=>"j2w2r9","COUNTRY"=>"Canada"));'
    ' $set("u-b2", array("MEMBER #"=>"ON-2026-CJ-F-7500-112234","MEMBERSHIP TYPE"=>"Junior C","CLUB NAME"=>"Bytown Boxing Club","ADDRESS"=>"123 Laurier Ave W","CITY"=>"Ottawa","PROVINCE/TERRITORY/STATE"=>"Ontario","POSTAL CODE"=>"K1P 5J6","COUNTRY"=>"Canada"));'
    ' $set("u-c1", array("MEMBERSHIP TYPE"=>"Coach"));')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
out = tempfile.mkdtemp()
users = {u['id']: u for u in json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_users")));').strip())}
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1100}, accept_downloads=True)
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errors = []; p.on('pageerror', lambda e: errors.append(str(e)))
    p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1000)
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='Registered Participants', exact=True).click(); p.wait_for_timeout(500)
    def open_print(name):
        p.get_by_placeholder('Search name, ID, email, club or NCCP #').fill(name); p.wait_for_timeout(400)
        p.locator('tr', has_text=name).filter(has=p.get_by_role('button', name='Membership record')).first.get_by_role('button', name='Print', exact=True).click()
        return p.locator('[role="dialog"]').last
    dlg = open_print(users['u-b1']['firstName'] + ' ' + users['u-b1']['lastName'])
    p.wait_for_timeout(1500)
    t = dlg.inner_text()
    check('Boxing book' in t and 'Officiating book' in t, 'boxer + official: one set per book')
    n = dlg.locator('img.w-\\[228px\\]').count(); check(n == 7, f'6 stickers + mailing label previewed ({n})')
    p.screenshot(path=SHOTS + 'print_materials.png')
    with p.expect_download() as dl: dlg.get_by_role('button', name=re.compile(r'^Print 6 stickers')).click()
    sp = os.path.join(out, 's.pdf'); dl.value.save_as(sp)
    info = subprocess.run(['pdfinfo', sp], capture_output=True, text=True).stdout
    check(re.search(r'Pages:\s+6\b', info) and '215.433 x 70.866' in info, '6 label pages of 76 × 25 mm: ' + info[-300:].replace(chr(10), ' '))
    subprocess.run(['pdftoppm', '-r', '203', '-png', sp, os.path.join(SHOTS, 'sticker_pdf')], check=True)
    with p.expect_download() as dl: dlg.get_by_role('button', name='Print mailing label (PDF)').click()
    ap = os.path.join(out, 'a.pdf'); dl.value.save_as(ap)
    subprocess.run(['pdftoppm', '-r', '203', '-png', ap, os.path.join(SHOTS, 'address_pdf')], check=True)
    p.wait_for_timeout(2000)
    u = next(x for x in json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_users")));').strip()) if x['id'] == 'u-b1')
    kinds = [m['kind'] for m in u.get('materials', [])]
    check(kinds == ['stickers', 'address'], f'prints recorded on the member ({kinds})')
    check('Last printed' in dlg.inner_text(), 'last printed shown')
    dlg.get_by_role('button', name='Done').click(); p.wait_for_timeout(300)
    p.get_by_placeholder('Search name, ID, email, club or NCCP #').fill('')
    # boxer with blank NEED BOXING BOOK -> member ID only
    dlg = open_print(users['u-b2']['firstName'] + ' ' + users['u-b2']['lastName']); p.wait_for_timeout(1200)
    check('Participant ID sticker only' in dlg.inner_text() and dlg.get_by_role('button', name=re.compile(r'^Print 1 sticker')).count() == 1, 'blank book answer: member ID sticker only')
    dlg.get_by_role('button', name='Done').click(); p.wait_for_timeout(300)
    dlg = open_print(users['u-c1']['firstName'] + ' ' + users['u-c1']['lastName']); p.wait_for_timeout(800)
    check('doesn’t get stickers' in dlg.inner_text(), 'coach gets no stickers')
    check(not errors, 'no page errors: ' + '; '.join(errors[:3]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
