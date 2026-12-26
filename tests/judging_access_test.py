"""Judging practice (the Competitions plugin's page) in the access grid, and in "View as" for someone who hasn't activated yet.
RING_PLUGIN_DIR=/path/to/boxing-tournament-manager python3 tests/judging_access_test.py"""
import json, os, shutil, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import all_sections
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
RING = os.environ.get('RING_PLUGIN_DIR')
if not RING: sys.exit('Set RING_PLUGIN_DIR to the boxing-tournament-manager folder.')
DEST = os.path.join(HERE, '.wordpress/site/wp-content/plugins/boxing-tournament-manager'); PLUG = 'boxing-tournament-manager/boxing-tournament-manager.php'
def php(c):
    r = subprocess.run(['php', WPCLI, c], capture_output=True, text=True)
    if r.returncode: sys.exit(r.stdout[-1500:] + r.stderr[-1500:])
    return r.stdout
RESET = 'deactivate_plugins("%s"); global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%%bcp_login_%%\'"); delete_option("bcp_tab_access"); update_option("bcp_hidden_tabs", array(), false); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();' % PLUG
php(RESET); shutil.rmtree(DEST, ignore_errors=True); shutil.copytree(RING, DEST)
php('$r = activate_plugin("%s"); if (is_wp_error($r)) { echo $r->get_error_message(); exit(1); }' % PLUG)
# a fictional official who hasn't activated: no website account
php('BCP_Store::put("s_users","u-new",array("id"=>"u-new","firstName"=>"Nora","lastName"=>"Newofficial","role"=>"official","status"=>"invited","province"=>"ON","email"=>"nora@example.ca","membershipId"=>"BC-OFF-9999"));'
    ' global $wpdb; $w=get_user_by("email","philippe.stlaurent@example.ca"); $wpdb->insert(BTM_Remote::t(), array("tournament_id"=>0,"bout_id"=>"v1","user_id"=>$w->ID,"round"=>1,"red"=>10,"blue"=>9,"created_at"=>gmdate("Y-m-d H:i:s"),"updated_at"=>gmdate("Y-m-d H:i:s")));')
def grid(official, coach):
    php('$h=BCP_REST::hidden_tabs(); foreach(array("official"=>%d,"coach"=>%d) as $r=>$on){ $h[$r]=array_values(array_diff($h[$r],array("JUDGING"))); if(!$on) $h[$r][]="JUDGING"; } BCP_REST::save_tab_access($h);' % (official, coach))
OFF, COACH, NSO = 'grace.okafor@example.ca', 'marc.belanger@example.ca', 'philippe.stlaurent@example.ca'
J = 'Judging practice'; fails, errs = [], []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
try:
    h = json.loads(php('echo wp_json_encode(BCP_REST::hidden_tabs());'))
    check(sorted(r for r in h if 'JUDGING' not in h[r]) == ['nsoadmin', 'official'], 'it starts ticked for Officials and NSO Administrators only, as before')
    with sync_playwright() as pw:
        b = pw.chromium.launch()
        def sign_in(who):
            ctx = b.new_context(viewport={'width': 1500, 'height': 900})
            assert ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}).ok
            return ctx
        def portal(ctx, q=''):
            p = ctx.new_page(); p.on('pageerror', lambda e: errs.append(str(e)))
            p.goto(BASE + '/portal/' + q); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(700); return p
        def access(who):
            ctx = sign_in(who); menu = p = portal(ctx); menu = p.evaluate('BCP_WP.links.map(l => l.label)')
            page = ctx.request.get(BASE + '/remote-judging/').text(); ctx.close()
            return J in menu, 'btm-live-root' in page
        check(access(OFF) == (True, True) and access(COACH) == (False, False), 'an official has the section and the page; a coach has neither')
        grid(0, 1)
        check(access(OFF) == (False, False) and access(COACH) == (True, True), 'unticked for officials and ticked for coaches: the other way round')
        check(access(NSO) == (True, True), 'NSO Administrators keep it')
        grid(1, 0)
        ctx = sign_in(NSO); p = portal(ctx, '?view_as=u-new')
        check(J in all_sections(p), 'View as an official who hasn’t activated: Judging practice shows')
        p.get_by_role('button', name=J).first.click(); p.wait_for_timeout(2500)
        f = next((x for x in p.frames if 'remote-judging' in x.url), None)
        cfg = f.evaluate('window.BTM_LIVE') if f else {}
        check(cfg.get('user') == 'Nora Newofficial' and cfg.get('nso') is False and cfg.get('viewAs') == 'u-new', 'and opens as that person, without the NSO tools')
        txt = f.inner_text('body') if f else ''
        check('Practice judging' in txt and 'All judges' not in txt, 'with a judge’s tabs only')
        p.screenshot(path='/tmp/judging-view-as.png')
        call = lambda path, view, body=None: f.evaluate('''async ([path, view, body]) => { const r = await fetch(BTM_LIVE.restUrl + path, {method: body ? 'POST' : 'GET', headers: {'Content-Type': 'application/json', 'X-WP-Nonce': BTM_LIVE.nonce, ...(view ? {'X-BCP-View-As': view} : {})}, body: body ? JSON.stringify(body) : undefined}); return [r.status, await r.json()]; }''', [path, view, body])
        r = call('remote/mine', 'u-new'); check(r[0] == 200 and r[1]['items'] == [] and int(php('global $wpdb; echo $wpdb->get_var("SELECT COUNT(*) FROM ".BTM_Remote::t());')) == 1, 'their scores (none), not the administrator’s')
        n = php('global $wpdb; echo $wpdb->get_var("SELECT COUNT(*) FROM ".BTM_Remote::t());')
        check(call('remote/score', 'u-new', {'tid': 1, 'bout': 'x', 'round': 1})[0] == 403 and n == php('global $wpdb; echo $wpdb->get_var("SELECT COUNT(*) FROM ".BTM_Remote::t());'), 'no score is saved while viewing')
        check(call('remote/all', 'u-new')[0] == 403 and call('remote/all', None)[0] == 200, 'other judges’ scores are closed in the view, open for the administrator')
        check(call('remote/mine', 'u-nobody')[0] == 403, 'a person who can’t be viewed shows nothing')
        coach = json.loads(php('foreach(BCP_Store::all("s_users") as $u) if($u["email"]==="%s") echo wp_json_encode($u["id"]);' % COACH))
        check(call('remote/mine', coach)[0] == 403, 'viewing a coach without the section is refused too')
        ctx.close()
        ctx = sign_in(OFF); p = portal(ctx)
        t = ctx.request.get(BASE + '/remote-judging/?view_as=u-new').text()
        check('btm-live-root' not in t and 'Newofficial' not in t, 'an official can’t view someone else’s practice')
        ctx.close(); check(not errs, 'no page errors ' + '; '.join(errs[:2])); b.close()
finally:
    php(RESET); shutil.rmtree(DEST, ignore_errors=True)
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
