"""Club audits: who may audit, filling in the checklist, Boxing Canada's review, certification, and who can read a record
(fictional people and clubs)."""
import datetime, json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots'); os.makedirs(SHOTS, exist_ok=True)
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); delete_option("bcp_tab_access"); delete_option("bcp_hidden_tabs"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
    ' foreach(array(array("club-a","Lakeshore Boxing Academy","ON","Kingston"),array("club-b","Club de boxe Rive-Sud","QC","Longueuil"),array("club-m","Bytown Boxing Club","ON","Ottawa"),array("club-r","Riverside Boxing Club","ON","Toronto")) as $x) BCP_Store::put("s_clubs",$x[0],array("id"=>$x[0],"name"=>$x[1],"province"=>$x[2],"city"=>$x[3],"programs"=>array("adults"),"lat"=>45.1,"lng"=>-75.5));')
# a made-up signature, drawn here
php('$im=imagecreatetruecolor(500,140); imagesavealpha($im,true); imagefill($im,0,0,imagecolorallocatealpha($im,0,0,0,127)); $k=imagecolorallocate($im,17,22,30); imagesetthickness($im,5); for($x=10;$x<480;$x+=6) imageline($im,$x,(int)(70+45*sin($x/23)),$x+6,(int)(70+45*sin(($x+6)/23)),$k); ob_start(); imagepng($im); $p=base64_encode(ob_get_clean());'
    ' BCP_Store::put("s_signatures","ed",array("id"=>"ed","image"=>"data:image/png;base64,".$p,"name"=>"Alex Fictional","titleEn"=>"Executive Director & CEO","titleFr"=>"Directeur général et chef de la direction","uploadedBy"=>"u-n1"));')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def rec(coll, i): return json.loads(php('echo wp_json_encode(BCP_Store::get("%s","%s"));' % (coll, i)) or 'null')
def audits(): return json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_clubAudits")));'))
def today(n=0): return (datetime.date.fromisoformat(php('echo current_time("Y-m-d");')) + datetime.timedelta(days=n)).isoformat()
PW = {'NSO': 'philippe.stlaurent@example.ca', 'PTSO': 'claire.vance@example.ca', 'AUDITOR': 'priya.shah@example.ca', 'MANAGER': 'marc.belanger@example.ca', 'CONTACT': 'liam.tremblay@example.ca', 'OTHER': 'maya.kowalski@example.ca'}
allerr = []
def login(b, who, size=(1366, 950)):
    ctx = b.new_context(viewport={'width': size[0], 'height': size[1]})
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': PW[who], 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    assert r.ok, r.text()
    p = ctx.new_page(); p.on('pageerror', lambda e: allerr.append(who + ': ' + str(e)))
    p.route(re.compile(r'https://tile\.openstreetmap\.org/.*'), lambda r: r.fulfill(status=204, body=''))
    p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000, state='attached'); p.wait_for_timeout(700)
    return ctx, p
def write(ctx, p, coll, i, data):
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/write', data=json.dumps({'ops': [{'c': coll, 'id': i, 'data': data}]}), headers={'Content-Type': 'application/json', 'X-WP-Nonce': p.evaluate('BCP_WP.nonce')}).json()
    return r['results'][0]
def sees(ctx, p, coll='s_clubAudits'):
    d = ctx.request.get(BASE + '/wp-json/bcp/v1/sync?since=0&scope=all', headers={'X-WP-Nonce': p.evaluate('BCP_WP.nonce')}).json()
    return {x['id']: x['data'] for x in d['docs'] if x['c'] == coll}
def cert(ctx, p, club): return ctx.request.get(BASE + '/wp-json/bcp/v1/clubs/certificate?club=' + club, headers={'X-WP-Nonce': p.evaluate('BCP_WP.nonce')})
def has_tab(p): return p.locator('nav[aria-label="Sections"]').get_by_role('button', name=re.compile('^Club Audits')).count() > 0
ITEMS = json.loads(php('echo wp_json_encode(BCP_Club_Audits::ITEMS);'))
FULL = {k: {'rating': 'c', 'notes': ''} for k in ITEMS}
SIG = {'name': 'Priya Shah', 'agreed': True}

with sync_playwright() as pw:
    b = pw.chromium.launch()
    # ---- before: nobody is an auditor ----
    ctx, p = login(b, 'AUDITOR')
    check(not has_tab(p), 'a coach who isn’t an auditor has no Club Audits section')
    r = write(ctx, p, 's_clubAudits', 'x1', {'id': 'x1', 'clubId': 'club-a', 'status': 'draft', 'answers': {}})
    check(r['status'] == 'denied', 'and the server refuses an audit from them')
    me = rec('s_users', 'u-c4'); write(ctx, p, 's_users', 'u-c4', {**me, 'clubAuditor': {'provinces': []}})
    check(not rec('s_users', 'u-c4').get('clubAuditor'), 'nobody can make themselves an auditor')
    ctx.close()
    ctx, p = login(b, 'PTSO')
    write(ctx, p, 's_users', 'u-c4', {**me, 'clubAuditor': {'provinces': []}})
    check(not rec('s_users', 'u-c4').get('clubAuditor'), 'a PTSO can’t name auditors')
    open_section(p, 'Club Audits'); p.wait_for_timeout(300)
    check(p.get_by_role('button', name='Add a club auditor').count() == 0 and 'Boxing Canada names them' in p.inner_text('main'), 'the PTSO sees the auditors list without the button')
    # the PTSO names a contact for a club
    open_section(p, 'Clubs', exact=True); p.get_by_role('button', name='Edit Lakeshore Boxing Academy').click(); dlg = p.locator('[role=dialog]').last
    dlg.get_by_label('Add a club contact').fill('tremblay'); dlg.get_by_role('button', name='Add contact Liam Tremblay').click(); dlg.get_by_role('button', name='Save', exact=True).click(); p.wait_for_timeout(1200)
    check(rec('s_clubs', 'club-a').get('contactIds') == ['u-b1'], 'a PTSO names a club’s contact')
    write(ctx, p, 's_clubs', 'club-a', {**rec('s_clubs', 'club-a'), 'certifiedOn': today(), 'certifiedUntil': '2099-01-01'})
    check(not rec('s_clubs', 'club-a').get('certifiedUntil'), 'nobody can certify a club by editing the list')
    ctx.close()
    # ---- NSO names an auditor ----
    ctx, p = login(b, 'NSO'); open_section(p, 'Club Audits'); p.get_by_role('button', name='Add a club auditor').click(); dlg = p.locator('[role=dialog]').last
    dlg.get_by_label('Registered participant').fill('shah'); dlg.get_by_role('button', name='Select Priya Shah').click()
    check(dlg.get_by_label('Ontario', exact=True).is_checked(), 'an auditor starts with their own province')
    dlg.get_by_role('button', name='Add club auditor').click(); p.wait_for_timeout(1200)
    check(rec('s_users', 'u-c4')['clubAuditor']['provinces'] == ['ON'], 'Boxing Canada names a club auditor')
    ctx.close()
    php('$u=BCP_Store::get("s_users","u-c4"); $u["club"]="Riverside Boxing Club"; BCP_Store::put("s_users","u-c4",$u);')
    # ---- the auditor fills one in, on a phone ----
    ctx, p = login(b, 'AUDITOR', (390, 844))
    p.locator('button[aria-haspopup="true"]', has_text='☰').click(); p.get_by_role('menuitem', name=re.compile('Club Audits')).click(); p.wait_for_timeout(400)
    t = p.inner_text('main')
    check('Lakeshore Boxing Academy' in t and 'Rive-Sud' not in t, 'the auditor sees the clubs in their provinces')
    check(p.get_by_role('button', name='Start an audit of Riverside Boxing Club').count() == 0, 'their own club can’t be started')
    check(write(ctx, p, 's_clubAudits', 'x2', {'id': 'x2', 'clubId': 'club-r', 'status': 'draft', 'answers': {}})['status'] == 'denied', 'and the server refuses it')
    check(write(ctx, p, 's_clubAudits', 'x3', {'id': 'x3', 'clubId': 'club-b', 'status': 'draft', 'answers': {}})['status'] == 'denied', 'the server refuses a club in another province')
    p.get_by_role('button', name='Start an audit of Lakeshore Boxing Academy').click(); p.wait_for_timeout(400)
    check(p.locator('main fieldset').count() == len(ITEMS) == 19, 'the checklist has every item, and the same ones as the server')
    keys = p.eval_on_selector_all('main fieldset', 'l => l.map(x => x.id.replace("audit-", ""))'); check(keys == ITEMS, 'with the same keys in the same order')
    check(p.evaluate('document.documentElement.scrollWidth <= window.innerWidth'), 'it fits a phone')
    p.locator('#audit-affiliation').get_by_text('Compliant', exact=True).click()
    p.locator('#audit-exits').get_by_text('Minor Non-Compliance').click(); p.locator('#audit-exits textarea').fill('Bags near the back door.')
    p.wait_for_timeout(300); p.locator('#audit-exits').scroll_into_view_if_needed(); p.screenshot(path=SHOTS + '/club-audit-phone.png')
    p.get_by_role('button', name='Submit audit').click(); p.wait_for_timeout(300)
    check('Rate every item' in p.inner_text('main') and audits()[0]['status'] == 'draft', 'an unfinished audit can’t be submitted')
    p.get_by_role('button', name='Finish later').click(); p.wait_for_timeout(1200)
    a = audits()[0]; aid = a['id']
    check(a['answers']['exits'] == {'rating': 'minor', 'notes': 'Bags near the back door.'} and a['auditorId'] == 'u-c4' and a['clubName'] == 'Lakeshore Boxing Academy', 'the draft is saved')
    p.reload(); p.wait_for_timeout(1500); p.locator('button[aria-haspopup="true"]', has_text='☰').click(); p.get_by_role('menuitem', name=re.compile('Club Audits')).click(); p.wait_for_timeout(300)
    check(p.get_by_role('button', name='Continue the audit of Lakeshore Boxing Academy').count() == 1 and '2 of 19 items rated' in p.inner_text('main'), 'and is still there after reloading')
    # drafts are private
    for who in ['PTSO', 'CONTACT', 'MANAGER', 'OTHER']:
        c2, p2 = login(b, who); check(aid not in sees(c2, p2), 'a draft can’t be read by: ' + who); c2.close()
    p.get_by_role('button', name='Continue the audit of Lakeshore Boxing Academy').click(); p.wait_for_timeout(300)
    for k in ITEMS:
        if k not in ('affiliation', 'exits'): p.locator('#audit-' + k).get_by_text('Compliant', exact=True).click()
    p.get_by_role('button', name='Submit audit').click(); p.wait_for_timeout(200); check('Enter the name of the club’s owner/operator' in p.inner_text('main'), 'the club’s owner/operator is needed, for its certificate')
    p.get_by_label(re.compile('^Club owner/operator')).fill('Renée O’Connor-Lévesque')
    p.get_by_role('button', name='Submit audit').click(); check('Sign the audit' in p.inner_text('main'), 'it must be signed')
    p.get_by_label(re.compile('^Auditor signature')).fill('Priya Shah'); p.get_by_label(re.compile('^I carried out')).check(); p.get_by_role('button', name='Submit audit').click(); p.wait_for_timeout(1500)
    a = rec('s_clubAudits', aid)
    check(a['status'] == 'submitted' and a['result'] == '' and a['counts'] == {'c': 18, 'minor': 1, 'major': 0} and a['signature']['name'] == 'Priya Shah', 'submitted, signed and counted')
    check('Awaiting Boxing Canada’s review' in p.inner_text('main') and not rec('s_clubs', 'club-a').get('certifiedUntil'), 'it waits for Boxing Canada: nothing is certified yet')
    check(write(ctx, p, 's_clubAudits', aid, {**a, 'answers': {**a['answers'], 'exits': {'rating': 'c', 'notes': ''}}})['status'] == 'denied', 'a submitted audit can’t be changed')
    check(write(ctx, p, 's_clubAudits', aid, {**a, 'decision': {'outcome': 'pass', 'note': ''}, 'result': 'pass'})['status'] == 'denied', 'the auditor can’t confirm their own audit')
    check(write(ctx, p, 's_clubAudits', aid, None)['status'] == 'denied', 'or delete it')
    r = write(ctx, p, 's_clubAudits', 'x4', {'id': 'x4', 'clubId': 'club-m', 'status': 'submitted', 'auditDate': today(3), 'ownerOperator': 'X Y', 'answers': FULL, 'signature': SIG}); check(r['status'] == 'denied', 'a future audit date is refused')
    check(write(ctx, p, 's_clubAudits', 'x5', {'id': 'x5', 'clubId': 'club-m', 'status': 'submitted', 'auditDate': today(), 'answers': FULL, 'signature': SIG})['status'] == 'denied', 'so is one without the owner/operator')
    check(cert(ctx, p, 'club-a').status == 403, 'an auditor can’t get the club’s certificate')
    ctx.close()
    # ---- Boxing Canada reviews ----
    ctx, p = login(b, 'PTSO'); check(aid in sees(ctx, p), 'the club’s PTSO can read it')
    check(write(ctx, p, 's_clubAudits', aid, {**a, 'decision': {'outcome': 'pass', 'note': ''}})['status'] == 'denied', 'a PTSO can’t confirm a pass'); ctx.close()
    ctx, p = login(b, 'NSO'); open_section(p, 'Club Audits'); p.wait_for_timeout(300)
    check(cert(ctx, p, 'club-a').status == 409 and p.get_by_role('button', name=re.compile('^Download the certificate')).count() == 0, 'there’s no certificate before the pass is confirmed')
    check('Audits to review' in p.inner_text('main') and 'Audit awaiting review' in p.inner_text('main'), 'Boxing Canada sees an audit to review')
    p.locator('section', has=p.get_by_role('heading', name='Audits to review')).get_by_role('button', name=re.compile('^Open the audit')).click(); p.wait_for_timeout(300)
    p.screenshot(path=SHOTS + '/club-audit-review.png', full_page=True)
    p.get_by_role('button', name='The club did not pass').click(); p.wait_for_timeout(300); check(rec('s_clubAudits', aid)['result'] == '', 'a club that did not pass must be told why')
    p.get_by_role('button', name='Confirm: the club passed').click(); p.wait_for_timeout(1500)
    a = rec('s_clubAudits', aid); club = rec('s_clubs', 'club-a'); d = datetime.date.fromisoformat(a['auditDate'])
    want = (d.replace(year=d.year + 1) if (d.month, d.day) != (2, 29) else datetime.date(d.year + 1, 3, 1)) - datetime.timedelta(days=1)
    check(a['result'] == 'pass' and a['validUntil'] == want.isoformat() == club.get('certifiedUntil') and club.get('certifiedOn') == a['auditDate'], 'confirming it certifies the club for 12 months')
    check(club.get('contactIds') == ['u-b1'] and club['city'] == 'Kingston', 'and keeps the rest of the listing')
    check(club.get('ownerOperator') == 'Renée O’Connor-Lévesque', 'the owner/operator goes on the club')
    p.wait_for_timeout(5500); p.get_by_role('button', name='← Back to club audits').click(); p.wait_for_timeout(300); p.screenshot(path=SHOTS + '/club-audits-nso.png', full_page=True)
    open_section(p, 'Clubs', exact=True); p.wait_for_timeout(300)
    art = p.locator('article', has_text='Lakeshore Boxing Academy'); check('Boxing Canada Certified Club' in art.inner_text(), 'the club list marks it')
    p.screenshot(path=SHOTS + '/clubs-certified.png')
    p.get_by_role('button', name='Certified clubs only').click(); p.wait_for_timeout(200); check(p.locator('main article').count() == 1, 'and can show certified clubs only')
    ctx.close()
    # ---- who can read it ----
    for who, ok in [('CONTACT', True), ('AUDITOR', True), ('MANAGER', False), ('OTHER', False)]:
        c2, p2 = login(b, who); s = sees(c2, p2); check((aid in s) == ok, ('it can be read by: ' if ok else 'it can’t be read by: ') + who)
        cl = sees(c2, p2, 's_clubs')['club-a']; check(cl.get('contactIds') == (['u-b1'] if who == 'CONTACT' else None) and cl.get('certifiedUntil'), '  who the contact is stays private, the certification doesn’t')
        check(bool(cl.get('ownerOperator')) == (who == 'CONTACT'), '  the owner/operator’s name is for the club')
        check(cert(c2, p2, 'club-a').status == (200 if who == 'CONTACT' else 403), '  and so is the certificate')
        if who == 'CONTACT':
            open_section(p2, 'Club Audits'); p2.wait_for_timeout(300); check('Audits of Lakeshore Boxing Academy' in p2.inner_text('main'), 'the contact opens the club’s audits')
            with p2.expect_download(timeout=60000) as dl: p2.get_by_role('button', name='Download the certificate of Lakeshore Boxing Academy').click()
            pdf = SHOTS + '/club-certificate.pdf'; dl.value.save_as(pdf)
            check(dl.value.suggested_filename == 'boxing-canada-certified-club-lakeshore-boxing-academy-%s.pdf' % a['auditDate'][:4] and open(pdf, 'rb').read(5) == b'%PDF-', 'the contact downloads the club’s certificate')
            k = cert(c2, p2, 'club-a').json(); check(k['club'] == 'Lakeshore Boxing Academy' and k['owner'] == 'Renée O’Connor-Lévesque' and k['certifiedUntil'] == a['validUntil'] and k['signature']['name'] == 'Alex Fictional' and 'uploadedBy' not in k['signature'], 'it names the club and its owner/operator, signed by the Executive Director')
            subprocess.run(['pdftoppm', '-png', '-r', '110', '-singlefile', pdf, SHOTS + '/club-certificate'], check=True)
            p2.screenshot(path=SHOTS + '/club-certificate-button.png')
            p2.get_by_role('button', name=re.compile('^Open the audit')).click(); p2.wait_for_timeout(300); check('Bags near the back door.' in p2.inner_text('main') and p2.get_by_role('button', name='Reopen for correction').count() == 0, 'and reads what to fix')
            p2.get_by_role('button', name='FR', exact=True).click(); p2.wait_for_timeout(500); ft = p2.inner_text('main'); check('Sorties de secours et signalisation' in ft and 'Non-conformité mineure' in ft and 'Bags near the back door.' in ft, 'in French too, with the notes as written')
            p2.screenshot(path=SHOTS + '/club-audit-fr.png', full_page=True)
        c2.close()
    note = json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_notifications")));')); to = {n['to'] for n in note if 'confirmed the audit of Lakeshore' in n['text']}
    check({'u-c4', 'u-b1', 'u-p1'} <= to, 'the auditor, the contact and the PTSO are told')
    # ---- the club's manager ----
    php('$a=BCP_Store::get("s_clubAudits","%s"); $a["id"]="m1"; $a["clubId"]="club-m"; $a["clubName"]="Bytown Boxing Club"; BCP_Store::put("s_clubAudits","m1",$a);' % aid)
    ctx, p = login(b, 'MANAGER'); check(set(sees(ctx, p)) == {'m1'}, 'a club manager reads their own club’s audits only'); check(has_tab(p), 'and has the section'); ctx.close()
    # ---- the public list ----
    pub = {c['id']: c for c in json.loads(php('$r=BCP_Clubs::list_clubs(new WP_REST_Request("GET","/bcp/v1/clubs")); echo wp_json_encode($r->get_data()["clubs"]);'))}
    check(pub['club-a']['certified'] is True and pub['club-r']['certified'] is False and 'contactIds' not in pub['club-a'], 'the public list says which clubs are certified, not who the contacts are')
    php('$c=BCP_Store::get("s_clubs","club-a"); $c["certifiedUntil"]="%s"; BCP_Store::put("s_clubs","club-a",$c);' % today(-1))
    pub = {c['id']: c for c in json.loads(php('$r=BCP_Clubs::list_clubs(new WP_REST_Request("GET","/bcp/v1/clubs")); echo wp_json_encode($r->get_data()["clubs"]);'))}
    check(pub['club-a']['certified'] is False and 'certifiedUntil' not in pub['club-a'], 'a certification that has ended isn’t public')
    php('BCP_Club_Audits::refresh_certification("club-a");')
    ctx, p = login(b, 'PTSO'); check(cert(ctx, p, 'club-a').status == 200 and cert(ctx, p, 'club-b').status == 403, 'a PTSO gets certificates for its own province’s clubs only'); ctx.close()
    ctx = b.new_context(); check(ctx.request.get(BASE + '/wp-json/bcp/v1/clubs/certificate?club=club-a').status == 403, 'and the public gets none'); ctx.close()
    check('ownerOperator' not in pub['club-a'], 'the owner/operator isn’t in the public list')
    # ---- a second audit: waiting changes nothing, failing ends it, reopening and deleting put it back ----
    ctx, p = login(b, 'AUDITOR'); r = write(ctx, p, 's_clubAudits', 'a2', {'id': 'a2', 'clubId': 'club-a', 'status': 'submitted', 'auditDate': today(), 'ownerOperator': 'X Y', 'answers': {**FULL, 'ropes': {'rating': 'major', 'notes': 'x'}}, 'signature': SIG})
    check(r['status'] == 'ok' and rec('s_clubs', 'club-a').get('certifiedUntil'), 'an audit waiting for review doesn’t change the certification'); ctx.close()
    ctx, p = login(b, 'NSO'); a2 = rec('s_clubAudits', 'a2')
    write(ctx, p, 's_clubAudits', 'a2', {**a2, 'decision': {'outcome': 'fail', 'note': 'Ropes'}}); check(not rec('s_clubs', 'club-a').get('certifiedUntil'), 'a newer audit that did not pass ends it')
    check(cert(ctx, p, 'club-a').status == 409, 'and its certificate')
    write(ctx, p, 's_clubAudits', 'a2', {**rec('s_clubAudits', 'a2'), 'status': 'draft', 'reopenNote': 'Check the ropes'}); x = rec('s_clubAudits', 'a2')
    check(x['status'] == 'draft' and 'decision' not in x and x['reopened'][0]['note'] == 'Check the ropes' and rec('s_clubs', 'club-a').get('certifiedUntil'), 'Boxing Canada can reopen an audit, and the earlier one counts again')
    write(ctx, p, 's_clubAudits', aid, None); check(not rec('s_clubs', 'club-a').get('certifiedUntil'), 'deleting the audit removes the certification it gave')
    ctx.close()
    php('$u=BCP_Store::get("s_users","u-c4"); unset($u["clubAuditor"]); BCP_Store::put("s_users","u-c4",$u);')
    ctx, p = login(b, 'AUDITOR'); check(write(ctx, p, 's_clubAudits', 'a2', {**rec('s_clubAudits', 'a2'), 'summary': 'x'})['status'] == 'denied', 'someone who is no longer an auditor can’t keep working on one'); ctx.close()
    check(not allerr, 'no page errors ' + '; '.join(allerr[:2])); b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
