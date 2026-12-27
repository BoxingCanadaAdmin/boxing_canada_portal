"""Judging practice: how much of each round of a training video was watched before it was scored, and the flags in All judges.
RING_PLUGIN_DIR=/path/to/boxing-tournament-manager python3 tests/judging_watched_test.py
(RING_OLD_DIR=/path/to/an/older/version also checks the update from it.)"""
import json, os, shutil, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
RING = os.environ.get('RING_PLUGIN_DIR'); OLD = os.environ.get('RING_OLD_DIR'); SHOTS = os.environ.get('SHOTS')
if not RING: sys.exit('Set RING_PLUGIN_DIR to the boxing-tournament-manager folder.')
DEST = os.path.join(HERE, '.wordpress/site/wp-content/plugins/boxing-tournament-manager'); PLUG = 'boxing-tournament-manager/boxing-tournament-manager.php'
def php(c):
    r = subprocess.run(['php', WPCLI, c], capture_output=True, text=True)
    if r.returncode: sys.exit(r.stdout[-1500:] + r.stderr[-1500:])
    return r.stdout
def put(src): shutil.rmtree(DEST, ignore_errors=True); shutil.copytree(src, DEST, ignore=shutil.ignore_patterns('.git'))
RESET = 'deactivate_plugins("%s"); global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%%bcp_login_%%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();' % PLUG
php(RESET); put(OLD or RING)
php('$r = activate_plugin("%s"); if (is_wp_error($r)) { echo $r->get_error_message(); exit(1); }' % PLUG)
if OLD: put(RING); php('echo 1;')
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->prefix}btm_training_videos"); $wpdb->query("DELETE FROM ".BTM_Remote::t());')
# a stand-in for YouTube's player whose clock runs by itself
YT = '''window.YT={Player:function(el,o){var f=document.createElement('div');f.id=el.id;f.style.background='#345';el.replaceWith(f);var me=this;window.TP=this;this.b=0;this.a=Date.now();this.st=2;this.rate=1;
function now(){return me.b+(me.st===1?(Date.now()-me.a)/1000*me.rate:0)}function mark(st,t){me.b=t==null?now():t;me.a=Date.now();if(st)me.st=st}
this.getCurrentTime=now;this.getPlayerState=function(){return me.st};this.getPlaybackRate=function(){return me.rate};this.speed=function(r){mark();me.rate=r};this.seekTo=function(t){mark(0,t)};this.pauseVideo=function(){mark(2)};this.playVideo=function(){mark(1)};this.destroy=function(){f.remove()};setTimeout(function(){o.events.onReady()},20)}};window.onYouTubeIframeAPIReady&&window.onYouTubeIframeAPIReady();'''
fails, errs = [], []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
try:
    with sync_playwright() as pw:
        b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1470, 'height': 900})
        ctx.route('**/iframe_api', lambda r: r.fulfill(content_type='text/javascript', body=YT))
        ctx.route('**/*.ytimg.com/**', lambda r: r.abort()); ctx.route('**/fonts.g*/**', lambda r: r.abort())
        assert ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}).ok
        p = ctx.new_page(); p.on('pageerror', lambda e: errs.append(str(e))); p.goto(BASE + '/remote-judging/'); p.wait_for_selector('.rj-tabs')
        p.wait_for_timeout(1500); got = p.get_by_role('button', name='Got it')
        if got.count(): got.click()
        ref = {str(j): {str(r): {'red': 10, 'blue': 9} for r in (1, 2, 3)} for j in range(1, 6)}
        vid = p.evaluate('''v => BTMLive.api('remote/video', {method: 'POST', body: v})''', {'title': 'Men 71 kg, final', 'yt': 'abcdefghi01', 'desc': '', 'kind': 'nat', 'red': 'Alex Roy (QC)', 'blue': 'Chris Vance (ON)', 'courses': ['L4'], 'pass': 80, 'judges': 5, 'published': True, 'start': 0, 'sort': 1,
            'rounds': [{'start': 10, 'end': 20}, {'start': 30, 'end': 40}, {'start': 50, 'end': 60}], 'ref': ref, 'warnings': []})['id']
        def score(blue=9):
            p.wait_for_selector('.rj-padon', timeout=15000); w = '10' if blue == 9 else '9'
            p.locator('.lv-pick[data-c=%s][data-v="10"]' % ('red' if blue == 9 else 'blue')).click(); p.locator('.lv-pick[data-c=%s][data-v="9"]' % ('blue' if blue == 9 else 'red')).click()
            p.locator('.lv-confirm-btn').click(); p.wait_for_selector('.rj-padon', state='detached'); p.wait_for_timeout(400)
        def start(): p.goto(BASE + '/remote-judging/#videos'); p.wait_for_selector('.rj-vcard'); p.goto(BASE + '/remote-judging/#video/%s/new' % vid); p.wait_for_function('window.TP && document.querySelector(".rj-skip")'); 
        skip = lambda: p.locator('.rj-skip').click()
        # attempt 1: everything watched, breaks skipped; the page is reloaded in the middle of round 2
        start(); skip(); score(10); skip(); p.wait_for_timeout(5000); at = p.evaluate('TP.getCurrentTime()'); p.reload(); p.wait_for_function('window.TP && document.querySelector(".rj-skip")')
        p.evaluate('t => { TP.seekTo(t); TP.playVideo(); }', at); score(10); skip(); score(10)
        # attempt 2: round 1 skipped, round 2 at double speed, round 3 half watched
        start(); skip(); skip(); score(); skip(); p.evaluate('TP.speed(2)'); score(); p.evaluate('TP.speed(1)'); skip(); p.wait_for_timeout(5000); skip(); score()
        # attempt 3: scored before 1.346.0 (nothing measured): 3 s for round 2, a minute for round 3
        me = p.evaluate('BTMLive.api("remote/all")')['me']
        php('global $wpdb; foreach (array(1 => "10:00:00", 2 => "10:00:03", 3 => "10:01:03") as $r => $t) $wpdb->insert(BTM_Remote::t(), array("tournament_id" => 0, "bout_id" => "tv:%d", "user_id" => %d, "attempt" => 3, "round" => $r, "red" => 10, "blue" => 9, "mode" => "training", "created_at" => "2026-12-20 $t", "updated_at" => "2026-12-20 $t"));' % (vid, me))
        items = {i['attempt']: i for i in p.evaluate('BTMLive.api("remote/all")')['items']}
        for n in items: print(n, items[n].get('watch'))
        w = items[1]['watch']; check(all(w[r]['rt'] >= 95 and not w[r]['short'] for r in '123'), 'watched whole, with a reload in the middle: not flagged')
        w = items[2]['watch']; check(w['1']['short'] and w['1']['seen'] <= 10, 'skipped to the end: flagged')
        check(w['2']['short'] and w['2']['seen'] >= 90 and w['2']['rt'] <= 15, 'played at double speed: flagged'); check(w['3']['short'] and 35 <= w['3']['rt'] <= 65, 'half watched: flagged')
        w = items[3]['watch']; check(list(w) == ['2'] and w['2']['short'] and w['2']['max'] == 50, 'older scores: only the round scored too soon is flagged; the others are not known')
        mine = p.evaluate('BTMLive.api("remote/mine")')['items']; check(len(mine) == 3 and not any('watch' in i or 'watched' in json.dumps(i) for i in mine), 'a judge’s own scores say nothing about it')
        p.goto(BASE + '/remote-judging/#all'); p.wait_for_selector('.rj-watchcard'); t = p.inner_text('.rj-watchcard'); print(t)
        check('4' in t and '100%' in t and '0%' in t, 'All judges: flagged rounds against the others')
        p.locator('.rj-judges a').first.click(); p.wait_for_selector('.rj-itemh'); p.locator('.rj-itemh').first.click(); p.locator('.rj-attpick button').nth(1).click()
        check('not fully watched' in p.inner_text('.rj-itemh') and p.locator('.rj-watch .rj-short').count() == 3, 'the bout and its rounds are flagged'); print(p.inner_text('.rj-watch'))
        if SHOTS: p.screenshot(path=SHOTS + '/judge.png', full_page=True)
        p.locator('[data-f=watch]').select_option('full'); p.wait_for_timeout(300); check('1 attempt' in p.inner_text('.rj-itemh') and p.locator('.rj-tag-short').count() == 0, 'filter: attempts not fully watched left out')
        p.locator('[data-f=watch]').select_option('short'); p.wait_for_timeout(300); check('2 attempts' in p.inner_text('.rj-itemh'), 'filter: only those')
        p.locator('[data-f=watch]').select_option(''); p.goto(BASE + '/remote-judging/#all'); p.wait_for_timeout(1200)
        with p.expect_download() as dl: p.locator('[data-a=csv]').click()
        c = open(dl.value.path(), encoding='utf-8-sig').read().split('\n'); print(c[0][-60:], c[4][-60:]); check(c[0].endswith('Round watched,Not fully watched') and len(c) == 10, 'in the CSV')
        if SHOTS: p.screenshot(path=SHOTS + '/all.png', full_page=True)
        p.goto(BASE + '/remote-judging/#mine'); p.wait_for_selector('.rj-itemh'); check('watched' not in p.inner_text('main').lower(), 'My scores shows no flag')
        q = ctx.new_page(); q.on('pageerror', lambda e: errs.append(str(e))); q.goto(BASE + '/remote-judging/?lang=fr#all'); q.wait_for_selector('.rj-watchcard'); q.wait_for_timeout(800); print(q.inner_text('.rj-watchcard'))
        check('watched' not in q.inner_text('main') and 'Reprises non regardées en entier' in q.inner_text('main'), 'in French')
        q.set_viewport_size({'width': 390, 'height': 844}); q.wait_for_timeout(400); check(q.evaluate('document.documentElement.scrollWidth <= innerWidth'), 'no sideways scrolling on a phone')
        if SHOTS: q.screenshot(path=SHOTS + '/all-fr-phone.png', full_page=True)
        check(not errs, 'no page errors ' + '; '.join(errs[:3])); b.close()
finally:
    php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->prefix}btm_training_videos"); $wpdb->query("DELETE FROM ".BTM_Remote::t());'); php(RESET); shutil.rmtree(DEST, ignore_errors=True)
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
