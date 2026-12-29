"""Coach Evaluator and Club Auditor as user types in the access grid: on top of any registration, and people get every section any of their types allows."""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import all_sections, open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
def user(email, patch): php('foreach (BCP_Store::all("s_users") as $k=>$u) if ($u["email"]==="%s") BCP_Store::put("s_users",$k,array_merge($u,json_decode(\'%s\',true)));' % (email, json.dumps(patch)))
def hidden(): return json.loads(php('echo wp_json_encode(BCP_REST::hidden_tabs());'))
def show(types, base):  # save the grid: `types` = {type: sections ticked}; other rows as in `base`
    tabs = json.loads(php('echo wp_json_encode(BCP_REST::ROLE_TABS);'))
    h = {**base, **{t: [x for x in tabs[t] if x not in s] for t, s in types.items()}}
    php('BCP_REST::save_tab_access(json_decode(\'%s\',true));' % json.dumps(h))
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); delete_option("bcp_tab_access"); delete_option("bcp_hidden_tabs"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();')
OFF, BOX = 'grace.okafor@example.ca', 'liam.tremblay@example.ca'
fails, errs = [], []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
try:
    h = hidden()
    check('EVALUATOR' not in h['coachevaluator'] and len(h['coachevaluator']) == 10 and 'AUDITS' not in h['clubauditor'] and len(h['clubauditor']) == 10, 'each new row starts with only its own section')
    php('update_option("bcp_tab_access", array("coach"=>array("EVALUATOR"),"boxer"=>array("DOCS"),"opt_in"=>1), false);'); h = hidden()
    check('EVALUATOR' in h['coachevaluator'] and 'AUDITS' not in h['clubauditor'] and h['boxer'] == ['DOCS', 'JUDGING'], 'an existing grid that hides a section from a type isn’t opened up by the update')
    with sync_playwright() as pw:
        b = pw.chromium.launch()
        def seen(email, view=None):
            ctx = b.new_context(viewport={'width': 1500, 'height': 800})
            assert ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': email, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}).ok
            p = ctx.new_page(); p.on('pageerror', lambda e: errs.append(str(e)))
            p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(800)
            t = all_sections(p); txt = ''
            if view: open_section(p, view); p.wait_for_timeout(500); txt = p.locator('main').inner_text()
            ctx.close(); print(email, t); return t, txt
        everything = {r: [] for r in hidden()}
        base = {**{r: ['JUDGING'] for r in everything}, 'official': ['EVALUATOR', 'DOCS', 'AUDITS', 'OFFPROG', 'CLUBS'], 'boxer': ['DOCS', 'CLUBS', 'AUDITS']}
        show({'coachevaluator': ['EVALUATOR', 'COACHPROG', 'DOCS'], 'clubauditor': ['AUDITS', 'CLUBS']}, base)
        t, _ = seen(OFF)
        check(not any(x in t for x in ('Documents', 'Clubs', 'Club Audits', 'Coach Programs', 'My Evaluation Assignments')), 'an official with no other type gets only the Official row')
        user(OFF, {'evaluatorPrograms': ['prog-coach']})
        t, txt = seen(OFF, 'Coach Programs')
        check(all(x in t for x in ('Documents', 'Coach Programs', 'My Evaluation Assignments', 'My Competitions')) and 'Clubs' not in t, 'an official who is also a Coach Evaluator gets both rows, and nothing of the Club Auditor row')
        check('Coaching pathway' in txt and not any(x in txt for x in ('Assign evaluator', 'Add evaluator', 'All coach evaluations')), 'Coach Programs is view only for them')
        user(OFF, {'clubAuditor': {'provinces': []}})
        t, _ = seen(OFF)
        check(all(x in t for x in ('Documents', 'Coach Programs', 'My Evaluation Assignments', 'My Competitions', 'Club Audits', 'Clubs')), 'with three types they get all three rows')
        check(len(t) == len(set(t)), 'and no section twice')
        user(BOX, {'clubAuditor': {'provinces': ['ON']}})
        t, _ = seen(BOX)
        check('Club Audits' in t and 'Clubs' in t and 'Documents' not in t and 'My Record Book' in t, 'a boxer who is a Club Auditor gets the Club Auditor row too')
        show({'coachevaluator': [], 'clubauditor': []}, base)
        t, _ = seen(OFF)
        check(not any(x in t for x in ('Documents', 'Coach Programs', 'My Evaluation Assignments', 'Club Audits', 'Clubs')), 'unticking everything on the new rows takes it away again')
        check(not errs, 'no page errors ' + '; '.join(errs[:2])); b.close()
finally:
    php('delete_option("bcp_tab_access");')
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
