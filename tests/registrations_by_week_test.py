"""Registrations by week: seasons run Sept 1 – Aug 31, this season against earlier ones, all PTSOs and each one (fictional data)."""
import json, os, random, re, subprocess, sys, tempfile
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(800)
    ref = p.evaluate('(window.BCP_WP && window.BCP_WP.refDate) || "2026-10-24"'); print('ref date', ref)
    cur = int(ref[:4]) + (1 if ref[5:] >= '09-01' else 0); last = cur - 1
    # fictional season history: last season 60 people spread over the year, this season 20 so far; 3 seasons ago, 30
    random.seed(5)
    def entries(year, n, upto_days):
        out = {}
        for i in range(n):
            d = '%04d-09-01' % (year - 1)
            import datetime
            dd = datetime.date(year - 1, 9, 1) + datetime.timedelta(days=random.randint(0, upto_days))
            prov = 'ON' if i % 3 else 'QC'
            out['n:fict%d%d person|2000-01-01' % (year, i)] = ['Senior', prov, 'M', '', dd.isoformat()]
        return out
    import datetime
    days_in = (datetime.date.fromisoformat(ref) - datetime.date(cur - 1, 9, 1)).days
    seasons = [{'id': 'season-%d' % last, 'year': str(last), 'members': entries(last, 60, 364)}, {'id': 'season-%d' % cur, 'year': str(cur), 'members': entries(cur, 20, max(0, days_in))}, {'id': 'season-%d' % (last - 2), 'year': str(last - 2), 'members': entries(last - 2, 30, 364)}]
    seasons[1]['members']['n:early bird|2000-01-01'] = ['Senior', 'ON', 'M', '', '%d-08-20' % (cur - 1)]  # bought before Sept 1: counts in week 1
    seasons[0]['members']['n:no date|2000-01-01'] = ['Senior', 'ON', 'M', '']
    php('foreach (json_decode(\'%s\', true) as $s) BCP_Store::put("s_seasons", $s["id"], $s);' % json.dumps(seasons).replace("'", "\\'"))
    php('$all=BCP_Store::all("s_users"); foreach($all as $id=>$u){ if(isset($u["trackie"]["SEASON YEAR"])){ $u["trackie"]["SEASON YEAR"]="2000"; unset($u["trackie"]["REGISTRATION DATE"]); BCP_Store::put("s_users",$id,$u);} }')  # demo members out of the way
    p.reload(); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(1000)
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name=re.compile('^National Overview')).click(); p.wait_for_timeout(500)
    p.get_by_role('tablist', name='Sections').get_by_role('tab', name='Registrations by week', exact=True).click(); p.wait_for_timeout(800)
    sec = p.locator('#registrations-by-week')
    txt = sec.inner_text(); print(txt[:400])
    check('%d season so far' % cur in txt and re.search(r'\n21\n%d season so far' % cur, txt) is not None, 'this season so far: 21 (20 plus the early bird in week 1)')
    check('Week 1 = Sept 1–7' in txt and 'Week 53 ends Aug 31' in txt, 'the season runs from week 1 (Sept 1) to Aug 31')
    check(sec.locator('svg[role=img] polyline').count() == 2, 'this season and last season are drawn')
    check('Not shown: members without a registration date (%d: 1)' % last in txt, 'members without a date are counted and named, not drawn')
    sec.get_by_label('Show earlier seasons').check(); p.wait_for_timeout(300)
    check(sec.locator('svg[role=img] polyline').count() == 3, 'earlier seasons can be added')
    svg = sec.locator('svg[role=img]'); svg.scroll_into_view_if_needed(); box = svg.bounding_box(); p.mouse.move(box['x'] + box['width'] * 0.5, box['y'] + box['height'] * 0.5); p.wait_for_timeout(200)
    tip = sec.locator('div.pointer-events-none', has_text='Week ').first.inner_text() if sec.locator('div.pointer-events-none', has_text='Week ').count() else ''
    check(tip.startswith('Week ') and str(last) in tip, 'hovering shows each season’s total that week')
    sec.get_by_role('button', name='New each week').click(); p.wait_for_timeout(200)
    sec.get_by_role('button', name='QC', exact=True).click(); p.wait_for_timeout(400)
    txt = sec.inner_text()
    check('· Québec' in txt and re.search(r'\n7\n%d season so far' % cur, txt) is not None, 'one province on its own (7 in Quebec)')
    sec.locator('summary', has_text='Show as a table').click(); p.wait_for_timeout(200)
    check(sec.locator('table tbody tr').count() == 53 and 'Sep 1–Sep 7' in sec.locator('table tbody tr').first.inner_text(), 'a table of all 53 weeks')
    sec.get_by_role('button', name='Total so far').click(); sec.get_by_role('button', name='All PTSOs').click(); p.wait_for_timeout(300); sec.screenshot(path='/tmp/regweek.png')
    p.get_by_role('tablist', name='Sections').get_by_role('tab', name='Weekly, by province').click(); p.wait_for_timeout(500)
    cards = p.locator('section', has_text='so far, by province and territory').locator('button')
    check(cards.count() == 2 and 'Ontario' in cards.first.inner_text(), 'each province has its own card, biggest first')
    p.locator('section', has_text='so far, by province and territory').first.screenshot(path='/tmp/regweek2.png')
    check(not errs, 'no page errors ' + '; '.join(errs[:2]))
    ctx.close()
    # a PTSO sees only their own province
    ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'claire.vance@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(1000)
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name=re.compile('^Provincial Overview')).click(); p.wait_for_timeout(600)
    t = p.locator('#registrations-by-week').inner_text()
    check('Registrations by week · Ontario' in t and 'All PTSOs' not in t, 'a PTSO Administrator sees their own province')
    b.close()
# an import keeps each member's registration date in the season history
head = ['MEMBER #', 'FIRST NAME', 'LAST NAME', 'INDIVIDUAL EMAIL', 'DATE OF BIRTH', 'GENDER', 'PTSO', 'MEMBERSHIP TYPE', 'SEASON YEAR', 'NSO EXPIRY', 'REGISTRATION DATE']
rows = [['ON-2024-CS-M-88001-50001', 'Ari', 'Vale', 'ari.vale@example.ca', '1999-01-01', 'M', 'ON', 'Senior', '2024', '2024-12-31', '2023-09-14 10:00:00'],
        ['ON-2024-CH-M-88001-50002', 'Ari', 'Vale', 'ari.vale@example.ca', '1999-01-01', 'M', 'ON', 'Coach', '2024', '2024-12-31', '2023-10-02 10:00:00']]
csv = os.path.join(tempfile.mkdtemp(), 'old.csv'); open(csv, 'w').write('\n'.join(','.join('"%s"' % v for v in r) for r in [head] + rows) + '\n')
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(800)
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='Members', exact=True).click(); p.wait_for_timeout(500)
    p.get_by_role('button', name='Import from Trackie').click(); dlg = p.locator('[role="dialog"]').last
    dlg.locator('input[type=file][accept=".csv,text/csv"]').set_input_files(csv); p.wait_for_selector('text=Match existing members', timeout=20000)
    dlg.get_by_role('button', name=re.compile(r'^Import')).click(); p.wait_for_selector('text=Import complete', timeout=60000)
    b.close()
e = json.loads(php('$s=BCP_Store::get("s_seasons","season-2024"); echo json_encode($s["members"]["n:ari vale|1999-01-01"]);'))
check(e[4] == '2023-09-14' and 'Coach' in e[0], 'an import keeps the member’s first registration date of the season (%s)' % e)
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
