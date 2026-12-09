"""Members › Batch printing: not printed yet, or bought between dates; labels + cards PDFs; mark as printed."""
import json, os, re, subprocess, sys, tempfile
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__))
WPCLI = os.path.join(HERE, 'wpcli.php')
BASE = 'http://localhost:8080'
def php(code): return subprocess.run(['php', WPCLI, code], capture_output=True, text=True, check=True).stdout
# every member gets a Trackie membership bought on a date; three boxers bought Feb 1-7, one needs a book
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins();'
    ' $i=0; foreach(BCP_Store::all("s_users") as $id=>$u){ if(!$u || in_array($u["role"],array("nsoadmin","ptso"))) continue; $i++; $t=isset($u["trackie"])?(array)$u["trackie"]:array();'
    ' $t["MEMBER #"]="ON-2026-CS-M-".(50000+$i)."-".(900000+$i); $t["NSO EXPIRY"]="2026-12-31"; $t["REGISTRATION DATE"]=$i<=3?"2026-02-0".($i+1)." 10:00:00":"2026-05-10 10:00:00";'
    ' $t["MEMBERSHIP TYPE"]=$u["role"]==="boxer"?"Senior":($u["role"]==="official"?"Official":"Coach"); $t["NEED BOXING BOOK"]=$i===1?"Yes":""; $t["ADDRESS"]="1 Test St"; $t["CITY"]="Ottawa"; $t["PROVINCE/TERRITORY/STATE"]="Ontario"; $t["POSTAL CODE"]="K1A0A1"; $t["COUNTRY"]="Canada";'
    ' $u["trackie"]=$t; BCP_Store::put("s_users",$id,$u); }')
users = json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_users")));').strip())
febs = [u for u in users if (u.get('trackie') or {}).get('REGISTRATION DATE', '').startswith('2026-02')]
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
out = tempfile.mkdtemp()
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1100}, accept_downloads=True)
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errors = []; p.on('pageerror', lambda e: errors.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1000)
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='Members', exact=True).click(); p.wait_for_timeout(500)
    sec = p.locator('section', has_text='Batch printing').first
    sec.get_by_role('button', name='Open batch printing').click(); p.wait_for_timeout(800)
    def nums():
        t = sec.inner_text(); m = {}
        for l in ['Members', 'Cards', 'Stickers', 'Mailing labels']:
            r = re.search(r'([\d,]+)\s*\n\s*' + l + r'\b', t); m[l] = int(r.group(1).replace(',', '')) if r else None
        return m
    n0 = nums(); print('not printed yet:', n0)
    check(n0['Members'] and n0['Cards'] == n0['Members'] and n0['Mailing labels'] == n0['Members'], 'every current member has a card and label to print')
    # date range Feb 1-7
    sec.get_by_role('button', name='Bought between dates').click()
    sec.get_by_label('From', exact=True).fill('2026-02-01'); sec.get_by_label('To', exact=True).fill('2026-02-07'); p.wait_for_timeout(500)
    n1 = nums(); print('Feb 1-7:', n1)
    exp_st = sum(3 if (u['trackie'].get('NEED BOXING BOOK') == 'Yes' and u['trackie']['MEMBERSHIP TYPE'] in ('Senior', 'Official')) else (1 if u['trackie']['MEMBERSHIP TYPE'] in ('Senior', 'Official') else 0) for u in febs)
    check(n1['Members'] == len(febs) and n1['Stickers'] == exp_st, f'Feb 1-7: {len(febs)} members, {exp_st} stickers')
    with p.expect_download() as dl: sec.get_by_role('button', name=re.compile(r'^Labels for the Polono')).click()
    lp = os.path.join(out, 'l.pdf'); dl.value.save_as(lp)
    pages = int(re.search(r'Pages:\s+(\d+)', subprocess.run(['pdfinfo', lp], capture_output=True, text=True).stdout).group(1))
    check(pages == n1['Stickers'] + n1['Mailing labels'], f'label PDF has every sticker and mailing label ({pages})')
    with p.expect_download(timeout=60000) as dl: sec.get_by_role('button', name=re.compile(r'^Cards for the Magicard')).click()
    cp = os.path.join(out, 'c.pdf'); dl.value.save_as(cp)
    cpages = int(re.search(r'Pages:\s+(\d+)', subprocess.run(['pdfinfo', cp], capture_output=True, text=True).stdout).group(1))
    check(cpages == n1['Cards'], f'card PDF has one page per card ({cpages})')
    p.wait_for_timeout(1500)
    sec.get_by_role('button', name=re.compile(r'^Mark as printed')).click(); p.wait_for_timeout(3000)
    n2 = nums(); print('after marking:', n2)
    check(n2['Members'] == 0 or 'Nothing to print' in sec.inner_text(), 'Feb 1-7 left out once printed')
    sec.get_by_label(re.compile('Leave out what was already printed')).uncheck(); p.wait_for_timeout(400)
    check(nums()['Members'] == len(febs), 'unticking “leave out” reprints them')
    sec.get_by_role('button', name='Not printed yet').click(); p.wait_for_timeout(500)
    n3 = nums(); print('not printed yet now:', n3)
    check(n3['Members'] == n0['Members'] - len(febs), 'printed members drop off “not printed yet”')
    us = {u['id']: u for u in json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_users")));').strip())}
    m = us[febs[0]['id']].get('materials', [])
    check({x['kind'] for x in m} >= {'card', 'address'}, f'printed items logged on the member ({[x["kind"] for x in m]})')
    cards = json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_cards")));').strip())
    check(sum(1 for c in cards if c.get('printedAt')) == len(febs), 'cards marked printed')
    check(not errors, 'no page errors: ' + '; '.join(errors[:3]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
