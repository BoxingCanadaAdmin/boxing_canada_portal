"""Boards and photos on the Boxing Canada & PTSOs pages: loading a file, matching participants, photos from a website or Trackie,
what the public sees, who may do it. python3 tests/leaders_photos_test.py (needs Playwright; CHROME=... for another browser)
A small web server on port 8082 stands in for the associations' websites and Trackie."""
import http.server, json, os, struct, subprocess, sys, tempfile, threading, zlib
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
SITE = os.path.join(HERE, '.wordpress/site'); MU = os.path.join(SITE, 'wp-content/mu-plugins'); MUF = os.path.join(MU, 'leaders-test.php')
def php(c):
    r = subprocess.run(['php', WPCLI, c], capture_output=True, text=True)
    if r.returncode: sys.exit(r.stdout[-1500:] + r.stderr[-1500:])
    return r.stdout
RESET = 'global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
def png(w, h, rgb):  # a plain picture
    raw = b''.join(b'\0' + bytes(rgb) * w for _ in range(h)); ch = lambda t, d: struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d))
    return b'\x89PNG\r\n\x1a\n' + ch(b'IHDR', struct.pack('>IIBBBBB', w, h, 8, 2, 0, 0, 0)) + ch(b'IDAT', zlib.compress(raw)) + ch(b'IEND', b'')
class H(http.server.BaseHTTPRequestHandler):
    def do_GET(self):
        ok = self.path in ('/head.png', '/trackie.png'); body = png(600, 900, (200, 30, 30) if 'head' in self.path else (30, 30, 200)) if ok else b'<html>Sign in</html>'
        self.send_response(200); self.send_header('Content-Type', 'image/png' if ok else 'text/html'); self.end_headers(); self.wfile.write(body)
    def log_message(self, *a): pass
srv = http.server.ThreadingHTTPServer(('127.0.0.1', 8082), H); threading.Thread(target=srv.serve_forever, daemon=True).start()
fails, errs = [], []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
S = 'http://localhost:8082'
def user(i, first, last, prov, photo='', dob='1970-01-01'):
    return {'id': i, 'firstName': first, 'lastName': last, 'role': 'coach', 'roles': ['coach'], 'province': prov, 'dob': dob, 'status': 'approved', 'membershipId': 'T-' + i, 'email': i + '@example.ca', 'gender': 'F', 'selectedCoachIds': [], 'trackie': {'PROFILE PHOTO': photo} if photo else {}}
USERS = [user('t1', 'Zoé', 'Testpresident', 'MB'), user('t2', 'Ann', 'Twin', 'MB'), user('t3', 'Ann', 'Twin', 'MB'), user('t4', 'Bo', 'Fromtrackie', 'MB', S + '/trackie.png'), user('t5', 'Cy', 'Elsewhere', 'ON', S + '/trackie.png'), user('t6', 'Di', 'Young', 'MB', S + '/trackie.png', '2012-01-01'), user('t7', 'Nicholas', 'Longname', 'MB')]
FILE = {'kind': 'bc-leaders', 'orgs': {'MB': {'website': 'https://mb.test', 'email': 'info@mb.test', 'sections': [{'type': 'board', 'title': 'Board of Directors', 'people': [
    {'name': 'Kim Before', 'title': 'Past President'}, {'name': 'Zoe Testpresident', 'title': 'President', 'photo': S + '/head.png'}, {'name': 'Ann Twin', 'title': 'Treasurer', 'photo': S + '/head.png'}, {'name': 'Bo Fromtrackie', 'title': 'Secretary'},
    {'name': 'Cy Elsewhere', 'title': 'Director'}, {'name': 'Di Young', 'title': 'Athlete Representative'}, {'name': 'Nick Longname', 'title': 'Member at Large', 'photo': S + '/page.html'}]}]},
    'ON': {'website': 'https://on.test', 'sections': [{'type': 'board', 'title': 'Board of Directors', 'people': [{'name': 'Rita New', 'title': 'President'}]}]}, 'YT': {'website': 'https://yt.test', 'sections': []}}}
try:
    os.makedirs(MU, exist_ok=True)  # the server refuses its own network: allow the stand-in websites only here
    open(MUF, 'w').write("<?php add_filter('http_request_host_is_external', '__return_true'); add_filter('http_allowed_safe_ports', function($p){ if(!get_option('bcp_test_noext')) $p[]=8082; return $p; });")
    php(RESET + ' foreach(json_decode(\'%s\', true) as $u) BCP_Store::put("s_users", $u["id"], $u);' % json.dumps(USERS).replace("'", "\\'"))
    tmp = tempfile.mkdtemp(); f = os.path.join(tmp, 'boards.json'); json.dump(FILE, open(f, 'w')); bad = os.path.join(tmp, 'bad.json'); open(bad, 'w').write('{"a":1}'); pic = os.path.join(tmp, 'p.png'); open(pic, 'wb').write(png(300, 300, (0, 120, 0)))
    orgs = lambda: json.loads(php('$d=BCP_Store::get("meta","orgProfiles"); echo wp_json_encode($d["v"]);'))
    usr = lambda i: json.loads(php('echo wp_json_encode(BCP_Store::get("s_users","%s"));' % i))
    with sync_playwright() as pw:
        b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None, args=['--no-sandbox'])
        def portal(who, size=(1400, 900)):
            ctx = b.new_context(viewport={'width': size[0], 'height': size[1]}); ctx.set_default_timeout(15000)
            if who: assert ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}).ok
            p = ctx.new_page(); p.on('pageerror', lambda e: errs.append(str(e))); p.goto(BASE + '/portal/')
            if who: p.wait_for_selector('nav[aria-label="Sections"]', state='attached'); p.wait_for_timeout(700); open_section(p, 'Boxing Canada & PTSOs')
            return ctx, p
        ctx, p = portal('philippe.stlaurent@example.ca')
        p.get_by_role('button', name='Update boards from a file').click(); inp = p.locator('input[type=file][accept*=json]')
        inp.set_input_files(bad); p.get_by_text('That isn’t a file of boards').wait_for(); check(True, 'another file is refused')
        inp.set_input_files(f); mb = p.get_by_test_id('leaders-MB'); mb.wait_for()
        sel = lambda n: mb.get_by_label('Participant record of ' + n)
        check(sel('Zoe Testpresident').input_value() == 't1', 'the only participant of that name is chosen, whatever the accents')
        check(sel('Ann Twin').input_value() == '' and sel('Ann Twin').locator('option').count() == 3, 'two with one name: neither is chosen, both are offered')
        check(sel('Cy Elsewhere').input_value() == '' and sel('Cy Elsewhere').locator('option').count() == 2, 'the same name in another province is only offered')
        check('Nicholas' in sel('Nick Longname').inner_text(), 'a short first name finds the record')
        check('Michael Grant' in p.get_by_test_id('leaders-ON').inner_text() and 'Rita New' in p.get_by_test_id('leaders-ON').inner_text(), 'it shows who the president was and becomes')
        check('Claire Vance' not in p.get_by_test_id('leaders-ON').inner_text(), 'made-up demo people aren’t listed as taken off')
        sel('Ann Twin').select_option('t3'); p.wait_for_timeout(400); p.screenshot(path='/tmp/leaders-file.png')
        p.get_by_role('button', name='Update these pages').click(); p.get_by_test_id('leaders-done').wait_for(timeout=60000); t = p.get_by_test_id('leaders-done').inner_text()
        check('Pages updated: 3. People listed: 8.' in t and 'Photos on the pages: 3. Of these, saved on a participant’s record: 3.' in t, 'the totals'); check('Nick Longname' in t, 'a photo that isn’t one is named')
        p.wait_for_timeout(2500); o = orgs(); who = {x['name']: x for s in o['MB']['sections'] for x in s['people']}
        check(who['Zoe Testpresident'].get('memberId') == 't1' and '/bcp-leaders/' in who['Zoe Testpresident']['photo'], 'person linked, with a copy of the photo')
        check('src' not in who['Zoe Testpresident'], 'nothing of the file is left behind')
        check(usr('t1')['photo']['source'] == 'website' and usr('t3')['photo']['source'] == 'website' and 'photo' not in usr('t2'), 'photo saved on the right records')
        check(usr('t4')['photo']['source'] == 'trackie' and 'photo' in who['Bo Fromtrackie'], 'no website photo: the one from Trackie'); check('photo' not in who['Di Young'], 'never the Trackie photo of someone under 18')
        d = json.loads(php('$s=getimagesize(ABSPATH.wp_parse_url("%s", PHP_URL_PATH)); echo wp_json_encode($s);' % who['Zoe Testpresident']['photo'])); check(d['0'] == 480 and d['1'] == 480 and d['mime'] == 'image/jpeg', 'a small square JPEG')
        names = [x['name'] for s in o['ON']['sections'] for x in s['people']]; check(names == ['Rita New'] and o['ON']['website'] == 'https://on.test' and 'example' not in json.dumps(o['ON']), 'the demo people and contacts are gone')
        check(o['YT']['website'] == 'https://yt.test' and 'Danielle Moreau' in json.dumps(o['NSO']), 'no board: contacts only; pages not in the file stay')
        p.get_by_role('button', name='Close', exact=True).last.click(); p.locator('nav[aria-label="Organizations"] button', has_text='Boxing Manitoba').click(); p.wait_for_timeout(700)
        check(p.locator('main .border-maple.bg-maplesoft, .bg-maplesoft.border-maple').last.inner_text().find('Zoe Testpresident') >= 0, 'the president is featured, not the past president'); p.screenshot(path='/tmp/leaders-page.png')
        p.get_by_role('button', name='Edit this page').click(); p.get_by_label('Photo of Kim Before').set_input_files(pic); p.get_by_role('button', name='Change the photo').or_(p.get_by_text('Change the photo')).nth(3).wait_for(); p.get_by_role('button', name='Save & publish').click(); p.wait_for_timeout(2500)
        who = {x['name']: x for s in orgs()['MB']['sections'] for x in s['people']}; check('/bcp-leaders/' in who['Kim Before'].get('photo', ''), 'a photo from the computer'); ctx.close()
        # loading it again keeps the choices
        ctx, p = portal('philippe.stlaurent@example.ca'); p.get_by_role('button', name='Update boards from a file').click(); p.locator('input[type=file][accept*=json]').set_input_files(f); p.get_by_test_id('leaders-MB').wait_for()
        check(p.get_by_test_id('leaders-MB').get_by_label('Participant record of Ann Twin').input_value() == 't3', 'the same file again remembers who is who')
        api = lambda ctx, p, body: ctx.request.post(BASE + '/wp-json/bcp/v1/leaders/photo', data=json.dumps(body), headers={'Content-Type': 'application/json', 'X-WP-Nonce': p.evaluate('BCP_WP.nonce')}).status
        php('update_option("bcp_test_noext",1);'); check(api(ctx, p, {'url': S + '/head.png'}) == 400, 'an address the server may not open is refused'); php('delete_option("bcp_test_noext");'); ctx.close()
        ctx, p = portal('claire.vance@example.ca'); check(p.get_by_role('button', name='Update boards from a file').count() == 0 and api(ctx, p, {'url': S + '/head.png'}) == 403, 'a PTSO Administrator can’t load the file or copy from a website'); ctx.close()
        ctx, p = portal('marc.belanger@example.ca'); check(api(ctx, p, {'url': S + '/head.png'}) == 403, 'a coach can’t add photos'); ctx.close()
        php('$d=BCP_Store::get("meta","orgProfiles"); $d["v"]["MB"]["sections"][0]["people"][0]["email"]="secret@mb.test"; $d["v"]["MB"]["sections"][0]["people"][0]["publicContact"]=false; BCP_Store::put("meta","orgProfiles",$d);')
        ctx = b.new_context(viewport={'width': 390, 'height': 844}); r = ctx.request.get(BASE + '/wp-json/bcp/v1/sync?since=0').text(); check('Zoe Testpresident' in r and 'secret@mb.test' not in r and 'memberId' not in r, 'the public gets the names, not private contacts or participants’ ids')
        p = ctx.new_page(); p.on('pageerror', lambda e: errs.append(str(e))); p.goto(BASE + '/portal/'); p.wait_for_timeout(1500); p.locator('nav[aria-label="Public sections"] button').locator('visible=true').first.click(); p.wait_for_timeout(300); p.get_by_text('Boxing Canada & PTSOs').locator('visible=true').first.click(); p.get_by_label('Organization', exact=True).select_option('MB'); p.wait_for_timeout(1000)
        flag = lambda: p.locator('main img[alt^="Flag of"], img[alt^="Flag of"]').first.evaluate('i => [i.src.split("/").pop().split("?")[0], i.naturalWidth > 0, i.offsetHeight]')
        check(flag() == ['MB.png', True, 64], 'the provincial flag, for the public too')
        for c in ['AB', 'BC', 'NB', 'NL', 'NS', 'NT', 'NU', 'ON', 'PE', 'QC', 'SK', 'YT']:
            p.get_by_label('Organization', exact=True).select_option(c); p.wait_for_timeout(250); f1 = flag()
            if f1 != [c + '.png', True, 64]: check(False, 'the flag of ' + c + ' ' + str(f1))
        p.get_by_label('Organization', exact=True).select_option('MB'); p.wait_for_timeout(500)
        check(p.locator('img[src*="bcp-leaders"]').count() >= 4 and p.evaluate('document.documentElement.scrollWidth <= innerWidth'), 'photos on the public page, on a phone'); p.screenshot(path='/tmp/leaders-phone.png'); ctx.close()
        check(not errs, 'no page errors ' + '; '.join(errs[:2])); b.close()
finally:
    if os.path.exists(MUF): os.remove(MUF)
    php('delete_option("bcp_test_noext");' + RESET)
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
