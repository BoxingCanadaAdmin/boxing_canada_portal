"""Bout Finder: posting requests, automatic matching, what coaches may see of each other's boxers, sharing contact
details, rating reliability, and Boxing Canada's side (fictional people)."""
import datetime, json, os, re, subprocess
from playwright.sync_api import sync_playwright
from navhelp import open_section
from navhelp import phone_open
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = os.environ.get('BCP_BASE', 'http://localhost:8080')
SHOTS = os.path.join(HERE, 'screenshots'); os.makedirs(SHOTS, exist_ok=True)
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); delete_option("bcp_tab_access"); delete_option("bcp_hidden_tabs"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"),true)); BCP_Accounts::create_demo_logins();')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
TODAY = php('echo BCP_Plugin::ref_date();').strip()
def day(n): return (datetime.date.fromisoformat(TODAY) + datetime.timedelta(days=n)).isoformat()
def user(i, **kw): php('$u=BCP_Store::get("s_users","%s"); foreach(json_decode(\'%s\',true) as $k=>$v) $u[$k]=$v; BCP_Store::put("s_users","%s",$u);' % (i, json.dumps(kw), i))
def matches(): return json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_boutMatches")));'))
def bell(i): return [x['text'] for x in json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_notifications")));')) if x['to'] == i and x['tab'] == 'BOUTS']
# A = Marc (ON): Maya, 17, girl; Liam, adult man. B = Sarah (QC): Sofia, adult woman, and Amara. C = Kevin (NS). D = Priya (ON).
user('u-b7', status='approved', selectedCoachIds=['u-c2'], gender='F', dob='2008-06-01')          # Amara: 18 in the year, a minor's match for Maya
user('nat-b55', selectedCoachIds=['u-c4'])                                                         # Camille, 32, woman: Priya's
user('nat-b18', selectedCoachIds=['u-c3'])                                                         # Emma, 29, woman: Kevin's
PW = {'A': 'marc.belanger@example.ca', 'B': 'sarah.lin@example.ca', 'C': 'kevin.macdonald@example.ca', 'D': 'priya.shah@example.ca', 'NSO': 'philippe.stlaurent@example.ca', 'PTSO': 'claire.vance@example.ca', 'BOXER': 'liam.tremblay@example.ca'}
errs = []
def login(b, who, size=(1366, 950), lang='en'):
    ctx = b.new_context(viewport={'width': size[0], 'height': size[1]})
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': PW[who], 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}); assert r.ok, r.text()
    p = ctx.new_page(); p.on('pageerror', lambda e: errs.append(who + ': ' + str(e)))
    p.goto(BASE + '/portal/?lang=' + lang); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000, state='attached'); p.wait_for_timeout(700)
    return ctx, p
def api(who, path='', body=None):
    ctx, p = S[who]; h = {'Content-Type': 'application/json', 'X-WP-Nonce': p.evaluate('BCP_WP.nonce')}; u = BASE + '/wp-json/bcp/v1/bout-finder' + path
    r = ctx.request.get(u, headers=h) if body is None else ctx.request.post(u, data=json.dumps(body), headers=h)
    return r.status, r.json()
def req(boxer, lo, hi, **kw): return {'boxerId': boxer, 'min': lo, 'max': hi, 'purposes': ['competition'], 'provinces': ['ON', 'QC'], 'travel': '', 'from': TODAY, 'until': day(60), 'note': '', **kw}
def sync(who):
    ctx, p = S[who]; return ctx.request.get(BASE + '/wp-json/bcp/v1/sync?since=0&scope=all', headers={'X-WP-Nonce': p.evaluate('BCP_WP.nonce')}).text()
S = {}
with sync_playwright() as pw:
    b = pw.chromium.launch()
    for w in PW: S[w] = login(b, w)
    # ---- who has it ----
    check('BOUTS' in json.loads(php('echo wp_json_encode(BCP_REST::hidden_tabs());'))['coach'] and api('A')[0] == 403, 'coaches don’t have it until Boxing Canada ticks it')
    p = S['NSO'][1]; open_section(p, 'Bout Finder'); p.get_by_text('Coaches don’t see the Bout Finder yet').wait_for(timeout=8000)
    check(True, 'Boxing Canada sees it at once, and is told how to open it to coaches')
    php('$h=BCP_REST::hidden_tabs(); $h["coach"]=array_diff($h["coach"],array("BOUTS")); BCP_REST::save_tab_access($h);')
    check(api('A')[0] == 200 and api('BOXER')[0] == 403, 'once ticked: coaches, but not boxers')
    # ---- posting, on the screen ----
    p = S['A'][1]; p.reload(); p.wait_for_timeout(1200); open_section(p, 'Bout Finder')
    p.get_by_role('button', name='Post a request', exact=True).first.click(); d = p.get_by_role('dialog')
    d.get_by_role('button', name='Post request').click(); p.wait_for_timeout(500); check('Choose one of the boxers you coach' in d.inner_text(), 'a request needs a boxer')
    d.get_by_label('Boxer', exact=False).first.select_option('u-b2')
    d.get_by_label('Lowest weight (kg)').fill('75'); d.get_by_label('Highest weight (kg)').fill('70'); d.get_by_role('button', name='Post request').click(); p.wait_for_timeout(500)
    check('Enter the lowest and the highest weight' in d.inner_text(), 'the weights must make sense')
    d.get_by_label('Highest weight (kg)').fill('85'); d.get_by_label('Québec', exact=True).check(); d.get_by_label('Travel details (optional)').fill('Up to three hours by car')
    p.screenshot(path=SHOTS + '/bout-finder-post.png'); d.get_by_role('button', name='Post request').click(); d.wait_for(state='detached')
    a = api('A')[1]; check(len(a['mine']) == 1 and a['mine'][0]['min'] == 75 and a['mine'][0]['provinces'] == ['ON', 'QC'] and not a['matches'], 'the request is posted, with nothing to match yet')
    # ---- the rules ----
    check(api('A', '/request', req('u-b4', 75, 85))[0] == 403, 'only for one’s own boxers')
    check(api('A', '/request', req('u-b2', 70, 80))[0] == 400, 'one open request per boxer')
    check(api('A', '/request', req('u-b1', 75, 85, until=day(-1)))[0] == 400 and api('A', '/request', req('u-b1', 75, 85, until=day(400)))[0] == 400, 'dates are checked')
    s, r = api('B', '/request', req('u-b4', 78, 84)); check(s == 200 and r['found'] == 0, 'an adult is not matched with a boxer under 18')
    s, r = api('A', '/request', req('u-b1', 78, 84)); check(r['found'] == 0, 'a man is not matched with a woman')
    s, r = api('D', '/request', req('nat-b55', 60, 65)); check(r['found'] == 0, 'weights that don’t overlap are not matched')
    s, r = api('C', '/request', req('nat-b18', 78, 84, provinces=['NS'])); check(r['found'] == 0, 'nor are places')
    did = [x for x in api('D')[1]['mine']][0]['id']; cid = api('C')[1]['mine'][0]['id']
    s, r = api('D', '/request', req('nat-b55', 60, 80, id=did, purposes=['sparring'])); check(r['found'] == 0, 'nor what they are looking for')
    s, r = api('D', '/request', req('nat-b55', 60, 80, id=did)); check(r['found'] == 1, 'changing a request looks for matches again')
    check(any('New possible match for Sofia Martins' in t for t in bell('u-c2')), 'the other coach gets a notification')
    # ---- a minor ----
    s, r = api('B', '/request', req('u-b7', 80, 90, note='Two years of training')); check(r['found'] == 1, 'Amara and Maya (same age group) are matched by themselves')
    m = [x for x in r['matches'] if x['mine']['boxer']['name'] == 'Amara Diallo'][0]
    check(m['other']['boxer']['minor'] and m['other']['boxer']['name'] == '' and 'Kowalski' not in json.dumps(r) and 'u-b2' not in json.dumps(r), 'the other coach doesn’t get the name of a boxer under 18')
    check('contact' not in m and 'marc.belanger@' not in json.dumps(r), 'nor any contact details')
    check((m['both']['min'], m['both']['max']) == (80, 85), 'what fits both is worked out')
    check('Kowalski' not in json.dumps(api('C')[1]) and 'u-b2' not in json.dumps(api('C')[1]), 'the list of all requests leaves the name out too')
    s, rec = api('C', '/request/' + api('A')[1]['mine'][-1]['id'] + '/record'); check(s == 200 and set(rec) == {'wins', 'losses', 'draws', 'last', 'bouts'} and all(set(x) == {'date', 'event', 'weight', 'result'} for x in rec['bouts']), 'the record holds results only')
    check('s_boutRequests' not in sync('NSO') and 's_boutMatches' not in sync('PTSO') and 's_boutMatches' not in sync('A'), 'nothing travels with the portal’s other data')
    ctx, pp = S['NSO']; w = ctx.request.post(BASE + '/wp-json/bcp/v1/write', data=json.dumps({'ops': [{'c': 's_boutMatches', 'id': m['id'], 'data': {'id': m['id']}}]}), headers={'Content-Type': 'application/json', 'X-WP-Nonce': pp.evaluate('BCP_WP.nonce')}).json(); check(w['results'][0]['status'] == 'denied', 'and it can’t be written around the rules')
    # ---- accepting, on the screen ----
    M = '/match/' + m['id']
    check(api('C', M + '/answer', {'answer': 'yes', 'email': 'x@example.ca'})[0] == 403, 'nobody else can answer a match')
    check(api('A', M + '/rate', {'level': 'low', 'happened': False})[0] == 409, 'no rating before both have accepted')
    p = S['B'][1]; p.reload(); p.wait_for_timeout(1200); open_section(p, 'Bout Finder'); card = p.locator(f'[data-match="{m["id"]}"]'); card.wait_for(timeout=8000)
    check('Boxer under 18' in card.inner_text() and '80 to 85 kg' in card.inner_text(), 'the card shows the match'); p.screenshot(path=SHOTS + '/bout-finder-matches.png', full_page=True)
    card.get_by_role('button', name='Accept…').click(); d = p.get_by_role('dialog'); d.get_by_label('Share my phone number').check(); d.get_by_label('Phone number', exact=True).fill('514-555-0188'); d.get_by_role('button', name='Accept match').click(); d.wait_for(state='detached')
    a = [x for x in api('A')[1]['matches'] if x['id'] == m['id']][0]
    check(a['otherAccepted'] and 'contact' not in a and a['other']['boxer']['name'] == ('' if a['other']['boxer']['minor'] else 'Amara Diallo') and '555-0188' not in json.dumps(api('A')[1]), 'after one yes, contact details still aren’t shared')
    check(any('Sarah Lin would like a match with Maya Kowalski' in t for t in bell('u-c1')), 'the first coach is told')
    check(api('A', M + '/answer', {'answer': 'yes', 'email': '', 'phone': ''})[0] == 400, 'accepting needs a way to be reached')
    s, r = api('A', M + '/answer', {'answer': 'yes', 'email': 'marc.belanger@example.ca', 'phone': ''}); a = [x for x in r['matches'] if x['id'] == m['id']][0]
    check(a['state'] == 'agreed' and a['contact'] == {'email': 'sarah.lin@example.ca', 'phone': '514-555-0188'}, 'after both, each gets what the other shared')
    x = [x for x in api('B')[1]['matches'] if x['id'] == m['id']][0]; check(x['contact'] == {'email': 'marc.belanger@example.ca', 'phone': ''} and x['other']['boxer']['name'] == 'Maya Kowalski', 'and the boxer’s name')
    # declining
    o = [x for x in api('B')[1]['matches'] if x['mine']['boxer']['name'] == 'Sofia Martins'][0]; api('B', '/match/' + o['id'] + '/answer', {'answer': 'no'})
    x = [x for x in api('D')[1]['matches'] if x['id'] == o['id']][0]; check(x['state'] == 'declined' and x['declinedBy'] == 'other' and 'contact' not in x, 'a declined match shares nothing')
    check(api('D', '/match/' + o['id'] + '/answer', {'answer': 'yes', 'email': 'priya.shah@example.ca'})[0] == 409, 'and is over')
    # ---- date, rating ----
    check(api('A', M + '/date', {'date': day(-3)})[0] == 400 and api('A', M + '/date', {'date': day(5)})[0] == 200 and any('set the date for Amara Diallo' in t for t in bell('u-c2')), 'the coaches note the date')
    check(api('A', M + '/rate', {'level': 'high', 'happened': True, 'date': day(5)})[0] == 400, 'a bout that hasn’t happened can’t be rated as held')
    api('A', M + '/date', {'date': TODAY})
    php('$m=BCP_Store::get("s_boutMatches","%s"); $m["date"]=gmdate("Y-m-d",strtotime(BCP_Plugin::ref_date()." -1 day")); $m["agreedOn"]=$m["date"]; $m["answers"]=(object)$m["answers"]; BCP_Store::put("s_boutMatches","%s",$m); BCP_Bout_Finder::remind();' % (m['id'], m['id']))
    php('BCP_Bout_Finder::remind();')
    check(sum('How reliable was Marc' in t for t in bell('u-c2')) == 1, 'each coach is reminded once to rate the other')
    p.reload(); p.wait_for_timeout(1200); open_section(p, 'Bout Finder'); card = p.locator(f'[data-match="{m["id"]}"]'); card.get_by_role('button', name='Rate this coach').click(); d = p.get_by_role('dialog')
    d.get_by_label('Somewhat reliable').check(); d.get_by_label('Missed the agreed weight').check(); d.get_by_label('Note for Boxing Canada and your PTSO (optional)').fill('Came in 3 kg over.'); p.screenshot(path=SHOTS + '/bout-finder-rate.png')
    d.get_by_role('button', name='Save rating').click(); d.wait_for(state='detached')
    a = api('A')[1]; check(a['rating'] is None and 'Came in' not in json.dumps(a) and any('Sarah Lin rated your match' in t for t in bell('u-c1')), 'a rating waits until both have rated, and the other coach is asked to rate')
    check(api('B', M + '/rate', {'level': 'low', 'happened': True, 'reasons': ['weight', 'late', 'nonsense']})[0] == 200, 'until then it can be changed')
    s, a = api('A', M + '/rate', {'level': 'high', 'happened': True, 'reasons': ['late']})
    check(a['rating'] == {'n': 1, 'high': 0, 'some': 0, 'low': 1, 'level': 'low'} and 'Came in' not in json.dumps(a), 'then both count: totals only')
    check(api('B', M + '/rate', {'level': 'high', 'happened': True})[0] == 409, 'and can’t be changed any more')
    sofia = [x for x in api('C')[1]['board'] if x['coach']['name'] == 'Marc Bélanger'][0]; check(sofia['coach']['rating']['level'] == 'low', 'other coaches see a coach’s reliability on their requests')
    # an unanswered rating counts after 14 days
    php('$m=BCP_Store::get("s_boutMatches","%s"); unset($m["ratings"]["u-c2"]); $m["ratings"]["u-c1"]["at"]=gmdate("c",time()-15*86400); BCP_Store::put("s_boutMatches","%s",$m);' % (m['id'], m['id']))
    check(api('B')[1]['rating']['n'] == 1, 'a rating counts after 14 days even if the other coach never rates')
    api('B', M + '/rate', {'level': 'low', 'happened': True, 'reasons': ['weight'], 'note': 'Came in 3 kg over.'})
    # ---- Boxing Canada ----
    check(api('A', M + '/remove-rating', {'by': 'u-c2'})[0] == 403, 'a coach can’t remove a rating')
    p = S['NSO'][1]; p.reload(); p.wait_for_timeout(1200); open_section(p, 'Bout Finder'); p.get_by_role('tab', name='Reliability ratings').click(); row = p.locator('tr', has_text='Came in 3 kg over.'); row.wait_for(timeout=8000)
    p.screenshot(path=SHOTS + '/bout-finder-nso.png', full_page=True); row.get_by_role('button', name='Remove rating').click(); p.get_by_text('Rating removed.').wait_for(timeout=8000)
    check(api('A')[1]['rating'] is None and row.get_by_role('button', name='Remove rating').count() == 0, 'Boxing Canada can take a rating away')
    # ---- a PTSO: what involves its coaches and boxers ----
    s, o = api('PTSO'); all_ = api('NSO')[1]
    check(s == 200 and {x['coach']['name'] for x in o['board']} == {'Marc Bélanger', 'Priya Shah'} and len(all_['board']) > len(o['board']), 'a PTSO sees the requests of its own coaches, not the others')
    check(any(x['boxer']['name'] == 'Maya Kowalski' for x in o['board']), 'with the names of their boxers')
    php('$u=BCP_Store::get("s_users","nat-b18"); $u["province"]="ON"; BCP_Store::put("s_users","nat-b18",$u);'); check('Kevin MacDonald' in {x['coach']['name'] for x in api('PTSO')[1]['board']}, 'and a request for one of its boxers by a coach from another province')
    user('nat-b18', province='NS')
    check(len(o['ratings']) == 2 and any(x['note'] == 'Came in 3 kg over.' and x['reasons'] == ['weight'] for x in o['ratings']) and o['agreed'] == 1, 'and the ratings of matches with one of its coaches, with the reasons')
    php('$m=BCP_Store::get("s_boutMatches","%s"); unset($m["ratings"]["u-c2"]["ptso"]); BCP_Store::put("s_boutMatches","%s",$m);' % (m['id'], m['id'])); check('Came in' not in json.dumps(api('PTSO')[1]) and 'Came in' in json.dumps(api('NSO')[1]), 'a note written for Boxing Canada only stays with Boxing Canada')
    user('u-p1', province='BC'); o = api('PTSO')[1]; check(not o['board'] and not o['ratings'] and o['agreed'] == 0, 'another PTSO sees none of them')
    check(api('PTSO', '/request/' + cid + '/record')[0] == 404, 'nor the bout record behind them'); user('u-p1', province='ON')
    check(api('PTSO', M + '/remove-rating', {'by': 'u-c2'})[0] == 403 and api('PTSO', '/request/' + did + '/status', {'status': 'closed'})[0] == 403 and api('PTSO', '/request', req('u-b1', 75, 85))[0] == 403, 'a PTSO changes nothing')
    p = S['PTSO'][1]; p.reload(); p.wait_for_timeout(1200); open_section(p, 'Bout Finder'); p.get_by_text('Maya Kowalski').first.wait_for(timeout=8000)
    check(p.get_by_role('button', name='Close request').count() == 0 and p.get_by_role('button', name='Post a request for my boxer').count() == 0, 'its screen has no buttons to change requests'); p.screenshot(path=SHOTS + '/bout-finder-ptso.png', full_page=True)
    p.get_by_role('tab', name='Reliability ratings').click(); p.locator('tr', has_text='Missed the agreed weight').or_(p.locator('tr', has_text='Unreliable')).first.wait_for(timeout=8000); check(p.get_by_role('button', name='Remove rating').count() == 0, 'or ratings'); p.screenshot(path=SHOTS + '/bout-finder-ptso-ratings.png', full_page=True)
    php('$h=BCP_REST::hidden_tabs(); $h["ptso"][]="BOUTS"; BCP_REST::save_tab_access($h);'); check(api('PTSO')[0] == 403, 'Boxing Canada can hide it from PTSOs'); php('$h=BCP_REST::hidden_tabs(); $h["ptso"]=array_diff($h["ptso"],array("BOUTS")); BCP_REST::save_tab_access($h);')
    # ---- closing, and no longer coaching ----
    n = len(api('A')[1]['board']); check(api('A', '/request/' + cid + '/status', {'status': 'closed'})[0] == 403, 'only the coach closes a request')
    api('C', '/request/' + cid + '/status', {'status': 'closed'}); check(len(api('A')[1]['board']) == n - 1, 'a closed request leaves the list')
    check(api('C', '/request/' + cid + '/status', {'status': 'open'})[0] == 200 and len(api('A')[1]['board']) == n, 'and can be opened again')
    check(api('NSO', '/request/' + cid + '/status', {'status': 'closed'})[0] == 200 and any('closed your Bout Finder request' in t for t in bell('u-c3')), 'Boxing Canada can close one; its coach is told')
    user('nat-b55', selectedCoachIds=['u-c1']); check(not api('D')[1]['mine'][0]['open'], 'a request ends when the coach no longer coaches the boxer')
    # ---- two records of one coach merged ----
    php('$old=BCP_Store::get("s_users","u-c2"); $new=$old; $new["id"]="u-x"; $new["mergeLog"]=array(array("from"=>"u-c2")); do_action("bcp_after_write","s_users","u-x",$old,$new,array());')
    mm = [x for x in matches() if x['id'] == m['id']][0]; check('u-c2' not in json.dumps(mm) and 'u-x' in mm['answers'] and 'u-x' in mm['ratings'], 'when two records are merged, matches and ratings follow')
    php('$old=BCP_Store::get("s_users","u-c2"); $new=$old; $new["mergeLog"]=array(array("from"=>"u-x")); do_action("bcp_after_write","s_users","u-c2",$old,$new,array());')
    # ---- phone, in French ----
    s, r = api('C', '/request', req('nat-b18', 78, 84, id=cid, provinces=['NS', 'QC'], travel='', note='')); check(r['found'] == 1, 'a closed request that is changed is open, and matched, again')
    ctx, p = login(b, 'B', (390, 844), 'fr'); phone_open(p, 'Trouver un combat'); p.locator('[data-match]').first.wait_for(timeout=8000)
    english = re.compile(r'\b(the|and|your|request|coach|match|rated|weight|reliable|both|accepted|travel|open)\b', re.I); left = []
    for i in range(3):
        p.locator('#bcu-phone [data-do=c0]').click(); p.locator('#bcu-over .bcu-ph-sheet .bcu-ph-row').nth(i).click(); p.wait_for_timeout(300)
        for x in p.locator('main details').all(): x.evaluate('e => e.open = true')
        check(p.evaluate('document.documentElement.scrollWidth <= innerWidth'), f'part {i + 1} fits a phone'); p.screenshot(path=SHOTS + f'/bout-finder-phone-{i + 1}.png', full_page=True)
        left += [l for l in p.locator('main').inner_text().split('\n') if english.search(l) and 'Two years' not in l and 'three hours' not in l]
    p.locator('#bcu-phone [data-do=c0]').click(); p.locator('#bcu-over .bcu-ph-sheet .bcu-ph-row').nth(0).click(); p.get_by_role('button', name='Publier une demande', exact=True).first.click(); p.wait_for_timeout(300); d = p.get_by_role('dialog'); left += [l for l in d.inner_text().split('\n') if english.search(l)]
    check(d.evaluate('e => e.scrollWidth <= innerWidth'), 'the form fits a phone'); p.screenshot(path=SHOTS + '/bout-finder-phone-form.png')
    check(not left, f'everything is in French {left[:6]}'); check(not errs, f'no page errors {errs[:2]}')
    b.close()
print('ALL PASSED' if not fails else f'{len(fails)} FAILED'); raise SystemExit(1 if fails else 0)
