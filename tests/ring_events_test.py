"""Competition Events and the Calendar show the Events app's events (Boxing Canada Tournaments, the other plugin on the website).
Needs that plugin's folder: RING_PLUGIN_DIR=/path/to/boxing-tournament-manager python3 tests/ring_events_test.py"""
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
RESET = 'deactivate_plugins("boxing-tournament-manager/boxing-tournament-manager.php"); global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); update_option("bcp_hidden_tabs", array(), false); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
php(RESET)
shutil.rmtree(DEST, ignore_errors=True)

def api(b, login):
    ctx = b.new_context(viewport={'width': 1366, 'height': 900})
    if login: ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': login, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    return ctx
def portal(ctx):
    p = ctx.new_page(); p.set_default_timeout(8000); p.errs = []; p.on('pageerror', lambda e: p.errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', state='attached', timeout=20000); p.wait_for_timeout(1200)
    return p
def listed(p):   # the list this browser's own sign-in gets
    return p.evaluate("fetch(BCP_WP.rest + 'ring-events', {headers: {'X-WP-Nonce': BCP_WP.nonce}}).then(r => r.json())")
names = lambda j: sorted(e['name'] for e in j['events'])

with sync_playwright() as pw:
    b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None)
    j = api(b, None).request.get(BASE + '/wp-json/bcp/v1/ring-events').json()
    check(j == {'available': False, 'events': []}, 'without the Events app the list is empty')
    ctx = api(b, 'philippe.stlaurent@example.ca'); p = portal(ctx); open_section(p, 'Competition Events'); p.wait_for_timeout(500)
    check(p.locator('[data-testid="ring-event"]').count() == 0 and p.locator('article').count() > 0 and not p.errs, 'and Competition Events works as before')
    ctx.close()

    shutil.copytree(RING, DEST)
    php('$r = activate_plugin("boxing-tournament-manager/boxing-tournament-manager.php"); if (is_wp_error($r)) { echo $r->get_error_message(); exit(1); }')
    php(r'''
    global $wpdb; $wpdb->query("DELETE FROM " . BTM_DB::tournaments_table()); delete_option("btm_sanction_events");
    if (!get_page_by_path("events")) wp_insert_post(array("post_title"=>"Events","post_name"=>"events","post_content"=>"[btm_tournaments]","post_status"=>"publish","post_type"=>"page"));
    $u = null; BCP_Store::each("s_users", function($id,$d) use (&$u) { if (!$u && isset($d["email"]) && "alex.tremblay@example.ca" === $d["email"]) $u = $d; });
    if (!$u) BCP_Store::each("s_users", function($id,$d) use (&$u) { if (!$u && "boxer" === $d["role"] && "approved" === $d["status"] && !empty($d["trackie"]["MEMBER #"])) $u = $d; });
    $u["trackie"]["MEMBER #"] = "ON-2027-CH-M-24049-12345"; BCP_Store::put("s_users", BCP_Store::safe_id($u["id"]), $u, 0); update_option("ringtest_boxer", $u["email"]);
    $mk = function($name, $start, $end, $pub, $ath = array(), $st = "Scheduled") { global $wpdb;
      $id = BTM_DB::create($name, array("name"=>$name,"settings"=>(object)array(),"athletes"=>$ath), array("start"=>$start,"end"=>$end,"venue"=>"Membertou, Sydney, NS","status"=>$st,"athletes"=>127,"divisions"=>18,"draws"=>18,"bouts"=>155,"scheduled"=>143,"results"=>$st==="Complete"?147:0,"published"=>$pub));
      $wpdb->update(BTM_DB::tournaments_table(), array("published"=>$pub?1:0), array("id"=>$id)); return $id; };
    $mk("Ring Nationals", "2026-10-22", "2026-10-26", true, array(array("id"=>"a1","membership"=>"ON-2026-CH-M-24049-99999")));  // last season's number, same person
    $mk("Ring Past Cup", "2026-09-01", "2026-09-03", true, array(), "Complete");
    $mk("Ring Secret Test", "2026-12-01", "2026-12-01", false);
    $s = null; foreach (BCP_Store::all("s_sanctions") as $x) if (!$s && "approved" === $x["status"]) $s = $x;
    $ev = null; foreach (BCP_Store::all("s_events") as $x) if (!$ev && $x["date"] >= "2026-10-24") $ev = $x;
    $s["type"] = "PTSO"; $s["province"] = "ON"; BCP_Store::put("s_sanctions", BCP_Store::safe_id($s["id"]), $s, 0);
    $ev["sanctionId"] = $s["id"]; BCP_Store::put("s_events", BCP_Store::safe_id($ev["id"]), $ev, 0);
    $t = $mk("Ring Sanctioned Show", $ev["date"], $ev["date"], false); update_option("btm_sanction_events", array($s["id"]=>$t)); update_option("ringtest_ev", $ev["name"]);
    ''')
    boxer, evname = php('echo get_option("ringtest_boxer"), "|", get_option("ringtest_ev");').strip().split('|')
    print('boxer', boxer, '| linked event', evname)

    j = api(b, None).request.get(BASE + '/wp-json/bcp/v1/ring-events').json()
    check(names(j) == ['Ring Nationals', 'Ring Past Cup'], 'signed out: published events only')
    check(all(not e['openUrl'] and not e['sanctionId'] and not e['my'] for e in j['events']) and not j['appUrl'], 'and no manage links or sanction numbers')

    ctx = api(b, 'philippe.stlaurent@example.ca'); p = portal(ctx)
    check(len(listed(p)['events']) == 4, 'an NSO Administrator gets all four events')
    open_section(p, 'Competition Events'); p.wait_for_timeout(700)
    cur = p.locator('#ev-current')
    check(cur.get_by_text('Ring Nationals').count() == 1, 'an event under way (started two days ago) is in Current and upcoming')
    a = cur.locator('[data-testid="ring-event"]').get_by_role('link', name='Schedule')
    check(a.get_attribute('href').endswith('/events/#t1-schedule') or re.search(r'/events/#t\d+-schedule$', a.get_attribute('href')), 'Schedule opens that event on the website’s Events page')
    p.screenshot(path=SHOTS + 'ring-events-nso.png')
    check(cur.get_by_text('Ring Sanctioned Show').count() == 0, 'an event made from a sanction request isn’t listed twice')
    card = cur.locator('article').filter(has=p.get_by_role('heading', name=evname)).first; card.locator('button').first.click(); p.wait_for_timeout(300)
    check(card.locator('[data-testid="ring-panel"]').is_visible(), 'its Competition Event says it is run in the Events app')
    card.scroll_into_view_if_needed(); p.screenshot(path=SHOTS + 'ring-events-linked.png')
    tabs = p.get_by_role('tablist', name='Sections')
    tabs.get_by_role('tab', name=re.compile('Recently completed')).click(); p.wait_for_timeout(300)
    check(p.locator('#ev-recent').get_by_role('link', name='Medalists').is_visible(), 'a finished event is in Recently completed, with its medalists')
    tabs.get_by_role('tab', name=re.compile('Not public yet')).click(); p.wait_for_timeout(300)
    check(p.locator('#ev-private article').count() == 1 and p.locator('#ev-private').get_by_text('Ring Secret Test').is_visible(), 'unpublished events have their own tab')
    open_section(p, 'Calendar'); p.wait_for_timeout(500); tabs.get_by_role('tab', name='National Calendar').click(); p.wait_for_timeout(300)
    p.screenshot(path=SHOTS + 'ring-events-calendar.png'); chip = p.get_by_role('button', name=re.compile('Ring Nationals')).first
    check(chip.is_visible(), 'the Calendar shows it'); chip.click(); p.wait_for_timeout(300)
    dlg = p.get_by_role('dialog'); check(dlg.get_by_role('link', name='Schedule and results').is_visible() and dlg.get_by_text('Events app', exact=True).is_visible(), 'with a link to its schedule and results')
    check(p.get_by_text('Ring Secret Test').count() == 0, 'and not the unpublished one')
    dlg.get_by_role('button', name='Open in Competition Events').click(); p.wait_for_timeout(700)
    check(p.locator('[data-testid="ring-event"]').filter(has_text='Ring Nationals').is_visible(), 'Open in Competition Events goes to the event')
    check(not p.errs, 'no errors in the page ' + str(p.errs)); ctx.close()

    ctx = api(b, 'claire.vance@example.ca'); p = portal(ctx); j = listed(p); print('PTSO', names(j), php('echo json_encode(array_column(array_filter(BCP_Store::all("s_users"), function($u){return "claire.vance@example.ca"===$u["email"];}), "province"));'))
    check('Ring Secret Test' not in names(j) and 'Ring Sanctioned Show' in names(j), 'a PTSO Administrator sees their own province’s unpublished sanctioned event, not the others'); ctx.close()

    ctx = api(b, boxer); p = portal(ctx); j = listed(p)
    check(names(j) == ['Ring Nationals', 'Ring Past Cup'], 'a boxer gets published events only')
    check([e['name'] for e in j['events'] if e['my'] and e['my']['roles'] == ['boxer']] == ['Ring Nationals'], 'and is recognised as entered, by the person number in the membership number')
    open_section(p, 'My Competitions'); p.wait_for_timeout(700)
    check(p.locator('#ev-current').get_by_text('Ring Nationals').count() == 1 and p.get_by_text('Ring Past Cup').count() == 0, 'My Competitions lists only the one they are entered in')
    p.set_viewport_size({'width': 390, 'height': 844}); p.wait_for_timeout(300)
    p.locator('[data-testid="ring-event"]').first.scroll_into_view_if_needed(); p.screenshot(path=SHOTS + 'ring-events-phone.png')
    check(p.evaluate('document.documentElement.scrollWidth <= innerWidth'), 'nothing is wider than a phone'); check(not p.errs, 'no errors ' + str(p.errs)); ctx.close()
    b.close()
php(RESET); shutil.rmtree(DEST, ignore_errors=True)
print(('FAILED: ' + '; '.join(fails)) if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
