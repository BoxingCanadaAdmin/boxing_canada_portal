"""Learning (learning/boxing-canada-learning) in a real browser: import, building, branching, taking a course, live class, access.
Needs the test site (tests/setup-wordpress.sh) with the plugin active and people "ann" and "bob" (made here), and Playwright.
A small must-use plugin made here stands in for the translation service.
CHROME=/usr/bin/google-chrome uses that browser instead of Playwright's own."""
import os, subprocess, sys, json, re
from playwright.sync_api import sync_playwright

HERE = os.path.dirname(os.path.abspath(__file__))
SITE = os.environ.get('SITE') or 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots'); os.makedirs(SHOTS, exist_ok=True)
FIX = os.path.join(HERE, 'fixtures', 'learning')
fails = []

def ok(what, got, want=True):
    if got == want: print('ok  ', what)
    else: fails.append(what); print('FAIL', what, '- got', repr(got), 'want', repr(want))

def wp(code): return subprocess.run(['php', HERE + '/wpcli.php', code], capture_output=True, text=True).stdout

wp('''@mkdir(WPMU_PLUGIN_DIR); file_put_contents(WPMU_PLUGIN_DIR."/bcl-test-translate.php", '<?php add_filter("bcl_translate", function($x,$en){ return "Traduit : ".$en." (en français)"; }, 10, 2);');''')
wp('''activate_plugin("boxing-canada-learning/boxing-canada-learning.php");
foreach(["ann"=>"Ann Coach","bob"=>"Bob Judge"] as $l=>$n){ if(!username_exists($l)) wp_insert_user(["user_login"=>$l,"user_pass"=>"pw","user_email"=>"$l@example.org","display_name"=>$n,"role"=>"subscriber"]); }
global $wpdb; foreach(["courses","versions","enrolments","attempts","sessions","attendance","answers"] as $t) $wpdb->query("DELETE FROM {$wpdb->prefix}bcl_$t"); delete_option("bcl_settings");''')
COOKIE = lambda who: json.loads(wp('$u=get_user_by("login","%s"); $e=time()+86400; $t=WP_Session_Tokens::get_instance($u->ID)->create($e); echo json_encode([LOGGED_IN_COOKIE=>wp_generate_auth_cookie($u->ID,$e,"logged_in",$t)]);' % who))

def api(page, method, path, body=None):
    return page.evaluate('''([m,p,b]) => BCL.api(m,p,b||undefined).then(r=>({ok:r}),e=>({err:e.message,status:e.status}))''', [method, path, body])

with sync_playwright() as pw:
    b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None, args=['--no-sandbox'])
    errors = []
    def person(who, lang='en', **kw):
        c = b.new_context(viewport=kw.get('size', {'width': 1280, 'height': 900}), base_url=SITE)
        if who: c.add_cookies([{'name': k, 'value': v, 'url': SITE} for k, v in COOKIE(who).items()])
        c.add_cookies([{'name': 'btm_lang', 'value': lang, 'url': SITE}])
        p = c.new_page(); p.set_default_timeout(12000)
        p.on('pageerror', lambda e: errors.append(f'{who}: {e}'))
        p.on('console', lambda m: errors.append(f'{who}: {m.text}') if 'No French for' in m.text else None)
        return p
    shot = lambda p, n: p.screenshot(path=f'{SHOTS}/learning-{n}.png', full_page=True)

    out = person(None); out.goto('/learning/')
    ok('signed out: asked to sign in', out.get_by_role('link', name='Sign in').count() >= 1)

    # ---- building
    a = person('admin'); a.goto('/learning/#/manage')
    ok('the French version is asked for from the start', a.get_by_text('Every course needs a French version').count(), 1); shot(a, 'manage')
    a.get_by_placeholder('Name of the new course').fill('Judging fundamental')
    a.get_by_role('button', name='Create course').click()
    a.locator('input[type=file]').wait_for(state='attached')
    ok('and again in the course', a.get_by_text('can’t be offered before its French version').count(), 1)
    a.get_by_role('button', name='Rename').click(); a.get_by_label('Name of the course').fill('Judging fundamentals'); a.get_by_role('button', name='Save', exact=True).click()
    a.get_by_role('heading', name='Judging fundamentals').wait_for()
    a.locator('input[type=file]').set_input_files(FIX + '/deck.pptx')
    a.locator('.bcl-setcard .bcl-thumb').first.wait_for(timeout=25000)
    ok('PowerPoint: four slides, the hidden one left out', a.locator('.bcl-setcard .bcl-thumb').count(), 4)
    a.wait_for_function("[...document.querySelectorAll('.bcl-thumb img')].every(i=>i.complete&&i.naturalWidth>1000)")
    course = int(re.search(r'manage/(\d+)', a.url).group(1))
    a.locator('.bcl-thumb').first.click()
    ok('speaker notes came along', a.locator('.bcl-edit textarea').first.input_value(), 'Welcome everyone.\nIntroduce yourself.')
    a.wait_for_timeout(400); shot(a, 'slide')
    # Next and Previous stay in reach, and the page stays where it is
    a.set_viewport_size({'width': 1280, 'height': 420}); a.locator('.bcl-edit textarea').first.scroll_into_view_if_needed(); a.mouse.wheel(0, 60); a.wait_for_timeout(300)
    y = a.evaluate('scrollY'); seen = []
    for name in ['Next', 'Next', 'Next', 'Previous', 'Previous']:
        a.locator('.bcl-edithead').get_by_role('button', name=name).click(); seen.append([a.locator('.bcl-edithead b').inner_text(), a.evaluate('scrollY')]); a.wait_for_timeout(250); seen[-1].append(a.evaluate('scrollY'))
    ok('next and previous slide without the page moving', y > 200 and seen, [[f'Slide {n}', y, y] for n in (2, 3, 4, 3, 2)])
    shot(a, 'next'); a.evaluate('scrollTo(0,200)'); y = a.evaluate('scrollY'); a.locator('.bcl-thumb').nth(3).click(); a.wait_for_timeout(300)
    ok('nor when picking one from the strip', [a.locator('.bcl-edithead b').inner_text(), a.evaluate('scrollY')], ['Slide 4', y])
    a.locator('.bcl-setcard > div .bcl-edithead').first.wait_for(); a.evaluate("document.querySelector('.bcl-edit').style.height='2500px';scrollTo(0,1500)"); y = a.evaluate('scrollY')
    a.locator('.bcl-edithead').get_by_role('button', name='Previous').click(); a.wait_for_timeout(300)
    ok('nor when the next one is much shorter, with the buttons in view', [a.evaluate('scrollY'), a.locator('.bcl-edithead').bounding_box()['y'] >= 0], [y, True])
    a.locator('.bcl-thumb').first.click(); a.set_viewport_size({'width': 1280, 'height': 900})
    # a second set from the PDF
    a.get_by_role('button', name='Add a slide set').click()
    a.locator('.bcl-setcard').nth(1).locator('input[type=file]').set_input_files(FIX + '/deck.pdf')
    a.wait_for_function("document.querySelectorAll('.bcl-setcard')[1].querySelectorAll('.bcl-thumb').length===4", timeout=25000)
    a.get_by_text('All changes saved').wait_for()
    # finish the map through the server: a quiz, a score path, a choice
    r = api(a, 'GET', f'/manage/courses/{course}')['ok']
    m, s1, s2 = r['map'], r['map']['sets'][0], r['map']['sets'][1]
    q = lambda i, **o: dict({'id': i, 'type': 'quiz', 'title': 'Check ' + i, 'pass': 50, 'tries': 2, 'must': False, 'counts': True, 'questions': [
        {'id': 'one', 'kind': 'one', 'text': 'Who signals the end of a round?', 'text_fr': 'Qui signale la fin du round?', 'why': 'The timekeeper.', 'options': [{'id': 'a', 'text': 'The timekeeper', 'text_fr': 'Le chronométreur', 'ok': True}, {'id': 'b', 'text': 'The coach', 'text_fr': "L’entraîneur"}]},
        {'id': 'sh', 'kind': 'short', 'text': 'How many judges score a bout?', 'answers': ['5', 'five', 'cinq']}]}, **o)
    s1['name'] = 'Main'; s2['name'] = 'Review'; s1['items'] = s1['items'][:2] + [q('qa')]
    s2['items'] = s2['items'][:1]
    m['sets'].append({'id': 'pick', 'name': 'Pick a path', 'items': [q('qb', must=True, tries=3)], 'next': {'type': 'choice', 'prompt': 'Which role?', 'options': [{'id': 'o1', 'label': 'Judge', 'to': 'finish'}, {'id': 'o2', 'label': 'Referee', 'to': s2['id']}]}})
    s1['next'] = {'type': 'score', 'min': 70, 'pass': 'pick', 'fail': s2['id']}
    s2['next'] = {'type': 'set', 'to': 'pick'}
    ok('an old revision is refused', api(a, 'POST', f'/manage/courses/{course}', {'rev': 0, 'map': m}).get('status'), 409)
    r2 = api(a, 'POST', f'/manage/courses/{course}', {'rev': r['rev'], 'map': m, 'settings': {'pass_mark': 60}})['ok']
    ok('no problems left', r2['problems'], [])
    a.reload(); a.locator('.bcl-flow svg').wait_for(); a.wait_for_timeout(500); shot(a, 'builder')
    a.locator('.bcl-thumb.quiz').first.click(); a.wait_for_timeout(300); shot(a, 'quiz-editor')
    # EN → FR between two fields, also on a question just written
    ed1 = a.locator('.bcl-edit'); n = ed1.locator('.bcl-copy').count(); a.get_by_role('button', name='One answer').click()
    ok('a button per pair of fields: question, two answers, explanation', ed1.locator('.bcl-copy').count() - n, 4)
    qn = ed1.locator('.bcl-qedit').last; qn.get_by_label('Question').fill('Is a jab a punch?'); qn.locator('.bcl-copy').first.click()
    ok('copied and marked', [qn.get_by_label('In French').first.input_value(), qn.locator('.is-missing').count()], ['Is a jab a punch?', 1])
    qn.get_by_label('In French').first.fill('Un jab est-il un coup?'); ok('translated in place', qn.locator('.is-missing').count(), 0)
    qn.locator('.bcl-copy').first.click(); a.locator('dialog').get_by_role('button', name='Cancel').click()
    ok('asks before replacing a translation', qn.get_by_label('In French').first.input_value(), 'Un jab est-il un coup?')
    qn.get_by_label('Answer 1').fill('Yes'); qn.locator('.bcl-copy').nth(1).click(); ok('answers too', qn.get_by_label('In French').nth(1).input_value(), 'Yes'); shot(a, 'copy-between')
    qn.get_by_role('button', name='Delete').click()
    ed1.get_by_label('Show the answers in a random order').check()
    # the English copied into the empty French fields: marked, and not counted as French until changed or confirmed
    a.get_by_role('button', name='Copy this whole quiz').click()
    fr = a.locator('.bcl-qedit').first.locator('textarea, input[type=text]')
    ok('copied, without touching the French that was there', [a.locator('.bcl-edit').get_by_label('In French').first.input_value(), fr.nth(1).input_value(), a.locator('.bcl-edit .is-missing').count()], ['Check qa', 'Qui signale la fin du round?', 4])
    a.locator('.bcl-edit .is-missing').nth(1).fill('Le chronométreur.'); shot(a, 'quiz-copied')
    ok('translated: no longer marked', a.locator('.bcl-edit .is-missing').count(), 3)
    a.get_by_text('All changes saved').wait_for(); a.wait_for_timeout(900); a.goto(f'/learning/#/manage/{course}/french')
    a.get_by_text('Still in English').nth(2).wait_for(); a.reload(); a.get_by_text('Still in English').nth(2).wait_for()
    ok('kept after reloading', a.get_by_text('Still in English').count(), 3)
    a.get_by_role('button', name='It’s the same in French').first.click(); ok('confirmed as the same', a.get_by_text('Still in English').count(), 2)
    a.get_by_role('button', name='Copy this whole quiz').last.click(); ok('the other quiz too, from the French page', a.get_by_text('Still in English').count() > 4)
    a.get_by_text('All changes saved').wait_for(); a.wait_for_timeout(900)
    r = api(a, 'GET', f'/manage/courses/{course}')['ok']
    ok('the website agrees it isn’t French yet', any('A quiz has texts' in x['text'] for x in r['french']))
    a.goto(f'/learning/#/manage/{course}'); a.locator('.bcl-thumb.quiz').first.click()
    a.locator('.bcl-qedit input[type=text]').first.fill('The timekeeper (gong)')
    a.goto(f'/learning/#/manage/{course}/settings')   # leaving at once must still save
    a.get_by_text('Pass mark for the course').wait_for()
    ok('a change made just before leaving is kept', 'gong' in json.dumps(api(a, 'GET', f'/manage/courses/{course}')))
    shot(a, 'settings')
    a.goto(f'/learning/#/preview/{course}'); a.locator('.bcl-slide').wait_for()
    ok('preview says so', a.get_by_text('Nothing is recorded').count(), 1)

    # ---- before publishing
    ann = person('ann'); ann.goto('/learning/')
    ann.get_by_text('No courses are open to you yet').wait_for()
    file = s1['items'][0]['file']
    ok('a draft’s slide is not handed out', ann.request.get(f'/learning/?slide={course}/{file}').status, 404)
    ok('no managing for others', [api(ann, 'GET', f'/manage/courses/{course}').get('status'), api(ann, 'POST', '/manage/courses', {'title': 'x'}).get('status'), api(ann, 'GET', '/manage/settings').get('status')], [404, 403, 403])
    a.goto(f'/learning/#/manage/{course}'); a.get_by_role('button', name='Publish', exact=True).click()
    a.get_by_text('The French version has to be complete before').wait_for()

    # ---- attached files: an upload with its French, and a link for both languages
    a.goto(f'/learning/#/manage/{course}/files'); a.get_by_role('button', name='Add a file or link').click()
    big = os.path.join(SHOTS, 'Rule book été.pdf'); open(big, 'wb').write(b'%PDF-1.4\n' + os.urandom(2500000))
    small = os.path.join(SHOTS, 'livre.docx'); open(small, 'wb').write(b'PK\x03\x04 x')
    evil = os.path.join(SHOTS, 'x.php'); open(evil, 'w').write('<?php echo 1;')
    up = lambda n: a.locator('main input[type=file]').nth(n)
    up(0).set_input_files(evil); a.get_by_text('This kind of file can’t be attached').wait_for()
    up(0).set_input_files(big); a.get_by_role('link', name='Rule book été.pdf').wait_for()
    ok('the title comes from the file', a.get_by_label('Title').first.input_value(), 'Rule book été')
    up(0).set_input_files(small); a.get_by_role('link', name='livre.docx').wait_for()
    a.get_by_label('In French').nth(0).fill('Livre des règlements'); a.get_by_label('Description').first.fill('Read chapters 1 to 3.'); a.get_by_label('In French').nth(1).fill('Lisez les chapitres 1 à 3.')
    a.get_by_role('button', name='Add a file or link').click()
    a.get_by_label('Title').nth(1).fill('Boxing Canada website'); a.get_by_label('Link to the English file').fill('boxingcanada.org'); a.get_by_label('same file serves both').nth(1).check()
    a.get_by_text('All changes saved').wait_for(); a.wait_for_timeout(900); shot(a, 'files')
    fl = api(a, 'GET', f'/manage/courses/{course}')['ok']['map']['files']
    ok('both kept', [(x['name'], x['name_fr'], x['link'], x['same']) for x in fl], [('Rule book été.pdf', 'livre.docx', '', False), ('', '', 'https://boxingcanada.org', True)])
    r = a.request.get(f"/learning/?file={course}/{fl[0]['file']}")
    ok('the upload comes back whole', [r.body() == open(big, 'rb').read(), r.headers['content-type'], r.headers['content-disposition'].split(';')[0]], [True, 'application/pdf', 'inline'])
    ok('not before it is published', person('ann').request.get(f"/learning/?file={course}/{fl[0]['file']}").status, 404)

    # ---- the French version
    a.goto(f'/learning/#/manage/{course}/french'); a.get_by_text('so the course can’t be offered yet').wait_for(); shot(a, 'french-empty')
    with a.expect_download() as d: a.get_by_role('button', name='Download for a translator').click()
    import csv
    rows = list(csv.reader(open(d.value.path(), encoding='utf-8-sig', newline='')))
    t1 = next(r for r in rows if r[2] == 'Judging fundamentals' and r[0] != 'c|title'); t1[3] = 'Principes du jugement'
    name = next(r for r in rows if r[0] == 'c|title'); name[3] = 'Juger : l’essentiel'
    ok('copied English goes to the translator as missing', next(r for r in rows if r[2] == 'Check qb')[3], '')
    gone = next(r for r in rows if r[2] == 'Check qa'); gone[2] = 'An older title'; gone[3] = 'Vieux titre'
    sheet = os.path.join(SHOTS, 'fr.csv')
    with open(sheet, 'w', encoding='cp1252', newline='', errors='replace') as fh: csv.writer(fh, delimiter=';').writerows([rows[0], t1, name, gone])   # as French Excel saves it
    a.locator('input[accept^=".csv"]').set_input_files(sheet)
    a.get_by_text('French texts added or changed: 2').wait_for(); a.get_by_text('changed since: 1').wait_for()
    a.get_by_role('button', name='Translate what is missing').click()
    a.get_by_text('French slides: 2 of 3').wait_for(timeout=40000)   # the third came from a PDF
    a.wait_for_function("[...document.querySelectorAll('.bcl-frslide img, .bcl-fritem img')].every(i=>i.complete||i.loading==='lazy')")
    a.locator('.is-busy').wait_for(state='detached'); a.get_by_text('All changes saved').wait_for()
    fm = api(a, 'GET', f'/manage/courses/{course}')['ok']; it = fm['map']['sets'][0]['items'][0]
    ok('the translator’s words are kept', [it['texts'][0]['fr'], fm['settings']['title_fr']], ['Principes du jugement', 'Juger : l’essentiel'])
    ok('and are not marked for checking, the automatic ones are', [any(k.startswith(it['id'] + '|t|') and fm['map']['mt'].count(k) for k in [t1[0]]), len(fm['map']['mt']) > 10], [False, True])
    a.locator('.bcl-fritem img').nth(3).scroll_into_view_if_needed(); a.wait_for_timeout(500); shot(a, 'french-drawn')
    open(SHOTS + '/learning-french-slide.jpg', 'wb').write(a.request.get(f"/learning/?slide={course}/{fm['map']['sets'][0]['items'][1]['file_fr']}").body())
    # changing a word on a drawn slide takes its picture away until it is drawn again
    box = a.locator('.bcl-fritem').first.locator('textarea').first; box.fill('Les principes du jugement')
    a.get_by_text('French slides: 1 of 3').wait_for(); a.get_by_role('button', name='Draw this slide in French').first.click()
    a.get_by_text('French slides: 2 of 3').wait_for(timeout=30000)
    with a.expect_download() as d: a.get_by_role('button', name='Download the French PowerPoint').first.click()
    import zipfile
    z = zipfile.ZipFile(d.value.path()); xml = z.read('ppt/slides/slide1.xml').decode()
    ok('the French PowerPoint has the French', ['Les principes du jugement' in xml, 'Judging fundamentals<' in xml, z.testzip()], [True, False, None])
    ok('a PowerPoint is only for managers', person('ann').request.get(f"/learning/?slide={course}/{it['deck']}").status, 404)
    a.get_by_label('Use the same picture in French').last.check()
    a.get_by_text('The French version is complete').wait_for(); shot(a, 'french-done')
    # English changed afterwards: the French is marked for checking
    a.get_by_text('All changes saved').wait_for(); n = len(api(a, 'GET', f'/manage/courses/{course}')['ok']['map']['mt'])
    a.goto(f'/learning/#/manage/{course}/settings'); a.get_by_label('Name of the course').fill('Judging fundamentals 1'); a.get_by_label('Name of the course').fill('Judging fundamentals')
    a.wait_for_timeout(1200); a.get_by_label('Name of the course').fill('Judging: the fundamentals'); a.wait_for_timeout(1500)
    ok('French whose English changed is marked', 'c|title' in api(a, 'GET', f'/manage/courses/{course}')['ok']['map']['mt'])
    a.goto(f'/learning/#/manage/{course}'); a.get_by_role('button', name='Publish', exact=True).click()
    a.get_by_text('Published', exact=True).first.wait_for()

    ann.reload(); ann.get_by_role('link', name='Rule book été').wait_for()
    ok('learners have the files, signed-out people don’t', [ann.request.get(f"/learning/?file={course}/{fl[0]['file']}").status, out.request.get(f"/learning/?file={course}/{fl[0]['file']}").status], [200, 404])
    af = person('ann', 'fr'); af.goto('/learning/'); af.get_by_role('link', name='Livre des règlements').wait_for()
    ok('in French, the French file', [fl[0]['file_fr'] in af.get_by_role('link', name='Livre des règlements').get_attribute('href'), af.get_by_text('Lisez les chapitres').count()], [True, 1]); shot(af, 'files-learner')
    # ---- taking it: low score, review, then the choice
    ann.reload(); ann.get_by_role('link', name='Start').click()
    ann.locator('.bcl-slide').wait_for(); ann.wait_for_function("document.querySelector('.bcl-slide').naturalWidth>0"); shot(ann, 'player')
    ok('slides are handed out now', ann.request.get(f'/learning/?slide={course}/{file}').status, 200)
    ok('signed out gets no slide', out.request.get(f'/learning/?slide={course}/{file}').status, 404)
    ok('the files are under the slides', ann.get_by_role('link', name='Rule book été').count(), 1)
    nxt = lambda p: p.locator('.bcl-foot button').last.click()
    nxt(ann); ann.get_by_text('2 of 3').wait_for(); nxt(ann); ann.locator('.bcl-quiz').wait_for()
    order = lambda: ann.locator('.bcl-option').all_inner_texts()
    o1 = order(); ann.reload(); ann.locator('.bcl-quiz, .bcl-slide').first.wait_for(); ann.locator('.bcl-quiz').wait_for()
    ok('random answers keep their order on reload', [order(), len(o1)], [o1, 2])
    ok('the quiz holds Next', ann.locator('.bcl-foot button').last.is_disabled())
    aid = int(wp('global $wpdb; echo $wpdb->get_var("SELECT id FROM {$wpdb->prefix}bcl_attempts WHERE status=\'going\'");'))
    ok('the browser never gets the answers early', '"ok"' in json.dumps(api(ann, 'GET', f'/attempts/{aid}')['ok']) or 'cinq' in json.dumps(api(ann, 'GET', f'/attempts/{aid}')['ok']), False)
    ok('someone else’s run is closed', api(a, 'GET', f'/attempts/{aid}').get('status'), 404)
    ann.get_by_label('The coach').check(); ann.get_by_role('button', name='Hand in').click()
    ann.locator('dialog').get_by_role('button', name='Hand in').click()
    ann.get_by_text('You scored 0%').wait_for(); shot(ann, 'quiz-wrong')
    nxt(ann); ann.get_by_text('1 of 1').wait_for()   # the review set, from the PDF
    ann.reload(); ann.locator('.bcl-slide').wait_for()   # comes back to the same place
    nxt(ann); ann.locator('.bcl-quiz').wait_for()
    ann.get_by_label('The timekeeper').check(); ann.get_by_label('Your answer').fill('Five'); ann.get_by_role('button', name='Hand in').click()
    ann.get_by_text('Quiz passed').wait_for(); shot(ann, 'quiz-right')
    nxt(ann); ann.locator('.bcl-path').first.wait_for(); shot(ann, 'choice')
    ann.get_by_role('button', name='Judge').click()
    ann.locator('.bcl-verdict').wait_for(); shot(ann, 'result')
    ok('50% overall is under the 60% pass mark', [ann.locator('.bcl-verdict').inner_text(), ann.locator('.bcl-score').inner_text()], ['Not passed', '50%'])
    ann.get_by_role('button', name='Start again').click(); ann.locator('.bcl-slide').wait_for()
    nxt(ann); ann.get_by_text('2 of 3').wait_for(); nxt(ann); ann.locator('.bcl-quiz').wait_for()
    def right(p):
        p.get_by_label('The timekeeper').check(); p.get_by_label('Your answer').fill('5'); p.get_by_role('button', name='Hand in').click(); p.get_by_text('Quiz passed').wait_for()
    right(ann); nxt(ann); ann.wait_for_function("!document.querySelector('.bcl-quiz .bcu-note')"); right(ann); nxt(ann)
    ann.get_by_role('button', name='Judge').click(); ann.locator('.bcl-verdict.ok').wait_for()
    ok('second run passes', ann.locator('.bcl-score').inner_text(), '100%')
    ann.goto('/learning/#/'); ann.get_by_text('Passed · 100%').wait_for(); shot(ann, 'courses')
    a.goto(f'/learning/#/manage/{course}/learners'); a.get_by_text('Ann Coach').wait_for(); shot(a, 'learners')
    ok('two tries used by one person on two tabs count once', len(set(r.get('status') or 'ok' for r in ann.evaluate(f'''async()=>{{const s=await BCL.api('POST','/courses/{course}/start',{{}});await BCL.api('POST','/attempts/'+s.attempt+'/go',{{to:1}});await BCL.api('POST','/attempts/'+s.attempt+'/go',{{to:2}});
      const f=()=>BCL.api('POST','/attempts/'+s.attempt+'/quiz',{{item:'qa',answers:{{}}}}).then(()=>({{}}),e=>({{status:e.status}}));await Promise.all([f(),f(),f(),f()]);const v=await BCL.api('GET','/attempts/'+s.attempt);window.__n=v.view.quiz.qa.n;return [{{}}]}}'''))) == 1 and ann.evaluate('window.__n') <= 2)

    # ---- a live class with quiz; instructor by email
    api(a, 'POST', f'/manage/courses/{course}', {'rev': api(a, 'GET', f'/manage/courses/{course}')['ok']['rev'], 'settings': {'instructors': ['bob@example.org']}})
    bob = person('bob'); bob.goto(f'/learning/#/manage/{course}/live')
    bob.get_by_role('button', name='Plan a live class').click()
    bob.get_by_label('Title (optional)').fill('Evening class'); bob.get_by_label('In French').fill('Classe du soir'); bob.locator('select').last.select_option('none')
    bob.get_by_role('button', name='Save').click(); bob.get_by_text('Evening class').wait_for(); shot(bob, 'live-list')
    ok('instructors can’t change the course', api(bob, 'POST', f'/manage/courses/{course}', {'rev': 1}).get('status'), 404)
    bob.get_by_role('link', name='Open', exact=True).click(); bob.get_by_role('button', name='Start class').click(); bob.locator('.bcl-slide').wait_for()
    ann.goto('/learning/#/'); ann.reload(); ann.get_by_text('Live now').wait_for(); ann.get_by_role('link', name='Open', exact=True).click()
    ann.locator('.bcl-slide').wait_for()
    ok('learners have no controls', ann.get_by_role('button', name='Next').count(), 0)
    sid = int(re.search(r'live/(\d+)', ann.url).group(1))
    ok('nor through the server', api(ann, 'POST', f'/live/{sid}/control', {'do': 'end'}).get('status'), 404)
    bob.locator('.bcl-thumb').nth(2).click()
    ann.locator('.bcl-quiz').wait_for(timeout=8000)
    ann.get_by_label('The timekeeper').check(); ann.wait_for_timeout(4000)
    ok('typing survives the clock', ann.get_by_label('The timekeeper').is_checked())
    ok('live quiz without its answers', '"ok"' in json.dumps(api(ann, 'GET', f'/live/{sid}/state')['ok']), False)
    ann.get_by_label('Your answer').fill('3'); ann.get_by_role('button', name='Hand in').click(); ann.get_by_text('Your answers are in').wait_for()
    bob.get_by_text('1 person has answered').wait_for(timeout=8000); bob.get_by_role('button', name='Show the answers').click()
    ann.get_by_text('You scored 50%').wait_for(timeout=8000); shot(ann, 'live-learner'); shot(bob, 'live-host')
    ok('an answer after the reveal is refused', api(bob, 'POST', f'/live/{sid}/answer', {'item': 'qa', 'answers': {}}).get('status'), 409)
    bob.get_by_role('button', name='End class').click(); bob.locator('dialog').get_by_role('button', name='End class').click()
    ann.get_by_text('This class has ended').wait_for(timeout=8000)
    rep = api(bob, 'GET', f'/live/{sid}/report')['ok']
    ok('attendance has both, with Ann’s score', sorted((x['name'], x['score']) for x in rep), [('Ann Coach', 50), ('Bob Judge', None)])

    # ---- price and invitation
    rev = api(a, 'GET', f'/manage/courses/{course}')['ok']['rev']
    c2 = api(a, 'POST', '/manage/courses', {'title': 'Paid course'})['ok']['id']
    api(a, 'POST', f'/manage/courses/{c2}', {'rev': 1, 'map': {'start': 'x', 'sets': [{'id': 'x', 'name': 'X', 'items': [{'id': 'v', 'type': 'video', 'url': 'https://youtu.be/dQw4w9WgXcQ'}], 'next': {'type': 'finish'}}]}, 'settings': {'price_cents': 4500, 'title_fr': 'Cours payant'}})
    ok('published', api(a, 'POST', f'/manage/courses/{c2}/publish', {})['ok']['status'], 'published')
    ok('nothing to publish after publishing', api(a, 'GET', f'/manage/courses/{c2}')['ok']['changed'], False)
    ok('no start before paying', api(ann, 'POST', f'/courses/{c2}/start', {}).get('status'), 402)
    uid = [x for x in api(a, 'GET', f'/manage/courses/{c2}/learners')['ok']][0]
    ok('listed as unpaid', uid['status'], 'unpaid')
    api(a, 'POST', f'/manage/courses/{c2}/learners', {'do': 'paid', 'user': uid['user']})
    ok('start after paying', 'ok' in api(ann, 'POST', f'/courses/{c2}/start', {}))
    ok('a course people joined can’t be deleted', api(a, 'DELETE', f'/manage/courses/{c2}').get('status'), 409)
    wp(f'global $wpdb; $s=json_decode($wpdb->get_var("SELECT settings FROM {{$wpdb->prefix}}bcl_courses WHERE id={c2}"),true); $s["open_to"]="invite"; $wpdb->update($wpdb->prefix."bcl_courses",["settings"=>json_encode($s)],["id"=>{c2}]);')
    bob.goto('/learning/#/'); ok('invitation only: hidden from others', api(bob, 'POST', f'/courses/{c2}/start', {}).get('status'), 404)

    # ---- French, and a phone
    f = person('admin', 'fr'); f.goto('/learning/'); f.get_by_role('heading', name='Mes cours').wait_for()
    for path, text in [('#/manage', 'Gérer les cours'), (f'#/manage/{course}', 'Après cette série'), (f'#/manage/{course}/french', 'La version française est complète'), (f'#/manage/{course}/files', 'Le même fichier sert'), (f'#/manage/{course}/settings', 'Note de passage du cours'), (f'#/manage/{course}/learners', 'Nouveaux essais|Réussi'), (f'#/manage/{course}/live', 'Planifier une classe'), (f'#/preview/{course}', 'Ceci est un aperçu')]:
        f.goto('/learning/' + path); f.get_by_text(re.compile(text)).first.wait_for()
    f.goto(f'/learning/#/manage/{course}'); f.locator('.bcl-thumb.quiz').first.click(); f.get_by_text('Ajouter une question').wait_for(); shot(f, 'french')
    ph = person('ann', size={'width': 390, 'height': 800}); ph.goto(f'/learning/#/take/{course}'); ph.locator('.bcl-stage > *').wait_for(); ph.wait_for_timeout(500)
    ok('no sideways scrolling on a phone', ph.evaluate('document.documentElement.scrollWidth<=innerWidth')); shot(ph, 'phone')
    ok('no script errors, no missing French', errors, [])
    b.close()
print('%d failed' % len(fails) if fails else 'All passed'); sys.exit(1 if fails else 0)
