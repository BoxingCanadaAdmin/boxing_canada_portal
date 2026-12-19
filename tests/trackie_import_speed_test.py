"""A 9,000-row past-season Trackie file on a 10,000-member site imports in seconds, with progress shown."""
import json, os, random, re, subprocess, sys, tempfile, time
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__))
WPCLI = os.path.join(HERE, 'wpcli.php')
BASE = 'http://localhost:8080'
def php(code): return subprocess.run(['php', WPCLI, code], capture_output=True, text=True, check=True).stdout
print(php(open(os.path.join(HERE, 'scale-data.inc')).read()).strip()[-80:])
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'");')
users = json.loads(php('echo wp_json_encode(array_values(array_map(function($u){ return array("f"=>$u["firstName"],"l"=>$u["lastName"],"dob"=>$u["dob"],"e"=>$u["email"],"p"=>$u["province"]); }, BCP_Store::all("s_users"))));').strip())
random.seed(3)
head = ['MEMBER #', 'FIRST NAME', 'LAST NAME', 'INDIVIDUAL EMAIL', 'DATE OF BIRTH', 'GENDER', 'PTSO', 'MEMBERSHIP TYPE', 'SEASON YEAR', 'NSO EXPIRY']
rows = []
for i in range(9000):
    u = random.choice(users) if i % 2 == 0 else {'f': 'Old%d' % i, 'l': 'Member', 'dob': '1990-01-01', 'e': '', 'p': 'QC'}
    rows.append(['%s-2023-CS-M-%d-%d' % (u['p'] or 'ON', 30000 + i, 80000 + i), u['f'], u['l'], u['e'] or '', u['dob'] or '', 'M', u['p'] or 'ON', random.choice(['Senior', 'Coach', 'Recreational']), '2023', '2023-12-31'])
csv = os.path.join(tempfile.mkdtemp(), 'season2023.csv')
open(csv, 'w').write('\n'.join(','.join('"%s"' % v for v in r) for r in [head] + rows) + '\n')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'BC-NSO-0001', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errors = []; p.on('pageerror', lambda e: errors.append(str(e)))
    p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=60000); p.wait_for_timeout(3000)
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='Registered Participants', exact=True).click(); p.wait_for_timeout(800)
    p.get_by_role('button', name='Import from Trackie').click()
    dlg = p.locator('[role="dialog"]').last
    t0 = time.time()
    dlg.locator('input[type=file][accept=".csv,text/csv"]').set_input_files(csv)
    p.wait_for_selector('text=Match existing registered participants', timeout=60000)
    print('preview after %.1fs' % (time.time() - t0))
    check(time.time() - t0 < 15, 'preview of 9,000 rows in under 15 s')
    t1 = time.time()
    dlg.get_by_role('button', name=re.compile(r'^Import')).click()
    p.wait_for_selector('text=Saving to the server', timeout=60000)
    p.wait_for_selector('text=Done in', timeout=60000)
    txt = p.locator('[role="dialog"]').last.inner_text(); print(txt[:400])
    check(time.time() - t1 < 20, 'matching done in under 20 s (%.1fs)' % (time.time() - t1))
    p.wait_for_selector('text=Import complete', timeout=120000)
    print('complete after %.1fs' % (time.time() - t1))
    check(not errors, 'no page errors: ' + '; '.join(errors[:3]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
