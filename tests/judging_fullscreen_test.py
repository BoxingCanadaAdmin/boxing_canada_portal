"""Judging practice in the portal: one page scroll with the footer last; a training video covers the whole window, nothing
scrolls on a laptop, one button goes back to the same place in the list.
RING_PLUGIN_DIR=/path/to/boxing-tournament-manager python3 tests/judging_fullscreen_test.py"""
import json, os, re, shutil, subprocess, sys
from playwright.sync_api import sync_playwright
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
# a stand-in for YouTube's player: the test moves its clock
YT = '''window.YT={Player:function(el,o){var f=document.createElement('div');f.id=el.id;f.style.background='#345';el.replaceWith(f);var me=this;window.TP=this;this.t=0;this.st=2;
this.getCurrentTime=function(){return me.t};this.getPlayerState=function(){return me.st};this.seekTo=function(t){me.t=t};this.pauseVideo=function(){me.st=2};this.playVideo=function(){me.st=1};this.destroy=function(){f.remove()};setTimeout(function(){o.events.onReady()},20)}};window.onYouTubeIframeAPIReady&&window.onYouTubeIframeAPIReady();'''
SIZES = [(1470, 810), (1440, 780), (1366, 625), (1280, 600), (1024, 700)]; SMALL = [(390, 844), (390, 664), (844, 390), (768, 1024)]
SHOTS = os.environ.get('SHOTS'); fails, errs = [], []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
# what sticks out or scrolls, in the full-screen page
OVER = '''() => { const o = []; for (const s of ['.rj-full', '.rj-fstage', '.rj-fside', '.rj-fleft', '.rj-pad', '.rj-panel', '.rj-tablewrap']) { const e = document.querySelector(s); if (e && (e.scrollHeight > e.clientHeight + 2 || e.scrollWidth > e.clientWidth + 2)) o.push(s + ' ' + e.scrollWidth + 'x' + e.scrollHeight + ' in ' + e.clientWidth + 'x' + e.clientHeight); }
 for (const e of document.querySelectorAll('.rj-full button, .rj-full .rj-video, .rj-full table')) { const r = e.getBoundingClientRect(); if (r.width && (r.bottom > innerHeight + 1 || r.right > innerWidth + 1)) o.push(e.className + ' ends at ' + Math.round(r.bottom)); } return o; }'''
try:
    with sync_playwright() as pw:
        b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1470, 'height': 810})
        ctx.route('**/iframe_api', lambda r: r.fulfill(content_type='text/javascript', body=YT))
        ctx.route('**/*.ytimg.com/**', lambda r: r.abort()); ctx.route('**/fonts.g*/**', lambda r: r.abort())
        assert ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}).ok
        p = ctx.new_page(); p.on('pageerror', lambda e: errs.append(str(e)))
        p.goto(BASE + '/remote-judging/'); p.wait_for_selector('.rj-tabs')
        p.wait_for_timeout(1500); got = p.get_by_role('button', name='Got it')
        if got.count(): got.click()   # the "interactions are recorded" notice, shown once
        ref = {str(j): {str(r): {'red': 10 if (j + r) % 3 else 9, 'blue': 9 if (j + r) % 3 else 10} for r in (1, 2, 3)} for j in range(1, 6)}
        for i in range(12):
            vid = p.evaluate('''v => BTMLive.api('remote/video', {method: 'POST', body: v})''', {'title': '2026 Elite Nationals, bout %d: Men 71 kg, a long title for a training video' % (i + 1), 'yt': 'abcdefghi%02d' % i, 'desc': 'Semi-final', 'kind': 'nat', 'red': 'Alexandre Beauchemin (QC)', 'blue': 'Christopher Vandenberg (ON)', 'courses': ['L4'], 'pass': 80, 'judges': 5, 'published': True, 'start': 0, 'sort': i, 'rounds': [{'start': 10, 'end': 190}, {'start': 250, 'end': 430}, {'start': 490, 'end': 670}], 'ref': ref, 'warnings': []})['id']
        def open_portal():
            p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(700)
            p.get_by_role('button', name='Judging practice').first.click(); p.wait_for_timeout(2500)
            return next(x for x in p.frames if 'remote-judging' in x.url)
        f = open_portal(); f.wait_for_selector('.rj-vcard')
        inside = f.evaluate('document.documentElement.scrollHeight - innerHeight'); foot = p.evaluate('document.querySelector("footer").getBoundingClientRect().top')
        check(inside <= 2 and foot > 810, 'the list does not scroll inside its frame; the footer comes after it (%s, %s)' % (inside, foot))
        if SHOTS: p.screenshot(path=SHOTS + '/list.png')
        def wheel(what):   # the mouse wheel over the frame scrolls the portal's page, down to the footer and back
            p.set_viewport_size({'width': 1470, 'height': 810}); p.evaluate('scrollTo(0, 0)'); p.wait_for_timeout(200); p.mouse.move(700, 600)
            for _ in range(3): p.mouse.wheel(0, 200); p.wait_for_timeout(150)
            y = p.evaluate('scrollY'); p.mouse.wheel(0, 20000); p.wait_for_timeout(500)
            end = p.evaluate('document.querySelector("footer").getBoundingClientRect().bottom <= innerHeight + 60'); p.mouse.wheel(0, -30000); p.wait_for_timeout(500)
            stuck = f.evaluate('getComputedStyle(document.documentElement).overscrollBehaviorY')
            check(y > 300 and end and p.evaluate('scrollY') == 0 and stuck == 'auto', '%s: the mouse wheel over it scrolls the page (%s, %s, %s)' % (what, y, end, stuck))
        wheel('the list'); f.locator('a[href^="#manage/"]').nth(1).click(); f.wait_for_selector('[data-a=msave]'); p.wait_for_timeout(600); wheel('Edit training video')
        f.locator('.rj-back').click(); f.wait_for_selector('.rj-vcard')
        for t in ('My scores', 'All judges'):
            f.get_by_role('link', name=t).click(); p.wait_for_timeout(700)
            if p.evaluate('document.documentElement.scrollHeight > innerHeight + 320'): wheel(t)
        f.get_by_role('link', name='Training videos').click(); f.wait_for_selector('.rj-vcard'); p.wait_for_timeout(600)
        f.locator('.rj-vcard').nth(8).locator('.btm-btn-primary').scroll_into_view_if_needed(); p.wait_for_timeout(200); y0 = p.evaluate('scrollY')
        f.locator('.rj-vcard').nth(8).locator('.btm-btn-primary').click(); f.wait_for_selector('.rj-full #rj-player'); p.wait_for_timeout(600)
        box = p.evaluate('(() => { const r = document.querySelector("iframe[title=\'Judging practice\']").getBoundingClientRect(); return [r.x, r.y, r.width, r.height, document.elementFromPoint(60, 60).tagName, document.elementFromPoint(700, 800).tagName]; })()')
        check(box == [0, 0, 1470, 810, 'IFRAME', 'IFRAME'], 'a training video covers the whole window ' + str(box))
        def sizes(state):
            for w, h in SIZES + SMALL:
                p.set_viewport_size({'width': w, 'height': h}); p.wait_for_timeout(250); o = f.evaluate(OVER); v = f.evaluate('Math.round(document.querySelector(".rj-video").offsetWidth)')
                (check if (w, h) in SIZES or 'scoring' in state else lambda ok, m: print(('ok   ' if ok else 'note ') + m))(not o, '%s at %dx%d: nothing scrolls (video %d wide) %s' % (state, w, h, v, o or ''))
                if SHOTS: p.screenshot(path='%s/%s-%dx%d.png' % (SHOTS, state.replace(' ', '-'), w, h))
        label = lambda: f.inner_text('.rj-fbar .rj-back').replace('←', '').strip(); lab0 = label()
        sizes('watching')
        for r, end in ((1, 190), (2, 430), (3, 670)):
            f.evaluate('t => { TP.t = t; TP.st = 1; }', end); f.wait_for_selector('.rj-padon')
            f.locator('.lv-pick[data-c=red][data-v="10"]').click(); f.locator('.lv-pick[data-c=blue][data-v="9"]').click()
            if r == 1: sizes('scoring'); p.set_viewport_size({'width': 1470, 'height': 810})
            lab2 = label(); f.locator('.lv-confirm-btn').click(); f.wait_for_selector('.rj-padon', state='detached'); p.wait_for_timeout(300)
            if r == 1: sizes('after round 1')
        check(lab0 == lab2 == 'Back to web view' and label() == 'Back to List of Bouts', 'the button: "%s", then "%s" once finished' % (lab2, label()))
        done = f.evaluate('location.hash').split('/')[1]
        check(f.locator('.rj-done').count() == 1 and f.locator('.rj-dec').count() == 1 and not re.search(r'pass', f.inner_text('.rj-full'), re.I), 'the result shows after the last round, with no pass or fail')
        sizes('result')
        for name in ('Tracking the panel', 'Your history'):
            p.set_viewport_size({'width': 1470, 'height': 810}); f.get_by_role('button', name=name, exact=True).click(); sizes(name)
        p.set_viewport_size({'width': 1470, 'height': 810})
        f.locator('.rj-fbar a').click(); f.wait_for_selector('.rj-vcard'); p.wait_for_timeout(1500); y1 = p.evaluate('scrollY')
        check(f.locator('.rj-full').count() == 0 and p.locator('header.sticky').is_visible() and abs(y1 - y0) < 60, 'one button goes back to the same place in the list (%s, %s)' % (y0, y1))
        check(p.evaluate('getComputedStyle(document.documentElement).overflowY') != 'hidden', 'and the page scrolls again')
        wheel('the list after a video'); f.locator('a[href^="#manage/"]').nth(3).click(); f.wait_for_selector('[data-a=msave]'); p.wait_for_timeout(600); wheel('Edit training video after a video')
        f.evaluate("location.hash = '#video/%s'" % done); f.wait_for_selector('.rj-done'); f.evaluate("BTMI18n.setLang('fr')"); p.wait_for_timeout(500); check(label() == 'Retour à la liste des combats', 'in French: ' + label())
        q = ctx.new_page(); q.on('pageerror', lambda e: errs.append(str(e))); q.goto(BASE + '/remote-judging/?lang=fr#video/%s' % vid); q.wait_for_selector('#rj-player'); q.wait_for_timeout(500)
        check('Retour à la vue Web' in q.inner_text('.rj-fbar') and 'dans la vidéo' in q.inner_text('#rj-vpad') and not q.evaluate(OVER) and q.evaluate('document.elementFromPoint(5, 5).closest(".rj-full") !== null'), 'in its own window, in French: full screen too')
        if SHOTS: q.screenshot(path=SHOTS + '/own-window-fr.png')
        check(not errs, 'no page errors ' + '; '.join(errs[:3])); b.close()
finally:
    php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->prefix}btm_training_videos"); $wpdb->query("DELETE FROM ".BTM_Remote::t());'); php(RESET); shutil.rmtree(DEST, ignore_errors=True)
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
