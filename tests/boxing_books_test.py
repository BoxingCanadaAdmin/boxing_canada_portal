"""Boxing books: photographing a (made-up) paper record book, the reading, checking, verifying, learning, and who sees what.
The reading service is a stand-in: it answers what this test tells it to, and records what it was sent."""
import base64, json, os, re, subprocess, sys, tempfile, zipfile
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
SITE = os.environ.get('BCP_WP_SITE') or os.path.join(HERE, '.wordpress', 'site'); MU = os.path.join(SITE, 'wp-content', 'mu-plugins')
SHOT = os.environ.get('SHOT')
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)

php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\' OR option_name LIKE \'bcp_book_%\' OR option_name LIKE \'test_book_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins(); array_map("unlink", glob(WP_CONTENT_DIR . "/uploads/bcp-private/books/*.jpg"));')
os.makedirs(MU, exist_ok=True); mu = os.path.join(MU, 'fake-reader.php')
open(mu, 'w').write(r'''<?php
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( 0 !== strpos( $url, 'https://api.anthropic.com/' ) ) { return $pre; }
	$say = function ( $code, $body ) { return array( 'headers' => array(), 'body' => wp_json_encode( $body ), 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null ); };
	if ( 'sk-test' !== $args['headers']['x-api-key'] ) { return $say( 401, array( 'type' => 'error' ) ); }
	if ( strpos( $url, '/v1/models/' ) ) { return $say( 200, array( 'id' => 'x' ) ); }
	$sent = get_option( 'test_book_sent', array() ); $sent[] = $args['body']; update_option( 'test_book_sent', $sent, false );
	$answers = get_option( 'test_book_answers', array() ); $a = array_shift( $answers ); update_option( 'test_book_answers', $answers, false );
	return $say( isset( $a['code'] ) ? $a['code'] : 200, isset( $a['raw'] ) ? $a['raw'] : array( 'stop_reason' => 'end_turn', 'content' => array( array( 'type' => 'thinking', 'thinking' => '' ), array( 'type' => 'text', 'text' => wp_json_encode( $a ) ) ), 'usage' => array( 'input_tokens' => 10000, 'output_tokens' => 2000 ) ) );
}, 10, 3 );
add_filter( 'pre_wp_schedule_event', '__return_null' );
define( 'DISABLE_WP_CRON', true );
''')
def option(name): return json.loads(php('wp_cache_flush(); echo wp_json_encode(get_option("%s", array()));' % name))
def answers(*a): php('update_option("test_book_answers", json_decode(base64_decode("%s"), true), false); update_option("test_book_sent", array(), false);' % base64.b64encode(json.dumps(a).encode()).decode())

def row(line, no, date, opp, result, **k):
    return {'line': line, 'top': 150 + 75 * line, 'bottom': 215 + 75 * line, 'crossed_out': False, 'no': no, 'date': date, 'weight': 60, 'unit': 'kg', 'opponent': opp, 'city': 'Gatineau', 'country': 'CAN', 'result': result, 'round': 3, 'decision': '3-0', 'unsure': [], **k}
FIRST = [row(1, 1, '2019-02-03', 'Marc Exemple', 'win'), row(2, 2, '2019-03-09', 'Paul Samplon', 'loss', city='Gatinau'), row(3, 3, '2018-05-05', 'Jean Essai', 'win'), row(4, 9, None, None, 'win', crossed_out=True)]
SECOND = [row(1, 1, '2019-02-03', 'Marc Exemple', 'win'), row(2, 2, '2019-03-09', 'Paul Sampson', 'loss', city='Gatinau'), row(3, 3, '2019-05-05', 'Jean Essai', 'win')]
page = lambda rows: {'is_bout_page': True, 'page_note': None, 'rows': rows}

BOOK = '''<body style="margin:0;background:#2b2320;width:1920px;height:1080px;overflow:hidden"><div style="position:absolute;left:180px;top:75px;width:1540px;height:930px;background:#f4f1e6;transform:rotate(DEGdeg);font:26px cursive;color:#223a8c">
<div style="position:absolute;left:50%%;top:0;bottom:0;border-left:2px solid #999"></div><h2 style="text-align:center;margin:14px;font:28px serif;color:#222">Record of bouts</h2><table style="width:96%%;margin:0 2%%;border-collapse:collapse">%s</table></div></body>''' % (''.join('<tr>' + ''.join('<td style="border:1px solid #777;height:62px;padding:0 6px">%s</td>' % c for c in r) + '</tr>' for r in [['1', '3 Feb 2019', '60', 'Marc Exemple', 'Gatineau', 'CAN', '3', '-', '3-0'], ['2', '9 Mar 2019', '60', 'Paul Sampson', 'Gatineau', 'CAN', '-', '3', '0-3'], ['3', '5 May 2019', '60', 'Jean Essai', 'Gatineau', 'CAN', '3', '-', 'WO']] + [[''] * 9] * 8),)

def fits(p, what):
    w = p.evaluate('[document.documentElement.scrollWidth, innerWidth]'); check(w[0] <= w[1], f'{what}: no sideways scrolling {w}')
def sign_in(b, login, **k):
    ctx = b.new_context(**k); ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': login, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); p.errs = []; p.on('pageerror', lambda e: p.errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000, state='attached'); p.wait_for_timeout(1000)
    return p
API = '''async ([path, method, body]) => { const n = document.documentElement.innerHTML.match(/"nonce":"([a-f0-9]+)"/)[1]; const r = await fetch('/wp-json/bcp/v1/' + path, { method, headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': n }, body: body ? JSON.stringify(body) : undefined }); const t = await r.text(); let j = null; try { j = JSON.parse(t); } catch (e) {} return [r.status, j, r.headers.get('content-type')]; }'''
def api(p, path, method='GET', body=None): return p.evaluate(API, [path, method, body])
PHONE = {'viewport': {'width': 390, 'height': 844}, 'has_touch': True, 'is_mobile': True}

try:
    with sync_playwright() as pw:
        tmp = tempfile.mkdtemp(); b = pw.chromium.launch()
        t = b.new_page(viewport={'width': 1920, 'height': 1080})
        for name, deg in (('good', 1), ('turned', 17)):
            t.set_content(BOOK.replace('DEGdeg', f'{deg}deg')); t.screenshot(path=f'{tmp}/{name}.jpg', type='jpeg', quality=92)
        t.close(); b.close()
        os.rename(f'{tmp}/good.jpg', f'{tmp}/good.mjpeg')
        cam = pw.chromium.launch(args=['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream', f'--use-file-for-fake-video-capture={tmp}/good.mjpeg'])
        b = pw.chromium.launch()

        # ---- the boxer, on a phone: camera
        p = sign_in(cam, 'liam.tremblay@example.ca', viewport={'width': 844, 'height': 390}, permissions=['camera'])
        p.get_by_role('tab', name='Boxing book').click(); p.get_by_role('button', name='Photograph the bouts').click()
        p.wait_for_selector('.bcpcam video'); p.wait_for_selector('.bcpcam-ask', timeout=30000)
        check(True, 'the camera takes the photo by itself when light, size and angle are right')
        if SHOT: p.screenshot(path=SHOT + '-review.png')
        check(p.locator('.bcpcam-ask').inner_text() == 'Can you read every line?', 'a good photo has no complaints: ' + p.locator('.bcpcam-ask').inner_text())
        p.get_by_role('button', name='Use this photo').click(); p.get_by_role('button', name='Finished').wait_for(timeout=15000)
        p.get_by_role('button', name='Finished').click(); p.wait_for_timeout(1200)
        check(p.locator('#s-boxing-book').get_by_text('Waiting to be read').count() == 1, 'without automatic reading, the photo waits in the queue')
        p.get_by_role('button', name='Enter by hand').click()
        d = p.get_by_role('dialog', name='Record of bouts')
        d.get_by_label('Date').fill('3 Feb'); d.get_by_label('Opponent').fill('Marc Exemple'); d.get_by_role('button', name='Confirm these results').click()
        check(d.get_by_text('as year-month-day').count() == 1, 'a date that can’t be understood is refused')
        d.get_by_role('button', name='Cancel').click()
        st, own, _ = api(p, 'books?boxer=' + php('foreach (BCP_Store::all("s_users") as $u) { if ($u["email"]==="liam.tremblay@example.ca") echo $u["id"]; }').strip())
        liam = own['pages'][0]['boxerId']; pid = own['pages'][0]['id']
        check(own['pages'][0]['width'] > own['pages'][0]['height'] and own['pages'][0]['status'] == 'manual' and not own['pages'][0]['problems'], 'the photo is cut to the two pages (%sx%s)' % (own['pages'][0]['width'], own['pages'][0]['height']))
        check(not p.errs, 'camera: no page errors ' + str(p.errs[:2]))

        # ---- a poor photo from the phone's files
        p2 = sign_in(b, 'liam.tremblay@example.ca', **PHONE)
        p2.get_by_role('tab', name='Boxing book').click(); p2.wait_for_timeout(300); fits(p2, 'Boxing book on a phone')
        if SHOT: p2.screenshot(path=SHOT + '-phone.png')
        p2.get_by_role('button', name='Photograph another page or document').click(); check(p2.get_by_role('button', name='Declaration of non-pregnancy').count() == 0, 'no declaration of non-pregnancy for a man')
        p2.get_by_role('button', name='Photograph the bouts').click(); p2.wait_for_selector('.bcpcam-file input', state='attached')
        p2.set_input_files('.bcpcam-file input', f'{tmp}/turned.jpg'); p2.wait_for_selector('.bcpcam-ask')
        check('straight' in p2.locator('.bcpcam-ask').inner_text() and p2.get_by_role('button', name='Take it again').evaluate('e => e.className') == 'main', 'a crooked photo: says why, and proposes to take it again')
        p2.get_by_role('button', name='Close').click()

        # ---- access
        st, _, ct = api(p, 'books/photo/' + pid); check(st == 200 and ct.startswith('image/jpeg'), 'the boxer sees the photo')
        other = sign_in(b, php('foreach (BCP_Store::all("s_users") as $u) { if ($u["role"]==="boxer" && $u["id"]!=="%s" && $u["status"]==="approved") { echo $u["email"]; break; } }' % liam).strip())
        for path in ('books?boxer=' + liam, 'books/photo/' + pid, 'books/queue', 'books/reader'):
            st, _, _ = api(other, path); check(st in (403, 404), f'another boxer can’t open {path.split("?")[0].split("/")[-1][:12]} ({st})')
        st, _, _ = api(other, f'books/page/{pid}/confirm', 'POST', {'rows': []}); check(st == 404, 'nor confirm its results')
        st, j, _ = api(p, 'books/reader', 'POST', {'on': True}); check(st == 403, 'the boxer can’t change the reader')
        st, j, _ = api(p, f'books/page/{pid}/read', 'POST', {}); check(st == 200 and j['page']['status'] == 'manual', 'nothing is read before the reader is on: it stays in the queue')
        n = b.new_context().request.get(BASE + '/wp-json/bcp/v1/books/photo/' + pid); check(n.status in (401, 403, 404), 'signed out: no photo (%s)' % n.status)
        check(php('echo count(glob(WP_CONTENT_DIR . "/uploads/bcp-private/books/*.jpg"));').strip() == '1' and php('echo file_exists(WP_CONTENT_DIR . "/uploads/bcp-private/.htaccess") ? 1 : 0;').strip() == '1', 'kept in the private folder')

        # ---- the NSO turns the reader on
        nso = sign_in(b, 'BC-NSO-0001', viewport={'width': 1366, 'height': 900})
        st, j, _ = api(nso, 'books/reader', 'POST', {'key': 'wrong', 'on': True}); check(st == 400, 'a wrong key is refused')
        st, j, _ = api(nso, 'books/reader', 'POST', {'key': 'sk-test', 'on': True}); check(st == 200 and j['on'] and j['hasKey'] and 'sk-test' not in json.dumps(j), 'the key is accepted and never sent back')
        check('sk-test' not in php('echo get_option("bcp_book_reader_secret");'), 'the key is stored encrypted')

        # ---- reading, twice
        answers(page(FIRST), page(SECOND))
        st, j, _ = api(p, f'books/page/{pid}/read', 'POST', {}); check(st == 200 and j['page']['status'] == 'waiting', 'the page waits to be read')
        st, j, _ = api(p, f'books/page/{pid}/confirm', 'POST', {'rows': [{'opponent': 'X'}]}); check(st == 409, 'no confirming while it is read')
        php(f'BCP_Books::run_read("{pid}");'); php(f'BCP_Books::run_read("{pid}");')
        sent = [json.loads(x) for x in option('test_book_sent')]
        check(len(sent) == 2 and sent[0]['model'] == 'claude-opus-5-6' and sent[0]['fallbacks'] == 'default' and 'temperature' not in sent[0], 'read twice')
        who = php(f'$u = BCP_Store::get("s_users","{liam}"); echo $u["lastName"]."|".$u["membershipId"]."|".$u["email"];').split('|')
        texts = json.dumps([[c for c in s['messages'][0]['content'] if c['type'] == 'text'] for s in sent]) + sent[0]['system']
        check(not any(w and w in texts for w in who), 'nothing about the boxer goes with the photo')
        st, j, _ = api(p, 'books?boxer=' + liam); r = j['pages'][0]['rows']
        check(j['pages'][0]['status'] == 'read' and len(r) == 3 and not j['bouts'], 'three lines, without the struck-out one; nothing is a result yet')
        check(r[0]['unsure'] == [], 'a line both readings agree on has nothing to check')
        check(r[1]['unsure'] == ['opponent'] and r[1]['alt']['opponent'] == 'Paul Sampson', 'a name read differently is marked, with the other reading')
        check(r[2]['unsure'] == ['date'], 'a date before the previous bout is marked')

        # ---- the boxer checks it, on a phone
        p2.reload(); p2.wait_for_timeout(1500); p2.get_by_role('tab', name='Boxing book').click(); p2.get_by_role('button', name='Check the results').click()
        d = p2.get_by_role('dialog', name='Record of bouts'); d.wait_for(); p2.wait_for_timeout(700); fits(p2, 'checking on a phone')
        if SHOT: p2.screenshot(path=SHOT + '-check.png'); d.get_by_test_id('book-row').nth(1).scroll_into_view_if_needed(); p2.screenshot(path=SHOT + '-check2.png')
        go = d.get_by_role('button', name='Confirm these results'); check(go.is_disabled() and d.get_by_text('2 lines left to check').is_visible(), 'marked lines must be looked at first')
        r2 = d.get_by_test_id('book-row').nth(1); r2.get_by_role('button', name='Paul Sampson').click(); r2.get_by_label('City').fill('Gatineau')
        r3 = d.get_by_test_id('book-row').nth(2); r3.get_by_label('Date').fill('2019-05-05')
        check(go.is_enabled(), 'corrected: it can be confirmed'); go.click(); p2.wait_for_timeout(1500)
        check(p2.locator('#s-boxing-book').get_by_text('Not verified', exact=True).first.is_visible(), 'the results show as not verified'); fits(p2, 'results on a phone')
        st, j, _ = api(p, 'books?boxer=' + liam); check([x['status'] for x in j['bouts']] == ['self'] * 3 and j['pages'][0]['rows'][1]['bottom'] > 0, 'three results, not verified')
        l = option('bcp_book_learned'); m = list(l['months'].values())[0]
        check('paul samplon' in l['names'] and any(x['right'] == 'Gatineau' for x in l['fix'].values()) and m['wrong'] == 3, 'the three corrections are remembered')
        check(json.loads(php('echo wp_json_encode(BCP_Books::lessons());')) == [], 'one person’s correction is not taught to the reader yet')

        # ---- the NSO verifies it
        from navhelp import open_section
        nso.reload(); nso.wait_for_timeout(1500); before = php('echo 1;'); open_section(nso, 'Approvals'); nso.wait_for_timeout(500); nso.get_by_role('tab', name='Boxing books').click(); nso.wait_for_timeout(800)
        if SHOT: nso.screenshot(path=SHOT + '-queue.png')
        nso.get_by_role('button', name='Check and verify').first.click(); d = nso.get_by_role('dialog', name='Record of bouts'); d.wait_for(); nso.wait_for_timeout(600)
        if SHOT: nso.screenshot(path=SHOT + '-verify.png')
        d.get_by_role('button', name='Verify these results').click(); nso.wait_for_timeout(1200)
        check(nso.get_by_text('No pages to verify.').is_visible(), 'the queue is empty again')
        nso.get_by_role('button', name='Automatic reading').click(); nso.wait_for_timeout(700); check(nso.get_by_text('Automatic reading is on.').is_visible(), 'the reader’s settings and figures open')
        if SHOT: nso.screenshot(path=SHOT + '-reader.png')
        st, j, _ = api(p, 'books?boxer=' + liam); check([x['status'] for x in j['bouts']] == ['verified'] * 3, 'the three results are verified')
        check([x['is'] for x in json.loads(php('echo wp_json_encode(BCP_Books::lessons());'))][:1] == ['Gatineau'], 'what an administrator confirms is taught to the reader')
        les = php('echo wp_json_encode(BCP_Books::lessons());'); check('Sampson' not in les, 'names are never part of what is sent')
        st, j, _ = api(p, f'books/page/{pid}/confirm', 'POST', {'rows': []}); check(st == 403, 'verified results can’t be changed by the boxer')
        st, j, _ = api(p, f'books/photo/{pid}', 'DELETE'); check(st == 403, 'nor the photo removed')
        p2.reload(); p2.wait_for_timeout(1500); p2.get_by_role('tab', name='Overview').click(); p2.wait_for_timeout(300); check(p2.get_by_text('Includes 3 verified from the paper boxing book').is_visible(), 'verified results count in the record')
        check(php(f'BCP_Store::get("s_users","{liam}"); echo count(array_filter(BCP_Store::all("s_events"), function($e){{return isset($e["book"]);}}));').strip() == '0', 'no competition is invented')

        # ---- medical pages are kept, never sent; the same page twice; failures
        shoot = '''$f = tempnam(sys_get_temp_dir(), "b"); copy("%s", $f); echo wp_json_encode(BCP_Books::add("%s", $f, array("id"=>"%s","name"=>"T"), array("boxerId"=>"%s")));'''
        photo = f'{tmp}/turned.jpg'; answers()
        med = json.loads(php(shoot % (photo, 'annual-medical', liam, liam))); php(f'BCP_Books::run_read("{med["id"]}");')
        check(med['status'] == 'stored' and option('test_book_sent') == [], 'a medical is stored and never sent to be read')
        st, _, _ = api(p, f'books/photo/{med["id"]}', 'DELETE'); check(st == 200, 'the boxer can remove their own document')
        again = json.loads(php(shoot % (photo, 'book-bouts', liam, liam)))['id']
        answers({'code': 529, 'raw': {}}, page(SECOND), {'raw': {'stop_reason': 'refusal', 'content': []}})
        php(f'BCP_Books::run_read("{again}");'); check(json.loads(php(f'echo wp_json_encode(BCP_Store::get("s_bookPages","{again}"));'))['status'] == 'reading', 'a busy service is tried again')
        php(f'BCP_Books::run_read("{again}");'); php(f'BCP_Books::run_read("{again}");')
        check(json.loads(php(f'echo wp_json_encode(BCP_Store::get("s_bookPages","{again}"));'))['status'] == 'read', 'one good reading is enough')
        st, j, _ = api(p, f'books/page/{again}/confirm', 'POST', {'rows': SECOND}); check(j['saved'] == 0 and j['twice'] == 3, 'the same page photographed twice adds nothing')
        bad = json.loads(php(shoot % (WPCLI, 'book-bouts', liam, liam))); check('errors' in bad, 'a file that isn’t a photo is refused')
        check(json.loads(php('echo wp_json_encode(array(BCP_Books::alike_score("EXEMPLOV Fabien","Fabien Exemplow"), BCP_Books::alike_score("Élodie Roy","roy elodie"), BCP_Books::alike_score("Marc Roy","Paul Blais")));'))[0] >= 85, 'names match in any order, with a slip of the pen')

        # ---- a photo taken by an official at a competition, and an account merged into another
        ev = lambda who: json.loads(php('$f = tempnam(sys_get_temp_dir(), "b"); copy("%s", $f); echo wp_json_encode(BCP_Books::event_add(77, array_merge(array("id"=>"a1","name"=>"X","first"=>"","last"=>"","dob"=>"","person"=>""), json_decode(base64_decode("%s"), true)), "scat", $f, "Officer"));' % (photo, base64.b64encode(json.dumps(who).encode()).decode())))
        e1 = ev({'person': '7499'}); e2 = ev({'first': 'liam', 'last': 'TREMBLAY', 'dob': '2001-03-14'}); e3 = ev({'first': 'Liam', 'last': 'Tremblay', 'dob': '2001-03-15'})
        check([e1['member'], e2['member'], e3['member']] == [True, True, False], 'the official’s photo finds the boxer by person number, or by name and date of birth')
        st, j, _ = api(p, 'books?boxer=' + liam); check(sum(x['official'] for x in j['pages']) == 2, 'and is in the boxer’s book')
        st, _, _ = api(p, f'books/photo/{e1["id"]}', 'DELETE'); check(st == 403, 'the boxer can’t remove an official’s photo')
        check(php('echo count(BCP_Books::event_photos(77)["a1"]) . count(BCP_Books::event_photos(78));').strip() == '30' and 'errors' in json.loads(php(f'echo wp_json_encode(BCP_Books::event_file(78, "{e1["id"]}", true));')), 'only that competition’s stations reach it')
        php('do_action("bcp_after_write", "s_users", "u-x", array(), array("id"=>"u-x","mergeLog"=>array(array("from"=>"%s"))), array());' % liam)
        check(php('global $wpdb; echo substr_count(wp_json_encode(BCP_Store::all("s_bookPages")), "u-x");').strip() == str(len(j['pages'])), 'a merged account’s book follows to the account that is kept')

        # ---- batches for an ordinary Claude account: no key, no charge for each page
        st, j, _ = api(nso, 'books/reader', 'POST', {'removeKey': True}); check(not j['hasKey'] and not j['on'], 'the key is removed')
        php('foreach (BCP_Store::all("s_bookPages") as $p) { BCP_Store::put("s_bookPages", $p["id"], null); }')
        ids = [json.loads(php(shoot % (photo, k, liam, liam)))['id'] for k in ('book-bouts', 'annual-medical', 'book-bouts')]
        php('$f = tempnam(sys_get_temp_dir(), "b"); copy("%s", $f); BCP_Books::event_add(78, array("id"=>"a9","name"=>"Lyam Tremblay","first"=>"Lyam","last"=>"Tremblay","dob"=>"1990-01-01","person"=>""), "book-bouts", $f, "Officer");' % photo)
        php('$f = tempnam(sys_get_temp_dir(), "b"); copy("%s", $f); BCP_Books::event_add(78, array("id"=>"a9","name"=>"Lyam Tremblay","first"=>"Lyam","last"=>"Tremblay","dob"=>"1990-01-01","person"=>""), "scat", $f, "Officer");' % photo)
        for path, m in (('books/batch', 'POST'), ('books/batch/answer', 'POST'), ('books/batch/AAAA', 'GET'), ('books/batch/AAAA/pdf', 'GET'), ('books/batch/AAAA', 'DELETE')):
            st, _, _ = api(p, path, m, {} if m == 'POST' else None); check(st == 403, f'batches are for NSO Administrators only ({m} {path})')
        nso.reload(); nso.wait_for_timeout(1500); open_section(nso, 'Approvals'); nso.wait_for_timeout(500); nso.get_by_role('tab', name='Boxing books').click(); nso.wait_for_timeout(800)
        box = nso.get_by_test_id('book-batches'); check(box.get_by_text('3 pages to read').is_visible(), 'three pages of bouts wait, not the medical or the SCAT')
        check(nso.get_by_text('Not matched to a boxer').count() == 1, 'the photo of an athlete who wasn’t found is in the queue too')
        if SHOT: nso.screenshot(path=SHOT + '-batchqueue.png')
        box.get_by_role('button', name='Make a batch').click(); d = nso.get_by_role('dialog', name=re.compile('^Batch ')); d.wait_for(); code = re.search('Batch ([A-Z]{4})', d.inner_text()).group(1)
        with nso.expect_download() as dl: d.get_by_role('button', name='Download the photos (PDF)').click()
        pdf = open(dl.value.path(), 'rb').read(); check(pdf[:5] == b'%PDF-' and pdf.count(b'/Type /Page ') == 9 and all(f'{code}-0{i}'.encode() in pdf for i in (1, 2, 3)), 'one PDF: three pictures of each photo, with its code')
        x = pdf.rindex(b'startxref'); at = int(pdf[x + 9:].split()[0]); check(pdf[at:at + 4] == b'xref' and pdf[int(pdf[at:].split(b'\n')[3].split()[0]):].startswith(b'1 0 obj'), 'and its table of contents is right')
        d.get_by_role('button', name='Show the message').click(); msg = d.get_by_label('Message for Claude').input_value()
        check(f'{code}-01' in msg and '"was_read_as":"Gatinau"' in msg and 'Tremblay' not in msg and 'Sampson' not in msg and 'Tremblay' not in pdf.decode('latin1') and 'Tremblay' not in dl.value.suggested_filename, 'the message has the lessons learned, and nobody’s name')
        if SHOT: d.get_by_role('button', name='Hide the message').click(); nso.screenshot(path=SHOT + '-batch.png')
        line = lambda i, rows, **k: json.dumps({'page': f'{code}-0{i}', 'is_bout_page': True, 'rows': rows, **k})
        area = d.get_by_label('Claude’s answer'); load = d.get_by_role('button', name='Load the answer')
        area.fill('I could not read it, sorry {no}.'); load.click(); nso.wait_for_timeout(600); check(d.get_by_text('No results were found in this text').is_visible() and area.input_value() != '', 'an answer without results is refused, and the text stays')
        area.fill('Here you are:\n```json\n' + line(2, [row(1, 7, '2020-02-02', 'Remi "Le {Roc}" Fictif', 'win')]) + '\n' + line(1, FIRST) + '\n' + '{"page":"ZZZZ-01","is_bout_page":true,"rows":[]}\n' + line(3, FIRST)[:200]); load.click(); nso.wait_for_timeout(900)
        t = d.inner_text(); check('2 pages read.' in t and f'Still missing: {code}-03.' in t and 'ZZZZ-01' in t, 'an answer that was cut off: the complete photos are loaded, the rest is named')
        if SHOT: nso.screenshot(path=SHOT + '-loaded.png')
        both = json.loads(php('echo wp_json_encode(array(BCP_Store::get("s_bookPages","%s"), BCP_Store::get("s_bookPages","%s")));' % (ids[0], ids[2])))
        by = {q['code'][-1]: q for q in both}; check(by['1']['rows'][0]['opponent'] == 'Marc Exemple' and by['2']['rows'][0]['opponent'] == 'Remi "Le {Roc}" Fictif' and by['1']['boxerId'] == liam, 'each result is with its own photo, whatever the order')
        area.fill(line(1, FIRST)); load.click(); nso.wait_for_timeout(600); check('Already loaded before: 1.' in d.inner_text(), 'the same answer twice isn’t a second reading')
        area.fill(json.dumps([json.loads(line(1, SECOND)), json.loads(line(3, FIRST))], indent=2)); load.click(); nso.wait_for_timeout(700); t = d.inner_text()
        check('Second reading added to 1' in t and '1 page read.' in t and 'Still missing' not in t, 'a second reading, and the missing photo, in another layout')
        q1 = json.loads(php('echo wp_json_encode(BCP_Store::get("s_bookPages","%s"));' % by['1']['id'])); check(q1['rows'][1]['alt']['opponent'] == 'Paul Sampson', 'what the two readings disagree on is marked')
        st, j, _ = api(p, 'books?boxer=' + liam); check('Fictif' not in json.dumps(j['bouts']) and 'answers' not in json.dumps(j), 'nothing is a result before a person has checked it')
        d.get_by_role('button', name='Close').last.click(); nso.wait_for_timeout(700)
        nso.get_by_role('button', name='Choose the boxer').click(); d = nso.get_by_role('dialog', name='Choose the boxer'); d.get_by_role('button', name=re.compile('Liam Tremblay')).click(); d.get_by_text('Change').wait_for()
        if SHOT: nso.screenshot(path=SHOT + '-who.png')
        d.get_by_role('button', name='Add to this boxer').click(); nso.wait_for_timeout(1200); check(nso.get_by_text('Not matched to a boxer').count() == 0 and nso.get_by_role('button', name='Check and verify').count() == 3, 'the athlete’s photo goes to the boxer who is chosen')
        st, j, _ = api(p, 'books?boxer=' + liam); check(sorted(x['kind'] for x in j['pages'] if x['official']) == ['book-bouts', 'scat'], 'with the other photos taken of them there')
        st, _, _ = api(p, f'books/page/{ids[0]}/boxer', 'POST', {'boxerId': liam}); check(st == 404, 'a boxer can’t move photos')
        st, j, _ = api(nso, f'books/page/{by["1"]["id"]}/confirm', 'POST', {'rows': [row(1, 1, '2021-02-03', 'Rene Inventé', 'win')]}); check(j['saved'] == 1, 'an administrator verifies a page of the batch')
        st, j, _ = api(nso, 'books/queue'); check([b['pages'] for b in j['batches']['open']] == [2], 'and it leaves the batch')
        st, _, _ = api(nso, 'books/batch/' + code, 'DELETE'); st, j, _ = api(nso, 'books/queue'); check(j['batches']['open'] == [] and j['batches']['waiting'] == 0, 'a cancelled batch keeps what was read')
        nb = json.loads(php(shoot % (photo, 'book-bouts', liam, liam)))['id']; st, j, _ = api(nso, 'books/batch', 'POST', {'size': 5}); st, j, _ = api(nso, 'books/batch/answer', 'POST', {'text': '{"page":"%s-01","is_bout_page":false,"rows":[]}' % j['batch']}); check(j['none'] == 1, 'a photo without bouts is told apart')
        st, j, _ = api(p, f'books/page/{nb}/read', 'POST', {}); check(j['page']['status'] == 'manual' and api(nso, 'books/queue')[1]['batches']['waiting'] == 1, 'and can go back in the queue')
        ph = nso; ph.set_viewport_size({'width': 390, 'height': 844}); ph.get_by_role('button', name='Automatic reading').click(); ph.wait_for_timeout(400); ph.get_by_role('button', name='Close').last.click(); ph.wait_for_timeout(900); fits(ph, 'the queue on a phone')
        ph.get_by_role('button', name='Make a batch').click(); ph.get_by_role('dialog').wait_for(); ph.wait_for_timeout(500); fits(ph, 'a batch on a phone')
        if SHOT: ph.screenshot(path=SHOT + '-batchphone.png')

        # ---- a batch of any size: a file for every 15 photos
        ph.set_viewport_size({'width': 1366, 'height': 900})
        php('foreach (BCP_Store::all("s_bookPages") as $p) { BCP_Store::put("s_bookPages", $p["id"], null); }')
        php('for ($i = 0; $i < 104; $i++) { $f = tempnam(sys_get_temp_dir(), "b"); copy("%s", $f); BCP_Books::add("book-bouts", $f, array("id"=>"%s","name"=>"T"), array("boxerId"=>"%s","uploaded"=>true)); }' % (photo, liam, liam))
        nso.reload(); nso.wait_for_timeout(1500); open_section(nso, 'Approvals'); nso.wait_for_timeout(500); nso.get_by_role('tab', name='Boxing books').click(); nso.wait_for_timeout(1200)
        check(nso.get_by_label('Pages in a batch').locator('option').all_inner_texts() == ['15 pages', '30 pages', '60 pages', 'All of them'], 'a batch can have all pages that wait')
        nso.get_by_test_id('book-batches').get_by_role('button', name='Make a batch').click(); d = nso.get_by_role('dialog', name=re.compile('^Batch ')); d.wait_for(); code = re.search('Batch ([A-Z]{4})', d.inner_text()).group(1)
        fl = d.get_by_role('list', name='Files of this batch').get_by_role('listitem'); check('104 pages' in d.inner_text() and fl.count() == 7 and '0 of 15 read' in fl.nth(0).inner_text() and '0 of 14 read' in fl.nth(6).inner_text(), '104 photos make seven files')
        with nso.expect_download() as dl: fl.nth(6).get_by_role('button', name='Download').click()
        pdf = open(dl.value.path(), 'rb').read(); check(pdf.count(b'/Type /Page ') == 42 and f'{code}-91:'.encode() in pdf and f'{code}-104:'.encode() in pdf and f'{code}-90:'.encode() not in pdf, 'the last one has photos 91 to 104, in order')
        one = lambda i: json.dumps({'page': f'{code}-{i:02d}', 'is_bout_page': True, 'rows': FIRST})
        d.get_by_label('Claude’s answer').fill('\n'.join(one(i) for i in range(91, 104))); d.get_by_role('button', name='Load the answer').click(); d.get_by_text('13 pages read.').wait_for()
        check(f'Still missing: {code}-104.' in d.inner_text(), 'only what is missing from the files that were loaded is named'); nso.wait_for_timeout(1500); check('13 of 14 read' in fl.nth(6).inner_text(), 'and each file shows how far it is')
        d.get_by_label('Claude’s answer').fill('\n'.join(one(i) for i in list(range(1, 31)) + [104])); d.get_by_role('button', name='Load the answer').click(); d.get_by_text('31 pages read.').wait_for(); nso.wait_for_timeout(1500)
        check('Still missing' not in d.inner_text() and [i for i in range(7) if 'Download' in fl.nth(i).inner_text() and '\nRead' in fl.nth(i).inner_text()] == [0, 1, 6], 'answers of several files at once')
        if SHOT: nso.screenshot(path=SHOT + '-files.png')
        nso.set_viewport_size({'width': 390, 'height': 844}); nso.wait_for_timeout(400); fits(nso, 'a batch with several files on a phone')
        if SHOT: nso.screenshot(path=SHOT + '-filesphone.png')
        nso.set_viewport_size({'width': 1366, 'height': 900})

        # ---- many photos at once, from a computer
        php('foreach (BCP_Store::all("s_bookPages") as $p) { BCP_Store::put("s_bookPages", $p["id"], null); }')
        root = os.path.join(tmp, 'Books'); good = open(photo, 'rb').read()
        for i, n in enumerate(('TREMBLAY Liam/IMG_1.jpg', 'TREMBLAY Liam/TREMBLAY Liam.jpg', 'INCONNU Rémi/IMG_3.jpg', 'INCONNU Rémi/IMG_4.jpg', 'INCONNU Rémi/notes.txt', 'TREMBLAY Liam/.DS_Store')):
            os.makedirs(os.path.dirname(os.path.join(root, n)), exist_ok=True); open(os.path.join(root, n), 'wb').write(good + bytes([i]))   # each file a little different
        with zipfile.ZipFile(f'{tmp}/b.zip', 'w', zipfile.ZIP_DEFLATED) as z:
            for d0, _, fs in os.walk(root):
                for f in fs: z.write(os.path.join(d0, f), os.path.relpath(os.path.join(d0, f), tmp))
            z.writestr('__MACOSX/Books/TREMBLAY Liam/._IMG_1.jpg', b'x'); z.writestr('Books/TREMBLAY Liam/IMG_9.jpg', b'not a photo')
        for path in ('books/match', 'books/photo'):
            st, _, _ = api(p, path, 'POST', {'names': ['Liam'], 'upload': 1, 'name': 'X', 'boxerId': ''}); check(st == 403, 'only NSO Administrators upload for others ' + path)
        nso.set_viewport_size({'width': 1366, 'height': 900}); nso.reload(); nso.wait_for_timeout(1500); open_section(nso, 'Approvals'); nso.wait_for_timeout(500); nso.get_by_role('tab', name='Boxing books').click(); nso.wait_for_timeout(800)
        check(nso.get_by_text('0 pages to read').is_visible(), 'with an empty queue, the upload is still offered')
        def upload(label, what):
            nso.get_by_role('button', name='Upload photos').click(); d = nso.get_by_role('dialog', name='Upload photos of boxing books'); d.get_by_label(label).set_input_files(what); d.get_by_test_id('upload-group').first.wait_for(); return d
        d = upload('Choose a folder', root); g = d.get_by_test_id('upload-group'); t = g.all_inner_texts()
        check(len(t) == 2 and 'Liam Tremblay' in t[1] and 'Matched' in t[1] and '1 of bouts, 1 other' in t[1] and 'Matched' not in t[0] and '2 of bouts, 0 other' in t[0], 'a folder for each boxer: one is matched by name, the other has to be chosen')
        go = d.get_by_role('button', name='Upload 4 photos'); check(go.is_disabled(), 'nothing is uploaded before every boxer is looked at')
        if SHOT: nso.screenshot(path=SHOT + '-upload.png')
        nso.set_viewport_size({'width': 390, 'height': 844}); nso.wait_for_timeout(400); fits(nso, 'the upload on a phone'); nso.set_viewport_size({'width': 1366, 'height': 900})
        d.get_by_role('button', name='Choose later').click(); go.click(); d.get_by_role('button', name='Finished').wait_for(timeout=60000)
        check('Photos added: 4.' in d.inner_text(), 'four photos uploaded'); d.get_by_role('button', name='Finished').click(); nso.wait_for_timeout(800)
        pg = json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_bookPages")));'))
        check(sorted((x['kind'], x['boxerId'] == liam, x['status']) for x in pg) == [('book-bouts', False, 'manual')] * 2 + [('book-bouts', True, 'manual'), ('book-id', True, 'stored')], 'the bouts are in the queue; the page with the boxer’s photo is only kept')
        check(nso.get_by_text('3 pages to read').is_visible() and nso.get_by_text('Not matched to a boxer').count() == 2, 'the queue shows them')
        d = upload('Choose photos or a ZIP file', f'{tmp}/b.zip'); check('2 of bouts, 1 other' in d.inner_text(), 'a ZIP of the folders works too')
        d.get_by_role('button', name='Choose later').click(); d.get_by_role('button', name='Upload 5 photos').click(); d.get_by_role('button', name='Finished').wait_for(timeout=60000); t = d.inner_text()
        check('Already uploaded before, so left out: 4.' in t and 'IMG_9.jpg' in t and 'can’t be opened' in t, 'the same photos aren’t added twice, and a broken one is named')
        d.get_by_role('button', name='Finished').click(); nso.wait_for_timeout(600)
        nso.get_by_role('button', name='Choose the boxer').first.click(); d = nso.get_by_role('dialog', name='Choose the boxer'); d.get_by_label('Find a registered participant').fill('Maya'); d.get_by_role('button', name='Add', exact=True).first.click(); d.get_by_role('button', name='Add to this boxer').click(); nso.wait_for_timeout(1000)
        check(nso.get_by_text('Not matched to a boxer').count() == 0, 'a boxer chosen later gets all photos under that name')

        # ---- whose book: a coach, or a boxer from an earlier season
        nso.set_viewport_size({'width': 1366, 'height': 900}); php('foreach (BCP_Store::all("s_bookPages") as $p) { BCP_Store::put("s_bookPages", $p["id"], null); }')
        coach = json.loads(php('foreach (BCP_Store::all("s_users") as $u) { if ($u["role"]==="coach" && empty($u["roles"])) { echo wp_json_encode(array($u["id"], $u["firstName"], $u["lastName"])); break; } }'))
        root = os.path.join(tmp, 'Old')
        for i, n in enumerate((f'{coach[2].upper()} {coach[1]}/a.jpg', 'ANCIEN Jean Rémi/b.jpg')):
            os.makedirs(os.path.dirname(os.path.join(root, n)), exist_ok=True); open(os.path.join(root, n), 'wb').write(good + bytes([90 + i]))
        nso.reload(); nso.wait_for_timeout(1500); open_section(nso, 'Approvals'); nso.wait_for_timeout(500); nso.get_by_role('tab', name='Boxing books').click(); nso.wait_for_timeout(800)
        d = upload('Choose a folder', root); g1 = d.get_by_test_id('upload-group').filter(has_text='ANCIEN'); g2 = d.get_by_test_id('upload-group').filter(has_text=coach[2].upper())
        check('Matched' not in g2.inner_text() and g2.get_by_role('button', name=re.compile(f'{coach[1]} {coach[2]}.*Coach')).count() == 1, 'a coach with that name is suggested, not chosen by itself')
        g2.get_by_role('button', name=re.compile(f'{coach[1]} {coach[2]}.*Coach')).click()
        g1.get_by_role('button', name='Add a former member').click(); f = d.get_by_test_id('former-member')
        check(f.get_by_label('First name').input_value() == 'Jean Rémi' and f.get_by_label('Last name').input_value() == 'Ancien', 'the names come from the folder'); add = f.get_by_role('button', name='Add and choose'); check(add.is_disabled(), 'the province is needed')
        f.get_by_label('Province or territory').select_option('QC'); f.get_by_label('Last Trackie membership number').fill('QC-2025-SR-M-54321-98765')
        if SHOT: nso.screenshot(path=SHOT + '-former.png')
        nso.set_viewport_size({'width': 390, 'height': 844}); nso.wait_for_timeout(400); fits(nso, 'adding a former member on a phone'); nso.set_viewport_size({'width': 1366, 'height': 900})
        mails = lambda: php('echo count(BCP_Store::all("s_outbox"));'); before = mails()
        add.click(); g1.get_by_text('Jean Rémi Ancien, QC').wait_for(); d.get_by_role('button', name='Upload 2 photos').click(); d.get_by_role('button', name='Finished').wait_for(timeout=60000); check('Photos added: 2.' in d.inner_text(), 'both books are uploaded'); d.get_by_role('button', name='Finished').click()
        who = lambda: json.loads(php('foreach (BCP_Store::all("s_users") as $u) { if ($u["lastName"]==="Ancien") { echo wp_json_encode($u); } }')); u = who()
        check(u['status'] == 'former' and u['membershipId'] == '54321' and u['email'] == '' and u['paperBook'] and mails() == before, 'the former member has a record with their number, and gets no email')
        check(json.loads(php('echo wp_json_encode(BCP_Store::get("s_users", "%s"));' % coach[0]))['role'] == 'coach', 'the coach is still only a coach')
        st, j, _ = api(nso, 'books/former', 'POST', {'firstName': 'jean remi', 'lastName': 'ANCIEN', 'province': 'ON'}); check(st == 409 and j['code'] == 'bcp_same', 'the same name isn’t added twice by mistake')
        st, j, _ = api(nso, 'books/former', 'POST', {'firstName': 'X', 'lastName': 'Y', 'province': 'ON', 'lastMemberNo': '54321'}); check(st == 409 and j['code'] == 'bcp_person', 'nor the same number')
        st, _, _ = api(p, 'books/former', 'POST', {'firstName': 'X', 'lastName': 'Y', 'province': 'ON'}); check(st == 403, 'only NSO Administrators add former members')
        for x in json.loads(php('echo wp_json_encode(array_values(BCP_Store::all("s_bookPages")));')):
            st, j, _ = api(nso, f'books/page/{x["id"]}/confirm', 'POST', {'rows': [row(1, 1, '2009-02-03', 'Rene Inventé', 'win')]}); check(st == 200 and j['saved'] == 1, 'the results are verified')
        nso.reload(); nso.wait_for_timeout(1500)
        for name in ('Jean Rémi Ancien', f'{coach[1]} {coach[2]}'):
            open_section(nso, 'Registered Participants'); nso.wait_for_timeout(700); t = nso.get_by_role('tab', name='Registered Participant directory'); t.count() and t.click()
            nso.locator('input[aria-label^="Search registered"]:visible, input[placeholder*="Search"]:visible').first.fill(name.split()[-1]); nso.wait_for_timeout(600); r = nso.get_by_role('row').filter(has_text=name)
            if name.startswith('Jean'): check('Former member' in r.inner_text() and 'No membership' in r.inner_text() and r.get_by_role('button', name='Activate').count() == 0, 'the directory shows a former member')
            if SHOT: nso.screenshot(path=SHOT + '-dir.png')
            r.get_by_role('button', name='Open Record Book').click(); nso.wait_for_timeout(1500); t = nso.inner_text('body'); check(name in t and 'NaN' not in t and 'Invalid' not in t, f'the Record Book of {"a former member" if name.startswith("Jean") else "a coach"} opens')
            if SHOT: nso.screenshot(path=SHOT + '-rb.png')
            nso.get_by_role('button', name=re.compile('Back to Registered')).click(); nso.wait_for_timeout(500)
        php('BCP_Trackie_Sync::import(array(array("MEMBER #"=>"QC-2027-SR-M-54321-99999","FIRST NAME"=>"Jean Rémi","LAST NAME"=>"Ancien","MEMBERSHIP TYPE"=>"Senior","SEASON YEAR"=>"2027","NSO EXPIRY"=>"2027-12-31","INDIVIDUAL EMAIL"=>"jean@example.com","DATE OF BIRTH"=>"1990-05-06","GENDER"=>"M","CLUB NAME"=>"Club X")));')
        u = who(); check(u['status'] == 'invited' and 'nonMember' not in u and u['email'] == 'jean@example.com' and u['dob'] == '1990-05-06' and u.get('activation'), 'registered again: the record becomes their account, with a welcome email')

        # ---- French
        p2.evaluate('localStorage.length'); fr = sign_in(b, 'liam.tremblay@example.ca', **PHONE); fr.goto(BASE + '/portal/?lang=fr'); fr.wait_for_timeout(1800)
        if fr.get_by_role('tab', name='Livret de boxe').count() == 0:
            fr.locator('button:has-text("FR")').first.click(); fr.wait_for_timeout(500)
        fr.get_by_role('tab', name='Livret de boxe').click(); check(fr.get_by_role('button', name='Photographier les combats').is_visible(), 'in French too'); fits(fr, 'French on a phone')
        for x in (p, p2, nso, fr): check(not x.errs, 'no page errors ' + str(x.errs[:2]))
        cam.close(); b.close()
finally:
    os.remove(mu)
print('FAILURES:', fails) if fails else print('ALL PASS'); sys.exit(1 if fails else 0)
