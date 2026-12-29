"""Coach Programs › Connections › Record facilitators: past evaluations from a spreadsheet (completed ones only, counted once,
members sent only their own) and Fill in from a spreadsheet: finding the right sheet, matching courses by
the coaches in common, what has to be checked, linking names, nothing overwritten, nothing else in the file kept."""
import datetime, json, os, re, subprocess, tempfile
import openpyxl
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'; os.makedirs(SHOTS, exist_ok=True)
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
def lead(eid, *leads): return f'BCP_Store::put("s_courseLeads","cl-{eid}",json_decode(\'{json.dumps(dict(id="cl-" + eid, eventId=eid, leads=list(leads)))}\', true));'
K = {'userId': 'u-c3'}
# made-up coaches 9000001-9000012; Locker courses with the coaches who took them
EV = {'x-1': ('Boxing Instruction - Beginners Module', 'Inst-Beg', '2025-05-10', [1, 2, 3]),      # same date, clear
      'x-2': ('Boxing Instruction - Beginners Module', 'Inst-Beg', '2025-05-10', [4, 5]),          # same date, other facilitator
      'x-3': ('Boxing Introduction to Competition Module', 'Comp-Int', '2025-06-01', [1, 2, 4]),    # two facilitators
      'x-4': ('Boxing Introduction to Competition Module', 'Comp-Int', '2025-08-01', [6, 7]),       # 20 days apart
      'x-5': ('Boxing Instruction - Beginners Module', 'Inst-Beg', '2025-09-01', [8, 9, 10, 11]),   # one coach in common
      'x-6': ('Boxing Instruction - Beginners Module', 'Inst-Beg', '2025-10-01', [12]),             # already recorded
      'x-7': ('Boxing Instruction - Beginners Evaluation', 'Inst-Beg', '2025-05-12', [1])}          # an evaluation: not the facilitator
no = lambda i: str(9000000 + i)
CERT = {7: ('certified', '2025-07-20'), 8: ('certified', '2019-01-01'), 9: ('trained', '2025-07-20')}  # 10: another level only; 11: nothing
recs = {no(i): dict(no=no(i), firstName=f'Coach{i}', lastName='Madeup', region='ON', modules=[], events=[dict(eventId=k, event=e[0], context=e[1], date=e[2], region='ON') for k, e in EV.items() if i in e[3]]) for i in range(1, 13)}
for i, (st, at) in CERT.items(): recs[no(i)]['certs'] = {'Inst-Beg': dict(status=st, label=st, level='1', date=at, firstDate=at)}
recs[no(10)]['certs'] = {'Comp-Int': dict(status='certified', label='', level='1', date='2025-07-20', firstDate='2025-07-20')}
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); $s=json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true); $s["nccp"]["records"] = $s["nccp"]["records"] + json_decode(\'' + json.dumps(recs) + '\', true); BCP_Store::import_dataset($s); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins();' + lead('x-6', K))
wb = openpyxl.Workbook(); wb.active.title = 'Other'; wb.active.append(['Evaluator', 'CC#']); wb.active.append(['x', 'SECRET-1'])
ws = wb.create_sheet('Event Attendees'); ws.append(['Course Date', 'Course Name', 'Column 1', 'LF/E', 'NCCP#', 'First Name', 'Last Name', 'Birthday', 'Email'])
def row(d, course, lf, i): ws.append([datetime.date.fromisoformat(d), course, '', lf, 9000000 + i, f'Coach{i}', 'Madeup', '1-Jan-1990', f'secret{i}@example.org'])
IB, CI = 'Instruction-Beginners', 'Competition-Introduction'
for i in (1, 2, 3): row('2025-05-11', IB, 'Kevin MacDonald', i)
for i in (4, 5): row('2025-05-11', IB, 'Pat Visitor', i)
row('2025-06-01', CI, 'Kevin MacDonald', 1); row('2025-06-01', CI, 'Kevin MacDonald', 2); row('2025-06-01', CI, 'Pat  VISITOR', 4)
for i in (6, 7): row('2025-07-12', CI, 'Kev Macdonald', i)
row('2025-09-01', IB, 'Pat Visitor', 8); row('2025-10-01', IB, 'Pat Visitor', 12)
row('2025-11-20', IB, 'Pat Visitor', 1); row('2025-11-20', IB, '', 2); ws.append(['soon', IB, '', 'Pat Visitor', 9000003])
# past evaluations: a second sheet, its headings lower down. 5512093 is Marc (d-102 is his evaluation in The Locker, 2026-01-14)
we = wb.create_sheet('Evaluation requests')
for _ in range(3): we.append(['Total', 3])
we.append(['Date Recorded', 'First Name', 'NCCP#', 'Level', 'Date Evaluator Assigned', 'Evaluator', 'CC#', 'Date Evaluation completed ? DD/MM/YYYY', 'Check'])
def ev(n, level, who, done, check=None): we.append(['', 'secret', n, level, datetime.date(2025, 1, 1), who, 'SECRET-2', datetime.date.fromisoformat(done) if done and done[0] == '2' else done, check])
ev(5512093, IB, 'Kevin MacDonald', '2026-01-10'); ev(9000001, IB, 'Kevin MacDonald', '2025-05-01'); ev(9000001, IB, 'Pat Visitor', '2025-05-12')
ev(9000002, CI + ' Challenge', 'Pat Visitor', '2025-07-01'); ev(9000003, IB, 'Pat Visitor', None); ev(9000004, IB, 'Pat Visitor', 'He paid'); ev(9000005, IB, 'Pat Visitor', '2099-01-01'); ev(9000006, IB, '', '2025-07-01'); ev(9999999, IB, 'Pat Visitor', '2025-07-01')
# a second file: evaluations to check against the NCCP records
wc = openpyxl.Workbook(); we = wc.active; we.append(['Date', 'Name', 'NCCP#', 'Level', 'x', 'Evaluator', 'CC#', 'Date Evaluation Completed', 'Check'])
for i in (7, 8, 9, 10, 11): ev(9000000 + i, IB, 'Pat Visitor', '2025-07-01', 'NCCP certification')
ev(9000001, IB, 'Kevin MacDonald', '2025-05-20', 'x'); ev(9000012, CI, 'Pat Visitor', '2025-07-01')
CHECK = os.path.join(tempfile.mkdtemp(), 'check.xlsx'); wc.save(CHECK)
XLSX = os.path.join(tempfile.mkdtemp(), 'attendees.xlsx'); wb.save(XLSX); CSV = XLSX.replace('.xlsx', '.csv'); open(CSV, 'w').write('Name,Date\nA,2025-01-01\n')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def start(b, login, **kw):
    ctx = b.new_context(**kw); ctx.set_default_timeout(8000); ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': login, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); p.errs = []; p.on('pageerror', lambda e: p.errs.append(str(e))); p.goto(BASE + '/portal/'); return p
with sync_playwright() as pw:
    b = pw.chromium.launch()
    p = start(b, 'philippe.stlaurent@example.ca', viewport={'width': 1300, 'height': 1000}); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1000)
    open_section(p, 'Coach Programs'); p.wait_for_timeout(600); p.get_by_role('tab', name='Connections', exact=True).click(); p.wait_for_timeout(400)
    p.get_by_role('tab', name=re.compile('Record facilitators')).click(); p.wait_for_timeout(300); p.screenshot(path=SHOTS + 'facilitators-panel.png')
    up = p.locator('input[aria-label="Spreadsheet of facilitators"]')
    up.set_input_files(CSV); p.wait_for_timeout(400); check(p.get_by_role('dialog').count() == 0 and 'No sheet with the columns' in p.locator('body').inner_text(), 'a file without the columns is refused, with the reason')
    up.set_input_files(XLSX); p.wait_for_timeout(700); dlg = p.get_by_role('dialog'); t = dlg.inner_text(); print(t)
    check('matched: 5.' in t and 'left as they are: 1.' in t and 'not found in The Locker’s records: 1.' in t and 'Rows without a facilitator, skipped: 1.' in t and 'couldn’t be read: 1.' in t, 'the counts')
    r = lambda txt, d: dlg.locator('tbody tr', has_text=txt).filter(has_text=d)
    row_of = lambda eid: dlg.locator(f'tbody tr:has(input[aria-label="Select {EV[eid][0]}, {EV[eid][2]}"])')
    same = row_of('x-1'); texts = [same.nth(i).inner_text() for i in range(same.count())]
    check(same.count() == 2 and any('3 of 3' in x and 'Kevin MacDonald' in x for x in texts) and any('2 of 2' in x and 'Pat Visitor' in x for x in texts), 'two courses on the same day are told apart by who attended')
    for e, w in [('x-3', 'More than one facilitator'), ('x-4', 'Dates differ'), ('x-5', 'Few coaches in common')]: check(w in row_of(e).inner_text() and not row_of(e).get_by_role('checkbox').is_checked(), f'{e}: {w}, not selected')
    check(dlg.get_by_role('button', name='Save 2 courses').count() == 1, 'only the clear ones are selected')
    names = dlg.get_by_role('list', name='Facilitators in the spreadsheet'); li = names.locator('li', has_text='Kev Macdonald')
    check('→ Kevin MacDonald' in names.inner_text() and 'Not linked' in li.inner_text(), 'exact names are linked, others are not')
    p.screenshot(path=SHOTS + 'facilitators-check.png')
    li.get_by_role('button', name='Find Kev Macdonald').click(); li.get_by_placeholder(re.compile('Search by name')).fill('kevin macd'); li.get_by_role('button', name='Add', exact=True).first.click(); p.wait_for_timeout(200)
    check('Kevin MacDonald' in row_of('x-4').inner_text(), 'linking another spelling'); row_of('x-4').get_by_role('checkbox').check(); row_of('x-3').get_by_role('checkbox').check()
    dlg.get_by_role('button', name='Save 4 courses').click(); p.wait_for_timeout(2500)
    raw = php('echo wp_json_encode(array_values(BCP_Store::all("s_courseLeads")));'); got = {x['eventId']: x for x in json.loads(raw)}; V = {'name': 'Pat Visitor'}
    check({k: v['leads'] for k, v in got.items()} == {'x-1': [K], 'x-2': [V], 'x-3': [K, V], 'x-4': [K], 'x-6': [K]}, f'saved: {sorted((k, v["leads"]) for k, v in got.items())}')
    check('secret' not in raw.lower() and all(set(v) <= {'id', 'eventId', 'leads', 'by', 'at', '_o'} for v in got.values()), 'nothing else from the file is kept')
    up.set_input_files(XLSX); p.wait_for_timeout(700); check('matched: 1.' in dlg.inner_text() and 'left as they are: 5.' in dlg.inner_text(), 'the same file again: only what is left'); dlg.get_by_role('button', name='Cancel').click()
    p.get_by_role('button', name='FR', exact=True).first.click(); p.wait_for_timeout(600); up2 = p.locator('input[type=file][accept=".xlsx,.csv"]').first; up2.set_input_files(XLSX); p.wait_for_timeout(700)
    fr = dlg.inner_text(); print(fr); check('Cours du Casier associés : 1.' in fr and 'Animateurs à partir' in fr and 'Rows' not in fr and 'Courses' not in fr, 'French')
    check(not p.errs, f'no page errors {p.errs[:2]}')
    # past evaluations
    p.get_by_role('button', name='Annuler').last.click(); p.locator('input[type=file][accept=".xlsx,.csv"]').last.set_input_files(XLSX); p.wait_for_timeout(700); fr = dlg.inner_text(); print(fr)
    check('Évaluations terminées : 3.' in fr and 'Enregistrer 3' in fr and not re.search('skipped|left out|Challenge|Evaluat|Completed|Coaches', fr), 'evaluations: French'); p.get_by_role('button', name='Annuler').last.click(); p.get_by_role('button', name='EN', exact=True).first.click(); p.wait_for_timeout(500)
    lk = lambda: p.locator('tr', has_text='Boxing Instruction - Beginners Evaluation')
    p.locator('select:visible').filter(has_text='Nobody recorded yet').select_option('missing'); p.wait_for_timeout(200); n0 = lk().count()
    ue = p.locator('input[aria-label="Spreadsheet of evaluations"]'); ue.set_input_files(XLSX); p.wait_for_timeout(700); dlg = p.get_by_role('dialog'); t = dlg.inner_text(); print(t)
    check(all(x in t for x in ['Completed evaluations: 3.', 'left out: 1.', 'records, skipped: 1.', 'counted once: 1.', 'an evaluator, skipped: 1.', 'couldn’t be read: 2.']), 'evaluations: only completed ones, and why the others are left out')
    p.screenshot(path=SHOTS + 'evaluations-check.png'); dlg.get_by_role('button', name='Save 3 evaluations').click(); p.wait_for_timeout(2500)
    raw = php('echo wp_json_encode(array_values(BCP_Store::all("s_pastEvals")));'); got = {(x['no'], x['context'], x['challenge'], x['date']): x['lead'] for x in json.loads(raw)}
    check(got == {('5512093', 'Inst-Beg', False, '2026-01-10'): K, (no(1), 'Inst-Beg', False, '2025-05-12'): V, (no(2), 'Comp-Int', True, '2025-07-01'): V} and 'secret' not in raw.lower(), f'evaluations: saved, nothing else kept {got}')
    check(n0 - lk().count() == 2, f'the two Locker evaluations it answers no longer wait for a name ({n0} to {lk().count()})')
    ue.set_input_files(XLSX); p.wait_for_timeout(600); check('Already saved: 3.' in dlg.inner_text() and dlg.get_by_role('button', name='Save 0 evaluations').is_disabled(), 'the same file again adds nothing'); dlg.get_by_role('button', name='Cancel').click()
    p.get_by_role('tab', name='Coaches', exact=True).click(); p.wait_for_timeout(300); p.get_by_role('button', name=re.compile('See chart: Marc')).click(); p.wait_for_timeout(600); t = dlg.inner_text(); print(t)
    check('Jan 10, 2026' in t and 'Jan 14, 2026' not in t, 'the chart has the evaluation once'); p.screenshot(path=SHOTS + 'evaluations-chart.png'); dlg.get_by_role('button', name='Done').click()
    for login, want in [('marc.belanger@example.ca', ['pe-5512093-Inst-Beg-2026-01-10']), ('sarah.lin@example.ca', []), ('claire.vance@example.ca', 3)]:
        o = start(b, login); o.wait_for_function('window.BCP_WP'); docs = o.evaluate('''async () => { const r = await fetch(BCP_WP.rest.replace(/\\/$/, '') + '/sync?since=0&scope=x', { headers: { 'X-WP-Nonce': BCP_WP.nonce } }); return (await r.json()).docs.filter(d => d.c === 's_pastEvals'); }''')
        check(len(docs) == want if isinstance(want, int) else [d['id'] for d in docs] == want and all('by' not in d['data'] for d in docs), f'{login} is sent {len(docs)}'); o.context.close()
    for r, want in [('ptso', 'deny'), ('coach', 'deny'), ('nsoadmin', 'ok')]:
        check(php(f'$c=array("role"=>"{r}","id"=>"x","province"=>"ON","club"=>"","clubBoxers"=>array(),"coached"=>array(),"evalFor"=>array(),"evalNccp"=>array()); $d=BCP_Store::get("s_pastEvals","pe-5512093-Inst-Beg-2026-01-10"); $w=BCP_Access::write("s_pastEvals",$d["id"],$d,$d,$c); echo $w[0];').strip() == want, f'{r} changing one: {want}')
    p.get_by_role('tab', name=re.compile('Record facilitators')).click(); p.get_by_role('button', name='See the 3 saved').click(); p.wait_for_timeout(300); dlg.locator('tr', has_text='Coach2').get_by_role('button', name='Remove').click(); p.wait_for_timeout(2000)
    check(int(php('echo count(BCP_Store::all("s_pastEvals"));')) == 2, 'a mistake can be removed'); dlg.get_by_role('button', name='Done').click()
    # evaluations to check against the NCCP records
    ue.set_input_files(CHECK); p.wait_for_timeout(700); t = dlg.inner_text(); print(t)
    check('Completed evaluations: 3.' in t and 'confirmed by the NCCP certification records: 2.' in t and 'select them: 4.' in t, 'checked against NCCP: certified then or evaluated in The Locker is confirmed; certified long before, trained, another level and nothing are not')
    p.screenshot(path=SHOTS + 'evaluations-nccp.png'); dlg.get_by_role('checkbox', name='Add Coach9 Madeup').check(); dlg.get_by_role('button', name='Save 4 evaluations').click(); p.wait_for_timeout(2500)
    ids = sorted(json.loads(php('echo wp_json_encode(array_values(array_map(function($x){return $x["id"];}, BCP_Store::all("s_pastEvals"))));')))
    check(ids == ['pe-5512093-Inst-Beg-2026-01-10', 'pe-9000001-Inst-Beg-2025-05-20', 'pe-9000007-Inst-Beg-2025-07-01', 'pe-9000009-Inst-Beg-2025-07-01', 'pe-9000012-Comp-Int-2025-07-01'], f'only confirmed ones and the one added by hand are added, a corrected date replaces the old one {ids}')
    check(not p.errs, f'no page errors {p.errs[:2]}')
    m = start(b, 'philippe.stlaurent@example.ca', viewport={'width': 390, 'height': 844}, is_mobile=True, has_touch=True); m.wait_for_selector('[data-testid=section-menu]', timeout=20000); m.wait_for_timeout(800)
    m.locator('[data-testid=section-menu]').click(); m.locator('[role=menuitem]', has_text='Programs').click(); m.wait_for_timeout(500)
    pill = m.locator('[data-testid="group-sections"]').get_by_role('button', name='Coach Programs')
    if pill.count(): pill.click(); m.wait_for_timeout(400)
    m.locator('select[aria-label="Part of this page"]:visible').select_option(label='Connections'); m.wait_for_timeout(400)
    m.get_by_role('tab', name=re.compile('Record facilitators')).click(); m.locator('input[aria-label="Spreadsheet of facilitators"]').set_input_files(XLSX); m.wait_for_timeout(700)
    check(m.get_by_role('dialog').count() == 1 and m.evaluate('document.documentElement.scrollWidth') <= 390, 'fits a phone'); m.screenshot(path=SHOTS + 'facilitators-phone.png')
    m.get_by_role('dialog').get_by_role('button', name='Cancel').click(); m.locator('input[aria-label="Spreadsheet of evaluations"]').set_input_files(XLSX); m.wait_for_timeout(700)
    check(m.get_by_role('dialog').count() == 1 and m.evaluate('document.documentElement.scrollWidth') <= 390, 'evaluations: fits a phone'); m.screenshot(path=SHOTS + 'evaluations-phone.png')
    b.close()
print('ALL PASSED' if not fails else f'{len(fails)} FAILED'); raise SystemExit(1 if fails else 0)
