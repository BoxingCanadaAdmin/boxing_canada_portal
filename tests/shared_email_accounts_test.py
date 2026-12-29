"""Shared emails: under-18s can share a parent's email (they sign in with their participant ID); adults need their own.
Fictional people. Covers activation in either order, sign-in, forgotten password, new codes, Edit account and the list."""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
def clear(): php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); wp_cache_flush();')
def rec(id, first, dob, no, email, code, extra=''):
    return ('BCP_Store::put("s_users","%s",array_merge(array("id"=>"%s","firstName"=>"%s","lastName"=>"Zedd","role"=>"boxer","gender"=>"M","dob"=>"%s","province"=>"ON","email"=>"%s","membershipId"=>"%s","status"=>"invited","certs"=>array(),"evaluatorPrograms"=>array(),"selectedCoachIds"=>array(),'
            '"activation"=>array("code"=>"%s","createdAt"=>gmdate("c"),"expiresAt"=>gmdate("c",time()+86400*400)))%s));' % (id, id, first, dob, email, no, code, extra))
php('BCP_Store::wipe(); require_once ABSPATH."wp-admin/includes/user.php"; foreach (get_users(array("role"=>"bcp_member")) as $w) wp_delete_user($w->ID); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins(); BCP_Plugin::update_settings(array("email_mode"=>"hold"));'
    + rec('u-zk1', 'Kit', '2014-01-01', '70001', 'zedd@example.ca', 'KITCODE1')
    + rec('u-zp1', 'Pat', '1980-01-01', '70002', 'zedd@example.ca', 'PATCODE1')
    + rec('u-zg1', 'Gil', '1978-01-01', '70003', 'zedd@example.ca', 'GILCODE1')
    + rec('u-zk2', 'Lou', '2013-01-01', '70004', 'late@example.ca', 'LOUCODE1')
    + rec('u-zp2', 'Max', '1981-01-01', '70005', 'late@example.ca', 'MAXCODE1')
    + rec('u-zold', 'Old', '1970-01-01', '70006', 'other@example.ca', 'OLDCODE1', ', array("legacyIds"=>array("70001"))'))
clear(); fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def get(i): return json.loads(php('echo json_encode(BCP_Store::get("s_users","%s"));' % i))
def wpmail(i): return php('$w=BCP_Accounts::wp_user_for(BCP_Store::get("s_users","%s")); echo $w ? "[".$w->user_email."]" : "none";' % i)
def outbox(kind): return json.loads(php('echo json_encode(array_values(array_filter(BCP_Store::all("s_outbox"), function($m){ return $m["kind"]==="%s"; })));' % kind))
with sync_playwright() as pw:
    b = pw.chromium.launch()
    def post(path, body):
        c = b.new_context(); r = c.request.post(BASE + '/wp-json/bcp/v1/' + path, data=json.dumps(body), headers={'Content-Type': 'application/json'}); j = r.json(); c.close(); return r.status, j
    who = lambda login, pw_: post('login', {'login': login, 'password': pw_})[1].get('userId')
    # parent first, then child
    check(post('activate', {'code': 'PATCODE1', 'password': 'PatPass123'})[0] == 200, 'the parent activates')
    check(post('activate/check', {'code': 'KITCODE1'})[1]['member']['byNumber'] is True and post('activate/check', {'code': 'GILCODE1'})[1]['member']['byNumber'] is False, 'before activating, the child is told to use the participant ID')
    p = b.new_page(); p.goto(BASE + '/portal/#activate-KITCODE1'); p.wait_for_selector('text=Welcome, Kit', timeout=20000)
    check('Sign in with participant ID 70001, not the email.' in p.inner_text('body'), 'the activation page shows it'); p.close()
    check(post('activate', {'code': 'KITCODE1', 'password': 'KitPass1234'})[0] == 200 and wpmail('u-zk1') == '[]', 'a child activates with the parent’s email')
    n = outbox('signin_number'); check(len(n) == 1 and n[0]['userId'] == 'u-zk1' and '70001' in n[0]['body'], 'and is emailed the number to sign in with')
    s, j = post('activate', {'code': 'GILCODE1', 'password': 'GilPass1234'})
    check(s == 400 and 'Another adult already uses this email' in j['message'], 'a second adult can’t activate with it')
    clear()
    check(who('zedd@example.ca', 'PatPass123') == 'u-zp1', 'the email signs in the parent, though the child’s record comes first')
    check(who('70001', 'KitPass1234') == 'u-zk1', 'the participant ID signs in the child, even when it is someone else’s old number')
    s, j = post('login', {'login': 'zedd@example.ca', 'password': 'KitPass1234'}); check(s == 403 and 'sign in with your participant ID' in j['message'], 'the child’s password with the email says to use the participant ID')
    # forgotten passwords
    php('delete_option("bcp_mail_guard_log");'); clear()
    post('password/forgot', {'login': '70001'}); held = json.dumps(json.loads(php('echo json_encode(BCP_Mail_Guard::entries());')))
    check('zedd@example.ca' in held and 'Hi Kit' in held and 'participant ID, 70001' in held, 'a child’s password link goes to the shared email and names the child')
    # child first, then parent
    clear(); check(post('activate', {'code': 'LOUCODE1', 'password': 'LouPass1234'})[0] == 200 and wpmail('u-zk2') == '[late@example.ca]', 'a child can activate before the parent')
    check(post('activate', {'code': 'MAXCODE1', 'password': 'MaxPass1234'})[0] == 200 and wpmail('u-zp2') == '[late@example.ca]' and wpmail('u-zk2') == '[]', 'the parent then activates and takes over the email')
    check(who('late@example.ca', 'MaxPass1234') == 'u-zp2' and who('70004', 'LouPass1234') == 'u-zk2', 'both can sign in')
    check(any(m['userId'] == 'u-zk2' and '70004' in m['body'] for m in outbox('signin_number')), 'and the child is emailed the number')
    # the administrator's list
    clear(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(1000)
    open_section(p, 'Registered Participants', exact=True); p.wait_for_timeout(500)
    p.get_by_role('tablist', name='Sections').get_by_role('tab', name='Shared emails').click(); p.wait_for_timeout(500)
    sec = p.locator('section', has_text='Adults who need their own email').first; t = sec.inner_text()
    check('zedd@example.ca' in t and 'Pat Zedd has the account with this email. Also used by 1 under 18.' in t and 'late@example.ca' not in t, 'the list has the adults who share an email, not parents with children')
    pc = b.new_context(viewport={'width': 1400, 'height': 1000})
    pc.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': json.loads(php('echo json_encode(BCP_Store::get("s_users","u-p1")["email"]);')), 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    php('$u=BCP_Store::get("s_users","u-p1"); foreach(array("u-zp1","u-zg1") as $i){ $x=BCP_Store::get("s_users",$i); $x["province"]=$u["province"]; BCP_Store::put("s_users",$i,$x); } foreach(array("a"=>"1960-01-01","b"=>"1961-01-01") as $k=>$dob) { $x=BCP_Store::get("s_users","u-zg1"); $x["id"]="u-zq$k"; $x["dob"]=$dob; $x["membershipId"]="7100".($k==="a"?1:2); $x["firstName"]="Quin$k"; $x["email"]="far@example.ca"; $x["province"]=$u["province"]==="BC"?"AB":"BC"; BCP_Store::put("s_users",$x["id"],$x); }')
    pp = pc.new_page(); pp.goto(BASE + '/portal/'); pp.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); pp.wait_for_timeout(1000)
    open_section(pp, 'Registered Participants', exact=True); pp.wait_for_timeout(500)
    pp.get_by_role('tablist', name='Sections').get_by_role('tab', name='Shared emails').click(); pp.wait_for_timeout(500)
    pt = pp.inner_text('body'); check('zedd@example.ca' in pt and 'far@example.ca' not in pt and pp.get_by_label('New email for Gil Zedd').count() == 1, 'a PTSO administrator sees their own province only'); pc.close()
    php('BCP_Store::put("s_users","u-zqa",null); BCP_Store::put("s_users","u-zqb",null);'); p.wait_for_timeout(6000)
    check(sec.get_by_label('New email for Gil Zedd').count() == 1 and sec.get_by_label('New email for Pat Zedd').count() == 0 and 'Kit' not in t, 'only the adult without the account needs a new one')
    if os.environ.get('SHOT'): p.screenshot(path=os.environ['SHOT'])
    f = sec.get_by_label('New email for Gil Zedd'); row = sec.locator('li', has_text='Gil Zedd')
    f.fill('other@example.ca'); row.get_by_role('button', name='Save').click(); p.wait_for_timeout(800)
    check(get('u-zg1')['email'] == 'zedd@example.ca', 'another adult’s email is refused')
    f.fill('gil@example.ca'); row.get_by_role('button', name='Save').click(); p.wait_for_timeout(2000)
    check(get('u-zg1')['email'] == 'gil@example.ca' and 'zedd@example.ca' not in sec.inner_text(), 'saving a new email takes them off the list')
    check(post('activate', {'code': 'GILCODE1', 'password': 'GilPass1234'})[0] == 200 and wpmail('u-zg1') == '[gil@example.ca]', 'and they can activate')
    # a child who turns 18 with a name that sorts before the parent's: the parent still keeps the email
    php('$u=BCP_Store::get("s_users","u-zk1"); $u["dob"]="2008-01-01"; BCP_Store::put("s_users","u-zk1",$u);'); p.wait_for_timeout(7000)
    check(sec.get_by_label('New email for Kit Zedd').count() == 1 and 'Pat Zedd has the account with this email' in sec.inner_text(), 'a child who has turned 18 needs their own email; the parent keeps this one')
    php('$u=BCP_Store::get("s_users","u-zk1"); $u["dob"]="2014-01-01"; BCP_Store::put("s_users","u-zk1",$u);'); p.wait_for_timeout(7000)
    # Edit account: a child whose email is shared can be saved
    p.get_by_role('tablist', name='Sections').get_by_role('tab', name='Registered Participant directory').click(); p.wait_for_timeout(400)
    p.get_by_placeholder('Search name, ID, email, club or NCCP #').fill('Kit Zedd'); p.wait_for_timeout(500)
    p.locator('tr', has_text='Kit Zedd').get_by_role('button', name='Edit account').click(); p.wait_for_timeout(400)
    p.get_by_role('dialog').get_by_label('Phone').fill('555 0100'); p.get_by_role('button', name='Save changes').click(); p.wait_for_timeout(2000)
    check(get('u-zk1').get('phone') == '555 0100', 'Edit account saves a child who shares an email')
    # an email changed in the portal frees the old one, and password links follow it
    php('$u=BCP_Store::get("s_users","u-zp1"); $u["email"]="pat-new@example.ca"; BCP_Store::put("s_users","u-zp1",$u); $g=BCP_Store::get("s_users","u-zold"); $g["email"]="zedd@example.ca"; BCP_Store::put("s_users","u-zold",$g);'); clear()
    check(post('activate', {'code': 'OLDCODE1', 'password': 'OldPass1234'})[0] == 200 and wpmail('u-zp1') == '[pat-new@example.ca]' and wpmail('u-zold') == '[zedd@example.ca]', 'an email changed in the portal is free for the next adult')
    check(not errs, 'no page errors ' + '; '.join(errs[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
