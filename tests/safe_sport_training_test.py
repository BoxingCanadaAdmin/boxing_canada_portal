"""Safe Sport Training counts as Safe Sport wherever The Locker lists it (module, professional development course, event)."""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(code): return subprocess.run(['php', WPCLI, code], capture_output=True, text=True, check=True).stdout
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
# fictional coaches, one per place the course can be listed; the last two must not count
CASES = [
    ('Modula', '9100001', {'modules': [{'moduleId': '905', 'module': 'Safe Sport Training', 'context': 'General', 'date': '2026-02-03'}]}, 'NCCP Safe Sport Training, Feb 3, 2026'),
    ('Profdev', '9100002', {'pd': [{'course': 'Safe Sport Training', 'provider': 'CAC', 'date': '2026-03-04'}]}, 'Safe Sport Training, Mar 4, 2026'),
    ('Eventa', '9100003', {'events': [{'eventId': 'e1', 'event': 'Safe Sport Training', 'context': 'General', 'date': '2026-04-05', 'region': 'ON'}]}, 'Safe Sport Training, Apr 5, 2026'),
    ('Francine', '9100004', {'pd': [{'course': 'Formation sur la sécurité dans le sport', 'provider': '', 'date': '2026-05-06'}]}, 'Safe Sport Training, May 6, 2026'),
    ('Joined', '9100005', {'pd': [{'course': 'CAC SafeSport Training', 'provider': '', 'date': '2026-06-07'}]}, 'Safe Sport Training, Jun 7, 2026'),
    ('Unrelated', '9100006', {'pd': [{'course': 'Strength Training for Sport', 'provider': '', 'date': '2026-06-07'}]}, None),
    ('Nothing', '9100007', {}, None),
]
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();')
for f, no, rec, _ in CASES:
    u = {'id': 'u-ss' + no, 'firstName': f, 'lastName': 'Sstest', 'role': 'coach', 'status': 'approved', 'province': 'ON', 'club': '', 'email': f.lower() + '.sstest@example.ca', 'nccp': no, 'certs': {}, 'selectedCoachIds': [], 'evaluatorPrograms': [], 'trackie': {'NSO EXPIRY': '2027-12-31', 'NCCP #': no}}
    r = {'no': no, 'firstName': f, 'lastName': 'Sstest', 'region': 'ON', 'modules': [], 'events': [], **rec}
    subprocess.run(['php', WPCLI, 'BCP_Store::put("s_users","%s",json_decode(getenv("U"),true)); BCP_Store::put("s_nccp","%s",json_decode(getenv("R"),true));' % (u['id'], no)], env={**os.environ, 'U': json.dumps(u), 'R': json.dumps(r)}, check=True)

# a site upgraded from before: the pathway's saved requirement gets the new alternatives, and keeps the old ones
out = php('''$p=BCP_Store::get("s_programs","prog-coach"); foreach($p["levels"] as &$l) foreach($l["reqs"] as &$r) if(in_array($r["id"],array("ib-pre-ss","ci-pre-ss"),true)){ $r["or"]=array_values(array_filter($r["or"],function($a){ return "cssp"===$a["kind"] || false!==strpos($a["match"],"Respect"); })); $r["orSeen"]=array_map(function($a){return $a["kind"]."|".(isset($a["match"])?$a["match"]:"");},$r["or"]); } unset($l,$r);
BCP_Store::put("s_programs","prog-coach",$p); BCP_Coach_Eval::migrate(); BCP_Coach_Eval::migrate(); $p=BCP_Store::get("s_programs","prog-coach"); $o=array(); foreach($p["levels"] as $l) foreach($l["reqs"] as $r) if(in_array($r["id"],array("ib-pre-ss","ci-pre-ss"),true)) $o[$r["id"]]=array_map(function($a){return $a["kind"].":".substr(isset($a["match"])?$a["match"]:"",0,10);},$r["or"]); echo wp_json_encode($o);''')
o = json.loads(out)
want = ['cssp:', 'event:Safe Sport', 'pd:Respect in', 'pd:Safe Sport']
check(len(o) == 2 and all(sorted(v) == want for v in o.values()), 'coaching pathway requirement upgraded once on both levels %s' % o)

with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000}, locale='en-CA')
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errors = []; p.on('pageerror', lambda e: errors.append(str(e)))
    p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1000)
    open_section(p, 'Safe Sport Programs'); p.wait_for_timeout(1000)
    row = p.locator('section', has=p.get_by_role('heading', name='Safe Sport Programs')).locator('tr', has_text='Coaches').first
    seen = {}  # coach -> the Safe Sport cell of the lists behind the numbers
    for i in range(row.locator('button').count()):
        cell = row.locator('button').nth(i)
        if cell.is_disabled(): continue
        cell.click(); p.wait_for_timeout(600)
        for tr in p.get_by_role('dialog').locator('tbody tr').all():
            tds = tr.locator('td').all_inner_texts(); seen[tds[0].split('\n')[0].strip()] = tds[-1].strip()
        p.get_by_role('dialog').get_by_role('button', name=re.compile('close|done', re.I)).first.click(); p.wait_for_timeout(300)
    for f, no, _, want in CASES:
        got = seen.get(f'{f} Sstest') or seen.get(f'Sstest, {f}')
        check(got == (want or '—'), f'{f}: {want or "not on record"} [{got}]')
    check(not errors, 'no page errors %s' % errors[:2]); b.close()
print('ALL PASS' if not fails else f'{len(fails)} FAILED'); sys.exit(bool(fails))
