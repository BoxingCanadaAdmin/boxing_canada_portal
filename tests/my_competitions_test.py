"""My Competitions: each registered participant sees only the competitions they take part in, with their own schedule,
pre-bout forms to do and schedule changes (from the Events app, the other plugin on the website; needs 1.318.0 or later).
RING_PLUGIN_DIR=/path/to/boxing-tournament-manager python3 tests/my_competitions_test.py"""
import json, os, re, shutil, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'; os.makedirs(SHOTS, exist_ok=True)
RING = os.environ.get('RING_PLUGIN_DIR')
if not RING: sys.exit('Set RING_PLUGIN_DIR to the boxing-tournament-manager folder.')
DEST = os.path.join(HERE, '.wordpress/site/wp-content/plugins/boxing-tournament-manager')
def php(c):
    r = subprocess.run(['php', WPCLI, c], capture_output=True, text=True)
    if r.returncode: sys.exit(r.stdout[-1500:] + r.stderr[-1500:])
    return r.stdout
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
RESET = 'deactivate_plugins("boxing-tournament-manager/boxing-tournament-manager.php"); global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\' OR option_name LIKE \'bcp_ring_%\'"); update_option("bcp_hidden_tabs", array(), false); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
php(RESET)
shutil.rmtree(DEST, ignore_errors=True); shutil.copytree(RING, DEST)
php('$r = activate_plugin("boxing-tournament-manager/boxing-tournament-manager.php"); if (is_wp_error($r)) { echo $r->get_error_message(); exit(1); }')
# Liam (Marc's boxer) boxes Ethan (Marc's too) tomorrow and an outsider the day after; Grace officiates; Elena is the doctor.
SETUP = r'''
global $wpdb; $wpdb->query("DELETE FROM " . BTM_DB::tournaments_table());
$d1 = wp_date("Y-m-d", time() + DAY_IN_SECONDS); $d2 = wp_date("Y-m-d", time() + 2 * DAY_IN_SECONDS);
$a = function($id, $f, $l, $m, $mail) { return array("id"=>$id,"first"=>$f,"last"=>$l,"membership"=>$m,"club"=>"Club $id","cls"=>"M60kg","gender"=>"M","dob"=>"2000-01-01","coach"=>"Marc Bélanger","coachEmail"=>$mail); };
$bout = function($id, $n, $d, $t, $ring, $r, $b) { return array("id"=>$id,"num"=>$n,"date"=>$d,"time"=>$t,"est"=>false,"ring"=>$ring,"cls"=>"M60kg","round"=>"Final","red"=>$r,"blue"=>$b); };
$day = function($id, $n, $t) { return array("id"=>$id,"cls"=>"M60kg","bouts"=>array(array("num"=>$n,"time"=>$t))); };
$t = array("name"=>"My Cup",
  "settings"=>array("publishOfficials"=>true,"days"=>array(array("date"=>$d1,"sessions"=>array(array("start"=>"13:00"))),array("date"=>$d2,"sessions"=>array(array("start"=>"13:00"))))),
  "athletes"=>array($a("a1","Liam","Tremblay","ON-2027-CH-M-7499-991001","MARC.belanger@example.ca"), $a("a2","Ethan","Nguyen","ON-2027-CH-M-7501-991002",""), $a("a3","Out","Sider","BC-2027-CH-M-1111-991003","")),
  "staff"=>array(array("first"=>"Marc","last"=>"Bélanger","membership"=>"ON-2027-CO-M-7530-991009","email"=>"","role"=>"Coach")),
  "officials"=>array(array("id"=>"o1","first"=>"Grace","last"=>"Okafor","prov"=>"ON","member"=>"")), "doctors"=>array(array("first"=>"E","last"=>"R","email"=>"elena.rostova@example.ca")),
  "officialsPlan"=>array("x1"=>array("ref"=>"o1","judges"=>array())),
  "dayAthletes"=>array($d1=>array($day("a1",1,"1:00 PM"),$day("a2",1,"1:00 PM")), $d2=>array($day("a1",2,"2:00 PM"),$day("a3",2,"2:00 PM"))),
  "boutList"=>array($bout("x1",1,$d1,"13:00",1,"a1","a2"), $bout("x2",2,$d2,"14:00",2,"a3","a1")));
$mk = function($name, $t, $pub) use ($d1, $d2) { global $wpdb; $id = BTM_DB::create($name, $t, array("start"=>$d1,"end"=>$d2,"venue"=>"Hall","status"=>"Scheduled")); $wpdb->update(BTM_DB::tournaments_table(), array("published"=>$pub), array("id"=>$id)); return $id; };
update_option("mytest_id", $mk("My Cup", $t, 1)); $mk("Not Mine Cup", array("athletes"=>array()), 1); $mk("Secret Cup", $t, 0);
'''
php(SETUP)
# the event is changed in the database the way a save in the app does it
def change(code):
    php('global $wpdb; $id = (int) get_option("mytest_id"); $row = BTM_DB::get($id); $t = json_decode(wp_json_encode($row["data"]), true); ' + code +
        ' $wpdb->update(BTM_DB::tournaments_table(), array("data"=>wp_json_encode($t), "version"=>(int)$row["version"]+1), array("id"=>$id)); do_action("btm_tournament_saved", $id);')
RUN = 'wp_unschedule_hook("bcp_ring_schedule"); do_action("bcp_ring_schedule", (int) get_option("mytest_id"));'
notes = lambda: json.loads(php('$o = array(); foreach (BCP_Store::all("s_notifications") as $n) if (isset($n["nav"]["focusEventId"])) $o[] = array($n["to"], $n["text"], $n["textFr"]); echo json_encode($o);'))

def portal(b, login, lang=None):
    ctx = b.new_context(viewport={'width': 1366, 'height': 900})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': login, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); p.set_default_timeout(8000); p.errs = []; p.on('pageerror', lambda e: p.errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', state='attached', timeout=20000); p.wait_for_timeout(1500)
    return ctx, p
def mine(p):
    j = p.evaluate("fetch(BCP_WP.rest + 'ring-events', {headers: {'X-WP-Nonce': BCP_WP.nonce}}).then(r => r.json())")
    return {e['name']: e['my'] for e in j['events'] if e['my']}
def form(ctx, p, boxer):   # where the portal's form link goes
    tid = php('echo get_option("mytest_id");')
    n = p.evaluate('BCP_WP.nonce'); r = ctx.request.get(f'{BASE}/wp-json/bcp/v1/ring-form?event={tid}&boxer={boxer}&_wpnonce={n}', max_redirects=0)
    return r.headers.get('location', '')

try:
    # ---------- notifications ----------
    change('')
    due = php('echo (int) wp_next_scheduled("bcp_ring_schedule", array((int) get_option("mytest_id"))) - time();'); check(200 < int(due) <= 300, 'a save is followed up five minutes later (%s s)' % due)
    php(RUN); n = notes(); to = sorted(x[0] for x in n)
    check(to == ['u-b1', 'u-b3', 'u-c1', 'u-o2'], 'the first schedule goes to the two boxers, their coach and the official, once each: %s' % to)
    php(RUN); check(len(notes()) == 4, 'nothing changed, nothing sent')
    change('$t["boutList"][1]["time"] = "15:30"; $t["boutList"][1]["ring"] = 1;'); php(RUN)
    new = [x for x in notes()[4:]]
    print(json.dumps(new, ensure_ascii=False, indent=1))
    check(sorted(x[0] for x in new) == ['u-b1', 'u-c1'] and all('3:30 PM, ring 1 (was ' in x[1] and '15 h 30' in x[2] for x in new), 'a moved bout tells only its boxer and their coach, with the old and new times')

    with sync_playwright() as pw:
        b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None)
        # ---------- boxer ----------
        ctx, p = portal(b, 'liam.tremblay@example.ca'); m = mine(p)
        check(list(m) == ['My Cup'] and m['My Cup']['roles'] == ['boxer'] and [x['self'] for x in m['My Cup']['boxers']] == [True], 'a boxer’s own event only, and only themself in it')
        check('@' not in json.dumps(m) and '7501' not in json.dumps(m), 'no emails or membership numbers of others')
        open_section(p, 'My Competitions'); p.wait_for_timeout(700)
        card = p.locator('[data-testid="ring-event"]'); check(card.count() == 1 and p.get_by_text('Not Mine Cup').count() == 0 and p.get_by_text('Secret Cup').count() == 0, 'My Competitions lists it and no other event')
        t = card.inner_text(); print(t)
        check(all(x in t for x in ['Medical check and weigh-in', '10:00 AM', 'Bout 1 against Ethan Nguyen', '1:00 PM', 'Red corner', 'Bout 2 against Out Sider', '3:30 PM', 'Blue corner']), 'with each medical check, weigh-in and bout')
        check('schedule update' in t, 'and the schedule messages about it')
        check('The pre-bout medical form opens' in t and 'btm_prebout' not in form(ctx, p, 'a1'), 'the pre-bout form says when it opens, and doesn’t open before')
        change('$t["settings"]["prebout"] = array("testing"=>true);'); p.reload(); p.wait_for_timeout(2500); open_section(p, 'My Competitions'); p.wait_for_timeout(700)   # testing: open now
        link = card.get_by_role('link', name='Complete the form'); check(link.is_visible(), 'the pre-bout form is there to complete')
        check('btm_prebout=' in form(ctx, p, 'a1') and 'btm_prebout' not in form(ctx, p, 'a2') and 'btm_prebout' not in form(ctx, p, 'a3'), 'its link opens their own form, never another boxer’s')
        p.screenshot(path=SHOTS + 'my-competitions-boxer.png', full_page=True)
        with ctx.expect_page() as pop: link.click()
        pop.value.wait_for_load_state(); check('btm_prebout=' in pop.value.url and 'Liam' in pop.value.inner_text('body'), 'and the form opens'); pop.value.close()
        p.get_by_role('button', name=re.compile('^Notifications')).first.click(); p.wait_for_timeout(200)
        item = p.get_by_role('button', name=re.compile('Complete your pre-bout medical form for My Cup')); check(item.is_visible(), 'the bell reminds them of the form')
        p.screenshot(path=SHOTS + 'my-competitions-bell.png')
        p.keyboard.press('Escape'); p.set_viewport_size({'width': 390, 'height': 844}); p.wait_for_timeout(300)
        check(p.evaluate('document.documentElement.scrollWidth <= innerWidth'), 'nothing is wider than a phone'); check(not p.errs, 'no errors ' + str(p.errs)); ctx.close()
        # ---------- coach ----------
        ctx, p = portal(b, 'marc.belanger@example.ca'); m = mine(p)['My Cup']
        check(m['roles'] == ['coach'] and sorted(x['id'] for x in m['boxers']) == ['a1', 'a2', 'a3'], 'a coach sees the boxers who name them (by email, or by name once registered as a coach): %s' % [x['id'] for x in m['boxers']])
        check('btm_prebout=' in form(ctx, p, 'a1'), 'and can open the form to co-sign')
        p.get_by_role('button', name=re.compile('^Notifications')).first.click(); p.get_by_role('button', name=re.compile('Co-sign the pre-bout medical form of Liam Tremblay')).click(); p.wait_for_timeout(900)
        check(p.locator('[data-testid="ring-event"]').filter(has_text='My Cup').is_visible(), 'the bell’s reminder opens the event'); p.screenshot(path=SHOTS + 'my-competitions-coach.png', full_page=True)
        check(not p.errs, 'no errors ' + str(p.errs)); ctx.close()
        # ---------- official, medical, and people with no part ----------
        ctx, p = portal(b, 'grace.okafor@example.ca'); m = mine(p)['My Cup']; open_section(p, 'My Competitions'); p.wait_for_timeout(600); t = p.locator('[data-testid="ring-event"]').inner_text()
        check(m['roles'] == ['official'] and not m['boxers'] and 'Bout 1 · Referee' in t, 'an official sees their own assignments')
        p.get_by_role('button', name=re.compile('^(FR|Français)')).first.click(); p.wait_for_timeout(700); t = p.locator('[data-testid="ring-event"]').inner_text(); print(t)
        check('Arbitre' in t and 'Mes affectations' in t and '13 h 00' in t and 'mise à jour de l’horaire' in t, 'in French too'); p.screenshot(path=SHOTS + 'my-competitions-fr.png', full_page=True)
        check(not p.errs, 'no errors ' + str(p.errs)); ctx.close()
        ctx, p = portal(b, 'elena.rostova@example.ca'); check(mine(p)['My Cup']['roles'] == ['medical'], 'the event’s doctor sees it'); ctx.close()
        ctx, p = portal(b, 'sarah.lin@example.ca'); m = mine(p); open_section(p, 'My Competitions'); p.wait_for_timeout(600)
        check(m == {} and p.locator('[data-testid="ring-event"]').count() == 0, 'a coach with no boxer there doesn’t see it')
        check('btm_prebout' not in form(ctx, p, 'a1'), 'and can’t open its forms'); ctx.close()
        ctx, p = portal(b, 'philippe.stlaurent@example.ca'); open_section(p, 'Competition Events'); p.wait_for_timeout(700)
        check(all(p.get_by_text(x, exact=True).count() for x in ['My Cup', 'Not Mine Cup']), 'an NSO Administrator still sees every event'); ctx.close()
        # ---------- officials' plan hidden ----------
        change('$t["settings"]["publishOfficials"] = false;')
        ctx, p = portal(b, 'grace.okafor@example.ca'); m = mine(p)['My Cup']; check(m['duties'] == [] and not m['planShown'], 'assignments stay hidden until the organizer publishes them'); ctx.close()
        b.close()
finally:
    php(RESET); shutil.rmtree(DEST, ignore_errors=True)
print(('FAILED: ' + '; '.join(fails)) if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
