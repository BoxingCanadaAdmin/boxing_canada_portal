"""Cards for a CR80 card printer (Magicard Pronto 100): a PDF with one exact-size card per page."""
import json, os, re, subprocess, sys, tempfile
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__))
WPCLI = os.path.join(HERE, 'wpcli.php')
BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'
subprocess.run(['php', WPCLI, 'BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins(); foreach(BCP_Store::all("s_users") as $id=>$u){ if($u && $u["firstName"]==="Tyler" && $u["lastName"]==="Fortin"){ $u["trackie"]=array_merge(isset($u["trackie"])?(array)$u["trackie"]:array(), array("MEMBER #"=>"ON-2026-CS-M-99999-123456", "MEMBERSHIP TYPE"=>"Coach  Senior")); BCP_Store::put("s_users",$id,$u); } }'], check=True)
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
out = tempfile.mkdtemp()
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000}, accept_downloads=True)
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errors = []; p.on('pageerror', lambda e: errors.append(str(e)))
    p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1000)
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='Registered Participants', exact=True).click(); p.wait_for_timeout(800)
    p.get_by_role('button', name='Manage cards').click()
    p.get_by_label('Search registered participants for cards').fill('Tyler')
    p.wait_for_timeout(300)
    p.get_by_role('button', name=re.compile(r'^Issue cards \(\d+')).click(); p.wait_for_timeout(2500)
    p.get_by_label('Search registered participants for cards').fill('')
    p.locator('select', has=p.locator('option', has_text='Card printer: Magicard')).select_option('cr80')
    p.wait_for_timeout(300)
    check('Printing on the Magicard Pronto 100' in p.inner_text('main'), 'printer instructions shown')
    p.get_by_label('Search registered participants for cards').fill('Tyler'); p.wait_for_timeout(300)
    with p.expect_download(timeout=60000) as dl:
        p.get_by_role('button', name=re.compile(r'^Download PDF for card printer')).click()
    path = os.path.join(out, 'cards.pdf'); dl.value.save_as(path)
    info = subprocess.run(['pdfinfo', path], capture_output=True, text=True).stdout
    print(info)
    pages = int(re.search(r'Pages:\s+(\d+)', info).group(1)); n = int(re.search(r'card printer \((\d+)', p.inner_text('main')).group(1)); check(pages == n, f'one page per card ({pages} pages, {n} cards)')
    check('242.646 x 153.071 pts' in info, 'page is exactly CR80 (85.6 × 54 mm)')
    subprocess.run(['pdftoppm', '-r', '300', '-png', path, os.path.join(SHOTS, 'card_printer')], check=True)
    q = subprocess.run(['qpdf', '--check', path], capture_output=True, text=True)
    check(q.returncode == 0, 'PDF is valid: ' + q.stdout[-120:])
    # remembered choice
    p.reload(); p.wait_for_selector('nav[aria-label="Sections"]'); p.wait_for_timeout(800)
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='Registered Participants', exact=True).click(); p.wait_for_timeout(500)
    p.get_by_role('button', name='Manage cards').click()
    check('Printing on the Magicard Pronto 100' in p.inner_text('main'), 'card printer layout remembered')
    check(not errors, 'no page errors: ' + '; '.join(errors[:3]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
