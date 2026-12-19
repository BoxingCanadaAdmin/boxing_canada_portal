"""Trackie import: people who share an email (a parent and child, a club address) stay separate people."""
import json, os, re, subprocess, sys, tempfile
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
# A record merged by an older import: the child's name and birth date, holding the parent's Trackie row (fictional people).
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins(); BCP_Plugin::update_settings(array("email_mode"=>"hold"));'
    ' BCP_Store::put("s_users","u-merged",array("id"=>"u-merged","firstName"=>"Jordan","lastName"=>"Fairweather","role"=>"official","roles"=>array("official","boxer"),"gender"=>"M","dob"=>"2006-07-22","province"=>"ON","email"=>"family.fairweather@example.ca","membershipId"=>"36741","status"=>"invited","certs"=>array(),"evaluatorPrograms"=>array(),'
    ' "trackie"=>array("MEMBER #"=>"ON-2027-OF-M-36741-111776","FIRST NAME"=>"Shawn","LAST NAME"=>"Fairweather","FULL NAME"=>"Shawn Fairweather","DATE OF BIRTH"=>"1971-02-28","INDIVIDUAL EMAIL"=>"family.fairweather@example.ca","MEMBERSHIP TYPE"=>"Official","SEASON YEAR"=>"2027","NSO EXPIRY"=>"2027-12-31","PTSO"=>"ON")));')
head = ['MEMBER #', 'FIRST NAME', 'LAST NAME', 'INDIVIDUAL EMAIL', 'DATE OF BIRTH', 'GENDER', 'PTSO', 'MEMBERSHIP TYPE', 'SEASON YEAR', 'NSO EXPIRY']
rows = [
    ['ON-2027-OF-M-36741-111776', 'Shawn', 'Fairweather', 'family.fairweather@example.ca', '1971-02-28', 'M', 'ON', 'Official', '2027', '2027-12-31'],
    ['ON-2027-OF-M-36743-111774', 'Jordan', 'Fairweather', 'family.fairweather@example.ca', '2006-07-22', 'M', 'ON', 'Official', '2027', '2027-12-31'],
    ['ON-2027-CJ-M-36744-111780', 'Riley', 'Fairweather', 'family.fairweather@example.ca', '2010-03-03', 'M', 'ON', 'Youth', '2027', '2027-12-31'],
    ['ON-2027-CS-M-99991-111999', 'Liam', 'Tremblay', 'liam.tremblay@example.ca', '2001-03-14', 'M', 'ON', 'Senior', '2027', '2027-12-31'],
    ['ON-2027-CS-F-99992-112000', 'Tessa', 'Tremblay', 'liam.tremblay@example.ca', '2012-09-09', 'F', 'ON', 'Junior B', '2027', '2027-12-31'],
]
csv = os.path.join(tempfile.mkdtemp(), 'members.csv')
open(csv, 'w').write('\n'.join(','.join('"%s"' % v for v in r) for r in [head] + rows) + '\n')
before = int(php('echo count(BCP_Store::all("s_users"));'))
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errors = []; p.on('pageerror', lambda e: errors.append(str(e)))
    p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(1500)
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='Registered Participants', exact=True).click(); p.wait_for_timeout(600)
    p.get_by_role('button', name='Import from Trackie').click()
    dlg = p.locator('[role="dialog"]').last
    dlg.locator('input[type=file][accept=".csv,text/csv"]').set_input_files(csv); p.wait_for_selector('text=Match existing registered participants', timeout=20000)
    nums = dlg.locator('.font-display.text-2xl').all_inner_texts(); print(nums)
    check(nums[1:] == ['2', '3'], 'preview: the parent and Liam match; Jordan, Riley and Tessa are new people (%s)' % nums)
    dlg.get_by_role('button', name=re.compile(r'^Import')).click()
    p.wait_for_selector('text=Import complete', timeout=60000); p.wait_for_timeout(500)
    txt = p.locator('[role="dialog"]').last.inner_text(); print(txt[-700:])
    check('1 record holds another person’s Trackie registration' in txt and 'Jordan Fairweather' in txt and 'Shawn Fairweather' in txt, 'the import reports the record that holds another person’s registration')
    check('3 new records for people who share an email' in txt, 'and the new people who share an email with someone')
    with p.expect_download() as d:
        p.get_by_role('button', name='Download this list (CSV)').click()
    body = open(d.value.path(), encoding='utf-8-sig').read()
    check('Shawn Fairweather' in body and 'Riley Fairweather' in body and body.count('\n') >= 4, 'the list downloads as a spreadsheet')
    check(not errors, 'no page errors: ' + '; '.join(errors[:3]))
    b.close()
users = json.loads(php('echo json_encode(array_values(array_map(function($u){ return array($u["firstName"]." ".$u["lastName"], $u["dob"], isset($u["trackie"]["MEMBER #"]) ? $u["trackie"]["MEMBER #"] : ""); }, BCP_Store::all("s_users"))));'))
fw = sorted([u for u in users if 'Fairweather' in u[0]]); print(fw)
check(len(users) == before + 3, 'three people added, nobody merged (%d → %d)' % (before, len(users)))
check(['Jordan Fairweather', '2006-07-22', 'ON-2027-OF-M-36743-111774'] in fw and ['Jordan Fairweather', '2006-07-22', 'ON-2027-OF-M-36741-111776'] in fw, 'Jordan gets his own record; the merged record keeps the parent’s registration for review')
liam = [u for u in users if u[0] == 'Liam Tremblay']
check(len(liam) == 1 and liam[0][2] == 'ON-2027-CS-M-99991-111999', 'a shared email with the same name and birth date still matches the existing member')
check(any(u[0] == 'Tessa Tremblay' for u in users), 'someone else on Liam’s email becomes their own member')
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
