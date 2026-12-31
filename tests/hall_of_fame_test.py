"""Hall of Fame (hall-of-fame/boxing-canada-hall-of-fame) in a real browser: list, profile, French, shortcode, another website,
the national champions, the annual awards, suggestions that show nowhere before they are approved, editing, and who may do what. Needs the test site (tests/setup-wordpress.sh,
tests/sync-plugin.sh, served on localhost:8080) and Playwright. CHROME=/usr/bin/google-chrome uses that browser instead of
Playwright's own. The Hall of Fame of the test site is emptied first."""
import http.server, io, json, os, re, struct, subprocess, threading, zlib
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
global $wpdb; foreach(["members","versions","suggestions","champions","awards"] as $t) $wpdb->query("DELETE FROM {$wpdb->prefix}bchof_$t");
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%bchof%'"); delete_option("bchof_champions_loaded"); BCHOF_Champions::load_starting_list(); delete_option("bchof_champions_details"); BCHOF_Champions::add_details(); delete_option("bchof_champions_results"); BCHOF_Champions::add_results(); delete_option("bchof_awards_loaded"); BCHOF_Awards::load_starting_list();
BCHOF_Store::save_settings(["suggest"=>true,"embed"=>true,"reviewers"=>"ann@example.org","notify"=>"","hidden_levels"=>["u23","u19","u17"]] + BCHOF_Store::settings());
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
    # photos in a file: private until approved, never loaded twice, a broken one is counted
    import base64
    shot = lambda b, **k: dict(data=base64.b64encode(b).decode(), slot='head', caption='At home', caption_fr='À la maison', credit='A. Photographer', check='May we use it?', **k)
    pics = json.dumps({'hall_of_fame': 'suggestions', 'from': 'R', 'suggestions': [{'member': 'test-boxer', 'photos': [shot(png(1, 200, 1)), shot(b'<?php echo 1;')]}]})
    load = lambda: js("BCHOF_Suggest::load(json_decode('%s',true))" % pics)
    kept = doc()['photos']; old = js('BCHOF_Suggest::all("waiting")[0]["id"]'); r = load(); ok('a photo from a file waits, a broken one is counted', (r['added'], r['photos']), (1, 1))
    x = [s for s in js('BCHOF_Suggest::all("waiting")') if s['id'] != old][0]; pf = x['items'][0]['file']
    ok('visitors cannot open it yet', p.request.get(js('BCHOF_Photos::url("%s")' % pf)).headers.get('content-type', '').startswith('image/'), False)
    m.goto('/hall-of-fame/manage/#suggestions/%d' % x['id']); m.reload(); m.wait_for_selector('.m-sent')
    ok('its note and French caption show', ('May we use it?' in m.locator('.m-sent').inner_text(), m.locator('.m-sent input').nth(1).input_value()), (True, 'À la maison'))
    m.locator('.m-sent').get_by_role('button', name=yes).click(); m.wait_for_function("!document.querySelector('.m-sent')")
    ok('approved: it is the headshot now', [(y['file'], y['credit'], 'sha' in y) for y in doc()['photos'] if y['slot'] == 'head'], [(pf, 'A. Photographer', False)])
    load(); ok('and never loaded twice', js('count(BCHOF_Suggest::all("waiting"))'), 1)
    wp('$x=BCHOF_Store::by_slug("test-boxer"); $d=$x["doc"]; $d["photos"]=json_decode(\'%s\',true); BCHOF_Store::save($x["id"],$d,$x["rev"],"test");' % json.dumps(kept))
    waits = js('BCHOF_Suggest::all("waiting")[0]["id"]')

    # a new member in a file: hidden until approved, added once
    fresh = json.dumps({'hall_of_fame': 'suggestions', 'from': 'R', 'suggestions': [{'member': 'file-newcomer', 'new': True, 'year': 2026, 'fields': {'first': 'File', 'last': 'Newcomer', 'bio': 'Hello.', 'bio_fr': 'Bonjour.'}}, {'member': 'no-name', 'new': True, 'fields': {'bio': 'x'}}]})
    load = lambda: js("BCHOF_Suggest::load(json_decode('%s',true))" % fresh)
    count = js('count(BCHOF_Store::all(true))'); r = load(); ok('a new member arrives with a suggestion, not without a name', (r['added'], r['unknown'], js('count(BCHOF_Store::all(true))')), (1, ['no-name'], count + 1))
    ok('hidden from visitors', p.request.get('/hall-of-fame/file-newcomer/').status, 404)
    ok('not added twice', (load()['added'], js('count(BCHOF_Store::all(true))')), (0, count + 1))
    k = [s['id'] for s in js('BCHOF_Suggest::all("waiting")') if s['id'] != waits][0]
    m.goto('/hall-of-fame/manage/#suggestions/%d' % k); m.reload(); m.wait_for_selector('.m-prepared'); ok('marked as new', 'This is a new member' in m.locator('.m-prepared').inner_text())
    m.locator('.m-prepared').get_by_role('button', name=yes).click(); m.wait_for_function("!document.querySelector('.m-prepared')")
    n = js('BCHOF_Store::by_slug("file-newcomer")'); ok('approved: visitors see it', (n['status'], n['doc']['year'], p.request.get('/hall-of-fame/file-newcomer/').status), ('shown', 2026, 200))
    load(); ok('nor after approval', js('count(BCHOF_Suggest::all("waiting"))'), 1)
    wp('BCHOF_Store::remove(BCHOF_Store::by_slug("file-newcomer"));')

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

    # the national champions
    seen = '.bchof-champs li:visible'
    p.goto('/hall-of-fame/'); p.click('.bchof-tabs a:has-text("National champions")'); p.wait_for_url('**/champions/')
    years = p.locator('[name=year] option').all_inner_texts()
    ok('the latest Elite year shows first, by itself', (p.locator('.bchof-champs:visible').count(), p.locator('.bchof-champs h2:visible').inner_text()), (1, years[1]))
    p.select_option('[name=year]', '1988'); ok('another year', 'Lennox Lewis' in p.locator('.bchof-champs:visible').inner_text())
    p.click('.bchof-none button', force=True) if p.locator('.bchof-none').is_visible() else None
    p.reload(); p.fill('[name=q]', 'lennox lewis'); ok('a name shows every title', (p.locator(seen).count(), p.locator('.bchof-count').inner_text()), (5, '5 titles'))
    p.fill('[name=q]', ''); p.select_option('[name=kg]', 'm+91'); ok('a weight class shows every year', p.locator(seen).count() > 20)
    p.fill('[name=q]', 'zzzz'); p.click('.bchof-none button'); ok('nothing found leads back to the latest year', p.locator('.bchof-champs h2:visible').inner_text(), years[1])
    ok('a year has its own address', (p.goto('/hall-of-fame/champions/?x=1#y1988').status, p.locator('.bchof-champs h2:visible').inner_text()), (200, '1988'))
    ok('Siaca holds the 2024 title at 50 kg', p.request.get('/wp-json/bchof/v1/champions').text().count('Elias Siaca'), 1)
    # the timeline
    p.goto('/hall-of-fame/champions/'); p.click('text=Timeline'); lane = lambda k: p.locator('.bchof-lane[data-k="%s"]' % k)
    ok('the timeline opens with the first class of men and of women', (p.locator('.bchof-lane').count(), p.locator('.bchof-champs:visible').count()), (2, 0))
    latest = js('BCHOF_Champions::all("elite")[0]["doc"]["rows"]'); ok('the classes are those of the latest championships', p.locator('.bchof-time .bchof-pills button:not([data-k$=all])').count(), len(latest))
    p.click('[data-k="w48"]'); p.click('[data-k="m+90"]')
    who = lambda k, n: lane(k).locator('[data-key="%s"]' % n)
    ok('50 kg goes back to the 48 kg champions', (who('m50', 'domenic filane').count(), who('m50', 'domenic filane').locator('.is-near').count(), who('m50', 'elias siaca').locator('.is-near').count()), (1, 1, 0))
    ok('the open class follows the open class', who('m+90', 'lennox lewis').count(), 1)
    p.click('[data-k="m80"]'); ok('80 kg takes the class below, not 81 kg', '75' in lane('m80').locator('.bchof-eras').inner_text() and '81' not in lane('m80').locator('.bchof-eras').inner_text())
    ok('several classes at once', p.locator('.bchof-lane h3').all_inner_texts(), ['Men 50 kg', 'Men 80 kg', 'Men +90 kg'])
    who('m+90', 'lennox lewis').click(); ok('a champion opens the years and the class', '1988' in p.locator('.bchof-tip').inner_text() and '+91 kg' in p.locator('.bchof-tip').inner_text())
    ok('a class that existed but had no champion stays empty', p.evaluate('''() => [...document.querySelectorAll('.bchof-lane[data-k=m50] [data-key]')].filter(b => /201[279]/.test(b.getAttribute('aria-label'))).length'''), 0)
    p.keyboard.press('Escape'); ok('and closes', p.locator('.bchof-tip').is_visible(), False)
    p.reload(); ok('the choice is in the address', p.locator('.bchof-lane').count(), 3)
    p.locator('.bchof-pills button[data-k=mall]').click(); ok('all classes of men', p.locator('.bchof-lane').count(), len([r for r in latest if r['sex'] == 'm']))
    p.locator('.bchof-pills button[data-k=mall]').click(); ok('and none', 'Choose one or more' in p.locator('.bchof-scroll').inner_text())
    p.click('.bchof-views button >> nth=0'); ok('back to the list', (p.locator('.bchof-champs:visible').count(), '#' in p.url), (1, False))
    f.goto('/hall-of-fame/champions/#timeline=m50,m75,w57'); f.wait_for_selector('.bchof-lane'); ok('the timeline in French on a phone, no sideways scrolling of the page', (f.locator('.bchof-lane h3').first.inner_text(), f.evaluate('document.documentElement.scrollWidth <= innerWidth')), ('Hommes 50 kg', True))
    # clubs, provinces and the most decorated
    p.goto('/hall-of-fame/champions/#y2024'); p.reload(); ok('the club shows under the name', 'Pound4Pound' in p.locator('.bchof-champs:visible li[data-name="elias siaca"]').inner_text())
    ok('the club is in the list for programs', [r['club'] for y in p.request.get('/wp-json/bchof/v1/champions').json() if y['year'] == 2024 for r in y['rows'] if r['name'] == 'Elias Siaca'], ['Pound4Pound'])
    ok('no two classes of one list in the same year', js("""array_values(array_filter(array_map(function($e){ foreach (["m"=>["48 49 50","50.8 51 52","53.5 54 55 56","57 57.2","60 61.2","63.5 64 65","66.7 67 69","70 71 72.6","79.4 80 81","85 86","90 91 92"],"w"=>["45 46","51 52","63 63.5 64","65 66 67","69 70 71","80 81"]] as $s=>$l) foreach ($l as $x) if (count(array_unique(array_filter(array_map(function($r) use ($s,$x){ return $r["sex"]===$s && in_array($r["kg"], explode(" ",$x), true) ? $r["kg"] : ""; }, $e["doc"]["rows"]))))>1) return $e["year"]; return 0; }, BCHOF_Champions::all("elite"))))"""), [])
    top = lambda q, d: q.locator('section[data-d="%s"] li:visible' % d)
    p.click('text=Most decorated'); ok('the most decorated start with men and women overall, ten of each', (top(p, 'm').count(), top(p, 'w').count(), p.locator('.bchof-champs:visible').count()), (10, 10, 0))
    p.click('section[data-d=m] button')
    n = [int(x.split()[0]) for x in p.locator('section[data-d=m] .bchof-n').all_inner_texts()]; ok('everyone shows, most titles first', (n == sorted(n, reverse=True), sum(n), n[0]), (True, js('array_sum(array_map(function($e){ return count(array_filter($e["doc"]["rows"], function($r){ return "m"===$r["sex"] && $r["name"]; })); }, BCHOF_Champions::all("elite")))'), 10))
    ok('people with as many titles share a rank', p.locator('section[data-d=m] .bchof-rank').all_inner_texts()[:3], ['1', '1', '3'])
    p.click('.bchof-deco [data-d=w51]'); p.click('.bchof-deco button[data-d="m48"]'); ok('each weight class has its own list', ([x.split(', ')[1] for x in p.locator('.bchof-deco h3').all_inner_texts()], 'Domenic Filane' in top(p, 'm48').first.inner_text(), p.url.split('#')[1]), (['48–50 kg', '51–52 kg'], True, 'decorated=w51,m48'))
    p.reload(); ok('and its own address', p.locator('.bchof-deco section').count(), 2)
    f.goto('/hall-of-fame/champions/#decorated'); f.reload(); ok('the most decorated in French on a phone', ('titres' in f.locator('.bchof-deco').inner_text(), f.evaluate('document.documentElement.scrollWidth <= innerWidth')), (True, True))
    # a website that read the list before there were clubs: only what is empty is filled
    wp("""foreach (BCHOF_Champions::all("elite") as $e) if (2024===$e["year"]) { foreach ($e["doc"]["rows"] as $i=>$r) { $e["doc"]["rows"][$i]["club"] = "Karan Sembhi"===$r["name"] ? "My own club" : ""; } BCHOF_Champions::save($e["id"], ["level"=>"elite","year"=>2024]+$e["doc"], $e["rev"], "test"); } delete_option("bchof_champions_details"); update_option("bchof_db_version","5");""")
    p.goto('/hall-of-fame/champions/'); c24 = js('array_column(array_values(array_filter(BCHOF_Champions::all("elite"), function($e){ return 2024===$e["year"]; }))[0]["doc"]["rows"], "club", "name")')
    ok('an update adds the clubs and keeps what someone wrote', (c24['Elias Siaca'], c24['Karan Sembhi']), ('Pound4Pound', 'My own club'))
    # the link to the published results
    res = lambda pg, y: pg.locator('#y%d .bchof-results a' % y)
    ok('known results are linked, other years have none', (res(p, 2019).get_attribute('href'), res(p, 2019).get_attribute('target'), res(p, 1988).count()), ('https://boxingcanada.org/wp-content/uploads/2019/05/2019-Canadian-champions-medalists.pdf', '_blank', 0))
    wp('''foreach (BCHOF_Champions::all("elite") as $e) if (in_array($e["year"], [2019, 2017], true)) BCHOF_Champions::save($e["id"], ["level"=>"elite","year"=>$e["year"],"results"=>2019===$e["year"] ? "https://example.org/mine" : ""]+$e["doc"], $e["rev"], "test"); delete_option("bchof_champions_results"); update_option("bchof_db_version","6");''')
    p.goto('/hall-of-fame/champions/'); ok('an update adds links only where there is none', (res(p, 2019).get_attribute('href'), res(p, 2017).get_attribute('href')[-23:]), ('https://example.org/mine', 'NATIONAUX-2017-MEDALS.pdf'[-23:]))
    # a member whose profile has another name than the results
    wp('''BCHOF_Store::add(["first"=>"Domenic","last"=>"Filane Figliomeni"],"test"); foreach (BCHOF_Champions::all("elite") as $e) if (1990===$e["year"]) { foreach ($e["doc"]["rows"] as $i=>$r) $e["doc"]["rows"][$i]["member"]=""; BCHOF_Champions::save($e["id"], ["level"=>"elite","year"=>1990]+$e["doc"], $e["rev"], "test"); } update_option("bchof_db_version","7");''')
    p.goto('/hall-of-fame/champions/#decorated'); p.reload(); ok('Domenic Filane links to the profile', (top(p, 'm').first.locator('a').get_attribute('href').split('/hall-of-fame/')[1], p.locator('#y1990 a[href*=filane-figliomeni]').count()), ('domenic-filane-figliomeni/', 1))
    wp('''foreach (BCHOF_Store::all() as $x) if ("domenic-filane-figliomeni"===$x["slug"]) BCHOF_Store::remove(BCHOF_Store::by_id($x["id"]));''')
    # a website that had the champions before U23
    wp('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->prefix}bchof_champions WHERE level=\'u23\'"); delete_option("bchof_champions_u23"); BCHOF_Store::save_settings(["hidden_levels"=>["u17"]]); update_option("bchof_db_version","3");')
    p.goto('/hall-of-fame/'); ok('an update adds U23, hidden, and leaves the other age groups as they were', (js('count(BCHOF_Champions::all("u23"))'), js('BCHOF_Store::settings()["hidden_levels"]')), (3, ['u23', 'u17']))
    wp('BCHOF_Store::save_settings(["hidden_levels"=>["u23","u19","u17"]]);'); p.goto('/hall-of-fame/champions/')
    young = lambda: [p.request.get('/hall-of-fame/' + u).status for u in ('champions-u19/', 'champions-u17/', 'champions-u19/?embed=1')]
    ok('U23, U19 and U17 are hidden at first', (p.request.get('/hall-of-fame/champions-u23/').status, young(), p.locator('.bchof-seg a').count(), {e['level'] for e in p.request.get('/wp-json/bchof/v1/champions').json()}), (404, [404] * 3, 1, {'elite'}))
    ok('the starting list has no web address', p.request.get('/wp-content/plugins/boxing-canada-hall-of-fame/content/champions.php').text().strip(), '')
    boss = open_as('admin'); boss.goto('/hall-of-fame/champions-u19/'); ok('who manages sees them, marked as hidden', (boss.locator(seen).count() > 5, 'Hidden:' in boss.locator('.bchof-top').inner_text()), (True, True))
    one = lambda q: boss.evaluate('(q) => { const r = document.querySelector(q).getBoundingClientRect(); return Math.round(r.top + r.height / 2); }', q); ok('the age groups and the management on one row', abs(one('.bchof-bar .bchof-seg') - one('.bchof-manage')) < 3)
    boss.goto('/hall-of-fame/champions-u19/?portal=1&view_as=coach'); ok('not when viewing as someone else', boss.locator('.bchof-champs').count(), 0)
    for u in ('u23', 'u19', 'u17'):
        boss.goto('/hall-of-fame/manage/#champions/' + u); boss.reload(); boss.get_by_role('button', name='Show %s to visitors' % u.upper()).click(); boss.locator('dialog').get_by_role('button', name='Show', exact=True).click(); boss.wait_for_selector('text=Hide %s from visitors' % u.upper())
    ok('shown by an administrator', young(), [200] * 3)
    p.goto('/hall-of-fame/champions-u23/#timeline=m50,m55,m90,w51'); p.wait_for_selector('.bchof-lane'); ok('U23: nobody from another class', (p.locator('.is-near').count(), p.locator('.bchof-lane[data-k=m50] [data-key]').count(), p.locator('.bchof-lane[data-k=m55] [data-key]').count()), (0, 1, 3))
    for u in ('champions-u23', 'champions-u19', 'champions-u17'): p.goto('/hall-of-fame/%s/' % u); ok(u + ' shows champions', p.locator(seen).count() > 5)
    p.goto('/hall-of-fame/champions-u17/'); ok('the level shown is marked', p.locator('.bchof-seg [aria-current]').inner_text(), 'U17')
    ok('notes on champions are not public', any('Also written' in p.request.get(u).text() for u in ('/hall-of-fame/champions-u17/', '/hall-of-fame/champions-u19/', '/wp-json/bchof/v1/champions')), False)
    ok('the list for programs', len(p.request.get('/wp-json/bchof/v1/champions').json()), js('count(BCHOF_Champions::all())'))
    ok('a member cannot take the address of the champions', js('BCHOF_Store::add(["first"=>"","last"=>"Champions"],"test","hidden")["slug"]'), 'champions-2')
    f.goto('/hall-of-fame/champions/'); ok('champions in French on a phone, no sideways scrolling', ('Femmes' in f.locator('.bchof-champs:visible').inner_text(), f.evaluate('document.documentElement.scrollWidth <= innerWidth')), (True, True))
    f.locator('#bcu-phone .bcu-ph-c', has_text='kg').click(); f.locator('#bcu-over .bcu-ph-row', has_text='63,5').first.click(); f.wait_for_timeout(300); ok('nor with one weight class', ('63,5 kg' in f.locator(seen).first.inner_text(), f.evaluate('document.documentElement.scrollWidth <= innerWidth')), (True, True))
    m.goto('/hall-of-fame/manage/#champions/u17'); m.reload(); m.click('text=Add a year'); m.wait_for_selector('.m-short'); m.locator('.m-short input').first.fill('2015')
    m.fill('.m-pair textarea >> nth=0', 'Regina, SK'); m.get_by_label('Link to the published results').fill('not a link')
    m.locator('textarea[rows="4"]').fill('54kg\tTest  Boxer\tON\n+80 kg, Marie-Ève O’Neil, QC\nWomen\t63,5\tSara Two Names\nno weight here\n60 kg Jo Space (AB), Some Gym, East\n48 kg+ Al Plus NS'); m.click('text=Add these champions')
    ok('a pasted club is read', m.locator('.m-champ input[aria-label="Boxing club"]').evaluate_all('l => l.map(x => x.value).filter(Boolean)'), ['Some Gym, East'])
    ok('pasted lines become champions, others stay', (m.locator('.m-champ').count(), m.locator('textarea[rows="4"]').input_value()), (5, 'no weight here'))
    m.locator('textarea[rows="4"]').fill(''); m.get_by_role('button', name='Save', exact=True).click(); m.wait_for_selector('text=The link to the results is not a web address'); ok('a wrong link is refused', True)
    m.get_by_label('Link to the published results').fill('example.org/2015.pdf'); m.get_by_role('button', name='Save', exact=True).click(); m.wait_for_selector('text=Last change')
    p.goto('/hall-of-fame/champions-u17/#y2015'); p.reload(); ok('the link shows under the year', (p.locator('.bchof-results a:visible').inner_text().startswith('Published results'), res(p, 2015).get_attribute('href')), (True, 'https://example.org/2015.pdf'))
    row = lambda: js('array_values(array_filter(BCHOF_Champions::all("u17"), function($e){ return 2015===$e["year"]; }))[0]')
    ok('saved, men first and lightest first', [(r['sex'], r['kg'], r['name'], r['prov']) for r in row()['doc']['rows']], [('m', '+48', 'Al Plus', 'NS'), ('m', '54', 'Test Boxer', 'ON'), ('m', '60', 'Jo Space', 'AB'), ('m', '+80', 'Marie-Ève O’Neil', 'QC'), ('w', '63.5', 'Sara Two Names', '')])
    late = open_as('admin'); late.goto('/hall-of-fame/manage/#champion/%d' % row()['id']); late.wait_for_selector('.m-champ')
    m.locator('.m-champ input').nth(1).fill('')
    with m.expect_response(lambda r: '/champions/' in r.url and r.request.method == 'POST'): m.get_by_role('button', name='Save', exact=True).click()
    p.goto('/hall-of-fame/champions-u17/#y2015'); p.reload(); ok('an empty name reads as uncontested', p.locator(seen).first.inner_text().split()[-1], 'Uncontested')
    late.locator('.m-champ input').nth(1).fill('Someone'); late.get_by_role('button', name='Save', exact=True).click(); late.wait_for_selector('.m-toast.bad'); ok('a second person does not overwrite a year', row()['doc']['rows'][0]['name'], '')
    late.reload(); late.wait_for_selector('.m-champ'); late.click('text=Delete this year'); late.locator('dialog').get_by_role('button', name='Delete').click(); late.wait_for_url('**/#champions/u17')
    ok('a year can be deleted by an administrator', js('count(BCHOF_Champions::all("u17"))'), 6)
    u19 = js('BCHOF_Champions::all("u19")[0]'); one = [r for r in u19['doc']['rows'] if r['name']][0]
    m.goto('/hall-of-fame/manage/#champions/u19'); m.reload(); m.wait_for_selector('.m-years')
    m.locator('.m-load input').set_input_files({'name': 'clubs.json', 'mimeType': 'application/json', 'buffer': json.dumps([{'level': 'u19', 'year': u19['year'], 'sex': one['sex'], 'kg': one['kg'], 'name': one['name'], 'club': 'Test Club', 'prov': 'YT'}, {'level': 'u19', 'year': 2024, 'sex': 'm', 'kg': '54', 'name': 'No Body', 'club': 'X'}]).encode()})
    m.wait_for_selector('text=Champions completed: 1.'); ok('a file adds clubs, keeps the province and names who is not there', ('No Body (2024)' in m.locator('.m-load').inner_text(), [(r['club'], r['prov']) for r in js('BCHOF_Champions::all("u19")[0]["doc"]["rows"]') if r['name'] == one['name']]), (True, [('Test Club', one['prov'])]))
    ok('visitors cannot load one', p.request.post('/wp-json/bchof/v1/champions/details', data={'list': []}).status in (401, 403))
    ok('visitors cannot change champions', p.request.post('/wp-json/bchof/v1/champions/0', data={'doc': {}, 'rev': 0}).status in (401, 403))
    c0 = js('BCHOF_Champions::all("u19")[0]["id"]')

    # the annual awards
    won = '.bchof-winners li:visible'
    p.goto('/hall-of-fame/'); ok('the switch has three parts', p.locator('.bchof-tabs a').all_inner_texts(), ['Members', 'National champions', 'Awards']); p.click('.bchof-tabs a:has-text("Awards")'); p.wait_for_url('**/awards/')
    ok('five awards at first', p.locator('.bchof-award h2').all_inner_texts(), ['Performance of the Year', 'National Team Rookie of the Year, Men', 'National Team Rookie of the Year, Women', 'U19 Nationals Most Courageous Boxer, Men', 'U19 Nationals Most Courageous Boxer, Women'])
    rookie = p.locator('.bchof-award').nth(1); ok('the newest year first, a long list starts with five', (rookie.locator(won).count(), rookie.locator(won).first.inner_text().split()[0]), (5, '2025'))
    rookie.locator('.bchof-all').click(); ok('and opens', rookie.locator(won).count(), 11)
    p.select_option('[name=year]', '2025'); ok('one year of every award', p.locator(won).count(), 5)
    p.select_option('[name=year]', ''); p.fill('[name=q]', 'penney'); ok('everything someone won', p.locator(won).count(), 2)
    p.fill('[name=q]', 'nobody'); p.click('.bchof-none button'); ok('the way back from an empty search', p.locator('.bchof-award:visible').count(), 5)
    p.select_option('[name=award]', index=3); ok('one award, all its winners', (p.locator('.bchof-award:visible').count(), p.locator(won).count()), (1, 8))
    ok('notes on awards are not public', any(x in p.request.get(u).text() for u in ('/hall-of-fame/awards/', '/wp-json/bchof/v1/awards') for x in ('The plaque says', 'were not found')), False)
    ok('the starting list of awards has no web address', p.request.get('/wp-content/plugins/boxing-canada-hall-of-fame/content/awards.php').text().strip(), '')
    ok('a member cannot take the address of the awards', js('BCHOF_Store::add(["first"=>"","last"=>"Awards"],"test","hidden")["slug"]'), 'awards-2')
    boss = open_as('admin'); boss.goto('/hall-of-fame/manage/#awards'); boss.click('text=Add an award'); boss.wait_for_selector('.m-save')
    save = lambda q=None, n='Save': (q or boss).get_by_role('button', name=n, exact=True).click()
    with boss.expect_response(lambda r: '/awards/0' in r.url): save()
    boss.wait_for_selector('.m-toast.bad'); ok('an award needs a name', 'name of the award' in boss.locator('.m-toast.bad').inner_text())
    name = boss.locator('.bcu-card:has(h2:text-is("The award")) textarea'); name.nth(0).fill('Coach of the Year'); name.nth(1).fill('Entraîneur de l’année')
    boss.click('text=Add a winner'); boss.locator('.m-win input').nth(1).fill('Test Boxer'); boss.locator('.m-win input').nth(0).fill('20')
    with boss.expect_response(lambda r: '/awards/0' in r.url) as r: save()
    ok('a winner needs a year', r.value.status, 400)
    boss.locator('.m-win input').nth(0).fill('2019'); boss.locator('.m-win select').select_option('ON'); boss.locator('.m-win input').nth(4).fill('private remark')
    boss.click('text=Add a winner'); boss.locator('.m-win input').nth(0).fill('2020')
    boss.set_input_files('input[type=file]', [{'name': 'a.png', 'mimeType': 'image/png', 'buffer': png(200, 160, 40)}, {'name': 'b.png', 'mimeType': 'image/png', 'buffer': png(40, 160, 200)}]); boss.locator('.m-photo').nth(1).wait_for()
    ok('the first picture is the main one', [boss.locator('.m-photo select').nth(n).input_value() for n in (0, 1)], ['head', 'more'])
    save(); boss.wait_for_url(re.compile(r'#award/\d+')); boss.wait_for_selector('text=This award is hidden')
    new = lambda: js('array_values(array_filter(BCHOF_Awards::all(true), function($a){ return "Coach of the Year"===$a["doc"]["name"]; }))[0]')
    files = [x['file'] for x in new()['doc']['photos']]; pub = lambda x: 'image' in p.request.get('/wp-content/uploads/boxing-canada-hall-of-fame/photos/' + x).headers['content-type']
    p.goto('/hall-of-fame/awards/'); ok('a new award starts hidden, pictures too', (p.locator('.bchof-award').count(), pub(files[0]), 'Coach of the Year' in p.request.get('/wp-json/bchof/v1/awards').text()), (5, False, False))
    boss.goto('/hall-of-fame/awards/'); ok('who manages sees it, marked', boss.locator('.bchof-award .bchof-err').count(), 1); boss.goto('/hall-of-fame/awards/?view_as=coach'); ok('not when viewing as someone else', boss.locator('.bchof-award').count(), 5)
    late = open_as('admin'); late.goto('/hall-of-fame/manage/#award/%d' % new()['id']); late.wait_for_selector('.m-win')
    boss.goto('/hall-of-fame/manage/#award/%d' % new()['id']); boss.wait_for_selector('.m-win')
    with boss.expect_response(lambda r: '/awards/' in r.url and r.request.method == 'POST'): save(n='Save and show to visitors')
    p.reload(); mine = p.locator('.bchof-award').nth(5); ok('shown: two pictures, a year without a winner, a link to the profile', (mine.locator('img').count(), pub(files[0]), mine.locator('li').nth(0).inner_text().split('\n')[-1], mine.locator('li a').get_attribute('href').endswith('/test-boxer/'), 'private remark' in p.content()), (2, True, 'Not awarded', True, False))
    mine.locator('li a').click(); p.locator('.bchof-back a', has_text='Awards').click(); p.wait_for_selector('.bchof-award'); ok('and the profile leads back to the awards', '/awards/' in p.url)
    late.locator('.m-win input').nth(1).fill('Someone'); save(late); late.wait_for_selector('.m-toast.bad'); ok('a second person does not overwrite an award', new()['doc']['winners'][0]['name'], '')
    boss.goto('/hall-of-fame/manage/#awards'); boss.reload(); boss.get_by_label('Move up: Coach of the Year').click(); boss.wait_for_function('document.querySelectorAll(".m-table a")[4].textContent === "Coach of the Year"'); ok('the order changes', js('BCHOF_Awards::all()[4]["doc"]["name"]'), 'Coach of the Year')
    late.reload(); late.wait_for_selector('.m-win'); late.click('text=Hide this award'); late.locator('dialog').get_by_role('button', name='Hide').click(); late.click('text=Delete for good'); late.locator('dialog').get_by_role('button', name='Delete for good').click(); late.wait_for_url('**/#awards')
    ok('hidden and deleted, with its pictures', (js('count(BCHOF_Awards::all(true))'), pub(files[0])), (5, False))
    ok('visitors cannot change awards', (p.request.post('/wp-json/bchof/v1/awards/0', data={'doc': {}, 'rev': 0}).status in (401, 403), p.request.post('/wp-json/bchof/v1/awards/order', data={'ids': []}).status in (401, 403), p.request.get('/wp-json/bchof/v1/awards/1').status in (401, 403)), (True, True, True))
    f.goto('/hall-of-fame/awards/'); ok('awards in French on a phone, no sideways scrolling', ('Performance de l’année' in f.locator('h2').first.inner_text(), f.evaluate('document.documentElement.scrollWidth <= innerWidth')), (True, True))
    a0 = js('BCHOF_Awards::all()[0]["id"]')

    # all management screens in French
    g = open_as('admin', 'fr')
    wp('BCHOF_Store::save_settings(["hidden_levels"=>["u19"]]);')
    for tab in ['members', 'suggestions', 'suggestions/%d' % waits, 'suggestions/done', 'share', 'champions/u19', 'champion/%d' % c0, 'champion/new/elite', 'awards', 'award/%d' % a0, 'award/new', 'settings', 'member/%d' % i, 'member/new']:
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
    p.click('.bchof-tabs a >> nth=1'); p.wait_for_selector('.bchof-champs'); ok('and the champions in the same page', ('/hof-test/' in p.url, p.locator(seen).count() > 5), (True, True)); p.click('.bchof-tabs a >> nth=0')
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
