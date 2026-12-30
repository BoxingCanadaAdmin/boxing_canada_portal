"""The Boxing Canada Calendar plugin with the portal, Competitions and Committees on one website.
RING_PLUGIN_DIR=<boxing-tournament-manager folder> COMMITTEES_PLUGIN_DIR=<formal-voting folder> python3 tests/calendar_test.py"""
import json, os, re, shutil, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'; os.makedirs(SHOTS, exist_ok=True)
RING, FV = os.environ.get('RING_PLUGIN_DIR'), os.environ.get('COMMITTEES_PLUGIN_DIR')
if not RING or not FV: sys.exit('Set RING_PLUGIN_DIR and COMMITTEES_PLUGIN_DIR.')
PLUG = os.path.join(HERE, '.wordpress/site/wp-content/plugins/')
def php(c):
    r = subprocess.run(['php', WPCLI, c], capture_output=True, text=True)
    if r.returncode or 'Fatal error' in r.stdout: sys.exit(r.stdout[-1500:] + r.stderr[-1500:])
    return r.stdout
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)

subprocess.run(['sh', os.path.join(HERE, 'sync-plugin.sh')], check=True)
for src, name in ((RING, 'boxing-tournament-manager'), (FV, 'formal-voting'), (os.path.join(HERE, '../calendar/boxing-canada-calendar'), 'boxing-canada-calendar')):
    d = PLUG + name
    if os.path.islink(d): os.unlink(d)
    shutil.rmtree(d, ignore_errors=True); shutil.copytree(src, d, ignore=shutil.ignore_patterns('.git', '.github'))
ACT = 'foreach (array("boxing-tournament-manager/boxing-tournament-manager.php","formal-voting/formal-voting.php","boxing-canada-calendar/boxing-canada-calendar.php") as $f) { $r = activate_plugin($f); if (is_wp_error($r)) { echo $r->get_error_message(); exit(1); } }'
php(ACT)
php(r'''
global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%bcp_login_%'"); update_option("bcp_hidden_tabs", array(), false);
BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();
$wpdb->query("DELETE FROM " . BTM_DB::tournaments_table()); delete_option("bccal_ring"); delete_option("fv_calendar"); $wpdb->query("DELETE FROM {$wpdb->prefix}bccal_events"); update_option("bccal_portal_imported", 1);
foreach (array("committees","members","meetings") as $t) $wpdb->query("DELETE FROM " . FV_DB::t($t));
$b = null; BCP_Store::each("s_users", function($id,$d) use (&$b) { if (!$b && "maya.kowalski@example.ca" === $d["email"]) $b = $d; });
BCP_Store::each("s_users", function($id,$d) { if ("philippe.stlaurent@example.ca" === $d["email"]) { $d["eventAdmin"] = true; BCP_Store::put("s_users", $id, $d, 0); } });
$b["trackie"]["MEMBER #"] = "ON-2027-CH-F-24049-12345"; BCP_Store::put("s_users", BCP_Store::safe_id($b["id"]), $b, 0);
$mk = function($name, $start, $end, $pub, $set, $ath = array(), $san = null) use ($wpdb) { $d = array("name"=>$name,"settings"=>(object)$set,"athletes"=>$ath); if ($san) $d["sanction"] = (object)$san;
  $id = BTM_DB::create($name, $d, array("start"=>$start,"end"=>$end,"venue"=>"Membertou, Sydney, NS","status"=>"Scheduled","published"=>$pub));
  $wpdb->update(BTM_DB::tournaments_table(), array("published"=>$pub?1:0), array("id"=>$id)); return $id; };
$day = function($d,$a,$b) { return array("date"=>$d,"sessions"=>array(array("start"=>$a,"end"=>$b))); };
$mk("Canadian Championships", "2027-03-17", "2027-03-21", true, array("timezone"=>"America/Halifax","days"=>array($day("2027-03-17","13:00","17:00"),$day("2027-03-18","11:00","20:00"))), array(array("id"=>"a1","membership"=>"ON-2026-CH-F-24049-99999")));
$mk("Friday Night Boxing", "2027-03-05", "2027-03-05", true, array("simple"=>true,"timezone"=>"America/Toronto","days"=>array($day("2027-03-05","19:00","22:00"))), array(), array("type"=>"PTSO","province"=>"ON","club"=>"Cabbagetown Boxing"));
$mk("Secret Show", "2027-03-06", "2027-03-06", false, array());
$c = function($n, $v) use ($wpdb) { $wpdb->insert(FV_DB::t("committees"), array("name"=>$n,"visibility"=>$v,"slug"=>sanitize_title($n),"created_at"=>FV_DB::now())); return $wpdb->insert_id; };
$o = $c("Technical Committee", "open"); $x = $c("Discipline Committee", "closed"); update_option("caltest_c", array($o,$x));
foreach (array($o,$x) as $i) $wpdb->update(FV_DB::t("committees"), array("page_id"=>wp_insert_post(array("post_type"=>"page","post_status"=>"publish","post_title"=>"Committee $i","post_content"=>"[bc_committee id=\"$i\"]"))), array("id"=>$i));
wp_set_current_user(1); FV_Site_Admin::ensure_page(); wp_set_current_user(0);
FV_Committees::save_member($x, "sarah.lin@example.ca", "Sarah Lin", "QC", "member"); FV_Committees::save_member($o, "claire.vance@example.ca", "Claire Vance", "ON", "chair");
$m = function($cid,$t,$when,$pub,$cal) { return FV_Committees::create_meeting(array("committee_id"=>$cid,"title"=>$t,"starts_at"=>$when,"agenda_published"=>$pub,"calendar"=>$cal,"location"=>"https://zoom.example/secret-".$cid)); };
$m($o,"Technical open, agenda out","2027-03-10 00:00:00",1,0); $m($o,"Technical draft","2027-03-11 23:00:00",0,0); $m($x,"Discipline hidden","2027-03-12 23:00:00",1,0); $m($x,"Discipline announced","2027-03-13 23:00:00",0,1);
''')

NSO, PTSO, COACH, QCOACH, BOXER = 'philippe.stlaurent', 'claire.vance', 'marc.belanger', 'sarah.lin', 'maya.kowalski'
class Who:
    def __init__(self, b, login=None, **k):
        self.ctx = b.new_context(**{'viewport': {'width': 1366, 'height': 900}, 'timezone_id': 'America/Toronto', **k}); self.nonce = ''
        if login:
            r = self.ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': login + '@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
            assert r.ok, r.text()
        self.html = self.ctx.request.get(BASE + '/calendar/').text()
        m = re.search(r'window\.BCCAL = (\{.*?\});?\s*(?:</script>|\n)', self.html); self.cfg = json.loads(m.group(1)); self.nonce = self.cfg['nonce']
    def call(self, path, method='GET', body=None):
        h = {'Content-Type': 'application/json'}
        if self.nonce: h['X-WP-Nonce'] = self.nonce
        r = self.ctx.request.fetch(BASE + '/wp-json/bccal/v1/' + path, method=method, headers=h, data=json.dumps(body) if body is not None else None)
        return r.status, r.json()
    def events(self): return {e['title']: e for e in self.call('events?from=2027-03-01&to=2027-04-30')[1]['events']}
    def inbox(self): return {k: [e['title'] for e in v] for k, v in self.call('events?from=2027-03-01&to=2027-04-30')[1]['inbox'].items()}
    def page(self, url='/calendar/?view=month&date=2027-03-10'):
        p = self.ctx.new_page(); p.set_default_timeout(8000); p.errs = []; p.on('pageerror', lambda e: p.errs.append(str(e)))
        p.goto(BASE + url); p.wait_for_selector('.bccal-body[aria-busy=false]'); return p
COURSE = {'type': 'coaching', 'province': 'ON', 'title': 'Competition Introduction', 'start': '2027-04-10', 'end': '2027-04-11', 'startTime': '09:00', 'endTime': '17:00', 'location': 'Toronto', 'level': 'Competition Introduction', 'cost': '$200', 'contactEmail': 'c@example.ca', 'isPublic': True}

with sync_playwright() as pw:
    b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None)
    pub, nso, ptso, coach, qc, boxer = Who(b), Who(b, NSO), Who(b, PTSO), Who(b, COACH), Who(b, QCOACH), Who(b, BOXER)
    # who sees what
    v = pub.events()
    check(v['Canadian Championships']['type'] == 'tournament' and v['Canadian Championships']['startTime'] == '13:00' and v['Canadian Championships']['tz'] == 'America/Halifax', 'a tournament from Competitions, with its start time and time zone')
    check(v['Friday Night Boxing']['type'] == 'show' and v['Friday Night Boxing']['province'] == 'ON' and v['Friday Night Boxing']['host'] == 'Cabbagetown Boxing', 'a boxing show, with its PTSO and club')
    check('Secret Show' not in v and not any(e['edit'] for e in v.values()), 'visitors see no unpublished events and no edit links')
    check('Technical open, agenda out' in v and 'Technical draft' not in v and 'Discipline hidden' not in v, 'visitors see an open committee’s meeting once its agenda is out')
    d = v.get('Discipline announced'); check(d and not d['location'] and not d['link'], 'a closed committee’s ticked meeting shows without its location')
    check('secret-' + php('echo get_option("caltest_c")[1];').strip() not in json.dumps(v) and 'zoom' not in json.dumps(v) and v['Technical open, agenda out']['delivery'] == 'online', 'and its video link, or any meeting’s, is nowhere in the answer')
    v = qc.events(); check('Discipline hidden' in v and v['Discipline hidden']['mine'] == ['member'] and 'Technical draft' not in v, 'a committee member sees that committee’s meetings')
    v = nso.events(); check('Secret Show' in v and v['Secret Show']['state'] == 'private', 'an NSO Administrator sees unpublished events')
    v = ptso.events(); check(v['Technical draft']['edit'] and v['Technical draft']['edit']['app'] == 'governance', 'a committee chair gets a link to edit the meeting in Governance')
    check(ptso.ctx.request.get(v['Technical draft']['edit']['url']).ok, 'and it opens')
    v = boxer.events(); check(v['Canadian Championships']['mine'] == ['boxer'], 'a boxer’s own competition is marked')
    # adding, approving
    s, j = boxer.call('events', 'POST', COURSE); check(s == 403, 'a boxer can’t add events')
    s, j = pub.call('events', 'POST', COURSE); check(s == 403, 'nor a visitor')
    s, j = coach.call('events', 'POST', {**COURSE, 'type': 'tournament'}); check(s == 422 or s == 400, 'tournaments are added in Competitions, not here')
    s, j = coach.call('events', 'POST', {**COURSE, 'end': '2027-04-01'}); check(s in (400, 422) and 'end date' in j['message'], 'a wrong end date is explained')
    s, j = coach.call('events', 'POST', COURSE); eid = j['id'].split('-')[1]; check(s == 200 and j['state'] == 'both', 'a coach’s course waits for the PTSO and Boxing Canada')
    check('Competition Introduction' not in pub.events() and 'Competition Introduction' not in qc.events(), 'nobody else sees it yet')
    check(pub.call('event/own-' + eid)[0] == 404 and qc.call('events/' + eid, 'POST', COURSE)[0] == 403 and qc.call('events/' + eid, 'DELETE')[0] == 403 and qc.call('events/' + eid + '/decide', 'POST', {'ok': True})[0] == 403, 'or can open, change, remove or approve it')
    check(ptso.inbox()['approve'] == ['Competition Introduction'] and coach.inbox()['mine'] == ['Competition Introduction'], 'the PTSO is asked, the coach sees it as waiting')
    check(coach.call('events/' + eid + '/decide', 'POST', {'ok': True})[0] == 403, 'the coach can’t approve it')
    s, j = ptso.call('events/' + eid + '/decide', 'POST', {'ok': True}); check(j['state'] == 'nso', 'after the PTSO, Boxing Canada')
    s, j = nso.call('events/' + eid + '/decide', 'POST', {'ok': True}); check(j['state'] == 'published', 'then it is on the calendar')
    e = pub.events().get('Competition Introduction'); check(e and e['details']['cost'] == '$200' and 'c@example.ca' not in json.dumps(e), 'everyone sees it, without the contact’s email address')
    bell = php('foreach (BCP_Store::all("s_notifications") as $n) if (!empty($n["nav"]["calendarUrl"])) echo $n["text"], "\\n";'); check(bell.count('waiting for your approval') >= 2 and 'approved and on the calendar' in bell, 'and the portal’s bell told each person')
    s, j = ptso.call('events', 'POST', {**COURSE, 'title': 'Weekly officials clinic', 'type': 'officials', 'end': '', 'repeat': 'weekly', 'repeatUntil': '2027-04-24', 'isPublic': False}); wid = j['id'].split('-')[1]
    nso.call('events/' + wid + '/decide', 'POST', {'ok': False, 'reason': ''}); s, j = nso.call('events/' + wid + '/decide', 'POST', {'ok': False, 'reason': 'Wrong hall'}); check(j['state'] == 'rejected' and ptso.inbox()['mine'], 'an event can be refused, with a reason')
    s, j = nso.call('events/' + wid, 'POST', {**COURSE, 'title': 'Weekly officials clinic', 'type': 'officials', 'end': '', 'repeat': 'weekly', 'repeatUntil': '2027-04-24', 'isPublic': False}); s, j = ptso.call('events/' + wid, 'POST', {**COURSE, 'title': 'Weekly officials clinic', 'type': 'officials', 'end': '', 'repeat': 'weekly', 'repeatUntil': '2027-04-24', 'isPublic': False})
    check(j['state'] == 'published', 'corrected by both, it is on the calendar')
    n = [e for e in coach.call('events?from=2027-04-01&to=2027-04-30')[1]['events'] if e['title'] == 'Weekly officials clinic']; check([e['start'] for e in n] == ['2027-04-10', '2027-04-17', '2027-04-24'], 'a repeating event shows on each date')
    check('Weekly officials clinic' not in pub.events(), 'one not ticked public needs signing in')
    # both languages
    TWO = {**COURSE, 'title': 'Spring course', 'titleFr': 'Formation du printemps', 'location': 'City Hall', 'locationFr': 'Hôtel de ville', 'host': 'The Club', 'hostFr': 'Le Club', 'level': 'Level 1', 'levelFr': 'Niveau 1', 'cost': '$150', 'costFr': '150 $', 'description': 'Bring gloves', 'descriptionFr': 'Apportez vos gants', 'link': 'a.example/en', 'linkFr': 'a.example/fr', 'start': '2027-04-14', 'end': ''}
    s, j = nso.call('events', 'POST', {**TWO, 'province': ''}); check(s == 200 and j['state'] == 'published' and j['locationFr'] == 'Hôtel de ville' and j['details']['levelFr'] == 'Niveau 1' and j['linkFr'] == 'https://a.example/fr', 'every text is kept in English and French'); both = j['id']
    s, j = nso.call('events', 'POST', {**COURSE, 'province': '', 'title': '', 'titleFr': 'Stage à Laval', 'location': '', 'locationFr': 'Laval', 'start': '2027-04-15', 'end': ''}); check(s == 200, 'one language is enough to save')
    f = pub.ctx.request.get(BASE + '/?bccal_ics=1&lang=fr').text().replace('\r\n ', ''); check('SUMMARY:Formation du printemps' in f and 'LOCATION:Hôtel de ville' in f and 'Apportez vos gants' in f and 'Bring gloves' not in f, 'the French subscription is in French')
    f = pub.ctx.request.get(BASE + '/?bccal_ics=1&lang=en').text().replace('\r\n ', ''); check('SUMMARY:Spring course' in f and 'LOCATION:City Hall' in f and 'Apportez' not in f and 'SUMMARY:Stage à Laval' in f, 'the English one in English, or in French where there is only that')
    for lang, yes, no in (('fr', ['Formation du printemps', 'Hôtel de ville', 'Le Club', 'Niveau 1', '150 $', 'Apportez vos gants'], ['City Hall', 'Bring gloves', 'The Club']), ('en', ['Spring course', 'City Hall', 'The Club', 'Level 1', '$150', 'Bring gloves'], ['Hôtel', 'Apportez', 'Le Club'])):
        p = pub.page('/calendar/?lang=' + lang + '&event=' + both); p.wait_for_selector('.bccal-dlg'); t = p.locator('.bccal-dlg').inner_text(); check(all(x in t for x in yes) and not any(x in t for x in no) and p.locator('.bccal-dlg a[href="https://a.example/' + lang + '"]').count() == 1, 'the event’s page in ' + lang); p.close()
    # feeds
    f = pub.ctx.request.get(BASE + '/?bccal_ics=1').text(); check(f.startswith('BEGIN:VCALENDAR') and 'Canadian Championships' in f and 'Discipline hidden' not in f and 'Weekly officials' not in f, 'the public subscription has public events only')
    f = pub.ctx.request.get(BASE + '/?bccal_ics=1&type=coaching').text(); check('Competition Introduction' in f and 'Championships' not in f, 'and can be limited to one kind')
    mine = pub.ctx.request.get(boxer.cfg['feed'] + '&bccal_ics=1&mine=1').text(); check('Canadian Championships' in mine and 'Friday Night' not in mine, 'a personal link has only that person’s events')
    old = boxer.cfg['feed']; boxer.call('feed-key', 'POST', {}); check('Canadian Championships' not in pub.ctx.request.get(old + '&bccal_ics=1&mine=1').text(), 'and stops working once replaced')
    # the page
    p = pub.page(); check(not p.errs and p.locator('.bccal-ev', has_text='Canadian Championships').count() == 2, 'month: an event over two weeks is one bar in each'); p.screenshot(path=SHOTS + 'cal-month.png', full_page=True)
    check(p.locator('.bcu-apps a[aria-current=page]').inner_text() == 'Calendar', 'the top bar underlines Calendar')
    p.locator('.bccal-ev', has_text='Canadian Championships').first.click(); t = p.locator('.bccal-dlg').inner_text(); check('1:00 p.m. ADT' in t or '1:00 p.m. AT' in t or 'ADT' in t, 'an event shows its own time zone'); check('in your time' in t.lower(), 'and the visitor’s own'); p.screenshot(path=SHOTS + 'cal-event.png'); p.keyboard.press('Escape')
    p.click('[data-v=week]'); p.screenshot(path=SHOTS + 'cal-week.png', full_page=True); p.click('[data-v=list]'); p.screenshot(path=SHOTS + 'cal-list.png', full_page=True)
    p.fill('.bccal-q', 'halifax cabbagetown'); check(p.locator('.bccal-row').count() == 0, 'search needs every word'); p.fill('.bccal-q', 'cabbagetown'); check(p.locator('.bccal-row').count() == 1, 'search finds the host club')
    p.click('[data-act=clear]') if p.locator('[data-act=clear]').count() else p.fill('.bccal-q', '')
    p.click('.bccal-type >> text=Tournaments'); check(p.locator('.bccal-row', has_text='Friday').count() == 0, 'one kind of event'); p.click('[data-act=alltypes]')
    p.select_option('.bccal-ptso', 'QC'); check(p.locator('.bccal-row', has_text='Friday').count() == 0 and p.locator('.bccal-row', has_text='Canadian Championships').count() == 1, 'one PTSO, with national events')
    p.click('[data-act=subscribe]'); p.screenshot(path=SHOTS + 'cal-subscribe.png'); check(not p.errs, 'no errors'); p.close()
    p = nso.page(); p.locator('.bccal-ev', has_text='Secret Show').click(); a = p.locator('.bccal-df a', has_text='Edit in Competitions'); check(a.count() == 1, 'an administrator goes from the event to Competitions')
    p.screenshot(path=SHOTS + 'cal-nso.png'); a.click(); p.wait_for_load_state(); check('tournament-app' in p.url and '#t' in p.url, 'which opens on that event'); p.close()
    p = coach.page('/calendar/?date=2027-04-10'); p.click('.bccal-actions [data-act=add]'); p.screenshot(path=SHOTS + 'cal-add.png'); p.click('.bccal-opt[data-k=coaching]'); p.click('[data-act=save]'); p.wait_for_selector('.bccal-err p'); check('Add a title' in p.locator('.bccal-err').inner_text(), 'the form says what is missing')
    p.fill('[name=title]', 'Club Instructor course'); p.fill('[name=level]', 'Club Instructor'); p.press('[name=level]', 'Tab'); check(p.input_value('[name=levelFr]') == 'Instructeur de club' and 'Missing in French: title' in p.locator('.bccal-lacks').inner_text(), 'the form fills in a known level and says what French misses'); p.fill('[name=start]', '2027-04-20'); p.fill('[name=location]', 'Ottawa'); p.screenshot(path=SHOTS + 'cal-form.png'); p.click('[data-act=save]'); p.wait_for_selector('.bccal-toast'); p.wait_for_selector('.bccal-ev.is-pending', timeout=15000); check('waits' in p.locator('.bccal-toast').inner_text() and p.locator('.bccal-ev.is-pending').count() >= 1, 'a coach adds a course on the page'); p.close()
    p = ptso.page('/calendar/?date=2027-04-10'); p.click('[data-act=inbox]'); p.locator('.bccal-dlg .bccal-row').first.click(); check('Missing in French' in p.locator('.bccal-dlg').inner_text(), 'the approver sees it too'); p.screenshot(path=SHOTS + 'cal-approve.png'); p.click('[data-act=approve]'); p.wait_for_selector('.bccal-toast'); check('Boxing Canada approves it next' in p.locator('.bccal-toast').inner_text() and not p.errs, 'the PTSO approves it on the page'); p.close()
    p = pub.page('/calendar/?lang=fr&view=month&date=2027-03-10'); t = p.locator('body').inner_text(); check('Galas de boxe' in t and 'Mars 2027' in t and 'Calendrier' in t and 'Boxing shows' not in t and p.locator('.bcu-apps a[aria-current=page]').inner_text() == 'Calendrier', 'in French'); p.screenshot(path=SHOTS + 'cal-fr.png'); p.goto(BASE + '/calendar/?lang=en'); p.close()
    ph = Who(b, viewport={'width': 390, 'height': 844}, has_touch=True, is_mobile=True); p = ph.page('/calendar/?date=2027-03-10'); w = p.evaluate('document.documentElement.scrollWidth'); check(w <= 390 and p.locator('.bccal-row').count() > 0, 'phone: a list that fits (%s)' % w); p.screenshot(path=SHOTS + 'cal-phone-list.png')
    from navhelp import phone_choose; phone_choose(p, 'Month'); p.screenshot(path=SHOTS + 'cal-phone-month.png'); p.click('.bccal-num[data-d="2027-03-17"]'); check(p.locator('.bccal-dlg .bccal-row').count() == 1, 'phone: a day opens its events'); p.close()
    p = nso.page('/?bccal_embed=1&ptso=ON&view=list&date=2027-03-01'); check(p.locator('[data-act=add]').count() == 0 and p.locator('.bccal-row', has_text='Secret').count() == 0 and p.locator('.bccal-row', has_text='Friday').count() == 1 and 'x-frame-options' not in nso.ctx.request.get(BASE + '/?bccal_embed=1').headers, 'embedded: the public calendar only, on any website'); p.screenshot(path=SHOTS + 'cal-embed.png'); p.close()
    # the other apps lead here
    p = coach.ctx.new_page(); p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', state='attached'); p.wait_for_timeout(1500); check(p.evaluate('BCP_WP.calendar.url').endswith('/calendar/'), 'the portal knows the calendar')
    from navhelp import open_section
    try: open_section(p, 'Calendar')
    except Exception: pass
    p.wait_for_url('**/calendar/**'); check(True, 'the portal’s Calendar tab opens it'); p.close()
    p = pub.ctx.new_page(); p.goto(BASE + '/portal/'); p.click('nav[aria-label="Public sections"] >> text=Events Calendar'); p.wait_for_url('**/calendar/**'); check(True, 'and the public Events Calendar tab'); p.close()
    sid = php('foreach (BCP_Store::all("s_sanctions") as $s) if ("submitted" === $s["status"]) { echo $s["id"], "|", $s["info"]["eventName"]; break; }').strip().split('|')
    p = nso.ctx.new_page(); p.goto(BASE + '/portal/#open-SANCTIONS-' + sid[0]); p.wait_for_selector('nav[aria-label="Sections"]', state='attached'); p.wait_for_timeout(2500); check(sid[1] in p.locator('main').inner_text() or p.locator(f'input[value="{sid[1]}"]').count() > 0, 'a waiting sanction opens in the portal'); p.screenshot(path=SHOTS + 'cal-sanction.png'); check('#open' not in p.url, 'once'); p.close()
    check(ptso.call('events?from=2027-03-01&to=2027-03-31')[0] == 200 and nso.ctx.request.get(BASE + '/portal/').text().count('"pending":'), 'the portal’s tab gets the number to approve')
    mid = ptso.events()['Technical draft']['id'].split('-')[1]
    p = ptso.ctx.new_page(); p.goto(ptso.events()['Technical draft']['edit']['url']); t = p.content(); check('Boxing Canada Calendar' in t and 'event=meeting-' + mid in t, 'a meeting’s screen in Governance has the tickbox and a link here'); p.screenshot(path=SHOTS + 'cal-gov.png', full_page=True)
    box = p.locator('input[name=calendar]').first; f = p.locator('form', has=p.locator('input[name=calendar]')).first
    f.locator('input[name=calendar]').evaluate('n => { n.checked = true }'); f.evaluate('n => HTMLFormElement.prototype.submit.call(n)'); p.wait_for_timeout(2500); t = p.locator('body').inner_text(); p.screenshot(path=SHOTS + 'cal-gov2.png', full_page=True); check('not updated' not in t and 'Technical draft' in pub.events(), 'ticking it shows the meeting to everyone, without an old-connection warning'); p.close()
    b.close()
php('deactivate_plugins("boxing-canada-calendar/boxing-canada-calendar.php");')
with sync_playwright() as pw:
    b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None); c = b.new_context(); p = c.new_page(); p.goto(BASE + '/portal/'); p.click('nav[aria-label="Public sections"] >> text=Events Calendar'); p.wait_for_timeout(600); check('/portal' in p.url and p.locator('main').count() == 1, 'without the plugin the portal’s own calendar still opens'); b.close()
php(ACT)
print('\n%d failed' % len(fails)); [print(' - ' + f) for f in fails]; sys.exit(1 if fails else 0)
