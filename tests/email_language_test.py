"""The language of the portal's emails: the person's own when it's known, both when it isn't (French first in Québec)."""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
def clear(): php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); wp_cache_flush();')
def rec(id, first, prov, lang, status, dob='1990-01-01', extra=''):
    return ('BCP_Store::put("s_users","%s",array_merge(array("id"=>"%s","firstName"=>"%s","lastName"=>"Zedd","role"=>"boxer","gender"=>"M","dob"=>"%s","province"=>"%s","email"=>"%s@example.ca","membershipId"=>"%s","status"=>"%s","certs"=>array(),"evaluatorPrograms"=>array(),"selectedCoachIds"=>array()),array(%s)));'
            % (id, id, first, dob, prov, id, id.upper(), status, ('"lang"=>"%s",' % lang if lang else '') + extra))
php('BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins(); BCP_Plugin::update_settings(array("email_mode"=>"hold"));'
    + rec('u-zfr', 'Fred', 'ON', 'fr', 'invited') + rec('u-zen', 'Enid', 'QC', 'en', 'invited') + rec('u-zqc', 'Queue', 'QC', '', 'invited') + rec('u-zon', 'Onna', 'ON', '', 'invited')
    + rec('u-ztr', 'Tra', 'NB', '', 'invited', extra='"trackie"=>array("LANGUAGE"=>"French")')
    + rec('u-zkid', 'Kid', 'ON', 'fr', 'approved', '2014-01-01', '"trackie"=>array("PARENT/GUARDIAN EMAIL"=>"zparent@example.ca")'))
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def outbox(uid): return json.loads(php('echo json_encode(array_values(array_filter(BCP_Store::all("s_outbox"), function($m){ return ($m["userId"]??"")==="%s"; })));' % uid))
def held(): return json.loads(php('echo json_encode(BCP_Mail_Guard::entries());'))
def lang(uid): return php('$u=BCP_Store::get("s_users","%s"); echo "[".($u["lang"]??"")."]";' % uid).strip()
EN, FR = 'Here is a new code', 'Voici un nouveau code'
with sync_playwright() as pw:
    b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None)
    def post(path, body, cookie=None, ctx=None):
        c = ctx or b.new_context()
        if cookie: c.add_cookies([{'name': 'btm_lang', 'value': cookie, 'url': BASE}])
        r = c.request.post(BASE + '/wp-json/bcp/v1/' + path, data=json.dumps(body), headers={'Content-Type': 'application/json'}); j = r.json()
        if not ctx: c.close()
        return r.status, j
    clear()
    for i in ('u-zfr', 'u-zen', 'u-zqc', 'u-zon', 'u-ztr'): post('password/forgot', {'login': i + '@example.ca'})   # not activated: a new code
    m = {i: outbox(i)[0] for i in ('u-zfr', 'u-zen', 'u-zqc', 'u-zon', 'u-ztr')}
    check(FR in m['u-zfr']['body'] and EN not in m['u-zfr']['body'] and m['u-zfr']['subject'] == 'Boxe Canada : activez votre compte du portail', 'French on the record: French only')
    check(EN in m['u-zen']['body'] and FR not in m['u-zen']['body'], 'English on the record, in Québec: English only')
    check(FR in m['u-ztr']['body'] and EN not in m['u-ztr']['body'], 'French in Trackie: French only')
    q, o = m['u-zqc']['body'], m['u-zon']['body']
    check(FR in q and EN in q and q.index(FR) < q.index(EN), 'not known, Québec: both, French first')
    check(FR in o and EN in o and o.index(EN) < o.index(FR) and o.count(m['u-zon']['code']) == 4, 'not known elsewhere: both, English first, each with the code')
    # parents, asking on the page
    post('guardian/request', {'membershipId': 'U-ZKID', 'email': 'zparent@example.ca'}); g = outbox('u-zkid')[0]
    check('Parents et tuteurs' in g['body'] and 'Parents & Guardians' not in g['body'] and g['to'] == 'zparent@example.ca', 'a parent’s link in French')
    # activating on the French page keeps the choice; the password email follows it
    c = b.new_context(); s, j = post('activate', {'code': m['u-zon']['code'], 'password': 'OnnaPass123'}, 'fr', c); c.close()
    check(s == 200 and lang('u-zon') == '[fr]', 'the language chosen when activating is kept')
    php('delete_option("bcp_mail_guard_log");'); clear(); post('password/forgot', {'login': 'u-zon@example.ca'}); h = json.dumps(held(), ensure_ascii=False)
    check('Boxe Canada : choisissez un nouveau mot de passe' in h and 'nouveau mot de passe pour votre compte' in h and 'Someone asked' not in h and 'Password Reset' not in h, 'the password email is French, subject too')
    # the English / Français button
    c = b.new_context(viewport={'width': 1400, 'height': 1000}); clear(); post('login', {'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}, None, c)
    p = c.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e))); p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1000)
    me = php('$u=BCP_Accounts::find_member("philippe.stlaurent@example.ca"); echo $u["id"];').strip()
    p.get_by_role('button', name='FR', exact=True).first.click(); p.wait_for_timeout(1200); check(lang(me) == '[fr]', 'the French button is kept for their emails')
    p.get_by_role('button', name='EN', exact=True).first.click(); p.wait_for_timeout(1200); check(lang(me) == '[en]', 'and the English one')
    # a new administrator, written by the browser
    open_section(p, 'Registered Participants', exact=True); p.wait_for_timeout(600)
    for prov, mail in (('QC', 'zqadm@example.ca'), ('MB', 'zmadm@example.ca')):
        p.get_by_role('button', name='Add administrator').click(); d = p.locator('[role="dialog"]').last
        d.locator('select').first.select_option('ptso'); d.locator('select').nth(1).select_option(prov); d.get_by_role('button', name='Someone new').click()
        d.get_by_label('First name').fill('Zed'); d.get_by_label('Last name').fill('Admin'); d.get_by_label('Email').fill(mail)
        d.get_by_role('button', name='Add and send activation email').click(); p.wait_for_timeout(3000)
        x = json.loads(php('echo json_encode(array_values(array_filter(BCP_Store::all("s_outbox"), function($m){ return $m["to"]==="%s"; })));' % mail))[0]
        i, k = x['body'].index('Activate your account'), x['body'].index('Activez votre compte')
        check((k < i) == (prov == 'QC') and 'administrateur provincial' in x['body'], 'administrator email in both, the likelier first: ' + x['subject'])
    check(not errs, 'no page errors ' + str(errs)); b.close()
print('ALL PASSED' if not fails else 'FAILED: ' + '; '.join(fails)); sys.exit(1 if fails else 0)
