"""Officials Programs › Officials courses: instructor, course, officials looked up in the portal, then record qualifications."""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'
import math, tempfile
from PIL import Image, ImageDraw
SIGIMG = os.path.join(tempfile.mkdtemp(), 'signature.png')  # a made-up scribble on off-white paper
_im = Image.new('RGB', (1600, 700), (236, 232, 224)); _d = ImageDraw.Draw(_im)
_d.line([(150 + t * 1.25, 380 + math.sin(t / 38) * 110 * math.exp(-t / 900) + math.sin(t / 9) * 28) for t in range(1000)], fill=(25, 30, 90), width=9)
_d.line([(300, 520), (1300, 470)], fill=(25, 30, 90), width=6); _im.save(SIGIMG)
def php(code): return subprocess.run(['php', WPCLI, code], capture_output=True, text=True, check=True).stdout
# fictional officials: an instructor with Referee 4, two officials, one already at Judge 2
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
    ' $mk=function($id,$f,$l,$prov,$extra){ BCP_Store::put("s_users",$id,array_merge(array("id"=>$id,"firstName"=>$f,"lastName"=>$l,"role"=>"official","status"=>"approved","province"=>$prov,"email"=>strtolower($f).".".strtolower($l)."@example.ca","trackie"=>array("NSO EXPIRY"=>"2027-12-31")),$extra)); };'
    ' $mk("u-oi","Iris","Instructeur","QC",array("certs"=>array("prog-official"=>"lv-l4r"))); $mk("u-o1","Owen","Ringside","QC",array()); $mk("u-o2","Nadia","Scorecard","ON",array("certs"=>array("prog-official"=>"lv-l2j"))); $mk("u-o3","Theo","Absent","QC",array());')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def user(i): return json.loads(php(f'echo wp_json_encode(BCP_Store::get("s_users","{i}"));'))
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errors = []; p.on('pageerror', lambda e: errors.append(str(e)))
    p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1000)
    # the Executive Director's signature (NSO Uploads)
    p.locator('nav[aria-label="Sections"] button', has_text='NSO Uploads').first.click(); p.wait_for_timeout(800)
    sig = p.locator('section', has=p.get_by_role('heading', name='Executive Director’s signature'))
    check(sig.count() == 1, 'signature upload on NSO Uploads')
    sig.get_by_label('Upload the signature').set_input_files(SIGIMG); p.wait_for_timeout(1200)
    sig.locator('label', has_text='Name').locator('input').fill('Alex Example')
    sig.get_by_role('button', name='Save').click(); p.wait_for_timeout(1500)
    sd = json.loads(php('echo wp_json_encode(BCP_Store::get("s_signatures","ed"));'))
    check(sd and sd['name'] == 'Alex Example' and sd['image'].startswith('data:image/png') and sd['titleEn'] == 'Executive Director & CEO', 'signature saved with name and title')
    r = php('$c=array("role"=>"ptso","id"=>"u-p1","province"=>"ON","club"=>"","clubBoxers"=>array()); $r=BCP_Access::write("s_signatures","ed",null,array("id"=>"ed","image"=>"x"),$c); echo $r[0];')
    check(r.strip() == 'deny', 'a PTSO can’t change the signature')
    r = php('$c=array("role"=>"boxer","id"=>"u-b1","province"=>"ON","club"=>"","clubBoxers"=>array()); echo BCP_Access::read("s_signatures","ed",BCP_Store::get("s_signatures","ed"),$c) ? "seen" : "hidden";')
    check(r.strip() == 'hidden', 'members can’t see the signature')
    p.locator('nav[aria-label="Sections"] button', has_text='Officials Programs').first.click(); p.wait_for_timeout(800)
    sec = p.locator('section', has=p.get_by_role('heading', name='Officials courses'))
    check(sec.count() == 1, 'Officials courses on the Officials Programs tab')
    sec.get_by_role('button', name='New course').click(); p.wait_for_timeout(500)
    dlg = p.get_by_role('dialog')
    # 1. instructor
    dlg.get_by_placeholder(re.compile('Find the instructor')).fill('iris inst')
    dlg.get_by_role('list', name='Matching registered participants').get_by_role('button', name='Add').first.click(); p.wait_for_timeout(400)
    check('Iris Instructeur' in dlg.inner_text() and 'Referee 4' in dlg.inner_text(), 'instructor found and shown with their level')
    # 2. course
    opts = dlg.locator('select', has=p.locator('option', has_text='Choose the course')).locator('option').all_inner_texts()
    print(opts)
    check('Judge 1' in opts and 'Referee 2 / Judge 2' in opts and 'Referee 4 / Judge 4' in opts and 'Judge 3' in opts, 'course list: single levels and referee/judge pairs')
    dlg.locator('select', has=p.locator('option', has_text='Choose the course')).select_option(label='Referee 2 / Judge 2')
    dlg.get_by_label('Date completed').fill('2026-11-28'); p.wait_for_timeout(300)
    check('Gives: Level 2 Referee and Level 2 Judge' in dlg.inner_text(), 'shows which qualifications the course gives')
    check(dlg.get_by_role('button', name='Record qualifications').is_disabled(), 'can’t record without officials')
    # 3. officials
    add = dlg.get_by_placeholder(re.compile('Add an official'))
    for name in ['owen ring', 'scorecard', 'theo absent']:
        add.fill(name); dlg.get_by_role('list', name='Matching registered participants').get_by_role('button', name='Add').first.click(); p.wait_for_timeout(300)
    add.fill('ringside'); p.wait_for_timeout(200)
    check('No registered participants match' in dlg.get_by_role('list', name='Matching registered participants').inner_text(), 'an official already on the course isn’t offered again')
    add.fill('')
    dlg.get_by_label('Result for Theo Absent').select_option('incomplete')
    check(dlg.get_by_label('Qualification for Owen Ringside').input_value() == 'lv-l2r+lv-l2j' if dlg.get_by_label('Qualification for Owen Ringside').count() else False, 'each official’s qualification starts as the course’s')
    q = dlg.locator('select[aria-label^="Qualification for Nadia"]')
    q.select_option(label='Judge 2'); p.wait_for_timeout(300)
    check('Not the course’s qualification' in dlg.locator('tr', has_text='Nadia Scorecard').inner_text(), 'a different qualification can be chosen for one official, and is flagged')
    check(dlg.locator('tr', has_text='Theo Absent').locator('select[aria-label^="Qualification"]').count() == 0, 'no qualification for someone who didn’t complete')
    # someone who isn't a member
    dlg.get_by_role('button', name='The official isn’t a registered participant').click(); p.wait_for_timeout(200)
    dlg.get_by_label(re.compile('^First name')).fill('Quinn'); dlg.get_by_label(re.compile('^Last name')).fill('Newcomer'); dlg.locator('input[type=email]').fill(user('u-o1')['email'])
    dlg.get_by_role('button', name='Give them a number and add them').click(); p.wait_for_timeout(800)
    check('already has an account with this email' in dlg.inner_text(), 'an email already in the portal is refused')
    dlg.locator('input[type=email]').fill('quinn.newcomer@example.ca'); dlg.get_by_label(re.compile('^Province or territory')).select_option('ON')
    dlg.get_by_role('button', name='Give them a number and add them').click(); p.wait_for_timeout(2500)
    qn = [u for u in json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_users")));')) if u.get('email') == 'quinn.newcomer@example.ca']
    check(len(qn) == 1 and qn[0]['role'] == 'official' and qn[0]['nonMember']['reason'] == 'officials' and qn[0]['membershipId'] and qn[0]['status'] == 'invited' and qn[0].get('activation'), 'a non-member gets a Boxing Canada number and an account, waiting for activation')
    check(dlg.locator('tr', has_text='Quinn Newcomer').count() == 1 and 'Not a registered participant' in dlg.locator('tr', has_text='Quinn Newcomer').inner_text(), 'and is added to the course, marked as not a member')
    mail = json.loads(php('echo wp_json_encode(BCP_Mail_Guard::entries());'))
    check(any('quinn.newcomer@example.ca' in str(m.get('to')) and 'officials course' in m.get('body', '') for m in mail) or any('quinn.newcomer@example.ca' in str(m.get('to')) for m in mail) or php('echo count(BCP_Store::all("s_outbox"));').strip() != '0', 'an activation email is sent (under the email settings)')
    # a lapsed member: their last Trackie membership number links them
    dlg.get_by_role('button', name='The official isn’t a registered participant').click(); p.wait_for_timeout(200)
    dlg.get_by_label(re.compile('^First name')).fill('Lou'); dlg.get_by_label(re.compile('^Last name')).fill('Lapsed'); dlg.locator('input[type=email]').fill('lou.lapsed@example.ca')
    dlg.get_by_label('Last Trackie membership number').fill(str(qn[0]['membershipId'])); p.wait_for_timeout(200)
    check('Quinn Newcomer already has a portal record with this number' in dlg.inner_text(), 'a number someone in the portal already has is flagged')
    dlg.get_by_label('Last Trackie membership number').fill('on-2024-of-m-77123-50123'); p.wait_for_timeout(200)
    check('Their Boxing Canada number will be 77123' in dlg.inner_text(), 'the person number is read from the full membership number')
    dlg.get_by_role('button', name='Give them a number and add them').click(); p.wait_for_timeout(2500)
    lou = [u for u in json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_users")));')) if u.get('email') == 'lou.lapsed@example.ca']
    check(len(lou) == 1 and lou[0]['membershipId'] == '77123' and lou[0].get('lastTrackieMemberNo') == 'ON-2024-OF-M-77123-50123' and 'ON-2024-OF-M-77123-50123' in (lou[0].get('legacyIds') or []), 'their Boxing Canada number is their Trackie person number, and the old membership number is kept (%s)' % ({k: lou[0].get(k) for k in ('membershipId', 'lastTrackieMemberNo', 'legacyIds')} if lou else None))
    dlg.locator('tr', has_text='Lou Lapsed').get_by_role('button', name='Remove').click(); p.wait_for_timeout(500)
    p.screenshot(path=SHOTS + 'officials_course.png')
    dlg.get_by_role('button', name='Save and close').click(); p.wait_for_timeout(1200)
    check('Referee 2 / Judge 2' in sec.inner_text() and 'Not recorded yet' in sec.inner_text(), 'saved as a course being built')
    check(not user('u-o1').get('offQuals'), 'nothing given before recording')
    sec.get_by_role('button', name='Continue').click(); dlg = p.get_by_role('dialog'); p.wait_for_timeout(400)
    check(dlg.locator('tbody tr').count() == 4, 'reopens with the 4 officials')
    dlg.get_by_role('button', name='Record qualifications').click()
    try: p.wait_for_selector('text=This can’t be undone here', timeout=8000)
    except Exception: pass
    check('Record qualifications for 3 officials: 2 Referee 2 / Judge 2, 1 Judge 2' in dlg.inner_text(), 'confirms before recording: ' + dlg.inner_text()[-400:].replace('\n', ' | '))
    dlg.get_by_role('button', name='Record', exact=True).click(); p.wait_for_timeout(2000)
    o1, o2, o3 = user('u-o1'), user('u-o2'), user('u-o3')
    check(set((o1.get('offQuals') or {}).keys()) == {'lv-l2r', 'lv-l2j'} and o1['certs']['prog-official'] == 'lv-l2j', f'Owen holds Referee 2 and Judge 2 ({o1.get("certs")})')
    check(set((o2.get('offQuals') or {}).keys()) == {'lv-l2j'} and o2['offQuals']['lv-l2j']['at'] == '2026-11-28', 'Nadia gets only Judge 2, the qualification chosen for her, dated the course day (%s)' % (o2.get('offQuals'),))
    check(not o3.get('offQuals'), 'an official who didn’t complete gets nothing')
    check(set((user(qn[0]['id']).get('offQuals') or {}).keys()) == {'lv-l2r', 'lv-l2j'}, 'the non-member gets their qualifications too')
    check(any('Officials course: Referee 2 / Judge 2' in h.get('note', '') for h in o1.get('certHistory', [])), 'logged in the level history')
    # certificates, right after recording
    check(dlg.get_by_role('button', name='Print certificates (3)').count() == 1, 'certificates offered for the 3 who completed')
    with p.expect_download(timeout=60000) as d: dlg.get_by_role('button', name='Print certificates (3)').click()
    pdf = SHOTS + 'officials_certificates.pdf'; d.value.save_as(pdf)
    info = subprocess.run(['pdfinfo', pdf], capture_output=True, text=True).stdout
    check('Pages:           3' in info and re.search(r'Page size:\s+792 x 612 pts', info) is not None, 'one Letter landscape page per official: ' + ' '.join(l for l in info.splitlines() if l.startswith(('Pages', 'Page size'))))
    check(os.path.getsize(pdf) < 3_000_000, f'reasonable file size ({os.path.getsize(pdf) // 1024} KB)')
    subprocess.run(['pdftoppm', '-png', '-r', '110', '-f', '1', '-l', '3', pdf, SHOTS + 'officials_certificate'], check=True)
    with p.expect_download(timeout=60000) as d: dlg.locator('tr', has_text='Nadia Scorecard').get_by_role('button', name='Certificate').click()
    check('nadia-scorecard' in d.value.suggested_filename, 'one official’s certificate: ' + d.value.suggested_filename)
    check(dlg.locator('tr', has_text='Theo Absent').get_by_role('button', name='Certificate').count() == 0, 'no certificate for someone who didn’t complete')
    dlg.get_by_role('button', name='Done').click(); p.wait_for_timeout(300)
    sec.get_by_role('button', name=re.compile(r'^Recorded')).click(); p.wait_for_timeout(300)
    check('Recorded' in sec.inner_text() and 'Iris Instructeur' in sec.inner_text(), 'listed as recorded with the instructor')
    # a member can't give themselves qualifications
    r = php('$c=array("role"=>"official","id"=>"u-o3","province"=>"QC","club"=>"","clubBoxers"=>array()); $old=BCP_Store::get("s_users","u-o3"); $new=$old; $new["offQuals"]=array("lv-l4r"=>array("at"=>"2026-01-01")); $r=BCP_Access::write("s_users","u-o3",$old,$new,$c); echo empty($r[1]["offQuals"]) ? "kept out" : "allowed";')
    check(r.strip() == 'kept out', 'members can’t change their own qualifications')
    check(not errors, 'no page errors ' + '; '.join(errors[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
