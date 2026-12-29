"""Clubs › Clubs named in Trackie: one list from participants' Trackie records, spellings merged, added in one go (fictional clubs)."""
import csv, io, json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
PEOPLE = [('ON', 'Riverside Boxing Club')] * 4 + [('ON', 'RIVERSIDE BOXING')] * 2 + [('ON', 'Riverside Boxing Academy')] * 2 + [('ON', 'Lakeshore Boxing')] * 3 + [('ON', 'Lakeshoer Boxing')] \
    + [('ON', 'Unattached')] * 3 + [('ON', 'N/A')] * 2 + [('ON', 'Solo Gym')] + [('QC', 'Club de boxe Rive-Sud')] * 3 + [('QC', 'Boxe Rive Sud')] + [('QC', 'Riverside Boxing Club')] * 2 + [('ON', 'Ring 12')] * 2 + [('ON', 'Ring 13')] * 2
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); delete_option("bcp_tab_access"); delete_option("bcp_hidden_tabs"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
    ' foreach(BCP_Store::all("s_users") as $i=>$u){ $u["club"]=""; if(isset($u["trackie"])) $u["trackie"]["CLUB NAME"]=""; BCP_Store::put("s_users",$i,$u); }'
    " foreach(json_decode('" + json.dumps(PEOPLE) + "', true) as $i=>$x){ $id='u-clubtest'.$i; BCP_Store::put('s_users',$id,array('id'=>$id,'firstName'=>'Test','lastName'=>'Person'.$i,'role'=>'boxer','gender'=>'M','dob'=>'2000-01-01','province'=>$x[0],'email'=>'','membershipId'=>(string)(700000+$i),'status'=>'approved','trackie'=>array('CLUB NAME'=>$x[1],'NSO EXPIRY'=>$i%2?'2099-12-31':'2020-12-31'))); }")
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def clubs(): return json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_clubs")));'))
def login(b, who):
    ctx = b.new_context(viewport={'width': 1366, 'height': 950}); ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(800); open_section(p, 'Clubs', exact=True); p.wait_for_timeout(500)
    return ctx, p, errs
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx, p, errs = login(b, 'philippe.stlaurent@example.ca')
    row = lambda n: p.locator('li', has=p.get_by_label('Name of ' + n, exact=True))
    names = [x.get_attribute('aria-label')[8:] for x in p.get_by_label(re.compile('^Include ')).all()]
    print(names)
    check(sorted(names) == sorted(['Riverside Boxing Club', 'Riverside Boxing Academy', 'Lakeshore Boxing', 'Lakeshoer Boxing', 'Solo Gym', 'Club de boxe Rive-Sud', 'Riverside Boxing Club', 'Ring 12', 'Ring 13']), 'one entry per club and province; "Unattached" and "N/A" left out')
    on = row('Riverside Boxing Club').filter(has_text='ON ·')
    check('6 participants, 3 current' in on.inner_text() and 'RIVERSIDE BOXING' in on.inner_text(), 'spellings are counted together and shown')
    check(not p.get_by_label('Include Solo Gym').is_checked() and not p.get_by_label('Include Lakeshoer Boxing').is_checked() and not p.get_by_label('Include Riverside Boxing Academy').is_checked() and p.get_by_label('Include Ring 13').is_checked(), 'doubtful entries start unticked; numbered clubs are different clubs')
    p.screenshot(path='/tmp/clubs-trackie.png', full_page=True)
    p.get_by_role('button', name='Merge Lakeshoer Boxing into Lakeshore Boxing').click(); p.wait_for_timeout(300)
    check('4 participants' in row('Lakeshore Boxing').inner_text() and row('Lakeshoer Boxing').count() == 0, 'a misspelling can be merged')
    with p.expect_download() as d: p.get_by_role('button', name='Download the list').click()
    rows = list(csv.reader(io.StringIO(open(d.value.path(), encoding='utf-8-sig').read())))
    check(len(rows) == 9 and rows[1][:3] == ['Riverside Boxing Club', 'ON', '6'], 'the list downloads as a spreadsheet')
    p.get_by_label('Name of Ring 12').fill('Ring Twelve'); p.get_by_role('button', name=re.compile(r'^Add \d+ clubs$')).click(); p.wait_for_timeout(1500)
    c = clubs(); got = sorted((x['province'], x['name']) for x in c); print(got)
    check(got == sorted([('ON', 'Riverside Boxing Club'), ('ON', 'Lakeshore Boxing'), ('ON', 'Ring Twelve'), ('ON', 'Ring 13'), ('QC', 'Club de boxe Rive-Sud'), ('QC', 'Riverside Boxing Club')]), 'ticked clubs are added together, with corrected names')
    left = [x.get_attribute('aria-label')[8:] for x in p.get_by_label(re.compile('^Include ')).all()]
    check(sorted(left) == ['Riverside Boxing Academy', 'Solo Gym'], 'added clubs, corrected and merged spellings are not suggested again')
    p.get_by_role('button', name='Merge Riverside Boxing Academy into Riverside Boxing Club').click(); p.wait_for_timeout(1200)
    check('Riverside Boxing Academy' in next(x for x in clubs() if x['name'] == 'Riverside Boxing Club' and x['province'] == 'ON')['aka'], 'a spelling can be merged into a listed club')
    ctx.close()
    pub = b.new_context().request.get(BASE + '/wp-json/bcp/v1/sync?since=0').json()
    check(not any('aka' in x.get('data', {}) for x in pub['docs'] if x['c'] == 's_clubs') and sum(x['c'] == 's_clubs' for x in pub['docs']) == 6, 'visitors see the clubs, not the spellings')
    ctx, p, e = login(b, 'claire.vance@example.ca'); errs += e
    check(p.get_by_label('Name of Solo Gym').count() == 1, 'a PTSO sees the ones left in its province'); ctx.close()
    check(not errs, 'no page errors ' + '; '.join(errs[:2])); b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
