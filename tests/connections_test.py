"""Coach and Officials Programs › Connections: who facilitated each course and who evaluated whom, as a flow chart; recording
who facilitated a Locker course; the flags for one person doing most of it; members seeing only their own chart; who may read and change it; phones."""
import json, os, re, subprocess
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'; os.makedirs(SHOTS, exist_ok=True)
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
def lead(eid, *leads): return f'BCP_Store::put("s_courseLeads","cl-{eid}",json_decode(\'{json.dumps(dict(id="cl-" + eid, eventId=eid, leads=list(leads)))}\', true));'
K, G = {'userId': 'u-c3'}, {'name': 'Gail Guest'}
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins();'
    # Marc (ON): Kevin led three of his courses; the fourth has two people; the rest have nobody
    + lead('d-101', K) + lead('d-103', K) + lead('d-105', K, G) + lead('d-106', G)
    + 'foreach(array("a","b","c") as $i=>$n){ BCP_Store::put("s_offCourses","oc-".$n,array("id"=>"oc-".$n,"status"=>"recorded","instructorId"=>"u-o2","instructorName"=>"","typeKey"=>"lv-l1j","name"=>"Judge ".($i+1),"levels"=>array("lv-l1j"),"date"=>"2026-0".($i+2)."-10","province"=>"QC","officials"=>array(array("userId"=>"u-o1","result"=>"pass"),array("userId"=>"u-m1","result"=>"incomplete")),"createdBy"=>"u-s1","createdAt"=>"2026-01-01T10:00:00")); }')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
rule = lambda role, prov, call: php(f'$c=array("role"=>"{role}","id"=>"x","province"=>"{prov}","club"=>"","clubBoxers"=>array(),"coached"=>array(),"evalFor"=>array(),"evalNccp"=>array()); $d=BCP_Store::get("s_courseLeads","cl-d-101"); {call}').strip()
check(rule('coach', 'ON', 'echo BCP_Access::read("s_courseLeads","cl-d-101",$d,$c) ? "seen" : "hidden";') == 'hidden', 'coaches can’t read who facilitated')
check(rule('ptso', 'ON', 'echo BCP_Access::read("s_courseLeads","cl-d-101",$d,$c) ? "seen" : "hidden";') == 'seen', 'a PTSO can read it')
for r, want in [('ptso', 'deny'), ('coach', 'deny'), ('nsoadmin', 'ok')]:
    check(rule(r, 'ON', '$w=BCP_Access::write("s_courseLeads","cl-d-101",$d,$d,$c); echo $w[0];') == want, f'{r} changing it: {want}')
def start(b, login, **kw):
    ctx = b.new_context(**kw); ctx.set_default_timeout(8000); ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': login, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); p.errs = []; p.on('pageerror', lambda e: p.errs.append(str(e)))
    p.goto(BASE + '/portal/'); return p
sec_of = lambda p: p.locator('section', has=p.get_by_role('heading', name='Connections', exact=True))
def paths(dlg): return dlg.locator('svg.absolute path').count()
def joined(dlg):  # every line starts and ends on a box
    return dlg.evaluate('''d => { const s = d.querySelector('svg.absolute').getBoundingClientRect(), n = [...d.querySelectorAll('[data-node]')].map(x => x.getBoundingClientRect());
      return [...d.querySelectorAll('svg.absolute path')].every(p => { const L = p.getTotalLength(); return [0, L].every(l => { const q = p.getPointAtLength(l), x = q.x + s.left, y = q.y + s.top; return n.some(r => x > r.left - 2 && x < r.right + 2 && y > r.top - 2 && y < r.bottom + 2); }); }); }''')
with sync_playwright() as pw:
    b = pw.chromium.launch()
    p = start(b, 'philippe.stlaurent@example.ca', viewport={'width': 1400, 'height': 1000}); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1000)
    open_section(p, 'Coach Programs'); p.wait_for_timeout(600); p.get_by_role('tab', name='Connections', exact=True).click(); p.wait_for_timeout(500)
    sec = sec_of(p); row = sec.locator('tr', has_text='Marc Bélanger')
    check('Mostly one person' in row.inner_text() and 'Kevin MacDonald' in row.inner_text(), 'Marc is flagged: mostly Kevin'); print(row.inner_text())
    check(sec.locator('tbody tr').first.inner_text().startswith('Marc'), 'flagged coaches come first')
    p.screenshot(path=SHOTS + 'connections-list.png')
    row.get_by_role('button', name='See chart').click(); p.wait_for_timeout(600); dlg = p.get_by_role('dialog')
    print(dlg.inner_text()); print('lines', paths(dlg))
    check(dlg.locator('[data-node^="I"]').count() >= 6 and joined(dlg), 'chart: each course and evaluation is a box, and every line joins two boxes')
    check(dlg.locator('[data-node="Lnone"]').count() == 1, 'chart: courses with nobody recorded are shown as such')
    p.screenshot(path=SHOTS + 'connections-chart.png')
    dlg.locator('[data-node="Lu:u-c3"]').click(); p.wait_for_timeout(500)
    check(dlg.get_by_role('heading', name='Kevin MacDonald').count() == 1 and dlg.locator('[data-node^="P"]').first.inner_text().startswith('Marc') and joined(dlg), 'selecting Kevin shows who he led')
    p.screenshot(path=SHOTS + 'connections-lead.png')
    dlg.get_by_role('button', name='← Back').click(); p.wait_for_timeout(300)
    check(dlg.get_by_role('heading', name='Marc Bélanger').count() == 1, 'and back'); dlg.get_by_role('button', name='Done').click()
    # recording several at once
    sec.get_by_role('tab', name=re.compile('Record facilitators')).click(); p.wait_for_timeout(300)
    n0 = sec.locator('tbody tr').count(); p.screenshot(path=SHOTS + 'connections-record.png')
    for e in ['Series 2 - 1', 'Series 2 - 2']: sec.locator('tr', has_text=e).get_by_role('checkbox').check()
    sec.get_by_role('button', name='Set who led the 2 selected').click(); p.wait_for_timeout(300); dlg = p.get_by_role('dialog')
    check(dlg.get_by_role('button', name='+ Kevin MacDonald').count() == 1, 'people used before are one click away')
    p.screenshot(path=SHOTS + 'connections-who.png')
    dlg.get_by_placeholder(re.compile('Search by name')).fill('grace oka'); dlg.get_by_role('button', name='Add', exact=True).first.click()
    dlg.get_by_placeholder('First and last name').fill('Pat Visitor'); dlg.get_by_role('button', name='Save').click(); p.wait_for_timeout(2500)
    got = json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_courseLeads")));')); new = [x for x in got if x['eventId'] in ('d-201', 'd-202')]
    check(len(new) == 2 and all(x['leads'] == [{'userId': 'u-o2'}, {'name': 'Pat Visitor'}] for x in new), 'saved on the server for both courses, person and typed name')
    check(sec.locator('tbody tr').count() == n0 - 2, 'and they leave the list of courses with nobody recorded')
    check(not p.errs, f'no page errors {p.errs[:2]}')
    # select all: everything that matches the search, also beyond the first 50, and nothing else
    php('$r=array("no"=>"9000099","firstName"=>"Many","lastName"=>"Madeup","region"=>"BC","modules"=>array(),"events"=>array()); for($i=0;$i<60;$i++){ $r["events"][]=array("eventId"=>"many-".$i,"event"=>"Coaching Insights: Made Up","context"=>"Comp-Dev","date"=>"2026-07-".str_pad($i%28+1,2,"0",STR_PAD_LEFT),"region"=>""); } BCP_Store::put("s_nccp","9000099",$r);')
    p.reload(); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1000); open_section(p, 'Coach Programs'); p.wait_for_timeout(500); p.get_by_role('tab', name='Connections', exact=True).click(); sec = sec_of(p); sec.get_by_role('tab', name=re.compile('Record facilitators')).click(); p.wait_for_timeout(300)
    find = sec.get_by_placeholder('Course, province, year or facilitator'); everyone = lambda: sec.get_by_role('checkbox', name=re.compile('^Select all'))
    find.fill('series 2'); n2 = sec.locator('tbody tr').count(); find.fill('series'); sec.locator('tbody tr').first.get_by_role('checkbox').check()
    find.fill('coaching insights'); p.wait_for_timeout(200)
    check(sec.locator('tbody tr').count() == 50 and sec.get_by_label('Select all 60 courses in this list').count() == 1, 'select all counts every match, not only the 50 shown'); everyone().check(); p.wait_for_timeout(200)
    check(sec.get_by_role('button', name='Set who led the 61 selected').count() == 1 and 'not in this list: 1.' in sec.inner_text(), 'all 60 are selected, and one chosen before is mentioned'); p.screenshot(path=SHOTS + 'connections-select-all.png')
    sec.locator('tbody tr').first.get_by_role('checkbox').uncheck(); check(everyone().evaluate('e => e.indeterminate && !e.checked'), 'half ticked when one is taken out')
    everyone().check(); everyone().uncheck(); check(sec.get_by_role('button', name='Set who led the 1 selected').count() == 1, 'unticking clears this list only')
    sec.get_by_role('button', name='Clear selection').click(); everyone().check(); sec.get_by_role('button', name='Set who led the 60 selected').click(); dlg = p.get_by_role('dialog'); dlg.get_by_role('button', name='+ Kevin MacDonald').click(); dlg.get_by_role('button', name='Save').click(); p.wait_for_timeout(5000)
    check(php('echo count(array_filter(BCP_Store::all("s_courseLeads"), function($x){ return 0===strpos($x["eventId"],"many-"); }));').strip() == '60', 'all 60 are saved on the server')
    # officials
    open_section(p, 'Officials Programs'); p.wait_for_timeout(600); p.get_by_role('tab', name='Connections', exact=True).click(); p.wait_for_timeout(400); sec = sec_of(p)
    check('Grace Okafor' in sec.locator('tr', has_text='Jean-Luc Picard').inner_text() and '3 of 3' in sec.inner_text(), 'officials: the instructor of the officials courses')
    check(sec.locator('tr', has_text='Rostova').count() == 0, 'someone who didn’t complete the course isn’t counted')
    check(sec.get_by_role('tab', name=re.compile('Record')).count() == 0, 'nothing to record for officials: the instructor is on the course')
    sec.get_by_role('button', name=re.compile('See chart: Jean-Luc')).click(); p.wait_for_timeout(400); check(joined(p.get_by_role('dialog')) and paths(p.get_by_role('dialog')) == 3, 'officials: the chart'); p.screenshot(path=SHOTS + 'connections-official.png')
    # a PTSO: own province, view only
    q = start(b, 'claire.vance@example.ca', viewport={'width': 1400, 'height': 1000}); q.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); q.wait_for_timeout(1000)
    open_section(q, 'Coach Programs'); q.wait_for_timeout(600); q.get_by_role('tab', name='Connections', exact=True).click(); q.wait_for_timeout(400); s2 = sec_of(q)
    check(s2.locator('tr', has_text='Marc Bélanger').count() == 1 and s2.locator('tr', has_text='Sarah Lin').count() == 0 and s2.get_by_role('tab', name=re.compile('Record')).count() == 0, 'a PTSO sees its own province only and can’t record')
    # phone
    m = start(b, 'philippe.stlaurent@example.ca', viewport={'width': 390, 'height': 844}, is_mobile=True, has_touch=True); m.wait_for_selector('[data-testid=section-menu]', timeout=20000); m.wait_for_timeout(800)
    m.locator('[data-testid=section-menu]').click(); m.locator('[role=menuitem]', has_text='Programs').click(); m.wait_for_timeout(500)
    pill = m.locator('[data-testid="group-sections"]').get_by_role('button', name='Coach Programs')
    if pill.count(): pill.click(); m.wait_for_timeout(400)
    m.locator('select[aria-label="Part of this page"]:visible').select_option(label='Connections'); m.wait_for_timeout(400)
    wide = lambda: m.evaluate('document.documentElement.scrollWidth')
    check(wide() <= 390, f'phone: the list fits ({wide()})'); m.screenshot(path=SHOTS + 'connections-phone-list.png')
    sec_of(m).get_by_role('button', name=re.compile('See chart: Marc')).click(); m.wait_for_timeout(500)
    check(wide() <= 390 and joined(m.get_by_role('dialog')) and m.evaluate("[...document.querySelectorAll('[role=dialog] *')].every(e => e.scrollWidth <= e.clientWidth + 2 || getComputedStyle(e).overflowX === 'visible')"), 'phone: the chart fits'); m.screenshot(path=SHOTS + 'connections-phone-chart.png')
    m.evaluate("document.querySelector('[role=dialog]').parentElement.scrollTop = 0")
    # members: their own chart, and nothing about anyone else
    for login, who, tab, lead_name in [('marc.belanger@example.ca', 'Marc Bélanger', 'coach', 'Kevin MacDonald'), ('jeanluc.picard@example.ca', 'Jean-Luc Picard', 'official', 'Grace Okafor')]:
        o = start(b, login, viewport={'width': 390, 'height': 844}, is_mobile=True, has_touch=True)
        o.wait_for_selector('[data-testid=section-menu]', timeout=20000); o.wait_for_timeout(1000)
        got = o.evaluate('''async () => { const r = await fetch(BCP_WP.rest.replace(/\\/$/, '') + '/sync?since=0&scope=x', { headers: { 'X-WP-Nonce': BCP_WP.nonce } }); return (await r.json()).docs.filter(d => ['s_courseLeads', 's_offCourses'].includes(d.c)); }''')
        ids = sorted(d['id'] for d in got); print(login, ids); print(json.dumps(got[:1])[:400])
        if tab == 'coach':
            check(ids == ['cl-d-101', 'cl-d-103', 'cl-d-105', 'cl-d-106'], 'a coach is only sent who led their own courses')
        else:
            check(ids == ['oc-a', 'oc-b', 'oc-c'] and all(len(d['data']['officials']) == 1 and 'createdBy' not in d['data'] for d in got), 'an official is only sent their own courses, without the other people on them')
        o.get_by_role('button', name='Account menu').click(); o.wait_for_timeout(300); o.get_by_role('menuitem', name='My profile').click(); o.wait_for_timeout(400)
        o.get_by_role('button', name='My connections').click(); o.wait_for_timeout(500); d2 = o.get_by_role('dialog').last
        check(lead_name in d2.inner_text() and joined(d2) and d2.get_by_role('heading', name=who).count() == 1, f'{tab}: their own chart opens from their profile')
        d2.get_by_role('button', name=re.compile(lead_name)).click(); o.wait_for_timeout(300)
        check(d2.get_by_role('heading', name=who).count() == 1, f'{tab}: the facilitator’s own chart doesn’t open for members')
        check(o.evaluate('document.documentElement.scrollWidth') <= 390, f'{tab}: fits a phone'); o.screenshot(path=SHOTS + f'connections-own-{tab}.png')
        check(not o.errs, f'{tab}: no page errors {o.errs[:2]}')
    o = start(b, 'marc.belanger@example.ca', viewport={'width': 1200, 'height': 1000}); o.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); o.wait_for_timeout(800)
    for t in o.locator('nav[aria-label="Sections"] button').all_inner_texts():
        o.locator('nav[aria-label="Sections"]').get_by_role('button', name=t.split('\n')[0]).first.click(); o.wait_for_timeout(250)
        if o.get_by_role('tab', name='My connections').count(): break
    check(o.get_by_role('tab', name='My connections').count() == 1, 'a coach also has it as a part of their coaching page: ' + t); o.get_by_role('tab', name='My connections').click(); o.wait_for_timeout(400); o.screenshot(path=SHOTS + 'connections-own-page.png')
    # French
    p.get_by_role('button', name='Done').click(); p.get_by_role('button', name='FR', exact=True).first.click(); p.wait_for_timeout(600); check('Surtout une personne' in sec_of_fr.inner_text() if (sec_of_fr := p.locator('section', has=p.get_by_role('heading', name='Liens', exact=True))).count() else False, 'French'); p.screenshot(path=SHOTS + 'connections-fr.png')
    b.close()
print('ALL PASSED' if not fails else f'{len(fails)} FAILED'); raise SystemExit(1 if fails else 0)
