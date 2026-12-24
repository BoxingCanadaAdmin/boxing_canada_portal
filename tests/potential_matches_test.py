"""Imported records to match: the Potential matches column and filter, marking many at once, and the same people first in the match window (fictional people)."""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
def user(i, first, last, prov='ON'):
    return 'BCP_Store::put("s_users","u-pm%d",array("id"=>"u-pm%d","firstName"=>"%s","lastName"=>"%s","role"=>"boxer","gender"=>"F","dob"=>"2000-01-01","province"=>"%s","email"=>"pm%d@example.ca","membershipId"=>"7700%d","status"=>"invited","certs"=>array(),"evaluatorPrograms"=>array()));' % (i, i, first, last, prov, i, i)
def locker(no, first, last):
    return 'BCP_Store::put("s_nccp","%s",array("no"=>"%s","firstName"=>"%s","lastName"=>"%s","region"=>"ON","modules"=>array(),"events"=>array(),"certs"=>array()));' % (no, no, first, last)
people = [('Christopher', 'Zellwood'), ('Dana', 'Zellwood'), ('Morgan', 'Zellwood'), ('Renée', 'Zorn-Quillby', 'BC'), ('Paula', 'Zimmerly'), ('Zedrick', 'Zao'), ('Ali', 'van Zuyder')]
records = {'8800001': ('Chris', 'ZELLWOOD', 1, 2), '8800002': ('RENEE', 'Zorn', 1, 0), '8800003': ('Paula', 'Zimmerley', 1, 0), '8800004': ('Zao', 'Zedrick', 1, 0),
           '8800005': ('Nobody', 'Zyxwell', 0, 0), '8800006': ('Omar', 'van Zotter', 0, 0), '8800007': ('Harriet', 'Zellwood', 0, 3)}
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
    + ''.join(user(i, *x) for i, x in enumerate(people)) + ''.join(locker(no, x[0], x[1]) for no, x in records.items())
    + 'BCP_Store::put("s_importReview","ir-pm",array("id"=>"ir-pm","kind"=>"cssp","key"=>"zz@example.com","name"=>"Dana Zellwood","email"=>"PM2@example.ca","org"=>"Zed Boxing","state"=>"open"));')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(1000)
    open_section(p, 'NSO Uploads'); p.wait_for_timeout(500)
    p.get_by_role('tablist', name='Sections').get_by_role('tab', name='Imported records to match').click(); p.wait_for_timeout(500)
    sec = p.locator('section', has_text='Imported records to match').first
    def cell(text): return sec.locator('tbody tr', has_text=text).get_by_test_id('potential-matches').inner_text().split('\n')
    check(cell('Dana Zellwood') == ['1', '2 with same last name'], 'Safe Sport report: counted from the full name %s' % cell('Dana Zellwood'))
    sec.locator('tbody tr', has_text='Dana Zellwood').get_by_role('button', name='Match to registered participant').click(); p.wait_for_timeout(400)
    dlg = p.get_by_role('dialog'); dlg.get_by_label(re.compile('Find the registered participant')).fill('zellwood'); p.wait_for_timeout(300)
    row = lambda t: dlg.locator('label:has(input[type=radio])', has_text=t).locator('[data-same]').all_inner_texts()
    check(row('Dana') == ['Dana', 'Zellwood'] and row('Morgan') == ['Zellwood', 'pm2@example.ca'], 'Safe Sport: matching names and email are green %s' % [row('Dana'), row('Morgan')])
    dlg.get_by_role('button', name='Cancel').click()
    sec.get_by_role('button', name=re.compile('^Locker records')).click(); p.wait_for_timeout(400)
    for no, (f, l, n, same) in records.items():
        got = cell(no); want = [str(n)] + (['%d with same last name' % same] if same else [])
        check(got == want, f'{f} {l}: {want} (got {got})')
    if os.environ.get('SHOT'):
        sec.get_by_label('Search', exact=True).fill('z'); p.wait_for_timeout(300); p.screenshot(path=os.environ['SHOT'])
    sec.locator('tbody tr', has_text='8800003').get_by_role('button', name='Match to registered participant').click(); p.wait_for_timeout(400)
    dlg = p.get_by_role('dialog'); rows = dlg.locator('label:has(input[type=radio])')
    check(rows.count() == 1 and 'Paula Zimmerly' in rows.first.inner_text() and 'Similar name' in rows.first.inner_text(), 'the match window lists the person counted, though the last name is spelled differently')
    dlg.get_by_label(re.compile('Find the registered participant')).fill('morgan zellwood'); p.wait_for_timeout(300)
    check(rows.count() == 1 and 'Morgan Zellwood' in rows.first.inner_text(), 'typing searches as before')
    dlg.get_by_role('button', name='Cancel').click()
    sec.locator('tbody tr', has_text='8800001').get_by_role('button', name='Match to registered participant').click(); p.wait_for_timeout(400)
    check(rows.count() == 3 and 'Christopher Zellwood' in rows.first.inner_text(), 'the closest name comes first, then the others with the last name')
    green = lambda i: rows.nth(i).locator('[data-same]').all_inner_texts()
    check(green(0) == ['Zellwood', 'ON'], 'matching last name (any capitals) and province are green, a similar first name isn’t %s' % green(0))
    check('8800001, ON' in dlg.inner_text(), 'the imported record’s province is shown above to compare')
    dlg.get_by_role('button', name='Cancel').click()
    sec.locator('tbody tr', has_text='8800002').get_by_role('button', name='Match to registered participant').click(); p.wait_for_timeout(400)
    check(green(0) == ['Renée', 'Zorn'], 'accents don’t matter, each part of a double name counts, another province isn’t green %s' % green(0))
    if os.environ.get('SHOT2'): p.screenshot(path=os.environ['SHOT2'])
    dlg.get_by_role('button', name='Cancel').click()
    sec.get_by_label('Show', exact=True).select_option('dismissed'); p.wait_for_timeout(300)
    check('Potential matches' not in sec.locator('thead').inner_text(), 'no column on the lists already decided')
    # Filter buttons and marking many at once
    def ir(i): return json.loads(php('echo json_encode(BCP_Store::get("s_importReview","%s"));' % i))
    def saved(i, f):
        for _ in range(20):
            if f(ir(i)): return True
            p.wait_for_timeout(300)
        return False
    sec.get_by_label('Show', exact=True).select_option('open'); sec.get_by_label('Search', exact=True).fill('z'); p.wait_for_timeout(300)
    grp = sec.get_by_role('group', name='Filter by potential matches'); names = lambda: ' '.join(sec.locator('tbody tr').all_inner_texts())
    labels = grp.get_by_role('button').all_inner_texts()
    check(labels == ['All (7)', 'Potential matches (4)', 'Same last name only (1)', 'No match (2)'], 'filter buttons with counts %s' % labels)
    grp.get_by_role('button', name=re.compile('^Potential')).click(); p.wait_for_timeout(200)
    check(sec.locator('tbody tr').count() == 4 and 'Zyxwell' not in names() and 'Harriet' not in names(), 'only records with potential matches')
    mark = sec.get_by_role('button', name='Mark all as not a registered participant'); mark.click()
    check('4 of these have potential matches' in dlg.inner_text(), 'the confirmation warns about potential matches')
    dlg.get_by_role('button', name='Cancel').click()
    check(ir('lk-8800001') is None, 'cancelling changes nothing')
    grp.get_by_role('button', name=re.compile('^No match')).click(); p.wait_for_timeout(200)
    check('Zyxwell' in names() and 'Zotter' in names() and sec.locator('tbody tr').count() == 2, 'only records with no match')
    mark.click(); check('potential match' not in dlg.inner_text() and 'search “z”' in dlg.inner_text(), 'the confirmation names the filter, with no warning')
    dlg.get_by_role('button', name='Mark 2 records').click()
    check(saved('lk-8800005', lambda x: x and x['state'] == 'dismissed') and saved('lk-8800006', lambda x: x and x['state'] == 'dismissed'), 'both are saved as not a registered participant')
    check(ir('lk-8800007') is None and ir('lk-8800001') is None and 'All (5)' in grp.inner_text(), 'the others stay')
    grp.get_by_role('button', name=re.compile('^All')).click(); sec.locator('tbody tr', has_text='8800007').get_by_role('button', name='Not a registered participant', exact=True).click()
    check(saved('lk-8800007', lambda x: x and x['state'] == 'dismissed' and not x.get('batch')), 'one at a time still works')
    sec.get_by_label('Show', exact=True).select_option('dismissed'); p.wait_for_timeout(300)
    box = sec.get_by_test_id('bulk-batches'); check('2 marked together' in box.inner_text(), 'the ones marked together are listed')
    box.get_by_role('button', name='Undo all 2').click()
    check(saved('lk-8800005', lambda x: x is None) and saved('lk-8800006', lambda x: x is None) and ir('lk-8800007')['state'] == 'dismissed', 'undo all brings back those two only')
    # Safe Sport records keep their details when undone
    sec.get_by_role('button', name=re.compile('^Safe Sport report')).click(); sec.get_by_label('Show', exact=True).select_option('open'); sec.get_by_label('Search', exact=True).fill('')
    mark.click(); dlg.get_by_role('button', name='Mark 1 record').click()
    check(saved('ir-pm', lambda x: x['state'] == 'dismissed'), 'Safe Sport records too')
    sec.get_by_label('Show', exact=True).select_option('dismissed'); box.get_by_role('button', name='Undo all 1').click()
    check(saved('ir-pm', lambda x: x['state'] == 'open' and x['email'] == 'PM2@example.ca' and not x.get('batch')), 'and undone with their details')
    check(not errs, 'no page errors ' + '; '.join(errs[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
