"""Publishing a meeting's agenda in the Committees app (4.64.0 or later) notifies each committee member who has the portal:
under the bell, linked to the meeting, and ready for their phone; once per person and meeting.
COMMITTEES_PLUGIN_DIR=/path/to/formal-voting python3 tests/agenda_notification_test.py"""
import json, os, shutil, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = os.environ.get('BCP_BASE', 'http://localhost:8080')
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
php('deactivate_plugins("formal-voting/formal-voting.php"); global $wpdb; foreach (array("committees","members") as $t) $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}fv_$t"); delete_option("fv_db_version");' + CLEAN +
    'BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();')
shutil.rmtree(DEST, ignore_errors=True); shutil.copytree(FV, DEST, ignore=shutil.ignore_patterns('.git'))
php('$r = activate_plugin("formal-voting/formal-voting.php"); if (is_wp_error($r)) { echo $r->get_error_message(); exit(1); }')
# Marc and Grace have the portal; Nobody has no account. Liam joins later.
php(r'''global $wpdb; foreach (array("committees","members","meetings","voters") as $t) $wpdb->query("DELETE FROM " . FV_DB::t($t));
$page = wp_insert_post(array("post_type"=>"page","post_status"=>"publish","post_title"=>"Technical Committee","post_content"=>"[bc_committee slug=\"tech\"]"));
$wpdb->insert(FV_DB::t("committees"), array("name"=>"Technical Committee","name_fr"=>"Comité technique","slug"=>"tech","visibility"=>"closed","page_id"=>$page,"created_at"=>FV_DB::now())); $c = (int) $wpdb->insert_id;
foreach (array("marc.belanger@example.ca"=>"Marc","grace.okafor@example.ca"=>"Grace","nobody@example.ca"=>"No Account") as $e=>$n) FV_Committees::save_member($c, $e, $n, "ON", "member");
$m = function($n, $x = array()) use ($c) { global $wpdb; $wpdb->insert(FV_DB::t("meetings"), array_merge(array("committee_id"=>$c,"title"=>$n,"starts_at"=>gmdate("Y-m-d H:i:s", time()+7*DAY_IN_SECONDS),"status"=>"scheduled","created_at"=>FV_DB::now()), $x)); return (int) $wpdb->insert_id; };
update_option("t_meet", array("c"=>$c, "main"=>$m("Spring meeting", array("title_fr"=>"Réunion du printemps")), "test"=>$m("Rehearsal", array("test_mode"=>1)), "old"=>$m("Old meeting", array("status"=>"adjourned")), "go"=>$m("Started at once"), "phone"=>$m("On the phone"), "async"=>$m("Vote online", array("is_async"=>1,"async_closes_at"=>gmdate("Y-m-d H:i:s", time()+9*DAY_IN_SECONDS)))));''')
ids = json.loads(php('echo wp_json_encode(get_option("t_meet"));'))
def notes(): return json.loads(php('$o = array(); foreach (BCP_Store::all("s_notifications") as $n) if (0 === strpos($n["id"], "nt-agenda-")) $o[] = $n; echo wp_json_encode($o);'))
def about(key): return sorted(n['to'] for n in notes() if n['id'].startswith(f'nt-agenda-{ids[key]}-'))

with sync_playwright() as pw:
    b = pw.chromium.launch()
    adm = b.new_context(viewport={'width': 1366, 'height': 900}); a = adm.new_page(); a.set_default_timeout(30000); a.on('dialog', lambda d: d.accept())
    a.goto(BASE + '/wp-login.php'); a.fill('#user_login', 'admin'); a.fill('#user_pass', 'adminpass123'); a.click('#wp-submit'); a.wait_for_load_state()
    def screen(key): a.goto(php(f'wp_set_current_user(1); echo FV_Admin::url(array("view"=>"meeting","id"=>{ids[key]}));').strip())
    def press(key, name): screen(key); a.get_by_role('button', name=name, exact=True).first.click(); a.wait_for_load_state(); return a.inner_text('body')
    check(notes() == [], 'nothing before the agenda is published')
    t = press('main', 'Publish agenda')
    check('Committee members notified in the portal: 2 of 3.' in t, 'the chair is told how many were reached')
    marc, grace, liam, philippe = [php(f'echo BCP_Accounts::find_member("{e}@example.ca")["id"];').strip() for e in ('marc.belanger', 'grace.okafor', 'liam.tremblay', 'philippe.stlaurent')]
    check(about('main') == sorted([marc, grace]), f'the two members with the portal, nobody else {about("main")}')
    n = [x for x in notes() if x['to'] == marc][0]
    check(n['text'].startswith('Technical Committee: the agenda of “Spring meeting” (') and n['text'].endswith(') is published.'), n['text'])
    check(n['textFr'].startswith('Comité technique : l’ordre du jour de « Réunion du printemps » (') and n['textFr'].endswith(') est publié.'), n['textFr'])

    ctx = b.new_context(viewport={'width': 1366, 'height': 900})
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'marc.belanger@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}); assert r.ok
    p = ctx.new_page(); p.set_default_timeout(8000); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', state='attached', timeout=20000); p.wait_for_timeout(2000)
    p.locator('button[aria-label^="Notifications"]').first.click(); p.wait_for_timeout(400)
    p.screenshot(path=SHOTS + 'agenda_notification.png')
    p.get_by_role('button', name='the agenda of “Spring meeting”').click(); p.wait_for_url('**fv_meeting=*'); p.wait_for_load_state()
    check('Spring meeting' in p.inner_text('#fv') and not errs, f'the bell opens the meeting {p.url}')
    p.wait_for_timeout(500)
    # tapped on a phone: the portal opens with ?open=n:<id>, which goes to the meeting too
    p.goto(BASE + '/portal/?open=n:' + n['id']); p.wait_for_url('**fv_meeting=*', timeout=15000)
    check(f'fv_meeting={ids["main"]}' in p.url, 'tapped on a phone: the meeting opens')
    read = [x for x in notes() if x['to'] == marc][0]['readBy']
    check(marc in read, f'and it counts as read {read}')
    ctx.close()

    # corrected and published again, with a new member
    press('main', 'Unpublish agenda')
    php(f'FV_Committees::save_member({ids["c"]}, "liam.tremblay@example.ca", "Liam", "ON", "member");')
    press('main', 'Publish agenda')
    check(about('main') == sorted([marc, grace, liam]) and marc in [x for x in notes() if x['to'] == marc][0]['readBy'], 'published again: only the new member is told')
    press('go', 'Start meeting')
    check(len(about('go')) == 3, 'starting a meeting whose agenda wasn’t published tells them')
    php(f'FV_Async::start(FV_DB::meeting({ids["async"]}), true);')
    check(len(about('async')) == 3, 'so does opening an asynchronous meeting')
    # a phone of Marc's: what the website would send it is caught and decrypted (the same way as in push_test.py)
    catch = open(os.path.join(HERE, 'push_test.py')).read().split("CATCH = r'''")[1].split("'''")[0]
    php(r'''global $wpdb; $k = openssl_pkey_new(array("private_key_type"=>OPENSSL_KEYTYPE_EC,"curve_name"=>"prime256v1")); openssl_pkey_export($k,$pem); $d = openssl_pkey_get_details($k);
$pub = BCP_Push::b64("\x04".str_pad($d["ec"]["x"],32,"\0",STR_PAD_LEFT).str_pad($d["ec"]["y"],32,"\0",STR_PAD_LEFT)); update_option("t_phone_pem",$pem); update_option("t_phone_pub",$pub);
$u = get_user_by("email","marc.belanger@example.ca"); $wpdb->query("DELETE FROM {$wpdb->prefix}bcp_push"); wp_set_current_user($u->ID);
$r = new WP_REST_Request("POST","/bcp/v1/push/add"); foreach (array("endpoint"=>"https://web.push.apple.com/agenda","p256dh"=>$pub,"auth"=>BCP_Push::b64(str_repeat("a",16)),"lang"=>"en","label"=>"iPhone") as $a=>$v) $r->set_param($a,$v); $x = rest_do_request($r); if ($x->is_error()) { echo wp_json_encode($x->get_data()); exit(1); }''')
    got = json.loads(php(catch + f'global $wpdb; $wpdb->update(FV_DB::t("meetings"), array("status"=>"scheduled","agenda_published"=>1), array("id"=>{ids["phone"]})); FV_Notify::agenda_published({ids["phone"]}); BCP_Push::run_new(); echo "@@".wp_json_encode($GLOBALS["sent"]);').split('@@')[-1])
    unread = int(php(f'echo count(array_filter(BCP_Store::all("s_notifications"), function($n) {{ return "{marc}" === $n["to"] && !in_array("{marc}", (array) $n["readBy"], true); }}));'))
    check(len(got) == 1 and 'the agenda of “On the phone”' in got[0]['body'] and got[0]['badge'] >= unread > 0, f'sent to the member’s phone, with the number for the icon {got} ({unread} unread)')
    for k in ('test', 'old'):
        php(f'global $wpdb; $wpdb->update(FV_DB::t("meetings"), array("agenda_published"=>1), array("id"=>{ids[k]})); FV_Notify::agenda_published({ids[k]});')
        check(about(k) == [], {'test': 'a rehearsal tells nobody', 'old': 'a meeting already over tells nobody'}[k])
    php('deactivate_plugins("formal-voting/formal-voting.php");' + CLEAN)
    b.close()
print('FAILED ' + str(fails) if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
