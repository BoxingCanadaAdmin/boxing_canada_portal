"""Judging practice, the button under the video: green "Begin Round 1" and green break skips for everyone; during a round
NSO staff get a white "Skip to the end of round n", everyone else a white Pause / Play button.
RING_PLUGIN_DIR=/path/to/boxing-tournament-manager python3 tests/judging_buttons_test.py"""
import json, os, shutil, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
RING = os.environ.get('RING_PLUGIN_DIR')
if not RING: sys.exit('Set RING_PLUGIN_DIR to the boxing-tournament-manager folder.')
DEST = os.path.join(HERE, '.wordpress/site/wp-content/plugins/boxing-tournament-manager'); PLUG = 'boxing-tournament-manager/boxing-tournament-manager.php'
def php(c):
    r = subprocess.run(['php', WPCLI, c], capture_output=True, text=True)
    if r.returncode: sys.exit(r.stdout[-1500:] + r.stderr[-1500:])
    return r.stdout
php('deactivate_plugins("%s"); global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%%bcp_login_%%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();' % PLUG)
shutil.rmtree(DEST, ignore_errors=True); shutil.copytree(RING, DEST)
php('$r = activate_plugin("%s"); if (is_wp_error($r)) { echo $r->get_error_message(); exit(1); }' % PLUG)
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->prefix}btm_training_videos"); $wpdb->query("DELETE FROM ".BTM_Remote::t());')
YT = '''window.YT={Player:function(el,o){var f=document.createElement('div');f.id=el.id;f.style.background='#345';el.replaceWith(f);var me=this;window.TP=this;this.t=0;this.st=2;
this.getCurrentTime=function(){return me.t};this.getPlayerState=function(){return me.st};this.getPlaybackRate=function(){return 1};this.seekTo=function(t){me.t=t};this.pauseVideo=function(){me.st=2};this.playVideo=function(){me.st=1};this.destroy=function(){f.remove()};setTimeout(function(){o.events.onReady()},20)}};window.onYouTubeIframeAPIReady&&window.onYouTubeIframeAPIReady();'''
fails, errs = [], []
SHOTS = os.environ.get('SHOTS')
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def btn(p):
    p.wait_for_timeout(700); b = p.locator('#rj-vskip .rj-skip')
    if not b.count(): return None
    return {'text': ' '.join(b.inner_text().split()), 'bg': b.evaluate('e => getComputedStyle(e).backgroundColor'), 'go': 'rj-go' in b.get_attribute('class')}
GREEN = 'rgb(30, 127, 79)'
with sync_playwright() as pw:
    b = pw.chromium.launch()
    vid = None
    for login, nso in (('philippe.stlaurent@example.ca', True), ('grace.okafor@example.ca', False)):
        ctx = b.new_context(viewport={'width': 1470, 'height': 900})
        ctx.route('**/iframe_api', lambda r: r.fulfill(content_type='text/javascript', body=YT))
        ctx.route('**/*.ytimg.com/**', lambda r: r.abort()); ctx.route('**/fonts.g*/**', lambda r: r.abort())
        assert ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': login, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}).ok
        p = ctx.new_page(); p.on('pageerror', lambda e: errs.append(str(e))); p.goto(BASE + '/remote-judging/'); p.wait_for_selector('.rj-tabs', timeout=20000)
        p.wait_for_timeout(1500); got = p.get_by_role('button', name='Got it')
        if got.count(): got.click()
        if vid is None:
            ref = {str(j): {str(r): {'red': 10, 'blue': 9} for r in (1, 2, 3)} for j in range(1, 6)}
            vid = p.evaluate('''v => BTMLive.api('remote/video', {method: 'POST', body: v})''', {'title': 'Men 65 kg, final', 'yt': 'abcdefghi01', 'desc': '', 'kind': 'nat', 'red': 'Alex Roy (QC)', 'blue': 'Chris Vance (ON)', 'courses': ['L4'], 'pass': 80, 'judges': 5, 'published': True, 'start': 0, 'sort': 1,
                'rounds': [{'start': 71, 'end': 252}, {'start': 300, 'end': 480}, {'start': 530, 'end': 710}], 'ref': ref, 'warnings': []})['id']
        who = 'NSO' if nso else 'official'
        p.goto(BASE + '/remote-judging/#video/%s/new' % vid); p.wait_for_function('window.TP && document.querySelector(".rj-skip")', timeout=20000)
        x = btn(p); print(who, 'before', x)
        check(x and x['text'] == '⏭ Begin Round 1 (1:11)' and x['bg'] == GREEN, who + ': before round 1 the button is a green "Begin Round 1 (1:11)"')
        p.locator('#rj-vskip .rj-skip').hover(); p.wait_for_timeout(300)
        hv = p.locator('#rj-vskip .rj-skip').evaluate('e => [getComputedStyle(e).backgroundColor, getComputedStyle(e).color]')
        check(hv == ['rgb(20, 92, 56)', 'rgb(255, 255, 255)'], who + ': hovered, it turns a darker green with white text (%s)' % hv)
        p.mouse.move(0, 0)
        if SHOTS and nso: p.screenshot(path=SHOTS + '/begin.png')
        p.locator('.rj-skip').click(); x = btn(p); print(who, 'round', x)
        if nso: check(x and x['text'].startswith('⏭ Skip to the end of round 1') and x['bg'] != GREEN, 'NSO: during a round, a white "Skip to the end of round 1"')
        else:
            check(x and x['text'] == '⏸ Pause video' and x['bg'] != GREEN, 'official: during a round, a white "Pause video"')
            p.locator('.rj-skip').click(); x = btn(p); check(p.evaluate('TP.st') == 2 and x and x['text'] == '▶ Play video', 'it pauses the video and becomes "Play video"')
            if SHOTS: p.screenshot(path=SHOTS + '/paused.png')
            p.locator('.rj-skip').click(); x = btn(p); check(p.evaluate('TP.st') == 1 and x and x['text'] == '⏸ Pause video', 'and plays it again')
            check(p.evaluate('TP.t') == 71, 'the video stays at the start of round 1: no skipping ahead for judges')
        # score round 1 and land in the break before round 2
        p.evaluate('() => { TP.t = 252; TP.st = 1; }'); p.wait_for_selector('.rj-padon', timeout=15000)
        check(btn(p) is None, who + ': no button while the round waits for its score')
        p.locator('.lv-pick[data-c=red][data-v="10"]').click(); p.locator('.lv-pick[data-c=blue][data-v="9"]').click(); p.locator('.lv-confirm-btn').click(); p.wait_for_selector('.rj-padon', state='detached')
        p.evaluate('() => { TP.t = 260; TP.st = 1; }'); x = btn(p); print(who, 'break', x)
        check(x and x['text'].startswith('⏭ Skip the break') and x['bg'] == GREEN, who + ': between rounds a green skip button')
        ctx.close()
    check(not errs, 'no page errors ' + '; '.join(errs[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
