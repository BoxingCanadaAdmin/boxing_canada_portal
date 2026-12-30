"""My Committees: the tab shows only for people the Committees app (the other plugin on the website, 4.62.0 or later) names
to a committee, with that committee's current projects and its upcoming and recent meetings, each a link into that app.
COMMITTEES_PLUGIN_DIR=/path/to/formal-voting python3 tests/my_committees_test.py"""
import json, os, shutil, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'; os.makedirs(SHOTS, exist_ok=True)
FV = os.environ.get('COMMITTEES_PLUGIN_DIR')
if not FV: sys.exit('Set COMMITTEES_PLUGIN_DIR to the formal-voting folder.')
DEST = os.path.join(HERE, '.wordpress/site/wp-content/plugins/formal-voting')
def php(c):
    r = subprocess.run(['php', WPCLI, c], capture_output=True, text=True)
    if r.returncode: sys.exit(r.stdout[-1500:] + r.stderr[-1500:])
    return r.stdout
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
CLEAN = 'global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'");'
php('deactivate_plugins("formal-voting/formal-voting.php"); global $wpdb; foreach (array("committees","members") as $t) $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}fv_$t"); delete_option("fv_db_version"); BCP_Plugin::update_settings(array("my_committees"=>1));' + CLEAN +
    'BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();')
shutil.rmtree(DEST, ignore_errors=True); shutil.copytree(FV, DEST, ignore=shutil.ignore_patterns('.git'))
php('$r = activate_plugin("formal-voting/formal-voting.php"); if (is_wp_error($r)) { echo $r->get_error_message(); exit(1); }')
# Marc: member of Technical, chair of Audit. Grace: member of Audit only. Philippe (NSO): member of Technical. Liam: none.
php(r'''global $wpdb; foreach (array("committees","members","meetings","projects") as $t) $wpdb->query("DELETE FROM " . FV_DB::t($t));
$page = function($t) { return wp_insert_post(array("post_type"=>"page","post_status"=>"publish","post_title"=>$t,"post_content"=>"[bc_committee slug=\"" . sanitize_title($t) . "\"]")); };
$com = function($n, $fr) use ($page) { global $wpdb; $wpdb->insert(FV_DB::t("committees"), array("name"=>$n,"name_fr"=>$fr,"slug"=>sanitize_title($n),"visibility"=>"closed","page_id"=>$page($n),"created_at"=>FV_DB::now())); return (int) $wpdb->insert_id; };
$t = $com("Technical Committee", "Comité technique"); $a = $com("Audit Committee", ""); $com("Secret Committee", "");
FV_Committees::save_member($t, "marc.belanger@example.ca", "Marc Bélanger", "ON", "member", 0, array("title"=>"Coach representative","term_ends"=>"2031-06-30"));
FV_Committees::save_member($a, "marc.belanger@example.ca", "Marc Bélanger", "ON", "chair");
FV_Committees::save_member($a, "grace.okafor@example.ca", "Grace Okafor", "ON", "member");
FV_Committees::save_member($t, "philippe.stlaurent@example.ca", "Philippe St-Laurent", "QC", "nonvoting");
$pr = function($c, $n, $fr, $s) { global $wpdb; $wpdb->insert(FV_DB::t("projects"), array("committee_id"=>$c,"title"=>$n,"title_fr"=>$fr,"status"=>$s,"start_date"=>"2026-10-01","end_date"=>"2027-03-31","created_at"=>FV_DB::now())); };
$pr($t, "Rewrite the rule book", "Réécrire le livre des règles", "active"); $pr($t, "Glove standards", "", "planned"); $pr($t, "Finished thing", "", "done");
$m = function($c, $n, $days, $s, $pub, $x = array()) { global $wpdb; $wpdb->insert(FV_DB::t("meetings"), array_merge(array("committee_id"=>$c,"title"=>$n,"starts_at"=>null === $days ? null : gmdate("Y-m-d H:i:s", time() + $days * DAY_IN_SECONDS),"status"=>$s,"agenda_published"=>$pub,"created_at"=>FV_DB::now()), $x)); };
$m($t, "Later meeting", 40, "scheduled", 1, array("location"=>"Online: https://zoom.example/j/123")); $m($t, "Next meeting", 7, "scheduled", 1, array("title_fr"=>"Prochaine réunion","location"=>"Ottawa"));
$m($t, "No date meeting", null, "scheduled", 1); $m($t, "Live meeting", 0, "in_progress", 1); $m($t, "Not published meeting", 9, "scheduled", 0);
foreach (array(10,20,30,50) as $d) $m($t, "Past $d", -$d, "adjourned", 1, 10 === $d ? array("minutes_status"=>"approved") : array()); $m($t, "Never opened", -5, "scheduled", 1);
$m($t, "Vote by email", -3, "in_progress", 1, array("is_async"=>1,"async_closes_at"=>gmdate("Y-m-d H:i:s", time() + 2 * DAY_IN_SECONDS)));
$m($a, "Audit draft", 9, "scheduled", 0);''')

def portal(b, login, width=1366, height=900):
    ctx = b.new_context(viewport={'width': width, 'height': height}, is_mobile=width < 500, has_touch=width < 500)
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': login, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    assert r.ok, r.text()
    p = ctx.new_page(); p.set_default_timeout(8000); p.errs = []; p.on('pageerror', lambda e: p.errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', state='attached', timeout=20000); p.wait_for_timeout(1500)
    return ctx, p
nav = lambda p: p.locator('nav[aria-label="Sections"]')
card = lambda p, name: p.locator('main section', has=p.locator('h3', has_text=name))
def links(p, name, block):
    return card(p, name).locator('h4', has_text=block).locator('xpath=..').locator('li').all_inner_texts()

with sync_playwright() as pw:
    b = pw.chromium.launch()
    ctx, p = portal(b, 'marc.belanger@example.ca')
    tabs = nav(p).locator('button').all_inner_texts()
    check('My Committees' in tabs, f'coach on two committees has the tab {tabs}')
    nav(p).get_by_role('button', name='My Committees').click(); p.wait_for_timeout(400)
    check(p.locator('main section h3').all_inner_texts() == ['Audit Committee', 'Technical Committee'], 'only their two committees, both on the page')
    head = card(p, 'Technical').inner_text()
    check('Member · Coach representative · Term ends June 30, 2031' in head, 'role, title and term')
    pr = links(p, 'Technical', 'Current projects')
    check(len(pr) == 2 and 'Rewrite the rule book' in pr[0] and 'In progress' in pr[0] and 'Glove standards' in pr[1], f'current projects, not the finished one {pr}')
    up = [x.split('\n')[0] for x in links(p, 'Technical', 'Upcoming')]
    check(up == ['Vote by email', 'Live meeting', 'Next meeting', 'Later meeting', 'No date meeting'], f'upcoming, live first, soonest next {up}')
    rec = [x.split('\n')[0] for x in links(p, 'Technical', 'Recent')]
    check(rec == ['Never opened', 'Past 10', 'Past 20'], f'three latest meetings {rec}')
    check('Minutes approved' in card(p, 'Technical').inner_text() and 'zoom.example' not in p.inner_text('main'), 'minutes flag; no meeting address')
    check('Not published' not in p.inner_text('main'), 'member does not see a meeting without a published agenda')
    check('Audit draft' in card(p, 'Audit').inner_text(), 'chair sees it for their own committee')
    p.screenshot(path=SHOTS + 'my_committees.png', full_page=True)
    p.get_by_role('link', name='Next meeting').click(); p.wait_for_load_state()
    check('fv_meeting=' in p.url and 'technical-committee' in p.url and 'Next meeting' in p.inner_text('#fv') and 'Marc' in p.inner_text('#fv'), f'meeting opens in the Committees app, signed in {p.url}')
    p.go_back(); p.wait_for_timeout(2000)
    if not p.get_by_role('link', name='Rewrite').count(): nav(p).get_by_role('button', name='My Committees').click()
    p.get_by_role('link', name='Rewrite').click(); p.wait_for_load_state()
    check('#fv-project-' in p.url and p.locator('.fv-project', has_text='Rewrite').is_visible(), f'project opens there {p.url}')
    p.goto(BASE + '/portal/?lang=fr'); p.wait_for_timeout(2500)
    nav(p).get_by_role('button', name='Mes comités').click(); p.wait_for_timeout(500)
    t = p.inner_text('main')
    check(all(x in t for x in ['Comité technique', 'Projets en cours', 'Réunions à venir', 'Réunions récentes', 'Prochaine réunion', 'Réécrire le livre des règles', 'Ouvrir le comité', 'Procès-verbal approuvé', 'Mandat jusqu’au 30 juin 2031', 'Aucun projet en cours.']), 'French')
    check(not any(x in t for x in ['Upcoming', 'Current projects', 'Open committee', 'Member', 'In progress']), 'no English left')
    p.screenshot(path=SHOTS + 'my_committees_fr.png', full_page=True)
    check(not p.errs, f'no page errors {p.errs}'); ctx.close()

    ctx, p = portal(b, 'marc.belanger@example.ca', 390, 844)
    p.locator('[data-testid=section-menu] > button').click(); p.wait_for_timeout(400)
    p.get_by_role('menuitem', name='My Committees').click(); p.wait_for_timeout(600)
    check('Technical Committee' in p.inner_text('main') and p.evaluate('document.documentElement.scrollWidth') <= 390, 'phone: opens from the menu, no sideways scrolling')
    p.screenshot(path=SHOTS + 'my_committees_phone.png', full_page=True); ctx.close()

    ctx, p = portal(b, 'liam.tremblay@example.ca')
    check('My Committees' not in nav(p).locator('button').all_inner_texts(), 'no committee, no tab')
    j = p.evaluate("fetch(BCP_WP.rest + 'my-committees', {headers: {'X-WP-Nonce': BCP_WP.nonce}}).then(r => r.json())")
    check(j == {'committees': []}, 'and nothing from the server')
    # named to one while the portal is open: the tab comes when they return to the page
    php('global $wpdb; $id = $wpdb->get_var("SELECT id FROM " . FV_DB::t("committees") . " WHERE slug=\'audit-committee\'"); FV_Committees::save_member((int) $id, "liam.tremblay@example.ca", "Liam", "ON", "member");')
    p.evaluate("(() => { const n = Date.now; Date.now = () => n() + 120000; document.dispatchEvent(new Event('visibilitychange')); })()"); p.wait_for_timeout(2000)
    check('My Committees' in nav(p).locator('button').all_inner_texts(), 'the tab appears once they are named to a committee')
    ctx.close()

    ctx, p = portal(b, 'philippe.stlaurent@example.ca')
    check('Overview' in nav(p).locator('button').all_inner_texts(), 'administrator: under Overview')
    nav(p).get_by_role('button', name='My Committees').click(); p.wait_for_timeout(400)
    check(p.locator('main section h3').all_inner_texts() == ['Technical Committee'], 'administrator sees only the committee they are on, not all')
    # View as: the viewed person's committees
    p.goto(BASE + '/portal/?view_as=u-c1'); p.wait_for_timeout(3000)
    who = p.inner_text('[data-testid="view-as-bar"]'); exp = 'My Committees' in nav(p).locator('button').all_inner_texts()
    check(exp == ('Marc' in who), f'View as shows the viewed person’s tab ({who[:60]!r}, {exp})')
    ctx.close()

    # hidden for everyone in WordPress, then shown again (shown is the default)
    ctx = b.new_context(viewport={'width': 1366, 'height': 900}); p = ctx.new_page()
    p.goto(BASE + '/wp-login.php'); p.fill('#user_login', 'admin'); p.fill('#user_pass', 'adminpass123'); p.click('#wp-submit'); p.wait_for_load_state()
    for on in (False, True):
        p.goto(BASE + '/wp-admin/admin.php?page=bcp'); box = p.locator('input[name=my_committees]')
        check(box.is_checked() != on, 'setting: ' + ('it was saved as hidden' if on else 'shown by default'))
        box.set_checked(on); p.get_by_role('button', name='Save My Committees').click(); p.wait_for_load_state()
        c2, q = portal(b, 'marc.belanger@example.ca')
        srv = q.evaluate("fetch(BCP_WP.rest + 'my-committees', {headers: {'X-WP-Nonce': BCP_WP.nonce}}).then(r => r.json())")['committees']
        check(('My Committees' in nav(q).locator('button').all_inner_texts()) == on and bool(srv) == on and not q.errs, 'tab ' + ('shows again' if on else 'hidden for everyone'))
        c2.close()
    ctx.close()

    r = b.new_context().request.get(BASE + '/wp-json/bcp/v1/my-committees')
    check(r.json() == {'committees': []}, 'signed out: nothing')
    php('deactivate_plugins("formal-voting/formal-voting.php");' + CLEAN)
    ctx, p = portal(b, 'marc.belanger@example.ca')
    check('My Committees' not in nav(p).locator('button').all_inner_texts() and not p.errs, 'without the Committees app: no tab, no error')
    ctx.close(); b.close()
print('FAILED ' + str(fails) if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
