"""Feedback (feedback/boxing-canada-feedback) in a real browser: making a form with every kind of question, French, filling in,
sending by itself, results and graphs. Needs the test site (tests/setup-wordpress.sh, tests/sync-plugin.sh) and Playwright.
CHROME=/usr/bin/google-chrome uses that browser instead of Playwright's own. All forms and answers on the test site are deleted."""
import os, subprocess, json, re, http.server, threading
from playwright.sync_api import sync_playwright

HERE = os.path.dirname(os.path.abspath(__file__))
SITE = os.environ.get('SITE') or 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots'); os.makedirs(SHOTS, exist_ok=True)
fails = []

def ok(what, got, want=True):
    if got == want: print('ok  ', what)
    else: fails.append(what); print('FAIL', what, '- got', repr(got), 'want', repr(want))
def wp(code):
    r = subprocess.run(['php', HERE + '/wpcli.php', code], capture_output=True, text=True)
    if 'Fatal' in r.stdout + r.stderr: print('PHP:', (r.stdout + r.stderr)[-1500:])
    return r.stdout
def js(code): return json.loads(wp('echo json_encode(' + code + ');') or 'null')

wp('''@mkdir(WPMU_PLUGIN_DIR); file_put_contents(WPMU_PLUGIN_DIR."/bcfb-test.php", '<?php add_filter("bcfb_translate", function($x,$en){ return "FR ".$en; }, 10, 2);
add_filter("pre_wp_mail", function($x,$m){ $l=(array)get_option("bcfb_test_mail",[]); $l[]=["to"=>$m["to"],"subject"=>$m["subject"],"message"=>$m["message"]]; update_option("bcfb_test_mail",$l,false); return true; }, 1, 2);');''')
wp('''foreach(["boxing-canada-portal","boxing-canada-learning","boxing-canada-feedback"] as $p) activate_plugin("$p/$p.php");
foreach(["ann"=>"Ann Coach","bob"=>"Bob Judge"] as $l=>$n){ if(!username_exists($l)) wp_insert_user(["user_login"=>$l,"user_pass"=>"pw","user_email"=>"$l@example.org","display_name"=>$n,"role"=>"subscriber"]); }
global $wpdb; foreach(["forms","versions","subjects","invites","responses","graphs"] as $t) $wpdb->query("DELETE FROM {$wpdb->prefix}bcfb_$t"); $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%bcfb%'");
delete_option("bcfb_started"); delete_option("bcfb_db_version"); delete_option("bcfb_test_mail"); delete_option("bcfb_competitions"); BCFB_DB::maybe_upgrade();
foreach(BCP_Store::all("s_notifications") as $n) if(!empty($n["url"])) BCP_Store::put("s_notifications",$n["id"],null);''')
COOKIE = lambda who: json.loads(wp('$u=get_user_by("login","%s"); $e=time()+86400; $t=WP_Session_Tokens::get_instance($u->ID)->create($e); echo json_encode([LOGGED_IN_COOKIE=>wp_generate_auth_cookie($u->ID,$e,"logged_in",$t)]);' % who))
def api(page, method, path, body=None):
    return page.evaluate('''([m,p,b]) => BCFB.api(m,p,b||undefined).then(r=>({ok:r}),e=>({err:e.message,status:e.status,data:e.data}))''', [method, path, body])
form = lambda slug: js('BCFB_DB::by_slug("%s")' % slug)

with sync_playwright() as pw:
    b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None, args=['--no-sandbox'])
    errors = []
    def person(who, lang='en', size=(1280, 900)):
        c = b.new_context(viewport={'width': size[0], 'height': size[1]}, base_url=SITE)
        c.grant_permissions(['clipboard-read', 'clipboard-write'])
        if who: c.add_cookies([{'name': k, 'value': v, 'url': SITE} for k, v in COOKIE(who).items()])
        c.add_cookies([{'name': 'btm_lang', 'value': lang, 'url': SITE}])
        p = c.new_page(); p.set_default_timeout(6000)
        p.on('pageerror', lambda e: errors.append(f'{who}: {e}'))
        p.on('console', lambda m: errors.append(f'{who}: {m.text}') if 'No French for' in m.text else None)
        return p
    shot = lambda p, n, full=True: p.screenshot(path=f'{SHOTS}/feedback-{n}.png', full_page=full)
    saved = lambda p: p.get_by_text('All changes saved').wait_for()

    # ---- the list, with the starter forms
    a = person('admin'); a.goto('/feedback/')
    a.locator('.bcfb-table a b').first.wait_for()
    ok('ten starter forms', a.locator('.bcfb-table a b').count(), 10); shot(a, 'list')
    ann = person('ann'); ann.goto('/feedback/')
    ok('others see only what waits for them', ann.get_by_text('No forms wait for you right now').count(), 1)
    ok('and cannot read forms', api(ann, 'GET', '/forms').get('status'), 403)

    # ---- making a form with every kind of question
    a.get_by_placeholder('Name of the new form').fill('Everything'); a.get_by_role('button', name='Create form').click()
    a.get_by_text('Start of the form').wait_for()
    fid = int(re.search(r'form/(\d+)', a.url).group(1))
    kinds = ['Multiple choice', 'Checkboxes', 'Drop-down', 'Linear scale', 'Rating', 'Multiple choice grid', 'Checkbox grid', 'Short answer', 'Paragraph', 'Date', 'Time', 'File upload', 'Title and text']
    for k in kinds:
        a.get_by_role('button', name='Add a question').click()
        a.evaluate('k=>[...document.querySelectorAll(".bcfb-kinds button")].find(x=>x.firstChild.textContent===k).click()', k)
        q = a.locator('.bcfb-qcard.is-open'); q.wait_for()
        q.locator('textarea').first.fill('About ' + k)
        for n, i in enumerate(q.locator('.bcfb-o').all()): i.locator('input').first.fill('Item %d' % (n + 1))
        a.wait_for_timeout(60)
    saved(a)
    ok('every kind was added', len(js('BCFB_Form::items(BCFB_DB::map(BCFB_DB::form(%d),0))' % fid)), 12)
    q = a.locator('.bcfb-qcard').first; q.locator('.bcfb-qline').click(); a.locator('.bcfb-qcard.is-open').wait_for(); shot(a, 'question', False)
    a.locator('.bcfb-qcard.is-open').get_by_role('combobox', name='Use a ready-made list', exact=True).select_option('Yes or no'); a.wait_for_timeout(100)
    ok('a ready-made list brings its French', a.locator('.is-open .bcfb-o').last.locator('input').nth(1).input_value(), 'Non')
    a.locator('.is-open').get_by_label('Required').check(); a.locator('.is-open').get_by_label('Add “Other”').check(); saved(a)
    a.get_by_role('button', name='Publish', exact=True).click()
    a.get_by_text('A question that takes files needs').first.wait_for()
    a.goto(f'/feedback/#/form/{fid}/settings'); a.get_by_role('radio', name='People who are signed in').check(); a.get_by_role('radio', name='With names').check(); saved(a)
    ok('no publishing without French', api(a, 'POST', f'/forms/{fid}/publish', {}).get('err'), 'The French version has to be complete before the form can be published.')
    a.goto(f'/feedback/#/form/{fid}/french'); a.get_by_role('button', name='Translate what is missing').click()
    a.get_by_text('The French version is complete.').wait_for(); shot(a, 'french'); saved(a)
    ok('machine translations are to be checked', a.get_by_text(re.compile('To check: ')).count(), 1)
    a.goto(f'/feedback/#/form/{fid}'); a.get_by_role('button', name='Publish', exact=True).click(); a.get_by_text('Published. Go to Send').wait_for()

    # ---- filling it in
    out = person(None); out.goto('/feedback/everything/')
    ok('signed out: asked to sign in', out.get_by_role('link', name='Sign in').count() >= 1)
    ann.goto('/feedback/everything/'); ann.get_by_role('heading', name='Everything').wait_for()
    ok('told that the name goes along', ann.get_by_text('sent with your name: Ann Coach').count(), 1)
    ann.get_by_role('button', name='Send my answers').click()
    ok('a missing answer is shown', ann.locator('.is-bad .bcfb-error').inner_text(), 'This question needs an answer.')
    Q = lambda k: ann.locator('.bcfb-q').filter(has=ann.get_by_text('About ' + k, exact=True)).first
    Q('Multiple choice').locator('.is-other input[type=text]').fill('My own')
    for n in (0, 1): Q('Checkboxes').get_by_role('checkbox').nth(n).check()
    Q('Drop-down').locator('select').select_option(index=1)
    Q('Linear scale').get_by_role('radio').nth(3).check(); Q('Rating').get_by_role('radio').nth(4).check(force=True)
    for r in (0, 1): Q('Multiple choice grid').locator('tbody tr').nth(r).get_by_role('radio').nth(r).check()
    for r in (0, 1): Q('Checkbox grid').locator('tbody tr').nth(0).get_by_role('checkbox').nth(r).check()
    Q('Short answer').locator('input').fill('Short'); Q('Paragraph').locator('textarea').fill('Line one\nLine two')
    Q('Date').locator('input').fill('2026-12-01'); Q('Time').locator('input').fill('10:30')
    Q('File upload').locator('input[type=file]').set_input_files({'name': 'note.pdf', 'mimeType': 'application/pdf', 'buffer': b'%PDF-1.4\n%%EOF'})
    ann.get_by_text('note.pdf').wait_for(); shot(ann, 'fill')
    ann.reload(); ok('answers stay when the page is opened again', Q('Short answer').locator('input').input_value(), 'Short')
    ann.get_by_role('button', name='Send my answers').click(); ann.get_by_text('Thank you!').wait_for()
    r = js('BCFB_DB::responses(%d)[0]' % fid)
    ok('everything arrived', [r['name'], len([k for k in r['answers'] if '~' not in k]), [v for k, v in r['answers'].items() if '~other' in k]], ['Ann Coach', 12, ['My own']])
    ann.reload(); ok('only once', ann.get_by_text('You have already answered. Thank you!').count(), 1)
    a.goto(f'/feedback/#/form/{fid}/results'); a.get_by_text('last answer').wait_for(); a.wait_for_timeout(300); shot(a, 'results-all')
    a.get_by_role('button', name='One by one').click(); a.get_by_text('Item 1, Item 2').first.wait_for()
    ok('one person’s answers', a.get_by_text('ann@example.org').count(), 1)
    ref = a.get_by_role('link', name='note.pdf').get_attribute('href'); d = a.request.get(ref)
    ok('the file can be opened', [d.status, d.body()[:5]], [200, b'%PDF-'])
    f = r['answers'][[k for k, v in r['answers'].items() if isinstance(v, list) and isinstance(v[0], dict)][0]][0]['file']
    ok('but not by others', ann.request.get(f'/feedback/?sent={fid}/{f}').status, 404)
    with a.expect_download() as d: a.get_by_role('button', name='Download (CSV)').click()
    ok('spreadsheet', [x in open(d.value.path(), encoding='utf-8').read() for x in ['"Item 1, Item 2"', '"Other: My own"', '[Item 1]']], [True] * 3)

    # ---- an anonymous event form: public, bilingual, in sections, about an event
    ev = form('competition-feedback')
    a.goto(f'/feedback/#/form/{ev["id"]}'); a.get_by_role('button', name='Publish', exact=True).click(); a.get_by_text('Published. Go to Send').wait_for()
    a.goto(f'/feedback/#/form/{ev["id"]}/send'); a.get_by_label('Name (English)').fill('Nationals 2026'); a.get_by_label('Name in French').fill('Nationaux 2026'); a.get_by_role('button', name='Add', exact=True).click()
    a.get_by_role('combobox', name='About', exact=True).select_option(label='Nationals 2026'); a.wait_for_timeout(200); shot(a, 'send')
    ok('link of its own', a.locator('.bcfb-code').first.inner_text(), SITE + '/feedback/competition-feedback/?about=nationals-2026')
    phone = person(None, 'fr', (390, 800)); phone.goto('/feedback/competition-feedback/?about=nationals-2026')
    ok('French page', phone.get_by_role('heading', name='Votre avis sur la compétition').count(), 1); ok('says what it is about', phone.get_by_text('Nationaux 2026').count(), 1)
    ok('no sideways scrolling on a phone', phone.evaluate('document.documentElement.scrollWidth<=innerWidth'))
    shot(phone, 'phone')
    phone.get_by_label('Athlète', exact=True).check(); phone.get_by_role('button', name='Suivant').click()
    phone.get_by_role('heading', name='La compétition', exact=True).wait_for(); phone.locator('.bcfb-q').first.get_by_role('radio').nth(4).check()
    phone.locator('#bcu-phone [data-do=lang]').click(); phone.get_by_role('heading', name='Competition feedback').wait_for()
    ok('changing language keeps the answers', phone.get_by_label('Athlete', exact=True).is_checked())
    phone.goto('/feedback/competition-feedback/?about=nationals-2026&lang=fr')
    for n in range(4):
        phone.get_by_role('button', name='Suivant').click(); phone.wait_for_timeout(120)
        if n == 2: shot(phone, 'phone-grid'); ok('grid on a phone', phone.evaluate('document.documentElement.scrollWidth<=innerWidth'))
    phone.get_by_role('button', name='Envoyer mes réponses').click(); phone.get_by_text('Merci!', exact=True).wait_for()
    r = js('BCFB_DB::responses(%s)[0]' % ev['id'])
    ok('anonymous: no name, only the day', [r['name'], r['email'], r['at'][11:], r['about'], r['lang']], ['', '', '00:00:00', 'nationals-2026', 'fr'])
    # more answers
    wp('''global $wpdb; $f=BCFB_DB::by_slug("competition-feedback"); $q=array_values(BCFB_Form::items(BCFB_DB::map($f,$f->version))); mt_srand(4);
    BCFB_DB::subject($f->id,"cup-2026","Canada Cup 2026","Coupe Canada 2026");
    for($n=0;$n<64;$n++){ $x=[]; foreach($q as $i){ if(isset($i["max"])) $x[$i["id"]]=min($i["max"],mt_rand(2,6)); elseif("one"===$i["kind"]) $x[$i["id"]]=$i["options"][mt_rand(0,count($i["options"])-1)]["id"]; elseif("many"===$i["kind"]) $x[$i["id"]]=[$i["options"][0]["id"],$i["options"][mt_rand(1,3)]["id"]]; elseif("grid"===$i["kind"]) foreach($i["rows"] as $r) $x[$i["id"]][$r["id"]]=$i["options"][mt_rand(0,3)]["id"]; elseif("para"===$i["kind"]&&0===$n%9) $x[$i["id"]]="A written answer ".$n; }
    $x["q1"]=["a1","a1","a2","a3","a4"][$n%5]; if($n===3) $x["q1"]="a5";
    $wpdb->insert(BCFB_DB::t("responses"),["id"=>1000+$n,"form_id"=>$f->id,"version"=>$f->version,"about"=>$n%2?"cup-2026":"nationals-2026","lang"=>$n%4?"en":"fr","answers"=>wp_json_encode($x),"submitted_at"=>sprintf("2026-%02d-%02d 00:00:00",7+$n%6,1+$n%28)]); }''')
    a.goto(f'/feedback/#/form/{ev["id"]}/results'); a.get_by_text('last answer').wait_for(); a.wait_for_timeout(400); shot(a, 'results')
    a.get_by_role('combobox', name='About', exact=True).select_option(label='Canada Cup 2026'); a.get_by_text('without the filters').wait_for(); ok('results of one event', a.locator('.bcfb-num b').first.inner_text(), '32')

    # ---- graphs
    a.goto(f'/feedback/#/graph/new/{ev["id"]}/q1'); a.get_by_role('combobox', name='Kind of graph', exact=True).wait_for()
    a.get_by_role('combobox', name='Question', exact=True).select_option(label='Overall, how satisfied were you with the competition?'); a.get_by_role('combobox', name='Kind of graph', exact=True).select_option('score'); a.get_by_role('combobox', name='Groups', exact=True).select_option('q1'); a.wait_for_timeout(500)
    ok('average per role', a.locator('.bcfg-row').count(), 5)
    a.locator('.bcfb-check input').check(); a.get_by_text('Groups with too few answers').wait_for()
    ok('public: the single volunteer stays out', a.locator('.bcfg-row').count(), 4)
    a.locator('.bcfg-row').first.hover(); ok('words beside the mark', a.locator('.bcfg-tip').is_visible())
    a.get_by_role('textbox', name='Title (English)', exact=True).fill('Satisfaction by role'); a.get_by_role('button', name='Save the graph').click(); a.get_by_text('needs its title and note in French').wait_for()
    a.get_by_role('textbox', name='Title (French)', exact=True).fill('Satisfaction selon le rôle'); a.get_by_role('button', name='Save the graph').click(); a.get_by_text('On another website').wait_for(); a.wait_for_timeout(500); shot(a, 'graph')
    key = re.search(r'graph/([a-f0-9]{12})', a.url).group(1)
    for t in ['bars', 'stack', 'count', 'compare', 'month', 'grid']:   # all shapes, to look at
        g = {'form': ev['id'], 'type': t, 'item': 'q4', 'by': 'q1' if t == 'stack' else '', 'public': True}
        if t == 'month': g.update(type='score', by='month')
        if t == 'grid': g.update(type='stack', item='q21')
        api(a, 'POST', '/graphs', g)
    api(a, 'POST', '/graphs', {'form': ev['id'], 'type': 'score', 'item': 'q4'})
    a.goto('/feedback/#/graphs'); a.locator('.bcfg').nth(7).wait_for(); a.wait_for_timeout(300); shot(a, 'graphs')
    d = out.request.get(f'/wp-json/bcfb/v1/graph/{key}')
    ok('numbers are open to everyone and every website', [d.status, d.headers.get('access-control-allow-origin'), d.json()['title']['fr'], len(d.json()['rows'])], [200, '*', 'Satisfaction selon le rôle', 4])
    ok('no answers or names in them', 'written' in d.text(), False)
    ok('as a spreadsheet', out.request.get(f'/wp-json/bcfb/v1/graph/{key}?format=csv&lang=fr').text().split('\n')[0].strip('\ufeff\r'), 'Groupe,Réponses,Moyenne')
    private = js('array_values(array_filter(BCFB_Graphs::all(),function($g){return !$g->settings["public"];}))[0]->token')
    ok('a graph that is not public stays closed', out.request.get(f'/wp-json/bcfb/v1/graph/{private}').status, 404)
    # a page of this website, and another website
    wp('''foreach(get_posts(["name"=>"bcfb-test","post_type"=>"page","post_status"=>"any"]) as $p) wp_delete_post($p->ID,true);
    wp_insert_post(["post_type"=>"page","post_status"=>"publish","post_name"=>"bcfb-test","post_title"=>"Feedback test","post_content"=>'[boxing_canada_feedback_graph id="%s"]'."\n\n".'[boxing_canada_feedback form="competition-feedback"]']);''' % key)
    out.goto('/bcfb-test/'); out.locator('.bcfg-row').first.wait_for(); ok('graph in a page', out.locator('.bcfg h3').inner_text(), 'Satisfaction by role')
    fr = out.frame_locator('iframe.bcfb-frame'); fr.get_by_role('heading', name='Competition feedback').wait_for(); out.wait_for_timeout(600)
    ok('form in a page, as tall as it needs', out.evaluate('document.querySelector("iframe.bcfb-frame").offsetHeight') > 900); shot(out, 'page')
    html = f'<!doctype html><html lang="fr"><body style="font:16px serif"><div data-bc-feedback-graph="{SITE}/wp-json/bcfb/v1/graph/{key}"></div><script async src="{SITE}/wp-content/plugins/boxing-canada-feedback/assets/graph.js"></script></body></html>'.encode()
    class H(http.server.BaseHTTPRequestHandler):
        def do_GET(s): s.send_response(200); s.send_header('Content-Type', 'text/html; charset=utf-8'); s.end_headers(); s.wfile.write(html)
        def log_message(s, *x): pass
    srv = http.server.HTTPServer(('127.0.0.1', 8099), H); threading.Thread(target=srv.serve_forever, daemon=True).start()
    out.goto('http://127.0.0.1:8099/'); out.locator('.bcfg-row').first.wait_for(); ok('graph on another website, in French', out.locator('.bcfg h3').inner_text(), 'Satisfaction selon le rôle')
    out.goto(f'/feedback/?graph={key}&lang=fr'); ok('graph in a frame', out.locator('.bcfg-row').count(), 4)

    # ---- a coach passes an evaluation: the congratulations take the form along
    ce = form('coach-evaluation-feedback'); ok('publish the evaluation form', api(a, 'POST', f'/forms/{ce["id"]}/publish', {}).get('ok', {}).get('status'), 'published')
    coach = js('''(function(){ foreach(BCP_Store::all("s_users") as $u) if("approved"===($u["status"]??"")&&"coach"===($u["role"]??"")&&!empty($u["email"])) return $u; })()''')
    wp('delete_option("bcfb_test_mail");')
    mail = js('''(function(){ $u=BCP_Store::get("s_users",BCP_Store::safe_id("%s")); $l="instruction-beginner"; $r=["id"=>"ev-bcfb","status"=>"completed","outcome"=>["result"=>"certified"],"requesterId"=>$u["id"],"levelId"=>$l];
      $m=apply_filters("bcp_outbox_mail",["kind"=>"eval_outcome","to"=>$u["email"],"requestId"=>"ev-bcfb","subject"=>"Congratulations","body"=>"Congratulations!"],[["c"=>"s_evalRequests","id"=>"ev-bcfb","data"=>$r]]);
      do_action("bcp_after_write","s_evalRequests","ev-bcfb",["status"=>"open"],$r,[]); BCFB_People::send_new(); return [$m["body"],get_option("bcfb_test_mail")]; })()''' % coach['id'])
    link = re.search(r'https?://\S+i=[a-f0-9]{20}\S*', mail[0])
    ok('the congratulations email has the link', bool(link)); ok('and no second email goes out', mail[1], False)
    note = js('array_values(array_filter(BCP_Store::all("s_notifications"),function($n){return "%s"===$n["to"]&&!empty($n["url"]);}))' % coach['id'])
    ok('a message in the portal', [len(note), note and 'We’d like your feedback' in note[0]['text']], [1, True])
    out.goto(link.group(0)); out.get_by_role('heading', name='Coach evaluation feedback').wait_for()
    ok('their link opens the form about the evaluation', out.locator('.bcfb-about-what').count(), 1)
    c = b.new_context(base_url=SITE); c.request.post('/wp-json/bcp/v1/login', data=json.dumps({'login': coach['email'], 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = c.new_page(); p.goto('/portal/'); p.get_by_role('button', name=re.compile('^Notifications')).first.click(timeout=20000); p.get_by_text('We’d like your feedback').click()
    p.get_by_role('heading', name='Coach evaluation feedback').wait_for(); ok('the bell in the portal opens it too', '/feedback/coach-evaluation-feedback/' in p.url); c.close()
    le = form('online-course-feedback'); api(a, 'POST', f'/forms/{le["id"]}/publish', {})
    u = js('''apply_filters("bcl_feedback_url","",(object)["id"=>7,"settings"=>["title"=>"Judging","title_fr"=>"Jugement"]],get_user_by("login","bob")->ID)''')
    ok('a finished online course gives a link', '/feedback/online-course-feedback/?i=' in u)
    ok('Learning asks for it', "'bcl_feedback_url'" in open(HERE + '/../learning/boxing-canada-learning/includes/class-bcl-rest.php').read())
    cm = js('''apply_filters("bcp_outbox_mail",["kind"=>"coach_course","to"=>"new@example.org","course"=>"IB","lang"=>"fr","nccp"=>"123","eventId"=>"9","subject"=>"Bravo","body"=>"Sondage : https://forms.gle/gbDNnog19d82gDSa6"],[])["body"]''')
    ok('the Google survey stays while the course form is a draft', 'forms.gle' in cm)
    cc = form('coaching-course-feedback'); api(a, 'POST', f'/forms/{cc["id"]}/publish', {})
    cm = js('''apply_filters("bcp_outbox_mail",["kind"=>"coach_course","to"=>"new@example.org","course"=>"IB","lang"=>"fr","nccp"=>"123","eventId"=>"9","subject"=>"Bravo","body"=>"Sondage : https://forms.gle/gbDNnog19d82gDSa6"],[])["body"]''')
    ok('then the new form takes its place', ['forms.gle' in cm, '/feedback/coaching-course-feedback/?i=' in cm], [False, True])

    # ---- asking by hand
    a.goto(f'/feedback/#/form/{ce["id"]}/send'); a.locator('.bcfb-people').fill('someone@example.org\nnot an address'); a.get_by_role('button', name='Send', exact=True).click(); a.locator('.bcfb-ask .bcu-btn-danger').click()
    a.get_by_text(re.compile('Sent: 1. Asked before: 0. Not found')).wait_for()
    ok('what could not be reached stays in the box', a.locator('.bcfb-people').input_value(), 'not an address'); shot(a, 'asked')
    m = js('get_option("bcfb_test_mail")') or []
    ok('email in both languages when it isn’t known', [len(m), m and 'Your answers are anonymous' in m[-1]['message'] and 'Vos réponses sont anonymes' in m[-1]['message']], [1, True])

    # ---- earlier answers, from a file (all made up)
    q = lambda i, kind, **x: dict(id=i, kind=kind, text='Old ' + i, text_fr='Ancien ' + i, **x)
    old = {'bcfb_import': 1, 'forms': [
        {'template': 'camp', 'map': {'sections': [{'id': 's', 'items': [q('q13', 'para'), q('e-food', 'scale', min=1, max=5, measure='overall'), q('q1', 'scale', min=0, max=5)]}]}, 'subjects': [{'key': 'old-camp', 'en': 'Old camp', 'fr': 'Ancien camp'}],
         'responses': [{'ref': f'x|{n}', 'about': 'old-camp', 'at': '2024-05-0%d' % (n + 1), 'lang': '', 'answers': {'e-food': n + 1, 'q1': 0, 'q13': 'Old words'}} for n in range(5)] + [{'ref': 'x|9', 'about': '', 'at': 'yesterday', 'answers': {'e-food': 1}}, {'ref': 'x|10', 'about': '', 'at': '2024-05-09', 'answers': {'e-food': 9}}]},
        {'settings': {'title': 'Old survey', 'title_fr': 'Ancien sondage', 'program': 'other'}, 'map': {'sections': [{'id': 's', 'items': [q('q1', 'para')]}]}, 'responses': [{'ref': 'y', 'about': '', 'at': '2023-02-03', 'lang': 'fr', 'answers': {'q1': 'Bonjour'}}]}]}
    a.goto('/feedback/#/forms'); a.get_by_text('Bring in earlier answers').click()
    pick = lambda d: a.get_by_label('File with earlier answers').set_input_files({'name': 'old.json', 'mimeType': 'application/json', 'buffer': json.dumps(d).encode()})
    pick({'no': 1}); a.get_by_role('button', name='Bring in the answers').click(); a.get_by_text('This is not a file with earlier answers.').first.wait_for()
    pick(old); a.get_by_role('button', name='Bring in the answers').click(); a.get_by_text('5 added, 2 could not be read').wait_for(); shot(a, 'earlier')
    a.get_by_role('button', name='Bring in the answers').click(); a.get_by_text('5 were there already').first.wait_for()
    cf = form('training-camp-feedback')
    ok('nobody is counted twice', [js('BCFB_DB::count(%s)' % cf['id']), js('BCFB_DB::count(%s,true)' % cf['id'])], [5, 0])
    r = js('BCFB_DB::responses(%s)[0]' % cf['id'])
    ok('an answer on another scale gets a question of its own', ['q1' in r['answers'], r['answers'].get('old-q1'), r['about'], r['at'][:4]], [False, 0, 'old-camp', '2024'])
    ok('a form of its own is closed', form('old-survey')['status'], 'closed')
    a.goto(f'/feedback/#/form/{cf["id"]}/settings'); a.get_by_role('radio', name='With names').wait_for(); ok('nobody was told about names yet', a.get_by_role('radio', name='With names').is_enabled())
    ok('the starter form can still be published', api(a, 'POST', f'/forms/{cf["id"]}/publish', {}).get('ok', {}).get('status'), 'published')
    ok('and does not ask the old questions', js('array_key_exists("e-food",BCFB_Form::items(BCFB_DB::map(BCFB_DB::form(%s),1)))' % cf['id']), False)
    a.goto(f'/feedback/#/form/{cf["id"]}/results'); a.get_by_text('Old e-food').first.wait_for(); ok('old questions show in the results', a.get_by_text('Average: 3 of 5').count(), 1)
    ok('only staff can bring in answers', api(ann, 'POST', '/import', old).get('status'), 403)

    # ---- several questions in one graph, and year over year
    wp('global $wpdb; $wpdb->query("UPDATE {$wpdb->prefix}bcfb_responses SET submitted_at=REPLACE(submitted_at,\'2026-\',\'2025-\') WHERE form_id=%s AND id BETWEEN 1000 AND 1029");' % ev['id'])
    a.goto(f'/feedback/#/graph/new/{ev["id"]}/q4'); a.get_by_role('combobox', name='Add a question to this graph').wait_for(); pick = lambda n, **k: a.get_by_role('combobox', name=n, exact=True).select_option(**k)
    pick('Kind of graph', value='score'); pick('Add a question to this graph', value='q7'); pick('Add a question to this graph', value='q14'); pick('Groups', value='year'); a.locator('.bcfg-set').nth(2).wait_for(); a.wait_for_timeout(400)
    ok('three questions, a bar for each year', [a.locator('.bcfg-set').count(), a.locator('.bcfg-key li').all_inner_texts()], [3, ['2025', '2026']]); shot(a, 'graph-years')
    ok('the added questions fit in their box', a.evaluate('[...document.querySelectorAll(".bcfb-more")].every(r=>r.scrollWidth<=r.clientWidth&&r.offsetHeight<60)'))
    a.get_by_text('A colour for each question').click(); a.wait_for_timeout(500); ok('or a colour for each question', [a.locator('.bcfg-set').count(), a.locator('.bcfg-key li').count()], [2, 3])
    pick('Kind of graph', value='line'); a.wait_for_timeout(500); ok('or a line for each question', a.locator('.bcfg svg path').count(), 3)
    a.locator('.bcfg svg g[tabindex]').first.hover(); ok('the pointer tells every number', a.locator('.bcfg-tip span span, .bcfg-tip span[style]').count() >= 3); shot(a, 'graph-lines')
    a.get_by_role('button', name='Take question 3 out of the graph').click(); a.wait_for_timeout(500); ok('a question can be taken out', a.locator('.bcfg svg path').count(), 2)
    a.locator('.bcfb-check input[type=checkbox]').last.check(); a.get_by_role('button', name='Save the graph').click(); a.get_by_text('On another website').wait_for()
    k2 = re.search(r'graph/([a-f0-9]{12})', a.url).group(1); a.reload(); a.get_by_role('combobox', name='Question 2', exact=True).wait_for()
    ok('it is kept', a.get_by_role('combobox', name='Question 2', exact=True).input_value(), 'q7')
    d = out.request.get(f'/wp-json/bcfb/v1/graph/{k2}').json(); ok('open to websites', [d['type'], d['view'], len(d['series']), [r['label']['en'] for r in d['rows']]], ['multi', 'line', 2, ['2025', '2026']])
    ok('as a spreadsheet too', len(out.request.get(f'/wp-json/bcfb/v1/graph/{k2}?format=csv&lang=en').text().split('\n')[0].split(',')) >= 5)
    pick('Question', value='q1'); a.wait_for_timeout(300); pick('Kind of graph', value='bars'); pick('Groups', value='year'); a.locator('.bcfg-set').first.wait_for(); ok('the choices of a question, year by year', a.locator('.bcfg-key li').count(), 2)
    pick('What to show', value='compare'); pick('Groups', value='year'); a.wait_for_timeout(600); ok('a theme in all forms, year by year', a.locator('.bcfg-set').count() >= 1)

    # ---- the screens in French, for missing translations
    f = person('admin', 'fr')
    for path in ['', f'#/form/{fid}', f'#/form/{fid}/french', f'#/form/{fid}/settings', f'#/form/{fid}/send', f'#/form/{fid}/results', f'#/form/{ev["id"]}/results', f'#/form/{cf["id"]}/results', '#/graphs', f'#/graph/{key}', f'#/graph/{k2}', '#/graph/new']:
        f.goto('/feedback/' + path); f.wait_for_timeout(500)
        if path == f'#/form/{fid}':
            for i in range(f.locator('.bcfb-qcard').count()): f.locator('.bcfb-qcard .bcfb-qline').nth(i).click(); f.wait_for_timeout(40)
            f.get_by_role('button', name='Ajouter une question').click(); shot(f, 'french-editor', False)
    ok('no errors, and every text has its French', sorted(set(errors)), [])
    b.close()

wp('@unlink(WPMU_PLUGIN_DIR."/bcfb-test.php"); foreach(get_posts(["name"=>"bcfb-test","post_type"=>"page"]) as $p) wp_delete_post($p->ID,true); delete_option("bcfb_test_mail");')
print('\n%d failed: %s' % (len(fails), fails) if fails else '\nAll passed')
raise SystemExit(1 if fails else 0)
