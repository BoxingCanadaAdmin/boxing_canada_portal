"""Imported records to match: the Potential matches column and filter, marking many at once, and the same people first in the match window (fictional people)."""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
def user(i, first, last, prov='ON'):
    return 'BCP_Store::put("s_users","u-pm%d",array("id"=>"u-pm%d","firstName"=>"%s","lastName"=>"%s","role"=>"boxer","gender"=>"F","dob"=>"2000-01-01","province"=>"%s","email"=>"pm%d@example.ca","membershipId"=>"7700%d","status"=>"invited","certs"=>array(),"evaluatorPrograms"=>array()));' % (i, i, first, last, prov, i, i)
ACTIVE = {'8800008': (4, 3, 3)}
def php_list(n): return 'array(' + ','.join('array("event"=>"W%d","module"=>"M%d","course"=>"P%d","date"=>"2025-01-01")' % (i, i, i) for i in range(n)) + ')'
def locker(no, first, last):
    return 'BCP_Store::put("s_nccp","%s",array("no"=>"%s","firstName"=>"%s","lastName"=>"%s","region"=>"ON","modules"=>%s,"events"=>%s,"pd"=>%s,"certs"=>array()));' % (no, no, first, last, *[php_list(n) for n in ACTIVE.get(no, (0, 0, 0))])
people = [('Christopher', 'Zellwood'), ('Dana', 'Zellwood'), ('Morgan', 'Zellwood'), ('Renée', 'Zorn-Quillby', 'BC'), ('Paula', 'Zimmerly'), ('Zedrick', 'Zao'), ('Ali', 'van Zuyder'), ('Michael', 'Zuberbuhler'), ('Teresa', 'Zuk', 'AB'), ('Teresa', 'Zukowskiba')]
records = {'8800001': ('Chris', 'ZELLWOOD', 1, 2), '8800002': ('RENEE', 'Zorn', 1, 0), '8800003': ('Paula', 'Zimmerley', 1, 0), '8800004': ('Zao', 'Zedrick', 1, 0),
           '8800005': ('Nobody', 'Zyxwell', 0, 0), '8800006': ('Omar', 'van Zotter', 0, 0), '8800007': ('Harriet', 'Zellwood', 0, 3), '8800008': ('Mike', 'Zuberbuhler', 1, 0), '8800009': ('Teresa', 'Zuk', 1, 0), '8800010': ('Teresa', 'Zukowskiba', 1, 0)}
# for matching many at once: clear, two with the same name, one with another number, two records for one person, another province
def by(i, first, last, prov='ON'): return user(i, first, last, prov).replace('u-pm', 'u-by')
bulk = (by(0, 'Bernard', 'Yqorkshire') + by(1, 'Quentin', 'Yqardborough') + by(2, 'Quentin', 'Yqardborough') + by(3, 'Olivia', 'Yqellowstein') + by(4, 'Walter', 'Yqankovich') + by(5, 'Sylvie', 'Yqoungblood', 'QC') + by(6, 'Gordon', 'Yqarnold')
    + '$u = BCP_Store::get("s_users","u-by3"); $u["nccpLinked"] = "555"; BCP_Store::put("s_users","u-by3",$u); $u = BCP_Store::get("s_users","u-pm1"); $u["cssp"] = array("status"=>"in_progress","date"=>"","org"=>"Before"); BCP_Store::put("s_users","u-pm1",$u);')
ACTIVE['8900006'] = (3, 3, 3)
bulk += ''.join(locker(*x) for x in [('8900001', 'Bernard', 'Yqorkshire'), ('8900002', 'Quentin', 'Yqardborough'), ('8900004', 'Olivia', 'Yqellowstein'), ('8900005', 'Walter', 'Yqankovich'), ('8900015', 'Walter', 'Yqankovich'), ('8900006', 'Sylvie', 'Yqoungblood'), ('8900007', 'Gordon', 'Yqarnold')])
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
    + ''.join(user(i, *x) for i, x in enumerate(people)) + ''.join(locker(no, x[0], x[1]) for no, x in records.items())
    + bulk + 'BCP_Store::put("s_importReview","ir-pm",array("id"=>"ir-pm","kind"=>"cssp","key"=>"zz@example.com","name"=>"Dana Zellwood","email"=>"PM2@example.ca","org"=>"Zed Boxing","state"=>"open"));')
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
    def score(no): return int(sec.locator('tbody tr', has_text=no).get_by_test_id('confidence').inner_text().split()[-1])
    sc = {no: score(no) for no in records}; print(sc)
    check(sc['8800005'] == 0 and sc['8800006'] == 0, 'no match scores 0')
    check(sc['8800007'] < 50, 'a shared last name alone is low')
    check(sc['8800010'] > sc['8800009'], 'a long name in the same province scores above a short one in another')
    check(sc['8800010'] > sc['8800003'] > sc['8800007'], 'the more letters match, the higher')
    check(sc['8800008'] >= 75, 'a short form (Mike/Michael) with the same province and plenty on record is high')
    order = [int(x.split()[-1]) for x in sec.get_by_test_id('confidence').all_inner_texts()]
    check(order == sorted(order, reverse=True) and order[0] > 0, 'highest confidence first %s' % order)
    sec.get_by_label('Sort by', exact=True).select_option('name'); p.wait_for_timeout(300)
    check('Zyxwell' not in sec.locator('tbody tr').first.inner_text() and 'Zellwood' not in sec.locator('tbody tr').first.inner_text(), 'can still be sorted by name')
    sec.get_by_label('Sort by', exact=True).select_option('score'); p.wait_for_timeout(300)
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
    check(labels == ['All (10)', 'Potential matches (7)', 'Same last name only (1)', 'No match (2)'], 'filter buttons with counts %s' % labels)
    grp.get_by_role('button', name=re.compile('^Potential')).click(); p.wait_for_timeout(200)
    check(sec.locator('tbody tr').count() == 7 and 'Zyxwell' not in names() and 'Harriet' not in names(), 'only records with potential matches')
    mark = sec.get_by_role('button', name='Mark all as not a registered participant'); mark.click()
    check('7 of these have potential matches' in dlg.inner_text(), 'the confirmation warns about potential matches')
    dlg.get_by_role('button', name='Cancel').click()
    check(ir('lk-8800001') is None, 'cancelling changes nothing')
    grp.get_by_role('button', name=re.compile('^No match')).click(); p.wait_for_timeout(200)
    check('Zyxwell' in names() and 'Zotter' in names() and sec.locator('tbody tr').count() == 2, 'only records with no match')
    mark.click(); check('potential match' not in dlg.inner_text() and 'search “z”' in dlg.inner_text(), 'the confirmation names the filter, with no warning')
    dlg.get_by_role('button', name='Mark 2 records').click()
    check(saved('lk-8800005', lambda x: x and x['state'] == 'dismissed') and saved('lk-8800006', lambda x: x and x['state'] == 'dismissed'), 'both are saved as not a registered participant')
    check(ir('lk-8800007') is None and ir('lk-8800001') is None and 'All (8)' in grp.inner_text(), 'the others stay')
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
    # Matching many at once
    sec.get_by_role('button', name=re.compile('^Locker records')).click(); sec.get_by_label('Show', exact=True).select_option('open'); sec.get_by_label('Search', exact=True).fill('yq'); p.wait_for_timeout(300)
    def usr(i): return json.loads(php('echo json_encode(BCP_Store::get("s_users","%s"));' % i))
    def saved_user(i, f):
        for _ in range(20):
            if f(usr(i)): return True
            p.wait_for_timeout(300)
        return False
    match_all = sec.get_by_role('button', name='Match all to registered participants'); match_all.click(); p.wait_for_timeout(300)
    pairs = lambda: [x.split('\n')[0] for x in dlg.locator('tbody tr td:nth-child(2)').all_inner_texts()]
    check(sorted(pairs()) == ['Bernard Yqorkshire', 'Gordon Yqarnold'], 'only clear matches are proposed %s' % pairs())
    lo = dlg.get_by_test_id('left-out').inner_text()
    for t in ['1: fits two or more', '1: the registered participant already has a different NCCP #', '2: another record fits the same', '1: the registered participant is in a different province']:
        check(t in lo, 'left in the list: ' + t)
    dlg.get_by_label('Include people in a different province').check(); p.wait_for_timeout(200)
    check('Sylvie Yqoungblood' in pairs(), 'another province only when asked')
    dlg.get_by_label('Include people in a different province').uncheck()
    dlg.get_by_label('Match Gordon Yqarnold').uncheck()
    if os.environ.get('SHOT3'): p.wait_for_timeout(400); p.screenshot(path=os.environ['SHOT3'])
    dlg.get_by_role('button', name='Match 1 record').click()
    check(saved_user('u-by0', lambda u: u.get('nccpLinked') == '8900001') and saved('lk-8900001', lambda x: x and x['state'] == 'matched' and x['userId'] == 'u-by0'), 'the record is linked to the participant')
    check('nccpLinked' not in usr('u-by6') and ir('lk-8900007') is None, 'the unticked one isn’t')
    sec.get_by_label('Show', exact=True).select_option('matched'); p.wait_for_timeout(300)
    check('1 matched together' in box.inner_text(), 'matched together is listed'); box.get_by_role('button', name='Undo all 1').click()
    check(saved_user('u-by0', lambda u: 'nccpLinked' not in u) and saved('lk-8900001', lambda x: x is None), 'undo all removes the link and brings the record back')
    # one at a time: matching over another number, then undoing it, puts the earlier link back
    sec.get_by_label('Show', exact=True).select_option('open'); p.wait_for_timeout(300)
    sec.locator('tbody tr', has_text='8900004').get_by_role('button', name='Match to registered participant').click(); rows.first.locator('input').check(); dlg.get_by_role('button', name=re.compile('^Match to')).click()
    check(saved_user('u-by3', lambda u: u.get('nccpLinked') == '8900004'), 'one at a time can still replace a number')
    sec.get_by_label('Show', exact=True).select_option('matched'); sec.locator('tbody tr', has_text='8900004').get_by_role('button', name='Undo').click()
    check(saved_user('u-by3', lambda u: u.get('nccpLinked') == '555'), 'undo puts the earlier link back')
    # Safe Sport in bulk keeps the participant's earlier Safe Sport record
    sec.get_by_role('button', name=re.compile('^Safe Sport report')).click(); sec.get_by_label('Show', exact=True).select_option('open'); sec.get_by_label('Search', exact=True).fill(''); match_all.click()
    dlg.get_by_role('button', name='Match 1 record').click()
    check(saved_user('u-pm1', lambda u: u['cssp'].get('matchedFrom') == 'zz@example.com'), 'Safe Sport records can be matched in bulk')
    sec.get_by_label('Show', exact=True).select_option('matched'); box.get_by_role('button', name='Undo all 1').click()
    check(saved_user('u-pm1', lambda u: u['cssp'] == {'status': 'in_progress', 'date': '', 'org': 'Before'}) and ir('ir-pm')['state'] == 'open', 'and undone, with the earlier Safe Sport status back')
    # Only the ones on screen, or all found
    php(''.join(user(200 + i, 'Vyq%s' % (chr(97 + i % 26) * 4 + chr(97 + i // 26) * 4), 'Wyqington%s' % (chr(97 + i % 26) * 3)) + locker('89%05d' % (100 + i), 'Vyq%s' % (chr(97 + i % 26) * 4 + chr(97 + i // 26) * 4), 'Wyqington%s' % (chr(97 + i % 26) * 3)) for i in range(60)))
    p.reload(); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(1500); open_section(p, 'NSO Uploads'); p.wait_for_timeout(400)
    p.get_by_role('tablist', name='Sections').get_by_role('tab', name='Imported records to match').click(); sec.get_by_role('button', name=re.compile('^Locker records')).click(); sec.get_by_label('Search', exact=True).fill('wyqington'); p.wait_for_timeout(400)
    match_all.click(); check('Only the 50 shown on screen' in dlg.inner_text() and 'All 60 found' in dlg.inner_text() and dlg.get_by_role('button', name='Match 50 records').is_visible(), 'it asks: the 50 shown, or all 60 found')
    dlg.get_by_label(re.compile('^All 60 found')).check(); dlg.get_by_role('button', name='Match 60 records').click()
    n = lambda: int(php('echo count(array_filter(BCP_Store::all("s_users"), function($u){ return isset($u["nccpLinked"]) && strpos($u["nccpLinked"],"8900") === 0; }));'))
    for _ in range(20):
        if n() == 60: break
        p.wait_for_timeout(400)
    check(n() == 60, 'all 60 are matched')
    check(not errs, 'no page errors ' + '; '.join(errs[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
