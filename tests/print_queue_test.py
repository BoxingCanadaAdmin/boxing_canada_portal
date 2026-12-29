"""Members › Print queue: unprinted materials by province, 7- and 14-day alerts, printing a province in packing order."""
import datetime, json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section, section_button
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(code): return subprocess.run(['php', WPCLI, code], capture_output=True, text=True, check=True).stdout
day = lambda n: (datetime.date.today() - datetime.timedelta(days=n)).isoformat()
# fictional members: Ontario bought 3 days ago, Quebec 10 days ago, Nova Scotia 20 days ago, plus Ontario last year (before tracking)
spec = [('ON', 3, 6), ('QC', 10, 4), ('NS', 20, 3), ('ON', 400, 5)]
code = 'global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
code += ' foreach(BCP_Store::all("s_users") as $id=>$u){ if($u && !in_array($u["role"],array("nsoadmin","ptso"))){ $u["status"]="inactive"; BCP_Store::put("s_users",$id,$u);} }'
i = 0
for prov, ago, n in spec:
    for k in range(n):
        i += 1
        code += (f' BCP_Store::put("s_users","u-q{i}",array("id"=>"u-q{i}","firstName"=>"Pat{i}","lastName"=>"Queue{i:02d}","role"=>"{"official" if k == 0 else "boxer"}","status"=>"approved","province"=>"{prov}","email"=>"q{i}@example.ca",'
                 f'"trackie"=>array("MEMBER #"=>"{prov}-2026-CS-M-{60000+i}-{700000+i}","NSO EXPIRY"=>"{(datetime.date.today()+datetime.timedelta(days=200)).isoformat()}","REGISTRATION DATE"=>"{day(ago)} 10:00:00","MEMBERSHIP TYPE"=>"{"Official" if k == 0 else "Senior"}","NEED BOXING BOOK"=>"{"Yes" if k == 1 else ""}","ADDRESS"=>"1 Test St","CITY"=>"Town","PROVINCE/TERRITORY/STATE"=>"{prov}","POSTAL CODE"=>"A1A1A1","COUNTRY"=>"Canada")));')
php(code)
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000}, accept_downloads=True)
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errors = []; p.on('pageerror', lambda e: errors.append(str(e)))
    p.add_init_script("window.__printed = 0; const _a = Node.prototype.appendChild; Node.prototype.appendChild = function (n) { const r = _a.call(this, n); if (n && n.tagName === 'IFRAME') { try { n.contentWindow.print = () => { window.__printed++; window.__report = n.contentDocument.body.innerText; }; } catch (e) {} } return r; };")
    p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1200)
    nav = p.locator('nav[aria-label="Sections"]')
    check(p.get_by_text('Participant materials are overdue').count() == 0, 'no alert before tracking starts')
    open_section(p, 'Registered Participants', exact=True); p.wait_for_timeout(600)
    sec = p.locator('#print-queue')
    check('Start tracking from a date' in sec.inner_text(), 'asks for the date to start tracking')
    sec.get_by_label('Track memberships bought on or after').fill(day(60)); sec.get_by_role('button', name='Save').click(); p.wait_for_timeout(1500)
    rows = sec.locator('tbody tr')
    t = [rows.nth(k).inner_text() for k in range(rows.count())]; print(t)
    check(len(t) == 3 and t[0].startswith('Nova Scotia') and t[1].startswith('Québec') and t[2].startswith('Ontario'), 'one row per province, longest wait first; last year’s Ontario members left out')
    check('overdue' in t[0] and 'print soon' in t[1] and '3 days' in t[2] and 'print soon' not in t[2], '20 days overdue, 10 days print soon, 3 days fine')
    check(re.search(r'Ontario\s+6\s+6\s+', t[2]) is not None, 'Ontario: 6 members, 6 cards: ' + t[2])
    # the alert elsewhere in the portal
    open_section(p, re.compile('Sanction')); p.wait_for_timeout(800)
    al = p.get_by_text('Participant materials are overdue')
    check(al.count() == 1 and 'Nova Scotia' in p.locator('[role=status]', has_text='overdue').first.inner_text() and 'Québec' in p.locator('[role=status]', has_text='overdue').first.inner_text(), 'red alert names the overdue province, and the one waiting over 7 days')
    p.screenshot(path=os.path.join(HERE, 'screenshots', 'print_queue_alert.png'), clip={'x': 0, 'y': 0, 'width': 1400, 'height': 420})
    p.get_by_role('button', name='Open the print queue').click(); p.wait_for_timeout(1200)
    p.locator('#print-queue').screenshot(path=os.path.join(HERE, 'screenshots', 'print_queue.png'))
    check(p.locator('#print-queue').is_visible(), 'the alert opens the print queue')
    # print Quebec in packing order
    sec.locator('tbody tr', has_text='Québec').get_by_role('button', name='Print').click(); p.wait_for_timeout(500)
    dlg = p.get_by_role('dialog')
    check('Print materials: Québec' in dlg.inner_text() and '4 registered participants' in dlg.inner_text(), 'Quebec printing window')
    check(dlg.get_by_role('button', name='Mark as printed').is_disabled(), 'nothing to record before printing')
    dlg.get_by_role('button', name='Print the report').click(); p.wait_for_timeout(700)
    dlg.screenshot(path=os.path.join(HERE, 'screenshots', 'print_queue_modal.png'))
    rep = p.evaluate('window.__report || ""')
    check(p.evaluate('window.__printed') == 1 and 'Québec' in rep and 'Queue' in rep and 'Ontario' not in rep, '1: the Batch Shipping Report prints first, Quebec only')
    with p.expect_download(timeout=60000) as d: dlg.get_by_role('button', name=re.compile(r'^Download 4 cards')).click()
    check(d.value.suggested_filename.startswith('boxing-canada-cards-qc'), '2: then the cards')
    with p.expect_download(timeout=60000) as d: dlg.get_by_role('button', name=re.compile(r'^Download \d+ labels')).click()
    check(d.value.suggested_filename.startswith('boxing-canada-labels-qc'), '3: then the stickers and mailing labels')
    p.wait_for_timeout(800)
    dlg.get_by_role('button', name='Mark as printed').click(); p.wait_for_timeout(2000)
    t = sec.locator('tbody').inner_text()
    check('Québec' not in t and 'Nova Scotia' in t, 'Quebec leaves the queue once marked')
    # Nova Scotia: close without recording keeps it waiting
    sec.locator('tbody tr', has_text='Nova Scotia').get_by_role('button', name='Print').click(); p.wait_for_timeout(400)
    p.get_by_role('dialog').get_by_role('button', name='Close', exact=True).last.click(); p.wait_for_timeout(300)
    check('Nova Scotia' in sec.locator('tbody').inner_text(), 'closing without recording keeps the province in the queue')
    sec.locator('tbody tr', has_text='Nova Scotia').get_by_role('button', name='Print').click(); dlg = p.get_by_role('dialog')
    dlg.get_by_role('button', name='Print the report').click()
    with p.expect_download(timeout=60000): dlg.get_by_role('button', name=re.compile(r'^Download 3 cards')).click()
    with p.expect_download(timeout=60000): dlg.get_by_role('button', name=re.compile(r'^Download \d+ labels')).click()
    p.wait_for_timeout(500); dlg.get_by_role('button', name='Mark as printed').click(); p.wait_for_timeout(2000)
    open_section(p, re.compile('Sanction')); p.wait_for_timeout(800)
    check(p.get_by_text('Participant materials are overdue').count() == 0 and p.get_by_text('Time to print participant materials').count() == 0, 'no alert once nothing has waited 7 days')
    # a PTSO administrator: only Boxing Canada prints cards, so the queue holds stickers and labels only
    c2 = b.new_context(viewport={'width': 1400, 'height': 1000}, accept_downloads=True)
    c2.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'BC-PTSO-4405', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    q = c2.new_page(); q.on('pageerror', lambda e: errors.append(str(e)))
    q.goto(BASE + '/portal/?subtabs=off'); q.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); q.wait_for_timeout(1000)
    open_section(q, 'Registered Participants', exact=True); q.wait_for_timeout(600)
    sec = q.locator('#print-queue')
    check('Boxing Canada prints the cards.' in sec.inner_text() and sec.locator('th', has_text='Cards').count() == 0 and 'Ontario' in sec.locator('tbody').inner_text(), 'PTSO: the queue has no cards')
    sec.locator('tbody tr', has_text='Ontario').get_by_role('button', name='Print').click(); dlg = q.get_by_role('dialog')
    check(dlg.get_by_role('button', name=re.compile(r'^Download \d+ cards?')).count() == 0 and dlg.get_by_role('button', name=re.compile(r'^Download \d+ labels')).count() == 1, 'PTSO: labels to download, no cards')
    dlg.screenshot(path=os.path.join(HERE, 'screenshots', 'print_queue_ptso.png'))
    dlg.get_by_role('button', name='Close', exact=True).last.click()
    q.locator('section', has=q.get_by_text('Print by purchase date', exact=True)).last.get_by_role('button', name='Open').click(); q.wait_for_timeout(300)
    check(q.get_by_label('Record Book stickers').count() == 1 and q.get_by_label('Participant cards', exact=True).count() == 0, 'PTSO: no cards when printing by purchase date')
    c2.close()
    us = {u['id']: u for u in json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_users")));').strip())}
    check({m['kind'] for m in us['u-q7'].get('materials', [])} == {'card', 'stickers', 'address'}, 'what was printed is logged on the member')
    check(not us['u-q1'].get('materials'), 'Ontario members untouched')
    check(not errors, 'no page errors ' + '; '.join(errors[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
