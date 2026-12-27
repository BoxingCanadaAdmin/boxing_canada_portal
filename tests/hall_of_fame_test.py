"""Hall of Fame (hall-of-fame/boxing-canada-hall-of-fame) in a real browser: list, profile, French, shortcode, another website,
suggestions that show nowhere before they are approved, editing, and who may do what. Needs the test site (tests/setup-wordpress.sh,
tests/sync-plugin.sh, served on localhost:8080) and Playwright. CHROME=/usr/bin/google-chrome uses that browser instead of
Playwright's own. The Hall of Fame of the test site is emptied first."""
import http.server, io, json, os, struct, subprocess, threading, zlib
from playwright.sync_api import sync_playwright

HERE = os.path.dirname(os.path.abspath(__file__))
SITE = os.environ.get('SITE') or 'http://localhost:8080'
fails = []

def ok(what, got, want=True):
    if got == want: print('ok  ', what)
    else: fails.append(what); print('FAIL', what, '- got', repr(got), 'want', repr(want))
def wp(code):
    r = subprocess.run(['php', HERE + '/wpcli.php', code], capture_output=True, text=True)
    if 'Fatal' in r.stdout + r.stderr: print('PHP:', (r.stdout + r.stderr)[-1500:])
    return r.stdout
def js(code): return json.loads(wp('echo json_encode(' + code + ');') or 'null')
def png(r, g, b, w=300, h=360):   # a plain picture
    raw = (b'\0' + bytes([r, g, b]) * w) * h
    part = lambda k, d: struct.pack('>I', len(d)) + k + d + struct.pack('>I', zlib.crc32(k + d))
    return b'\x89PNG\r\n\x1a\n' + part(b'IHDR', struct.pack('>IIBBBBB', w, h, 8, 2, 0, 0, 0)) + part(b'IDAT', zlib.compress(raw)) + part(b'IEND', b'')

wp('''activate_plugin("boxing-canada-portal/boxing-canada-portal.php"); activate_plugin("boxing-canada-hall-of-fame/boxing-canada-hall-of-fame.php");
foreach(["ann"=>"Ann Coach","bob"=>"Bob Judge"] as $l=>$n){ if(!username_exists($l)) wp_insert_user(["user_login"=>$l,"user_pass"=>"pw","user_email"=>"$l@example.org","display_name"=>$n,"role"=>"subscriber"]); }
global $wpdb; foreach(["members","versions","suggestions"] as $t) $wpdb->query("DELETE FROM {$wpdb->prefix}bchof_$t");
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%bchof%'");
BCHOF_Store::save_settings(["suggest"=>true,"embed"=>true,"reviewers"=>"ann@example.org","notify"=>""] + BCHOF_Store::settings());
foreach([["Test","Boxer","2001",["athlete"],"shown"],["Éloïse","Côté-O’Neil","2010",["coach","builder"],"shown"],["Hidden","Person","2020",["athlete"],"hidden"]] as $m)
  BCHOF_Store::add(["first"=>$m[0],"last"=>$m[1],"year"=>$m[2],"cats"=>$m[3],"bio"=>"First line.\\nSecond line.","bio_fr"=>"Première ligne.\\nDeuxième ligne.","notes"=>"secret note","links"=>[["url"=>"https://example.org/x","title"=>"A story","title_fr"=>"Une histoire"]]],"test",$m[4]);
if(!get_page_by_path("hof-test")) wp_insert_post(["post_type"=>"page","post_status"=>"publish","post_name"=>"hof-test","post_title"=>"Our Hall","post_content"=>"[boxing_canada_hall_of_fame]"]);''')
COOKIE = lambda who: json.loads(wp('$u=get_user_by("login","%s"); $e=time()+86400; $t=WP_Session_Tokens::get_instance($u->ID)->create($e); echo json_encode([LOGGED_IN_COOKIE=>wp_generate_auth_cookie($u->ID,$e,"logged_in",$t)]);' % who))
doc = lambda: js('BCHOF_Store::by_slug("test-boxer")["doc"]')

OTHER = '<!doctype html><html lang="en"><body><h1>Another website</h1><script async src="%s/wp-content/plugins/boxing-canada-hall-of-fame/assets/embed.js" data-src="%s/hall-of-fame/?embed=1" data-lang="fr"></script></body></html>' % (SITE, SITE)
class Other(http.server.BaseHTTPRequestHandler):
    def do_GET(self): self.send_response(200); self.send_header('Content-Type', 'text/html'); self.end_headers(); self.wfile.write(OTHER.encode())
    def log_message(self, *a): pass
srv = http.server.HTTPServer(('127.0.0.1', 0), Other); threading.Thread(target=srv.serve_forever, daemon=True).start()

with sync_playwright() as pw:
    b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None, args=['--no-sandbox'])
    errors = []
    def open_as(who=None, lang='en', size=(1200, 900)):
        c = b.new_context(viewport={'width': size[0], 'height': size[1]}, base_url=SITE)
        c.add_cookies([{'name': 'btm_lang', 'value': lang, 'url': SITE}] + ([{'name': k, 'value': v, 'url': SITE} for k, v in COOKIE(who).items()] if who else []))
        p = c.new_page(); p.on('pageerror', lambda e: errors.append(str(e))); p.on('console', lambda m: 'No French' in m.text and errors.append(m.text))
        return p

    # the list and a profile
    p = open_as(); p.goto('/hall-of-fame/')
    ok('two members show, the hidden one does not', p.locator('.bchof-card').count(), 2)
    p.fill('[name=q]', 'cote oneil'); ok('search without accents or apostrophe', p.locator('.bchof-grid > li:visible').count(), 1)
    p.fill('[name=q]', ''); p.select_option('[name=cat]', 'athlete'); ok('category filter', p.locator('.bchof-grid > li:visible').get_attribute('data-name'), 'boxer test')
    p.select_option('[name=cat]', ''); p.locator('.bchof-card', has_text='Boxer').click(); p.wait_for_url('**/test-boxer/')
    body = p.locator('body').inner_text()
    ok('profile with biography and link', 'First line.' in body and p.locator('.bchof-links a').get_attribute('href') == 'https://example.org/x')
    ok('notes are not public', 'secret note' in p.content() or 'secret note' in p.request.get('/wp-json/bchof/v1/members/test-boxer').text(), False)
    ok('hidden profile answers 404', p.goto('/hall-of-fame/hidden-person/').status, 404)
    f = open_as(lang='fr', size=(390, 844)); f.goto('/hall-of-fame/test-boxer/')
    ok('French profile', 'Première ligne.' in f.locator('body').inner_text() and 'Une histoire' in f.locator('body').inner_text())
    ok('no sideways scrolling on a phone', f.evaluate('document.documentElement.scrollWidth <= innerWidth'))

    # a suggestion with text, link and photo
    p.goto('/hall-of-fame/test-boxer/'); p.click('.bchof-ask a'); p.wait_for_selector('.bchof-form')
    p.click('.bchof-form [type=submit]'); ok('name and email are required', p.locator('.bchof-thanks').is_hidden())
    p.click('.bchof-start'); p.fill('[name=text]', 'First line.\nSecond line, corrected.\n<script>window.bad=1</script>')
    p.fill('[name="url[]"]', 'https://example.org/new'); p.fill('[name="url_title[]"]', 'New story')
    p.set_input_files('.bchof-pick input', [{'name': 'h.png', 'mimeType': 'image/png', 'buffer': png(200, 40, 40)}, {'name': 'b.png', 'mimeType': 'image/png', 'buffer': png(40, 40, 200, 640, 400)}])
    p.locator('.bchof-photo select').nth(0).select_option('head'); p.locator('.bchof-photo select').nth(1).select_option('boxing')
    p.fill('[name=name]', 'Dana Visitor'); p.fill('[name=email]', 'dana@example.org')
    p.click('.bchof-form [type=submit]'); ok('rights must be confirmed for photos', p.locator('.bchof-thanks').is_hidden())
    p.check('[name=rights]'); p.click('.bchof-form [type=submit]'); p.wait_for_selector('.bchof-thanks:visible')
    s = js('BCHOF_Suggest::all("waiting")'); photo = [x for x in s[0]['items'] if x['type'] == 'photo'][0]['file']
    ok('one suggestion with four parts waits', (len(s), len(s[0]['items'])), (1, 4))
    d = doc(); ok('nothing changed on the profile', (d['bio'], len(d['links']), len(d['photos'])), ('First line.\nSecond line.', 1, 0))
    urls = [js('BCHOF_Photos::url("%s")' % photo), '/hall-of-fame/?photo=' + photo, '/wp-content/uploads/boxing-canada-hall-of-fame/photos/' + photo]
    ok('visitors cannot open the waiting photo', [p.request.get(u).headers.get('content-type', '').startswith('image/') for u in urls], [False] * 3)

    # approving
    m = open_as('ann'); m.goto('/hall-of-fame/manage/#suggestions'); m.click('.m-table a'); m.wait_for_selector('.m-item')
    ok('the change is marked', m.locator('.m-quote ins').count() > 0)
    ok('the photos show to the reviewer', m.evaluate("Promise.all([...document.querySelectorAll('.m-sent img')].map(i=>i.decode().then(()=>i.naturalWidth>0)))"), [True, True])
    yes, no = 'Approve and add to the profile', 'Decline'
    def step(title, button, sure=False):
        n = m.locator('.m-pill.ok, .m-pill.bad').count()
        m.locator('.m-item', has=m.locator('h3', has_text=title)).first.get_by_role('button', name=button, exact=True).click()
        if sure: m.locator('dialog').get_by_role('button', name=button, exact=True).click()
        return n
    def after(n): m.wait_for_function('n => document.querySelectorAll(".m-item .m-pill").length > n || !document.querySelector(".m-item")', arg=n)
    after(step('Text', yes)); after(step('Link', yes)); after(step('Photo', yes))
    d = doc()
    ok('approved text, link and photo are on the profile', ('Second line, corrected.' in d['bio'], len(d['links']), [x['slot'] for x in d['photos']]), (True, 2, ['head']))
    n = step('Photo', no, True); m.wait_for_selector('text=No suggestions are waiting.')
    ok('the declined photo is not on the profile', len(doc()['photos']), 1)
    p.goto('/hall-of-fame/test-boxer/')
    ok('visitors see it, and code in a text stays text', ('Second line, corrected.' in p.locator('body').inner_text(), p.evaluate('window.bad')), (True, None))
    ok('the approved photo shows', p.evaluate("document.querySelector('.bchof-head img').decode().then(()=>true)"))
    ok('the sender stays private', 'dana@example.org' in p.content(), False)

    # prepared texts from a file
    before = doc()
    entry = lambda member, **f: {'member': member, 'fields': f, 'links': [{'url': 'https://example.org/prepared', 'title': 'Prepared', 'title_fr': 'Préparé'}, {'url': 'https://example.org/x', 'title': 'Here already'}], 'sources': ['https://example.org/source', 'A book', 'javascript:alert(1)'], 'check': 'Is this right?'}
    prepared = lambda *l: {'name': 'texts.json', 'mimeType': 'application/json', 'buffer': json.dumps({'hall_of_fame': 'suggestions', 'from': 'Research', 'suggestions': list(l)}).encode()}
    good = prepared(entry('test-boxer', bio='A new life.', bio_fr='Une nouvelle vie.', last='Boxeur', cats=['coach', 'nonsense'], notes='not allowed'), entry('nobody-here', bio='x'))
    m.goto('/hall-of-fame/manage/#suggestions'); m.reload(); m.wait_for_selector('.m-load')
    m.set_input_files('.m-load input', {'name': 'x.json', 'mimeType': 'application/json', 'buffer': b'{"a":1}'}); m.wait_for_selector('.m-toast.bad'); ok('another file is refused', js('BCHOF_Suggest::waiting()'), 0)
    m.set_input_files('.m-load input', good); m.wait_for_selector('text=Suggestions added: 1. No profile found for: nobody-here.')
    s = js('BCHOF_Suggest::all("waiting")')
    ok('one suggestion, without the link that is there already', [x['type'] for x in s[0]['items']], ['profile', 'link'])
    ok('and only fields a file may change', s[0]['items'][0]['fields'], {'last': 'Boxeur', 'cats': ['coach'], 'bio': 'A new life.', 'bio_fr': 'Une nouvelle vie.'})
    ok('the profile has not changed', doc() == before)
    m.set_input_files('.m-load input', good); m.wait_for_selector('text=Already here before: 1.'); ok('the same file adds nothing twice', js('BCHOF_Suggest::waiting()'), 1)
    m.click('.m-table a'); m.wait_for_selector('.m-prepared'); ok('sources are links only for web addresses', m.locator('.m-sources a').count(), 1)
    ok('what is on the profile now shows beside it', 'On the profile now: First line.' in m.locator('.m-prepared').inner_text())
    m.locator('.m-prepared textarea').first.fill('A new life, edited.'); after(step('Profile', yes)); after(step('Link', no)); m.wait_for_selector('text=No suggestions are waiting.')
    d = doc(); ok('approved with the change', (d['bio'], d['bio_fr'], d['last'], d['cats'], d['notes'], len(d['links'])), ('A new life, edited.', 'Une nouvelle vie.', 'Boxeur', ['coach'], 'secret note', 2))
    m.set_input_files('.m-load input', good); m.wait_for_selector('text=Already here before: 1.'); ok('nor after a decision', js('BCHOF_Suggest::waiting()'), 0)
    wp('$x=BCHOF_Store::by_slug("test-boxer"); BCHOF_Store::save($x["id"],["last"=>"Boxer","cats"=>["athlete"]],$x["rev"],"test"); BCHOF_Suggest::load(json_decode(\'{"hall_of_fame":"suggestions","from":"R","suggestions":[{"member":"test-boxer","fields":{"born":"1950","born_fr":"1950","clubs":"A"}}]}\',true));')
    waits = js('BCHOF_Suggest::all("waiting")[0]["id"]')

    # editing by hand, earlier versions, two people at once, a new member
    i = js('BCHOF_Store::by_slug("test-boxer")["id"]')
    m.goto('/hall-of-fame/manage/#member/%d' % i); m.reload(); m.wait_for_selector('.m-save')
    m.get_by_role('button', name='Add a link').click(); m.locator('.m-link').last.locator('input').nth(0).fill('https://example.org/third')
    other = open_as('admin'); other.goto('/hall-of-fame/manage/#member/%d' % i); other.wait_for_selector('.m-save')
    m.locator('input[type=file]').set_input_files([{'name': 'x.png', 'mimeType': 'image/png', 'buffer': png(20, 120, 60, 500, 300)}]); m.wait_for_function('document.querySelectorAll(".m-photo").length===2')
    m.get_by_role('button', name='Save', exact=True).click(); m.wait_for_selector('.m-toast')
    d = doc(); ok('link and boxing photo added by hand', (len(d['links']), [x['slot'] for x in d['photos']]), (3, ['head', 'boxing']))
    other.locator('.m-three input').first.fill('Someone'); other.get_by_role('button', name='Save', exact=True).click(); other.wait_for_selector('.m-toast.bad')
    ok('a second person does not overwrite the first', doc()['first'], 'Test')
    m.wait_for_selector('.m-save'); m.click('details summary'); m.get_by_role('button', name='Go back to this version').first.click(); m.get_by_role('button', name='Put it back').click(); m.wait_for_timeout(1500)
    ok('back to the earlier version', len(doc()['links']), 2)
    m.goto('/hall-of-fame/manage/#member/new'); m.wait_for_selector('h1:has-text("Add a member")'); m.locator('.m-three input').nth(0).fill('New'); m.locator('.m-three input').nth(1).fill('Champion'); m.get_by_role('button', name='Add', exact=True).click(); m.wait_for_selector('text=Save and show to visitors')
    ok('a new member starts hidden', js('BCHOF_Store::by_slug("new-champion")["status"]'), 'hidden')
    m.click('text=Save and show to visitors'); m.wait_for_selector('text=Hide this profile'); p.goto('/hall-of-fame/'); ok('and shows once published', p.locator('.bchof-card').count(), 3)

    # all management screens in French
    g = open_as('admin', 'fr')
    for tab in ['members', 'suggestions', 'suggestions/%d' % waits, 'suggestions/done', 'share', 'settings', 'member/%d' % i, 'member/new']:
        g.goto('/hall-of-fame/manage/#' + tab); g.reload(); g.wait_for_selector('h1.bcu-title'); g.wait_for_timeout(300)

    # who may do what
    x = open_as('bob')
    st = lambda pg, path, h={}: pg.request.get('/wp-json/bchof/v1' + path, headers=h).status
    ok('visitors cannot reach management', (st(p, '/manage') in (401, 403), st(p, '/suggestions') in (401, 403)), (True, True))
    x.goto('/hall-of-fame/'); nonce = js('(function(){ wp_set_current_user(get_user_by("login","bob")->ID); return BCHOF_Access::manages(); })()')
    ok('a signed-in person without the access cannot either', (nonce, 'BCHOF_CFG' in x.request.get('/hall-of-fame/manage/').text()), (False, False))
    a = js('(function(){ wp_set_current_user(get_user_by("login","ann")->ID); return [BCHOF_Access::manages(), BCHOF_Access::settings()]; })()')
    ok('a reviewer approves but does not change the settings', a, [True, False])

    # in a page, and on another website
    p.goto('/hof-test/'); ok('shortcode shows the list', p.locator('.bchof-card').count(), 3)
    p.locator('.bchof-card', has_text='Boxer').click(); p.wait_for_selector('.bchof-profile'); ok('and the profile in the same page', '/hof-test/' in p.url)
    o = open_as(); o.goto('http://127.0.0.1:%d/' % srv.server_port); fr = o.frame_locator('iframe')
    ok('another website shows it, in French', fr.locator('h1').inner_text(), 'Panthéon de Boxe Canada')
    o.wait_for_timeout(600); h = o.evaluate('document.querySelector("iframe").offsetHeight'); inner = fr.locator('main').evaluate('e => e.getBoundingClientRect().height')
    ok('the frame takes the height of the list', abs(h - inner) < 30)
    fr.locator('.bchof-card', has_text='Boxer').click(); fr.locator('.bchof-profile').wait_for(); ok('a profile opens in the frame', fr.locator('.bchof-from a').count(), 1)
    wp('BCHOF_Store::save_settings(["embed"=>false] + BCHOF_Store::settings());'); r = p.request.get('/hall-of-fame/?embed=1')
    ok('switched off, other websites cannot show it', 'bchof-card' in r.text() and 'frame-ancestors' not in r.headers.get('content-security-policy', ''), False)
    wp('BCHOF_Store::save_settings(["embed"=>true] + BCHOF_Store::settings());')
    ok('no errors in the browser, no French missing', sorted(set(errors)), [])
    b.close()

print('\n%d failed' % len(fails) if fails else '\nAll passed'); raise SystemExit(1 if fails else 0)
