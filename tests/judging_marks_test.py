"""Pass marks by judge level: set in Officials Programs > Officials pathway, used by Judging practice for all the bouts of a
level together. One bout never shows a pass, a fail or a percentage.
RING_PLUGIN_DIR=/path/to/boxing-tournament-manager python3 tests/judging_marks_test.py"""
import json, os, re, shutil, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
RING = os.environ.get('RING_PLUGIN_DIR')
if not RING: sys.exit('Set RING_PLUGIN_DIR to the boxing-tournament-manager folder.')
DEST = os.path.join(HERE, '.wordpress/site/wp-content/plugins/boxing-tournament-manager'); PLUG = 'boxing-tournament-manager/boxing-tournament-manager.php'
def php(c):
    r = subprocess.run(['php', WPCLI, c], capture_output=True, text=True)
    if r.returncode: sys.exit(r.stdout[-1500:] + r.stderr[-1500:])
    return r.stdout
RESET = 'deactivate_plugins("%s"); global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%%bcp_login_%%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();' % PLUG
php(RESET); shutil.rmtree(DEST, ignore_errors=True); shutil.copytree(RING, DEST)
php('$r = activate_plugin("%s"); if (is_wp_error($r)) { echo $r->get_error_message(); exit(1); }' % PLUG)
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->prefix}btm_training_videos"); $wpdb->query("DELETE FROM ".BTM_Remote::t());')
SHOTS = os.environ.get('SHOTS'); fails, errs = [], []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def login(b, who):
    ctx = b.new_context(viewport={'width': 1400, 'height': 1000}); ctx.route('**/*.ytimg.com/**', lambda r: r.abort()); ctx.route('**/fonts.g*/**', lambda r: r.abort())
    assert ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}).ok
    p = ctx.new_page(); p.on('pageerror', lambda e: errs.append(str(e))); return p
def practice(p, h='#videos'):
    p.goto('about:blank'); p.goto(BASE + '/remote-judging/' + h); p.wait_for_selector('.rj-tabs'); p.wait_for_timeout(1500)
    got = p.get_by_role('button', name='Got it')
    if got.count(): got.click()
API = '''([u, b]) => BTMLive.api(u, {method: 'POST', body: b})'''
def score(p, vid, right, attempt=1):   # the reference is always 10-9 red: "right" rounds of 3 agree with it
    for r in (1, 2, 3): p.evaluate(API, ['remote/score', {'video': vid, 'round': r, 'red': 10 if r <= right else 9, 'blue': 9 if r <= right else 10, 'attempt': attempt}])
try:
    with sync_playwright() as pw:
        b = pw.chromium.launch(); nso = login(b, 'philippe.stlaurent@example.ca')
        official = json.loads(php('foreach (BCP_Store::all("s_users") as $u) { if ("official" === $u["role"] && "approved" === $u["status"]) { echo wp_json_encode($u["email"]); break; } }'))
        practice(nso)
        ref = {'1': {str(r): {'red': 10, 'blue': 9} for r in (1, 2, 3)}}
        def video(i, courses, pub=True): return nso.evaluate(API, ['remote/video', {'title': 'Bout %d' % i, 'yt': 'abcdefghi%02d' % i, 'desc': '', 'kind': 'nat', 'red': 'A (QC)', 'blue': 'B (ON)', 'courses': courses, 'judges': 1, 'published': pub, 'start': 0, 'sort': i, 'rounds': [{'start': 10, 'end': 190}, {'start': 250, 'end': 430}, {'start': 490, 'end': 670}], 'ref': ref, 'warnings': []}])['id']
        v = [video(i, ['L4']) for i in range(5)]; l3 = video(5, ['L3']); video(6, ['L4'], False)
        nso.goto(BASE + '/remote-judging/#manage/%d' % v[0]); nso.wait_for_selector('[data-a=msave]')
        check(nso.locator('[data-m=pass]').count() == 0, 'a training video has no pass mark of its own')
        j = login(b, official); practice(j)
        t4 = lambda p: re.sub(r'\s+', ' ', p.inner_text('.rj-tile[data-level=L4]'))
        check('Not started' in t4(j) and '0 of 5 bouts' in t4(j) and 'Pass 80% Strong Pass 90% High Performance 95%' in t4(j), 'usual marks, drafts not counted: ' + t4(j))
        tops = j.evaluate("[...document.querySelectorAll('.rj-tile[data-level=L4] .rj-mark')].map(e => [Math.round(e.getBoundingClientRect().top), e.getClientRects().length])"); check(len(tops) == 3 and len({t for t, n in tops}) == 3, 'each mark is on its own line ' + str(tops))
        score(j, v[0], 0); score(j, v[0], 3, 2)   # a first try all wrong, then a better one
        practice(j); check('100%' in t4(j) and 'High Performance so far' in t4(j) and '1 of 5' in t4(j), 'the latest attempt counts, "so far": ' + t4(j))
        score(j, v[1], 0); practice(j); check('50%' in t4(j) and 'Below the pass mark so far' in t4(j), t4(j))
        score(j, v[1], 3, 2); score(j, v[2], 3); score(j, v[3], 3); score(j, v[4], 0)
        practice(j); check('80%' in t4(j) and t4(j).count('so far') == 0 and re.search(r'80% Pass 5 of 5', t4(j)), '12 of 15 rounds is a Pass: ' + t4(j))
        card = j.locator('.rj-vlist').inner_text(); check('%' not in card and not re.search('pass|fail', card, re.I), 'no bout in the list shows a percentage, a pass or a fail')
        if SHOTS: j.screenshot(path=SHOTS + '/marks-judge.png')
        j.goto(BASE + '/remote-judging/#mine'); j.wait_for_selector('.rj-levelres'); check('Pass' in t4(j), 'My scores shows the level result')
        # the NSO changes the Level 4 marks in the officials' pathway
        nso.goto(BASE + '/portal/?subtabs=off'); nso.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); nso.wait_for_timeout(1000)
        open_section(nso, 'Officials Programs'); nso.wait_for_timeout(800)
        f = lambda lab: nso.get_by_label('Level 4 Judge: ' + lab, exact=True)
        check([f(x).input_value() for x in ('Pass', 'Strong Pass', 'High Performance')] == ['80', '90', '95'], 'the pathway shows 80, 90, 95')
        check(nso.get_by_label(re.compile('Judge: Pass$')).count() == 4, 'one row for each judge level')
        f('Pass').fill('92'); f('Pass').blur(); nso.wait_for_timeout(300)
        check(nso.get_by_text('Not saved: each mark must be higher').count() == 1, 'a pass mark above the Strong Pass is refused')
        f('Pass').fill('75'); f('Pass').blur(); nso.wait_for_timeout(300); f('Strong Pass').fill('80'); f('Strong Pass').press('Enter'); nso.wait_for_timeout(3000)
        if SHOTS: f('Pass').scroll_into_view_if_needed(); nso.screenshot(path=SHOTS + '/marks-pathway.png')
        got = json.loads(php('$p = BCP_Store::get("s_programs", "prog-official"); foreach ($p["levels"] as $l) if (!empty($l["marks"])) $o[$l["id"]] = $l["marks"]; echo wp_json_encode($o);'))
        check(got == {'lv-l4j': {'pass': 75, 'strong': 80, 'high': 95}}, 'saved for Level 4 only: ' + str(got))
        practice(j); check('80% Strong Pass 5 of 5' in t4(j) and 'Pass 75% Strong Pass 80%' in t4(j), 'the judge’s result follows the new marks: ' + t4(j))
        check('Pass 80%' in j.inner_text('.rj-tile[data-level=L3]').replace('\n', ' '), 'Level 3 keeps its marks')
        practice(nso); row = nso.locator('.rj-levels tr', has_text='Level 4 course').first.locator('td').all_inner_texts(); check(row[3:6] == ['0', '1', '0'], 'NSO: judges at each mark ' + str(row))
        if SHOTS: nso.screenshot(path=SHOTS + '/marks-nso.png', full_page=True)
        nso.goto(BASE + '/remote-judging/#all'); nso.wait_for_selector('.rj-levelcell'); check('80% Strong Pass' in ' '.join(nso.locator('.rj-levelcell').all_inner_texts()).replace('\n', ' '), 'All judges shows each judge’s level result')
        if SHOTS: nso.screenshot(path=SHOTS + '/marks-all.png', full_page=True)
        j.goto('about:blank'); j.goto(BASE + '/remote-judging/?lang=fr#videos'); j.wait_for_timeout(1500); print('fr:', j.locator('.rj-levelres').inner_text().replace('\n', ' | '))
        b.close()
finally:
    php(RESET); shutil.rmtree(DEST, ignore_errors=True)
check(not errs, 'no page errors ' + str(errs[:3]))
sys.exit('FAILED: %d' % len(fails) if fails else 0)
