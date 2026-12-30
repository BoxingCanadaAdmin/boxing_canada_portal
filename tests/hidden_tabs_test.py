"""Sections by type of access: a grid in the WordPress settings decides which sections each type of member sees."""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import all_sections, open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); delete_option("bcp_tab_access"); update_option("bcp_hidden_tabs", array("EVENTS","SANCTIONS","SAFESPORT","DOCS"), false); require_once ABSPATH."wp-admin/includes/user.php"; $u=get_user_by("login","grid.admin"); if($u) wp_delete_user($u->ID); wp_insert_user(array("user_login"=>"grid.admin","user_email"=>"grid.admin@example.ca","user_pass"=>"GridAdmin123!","role"=>"administrator")); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def open_as(b, login):
    ctx = b.new_context(viewport={'width': 1366, 'height': 800})
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': login, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(800)
    return ctx, p, errs
def tabs(p): return all_sections(p)
allerrs = []
try:
    with sync_playwright() as pw:
        b = pw.chromium.launch()
        ctx, p, e = open_as(b, 'claire.vance@example.ca'); allerrs += e; t = tabs(p); print('PTSO', t)
        check(not any(x in t for x in ['PTSO Sanction Approvals', 'Competition Events', 'Safe Sport', 'Document Library']), 'a PTSO Administrator doesn’t see Sanction Approvals, Competition Events, Safe Sport or the Document Library')
        check(p.locator('main').inner_text().strip() != '' and 'Registered Participants' in t, 'and opens on a section that is still there')
        ctx.close()
        ctx, p, e = open_as(b, 'marc.belanger@example.ca'); allerrs += e; t = tabs(p); print('coach', t)
        check(not any(x in t for x in ['My Competitions', 'Event Sanction Requests', 'Safe Sport', 'Documents']), 'a coach doesn’t see them either')
        check('Sanctioned Events & Pending Sanctions' not in p.locator('main').inner_text(), 'nor the sanctions box on the coach dashboard')
        ctx.close()
        ctx, p, e = open_as(b, 'grace.okafor@example.ca'); allerrs += e; t = tabs(p); print('official', t)
        check('My Competitions' not in t and len(t) > 0, 'an official doesn’t see My Competitions, and has a page to land on')
        ctx.close()
        ctx, p, e = open_as(b, 'philippe.stlaurent@example.ca'); allerrs += e; t = tabs(p); print('NSO', t)
        check(all(any(y.startswith(x) for y in t) for x in ['Competition Events', 'Sanction Approvals', 'Safe Sport', 'Document Library']), 'NSO Administrators still see everything')
        ctx.close()
        # the grid in the WordPress settings
        ctx = b.new_context(viewport={'width': 1500, 'height': 900}); p = ctx.new_page()
        p.goto(BASE + '/wp-login.php'); p.fill('#user_login', 'grid.admin'); p.fill('#user_pass', 'GridAdmin123!'); p.click('#wp-submit'); p.wait_for_timeout(1500)
        p.goto(BASE + '/wp-admin/admin.php?page=bcp'); p.wait_for_timeout(800)
        g = p.locator('table.bcp-grid')
        check(g.locator('tbody tr').count() == len(json.loads(php('echo json_encode(BCP_REST::ROLE_LABELS);'))) and g.locator('thead th').count() == 1 + len(json.loads(php('echo json_encode(BCP_REST::TAB_NAMES);'))), 'the settings page has a grid: one row per type of access, one column per section')
        box = lambda role, tab: g.locator('input[name="show[%s][%s]"]' % (role, tab))
        check(not box('coach', 'EVENTS').is_checked() and box('coach', 'CALENDAR').is_checked() and box('nsoadmin', 'EVENTS').is_checked(), 'it starts from what was hidden before (hidden from everyone except NSO Administrators)')
        check(box('boxer', 'USERS').count() == 0 and box('ptso', 'USERS').count() == 1, 'a section a type of member never has shows a dash, not a box')
        p.screenshot(path='/tmp/grid.png', full_page=False, clip=None) if False else g.screenshot(path='/tmp/grid.png')
        check(box('official', 'OFFPROG').count() == 1 and box('medical', 'OFFPROG').count() == 1 and not box('official', 'OFFPROG').is_checked() and not box('medical', 'OFFPROG').is_checked(), 'Officials Programs is offered to Officials and Medical Officials, off until ticked')
        check(box('boxer', 'OFFPROG').count() == 0 and box('coach', 'OFFPROG').count() == 0, 'and not to boxers or coaches')
        check(box('coach', 'COACHPROG').count() == 1 and not box('coach', 'COACHPROG').is_checked(), 'Coach Programs is offered to coaches, off until ticked')
        box('coach', 'COACHPROG').check()
        box('official', 'OFFPROG').check(); box('medical', 'OFFPROG').check()
        box('coach', 'SAFESPORT').check(); box('coach', 'CALENDAR').uncheck(); box('nsoadmin', 'SSPROG').uncheck()
        p.get_by_role('button', name='Save sections').click(); p.wait_for_timeout(1500)
        check('Sections saved' in p.inner_text('body') and box('coach', 'SAFESPORT').is_checked() and not box('coach', 'CALENDAR').is_checked(), 'changes are saved and shown again')
        ctx.close()
        ctx, p, e = open_as(b, 'marc.belanger@example.ca'); t = tabs(p); print('coach', t)
        check('Safe Sport' in t and not any(x.startswith('Calendar') for x in t) and 'My Competitions' not in t, 'the coach now sees Safe Sport, no Calendar, and still no My Competitions')
        check('Coach Programs' in t, 'and Coach Programs')
        open_section(p, 'Coach Programs'); p.wait_for_timeout(600); seen = p.locator('main').inner_text(); p.screenshot(path='/tmp/coachprog-coach.png')
        check('Coaching pathway' in seen and not any(x in seen for x in ('Assign evaluator', 'Add evaluator', 'All coach evaluations')), 'which is the pathway, view only')
        ctx.close()
        for login, who in (('grace.okafor@example.ca', 'official'), ('elena.rostova@example.ca', 'medical')):
            ctx, p, e = open_as(b, login); allerrs += e; t = tabs(p); print(who, t)
            check('Officials Programs' in t, f'the {who} now has Officials Programs')
            open_section(p, 'Officials Programs'); p.wait_for_timeout(600)
            seen = ''
            for st in p.locator('main [role="tab"]').all() or [None]:
                if st: st.click(); p.wait_for_timeout(300)
                seen += p.locator('main').inner_text()
            p.screenshot(path=f'/tmp/offprog-{who}.png')
            check('Officials pathway' in seen and 'Level 1' in seen and 'My officiating qualifications' in seen if who == 'official' else 'Officials pathway' in seen, f'the {who} sees the pathway')
            check(not any(x in seen for x in ('New course', 'Assign evaluator', 'Add evaluator', 'All official evaluations')), f'the {who} has none of the administrator tools')
            ctx.close()
        ctx, p, e = open_as(b, 'liam.tremblay@example.ca'); t = tabs(p); print('boxer', t)
        check(any(x.startswith('Calendar') for x in t) and 'Safe Sport' not in t, 'each type of access is separate: the boxer keeps the Calendar and still has no Safe Sport')
        ctx.close()
        ctx, p, e = open_as(b, 'philippe.stlaurent@example.ca'); t = tabs(p)
        check(not any(x.startswith('Safe Sport Programs') for x in t) and any(x.startswith('NSO Uploads') for x in t), 'NSO Administrators have a row too')
        check(p.get_by_text('Sections not open yet').count() == 0, 'the old Hidden sections page is gone from NSO Uploads')
        ctx.close()
        php('$v=BCP_REST::hidden_tabs(); $v["coach"]=array("DOCS"); $v["official"]=array(); $v["coachevaluator"]=array(); $v["opt_in"]=2; update_option("bcp_tab_access",$v,false);')
        h = json.loads(php('echo json_encode(BCP_REST::hidden_tabs());'))
        check(set(h['coach']) == {'DOCS', 'COACHPROG', 'JUDGING', 'BOUTS'} and h['official'] == [] and h['coachevaluator'] == ['JUDGING'], 'a grid saved in 0.12.0 keeps its choices, with later sections off')
        allh = json.loads(php('echo json_encode(BCP_REST::save_tab_access(array("medical"=>BCP_REST::ROLE_TABS["medical"])));'))
        check(allh['medical'] and 'ORGS' not in allh['medical'], 'a type of access can’t be left with nothing at all')
        check(not allerrs, 'no page errors ' + '; '.join(allerrs[:2]))
        b.close()
finally:
    php('update_option("bcp_hidden_tabs", array(), false); delete_option("bcp_tab_access"); require_once ABSPATH."wp-admin/includes/user.php"; $u=get_user_by("login","grid.admin"); if($u) wp_delete_user($u->ID);')  # other tests use every section
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
