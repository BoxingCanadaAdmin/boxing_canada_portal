"""Athlete Review, tagging (assets/tagging.js, includes/class-bcar-tags.php) in a real browser: a coach goes through the
punches of a bout and says which punch each was (by its number) and what came of it, adds one the analysis missed, marks a clinch; the tags are each person's own,
survive a reload and a page left open overnight, and come out in the export the analysis learns from.

Needs the test site (tests/setup-wordpress.sh, tests/sync-plugin.sh, served on localhost:8080) and Playwright.
CHROME=/usr/bin/google-chrome uses that browser instead of Playwright's own. SHOTS=/some/folder keeps screenshots.

The bout is the made-up one of tests/athlete_review_data/, put straight into the site. YouTube is a stand-in: two made-up
players whose clocks run by themselves and that report their time four times a second, as in athlete_review_test.py."""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright

HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php')
SITE = os.environ.get('SITE') or 'http://localhost:8080'; SHOTS = os.environ.get('SHOTS')
DATA = os.path.join(HERE, 'athlete_review_data/bouts/bout-TESTvideo01/bout-data.json'); TAG = 'bout-TESTvideo01'; TAG0 = 'bout-NOPUNCH0001'
D = json.load(open(DATA)); EV = D['punch_events']; N = len(EV)
fails, errors, warns = [], [], []

def ok(what, got, want=True):
    if got == want: print('ok  ', what)
    else: fails.append(what); print('FAIL', what, '- got', repr(got)[:400], 'want', repr(want)[:200])
def wp(code):
    r = subprocess.run(['php', WPCLI, code], capture_output=True, text=True)
    if r.returncode or 'Fatal' in r.stdout + r.stderr: print('PHP:', (r.stdout + r.stderr)[-1500:])
    return r.stdout
def js(code): return json.loads(wp('echo wp_json_encode(' + code + ');') or 'null')
def rest(who, method, path, body=None):
    """The server side as that person: (status, answer)."""
    code = 'wp_set_current_user(%s); $r = new WP_REST_Request("%s", "/bcar/v1%s");' % ('get_user_by("login","%s")->ID' % who if who else '0', method, path)
    if body is not None: code += '$r->set_header("content-type", "application/json"); $r->set_body(base64_decode("%s"));' % __import__('base64').b64encode(json.dumps(body).encode()).decode()
    out = json.loads(wp(code + '$a = rest_do_request($r); echo wp_json_encode([$a->get_status(), $a->get_data()]);') or '[0, null]')
    return out[0], out[1]
def tags(where='1=1'):
    return js('$GLOBALS["wpdb"]->get_results("SELECT kind, who, t_cs, end_cs, src, verdict, landed, ptype, user_id FROM ".BCAR_Tags::t()." WHERE %s ORDER BY t_cs, id", ARRAY_A)' % where)
side = lambda e: 'Ana Rouge' if e['who'] == 'red' else 'Bea Bleu'
key = lambda e: 'r' if e['who'] == 'red' else 'b'

# ---- the site: the example bout with its animation, a bout the analysis found no punches in, two coaches and someone who isn't listed
d0 = dict(D, punch_events=[]); d0['meta'] = dict(D['meta'], bout='No punches found', bout_short='No punches')
wp('''activate_plugin("boxing-canada-athlete-review/boxing-canada-athlete-review.php");
foreach(["ann"=>"Ann Coach","cal"=>"Cal Coach","bob"=>"Bob Boxer"] as $l=>$n){ if(!username_exists($l)) wp_insert_user(["user_login"=>$l,"user_pass"=>"pw","user_email"=>"$l@example.org","display_name"=>$n,"role"=>"subscriber"]); }
global $wpdb; foreach(["bcar_settings","bcar_log","bcar_last_import"] as $o) delete_option($o);
update_option("bcar_db_version", "1"); $wpdb->query("DROP TABLE IF EXISTS ".BCAR_Tags::t()); $wpdb->query("DELETE FROM ".BCAR_Store::t());''')
there = lambda t: '$GLOBALS["wpdb"]->get_var("SHOW TABLES LIKE \'".%s."\'")' % t
# the site is now as the version before tagging left it: no table for the tags. The next time WordPress loads...
ok('the new version makes the tags’ table by itself, without the plugin being switched off and on', (js(there('BCAR_Tags::t()')) is not None, js('get_option("bcar_db_version")'), js('BCAR_Tags::totals()')), (True, '5', {'tags': 0, 'bouts': 0, 'people': 0}))
wp('''BCAR_Store::save_settings(["viewers"=>"ann@example.org cal@example.org"]);
$f = ["title"=>"Women’s 60 kg quarterfinal — Ana Rouge (AAA) v Bea Bleu (BBB)","event"=>"Test Cup","red"=>"Ana Rouge","blue"=>"Bea Bleu","referee"=>"Ref Example","result"=>"Win on points 5:0","animation_timeline"=>"source","analysed"=>"2026-12-31","data_sha"=>"first-1"];
echo BCAR_Store::put("%s", $f + ["source_video"=>"TESTvideo01","animation_video"=>"ANIMATION01"], file_get_contents("%s"));
echo BCAR_Store::put("%s", ["title"=>"No punches found","source_video"=>"NOPUNCH0001","analysed"=>"2026-12-30"] + $f, base64_decode("%s"));''' % (TAG, DATA, TAG0, __import__('base64').b64encode(json.dumps(d0).encode()).decode()))
COOKIE = lambda who: json.loads(wp('$u=get_user_by("login","%s"); $e=time()+86400; $t=WP_Session_Tokens::get_instance($u->ID)->create($e); echo json_encode([LOGGED_IN_COOKIE=>wp_generate_auth_cookie($u->ID,$e,"logged_in",$t)]);' % who))
UID = {w: int(js('get_user_by("login","%s")->ID' % w)) for w in ('ann', 'cal', 'admin')}

# ---- the stand-in for YouTube's players (the same as in athlete_review_test.py). window.TP[id] is each player.
YT = r'''(function(){var TP=window.TP={};
function P(el,o){el=typeof el==='string'?document.getElementById(el):el;var me=this,box=document.createElement('div');box.id=el.id;box.setAttribute('data-video',o.videoId);
 box.style.cssText='position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#fff;font:600 20px monospace;background:'+(o.playerVars.controls===0?'#1d2b3a':'#3a2330');el.replaceWith(box);
 TP[el.id]=this;this.o=o;this.t=o.playerVars.start||0;this.at=performance.now();this.st=5;this.rate=1;this.rep=0;this.repAt=0;this.want='pause';this.frozen=0;this.muted=false;this.dur=931.08;this.calls=[];
 function now(){return performance.now()}
 function sync(){var n=now();if(me.st===1&&n>=me.frozen){me.t=Math.min(me.dur,me.t+(n-me.at)/1000*me.rate);if(me.t>=me.dur){me.st=0;me.want='pause'}}me.at=n}
 this.real=function(){sync();return me.t};
 this.getCurrentTime=function(){sync();var n=now();if(n-me.repAt>=250){me.rep=me.t;me.repAt=n}return me.rep};
 this.getPlayerState=function(){sync();return me.st};this.getPlaybackRate=function(){return me.rate};this.getAvailablePlaybackRates=function(){return[0.25,0.5,0.75,1,1.25,1.5,1.75,2]};
 this.getDuration=function(){return me.dur};this.mute=function(){me.muted=true};this.getIframe=function(){return box};
 this.playVideo=function(){me.calls.push('play');if(me.want==='play')return;sync();me.want='play';if(me.st===0)me.t=0;me.st=3;setTimeout(function(){sync();if(me.want==='play')me.st=1},120)};
 this.pauseVideo=function(){me.calls.push('pause');me.want='pause';setTimeout(function(){sync();if(me.want==='pause'&&me.st!==0)me.st=2},20)};
 this.seekTo=function(x){me.calls.push('seek');sync();if(me.want==='play')me.st=3;setTimeout(function(){sync();me.t=Math.max(0,Math.min(x,me.dur));me.rep=me.t;me.repAt=now();me.st=me.want==='play'?1:2},200)};
 this.setPlaybackRate=function(r){me.calls.push('rate');setTimeout(function(){sync();me.rate=r},80)};
 setInterval(function(){box.textContent=(o.playerVars.controls===0?'ANIMATION ':'BOUT VIDEO ')+me.real().toFixed(1)+' s'+(me.st===1?' ▶':me.st===3?' …':' ❚❚')},100);
 setTimeout(function(){o.events.onReady({target:me})},60)}
window.YT={Player:P};setTimeout(function(){if(window.onYouTubeIframeAPIReady)window.onYouTubeIframeAPIReady()},30)})();'''

def shot(p, name):
    if SHOTS: os.makedirs(SHOTS, exist_ok=True); p.screenshot(path=os.path.join(SHOTS, name + '.png'), full_page=True)

try:
  with sync_playwright() as pw:
    b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None, args=['--no-sandbox'])
    def open_as(who=None, lang='en', size=(1400, 1000)):
        c = b.new_context(viewport={'width': size[0], 'height': size[1]}, base_url=SITE, accept_downloads=True); c.set_default_timeout(15000)
        c.route('**/iframe_api', lambda r: r.fulfill(content_type='text/javascript', body=YT)); c.route('**/fonts.g*/**', lambda r: r.abort())
        c.add_cookies([{'name': 'btm_lang', 'value': lang, 'url': SITE}] + ([{'name': k, 'value': v, 'url': SITE} for k, v in COOKIE(who).items()] if who else []))
        p = c.new_page(); p.on('pageerror', lambda e: errors.append(str(e))); p.on('console', lambda m: 'No French' in m.text and warns.append(m.text))
        return p
    both = lambda p: p.evaluate('[TP["bcar-p1"].real(), TP["bcar-p2"].real(), TP["bcar-p1"].getPlayerState(), TP["bcar-p2"].getPlayerState()]')
    head = lambda p: p.inner_text('.bcar-tag-now')
    done = lambda p: p.inner_text('.bcar-tag-done')
    def press(p, k, ms=700): p.keyboard.press(k); p.wait_for_timeout(ms)
    def goto(p, sec): p.evaluate('t => { var s = BCARReview.sync(); s.pause(); BCARReview.go(t); }', sec); p.wait_for_timeout(1100)
    def start(p, tag=TAG, wait='Punch'):
        p.goto('/athlete-review/%s/' % tag); p.wait_for_selector('.bcar-ready'); p.locator('.bcar-tag-on').click(); p.wait_for_function('document.querySelector(".bcar-tag-now") && document.querySelector(".bcar-tag-now").textContent.indexOf(%s) >= 0' % json.dumps(wait))

    # ---- who may tag: the people who may see the reviews, each their own tags
    ok('signed out: the tags can’t be read or written', (rest(None, 'GET', '/bouts/%s/tags' % TAG)[0], rest(None, 'POST', '/bouts/%s/tags' % TAG, {'who': 'red', 't': EV[0]['t'], 'verdict': 'punch'})[0], rest(None, 'GET', '/tags/export')[0]), (401, 401, 401))
    ok('nor by an account that isn’t listed', (rest('bob', 'GET', '/bouts/%s/tags' % TAG)[0], rest('bob', 'POST', '/bouts/%s/tags' % TAG, {'who': 'red', 't': EV[0]['t'], 'verdict': 'punch'})[0]), (403, 403))
    ok('a listed coach starts with none', rest('ann', 'GET', '/bouts/%s/tags' % TAG), (200, {'tags': []}))

    # ---- a coach tags
    p = open_as('ann'); p.goto('/athlete-review/%s/' % TAG); p.wait_for_selector('.bcar-ready')
    ok('the bout’s page has a Tag punches button, and the panel stays away until it is pressed', (p.inner_text('.bcar-tag-on'), p.get_attribute('.bcar-tag-on', 'aria-pressed'), p.locator('.bcar-tagging:not(.bcar-reftagging)').is_hidden(), both(p)[2:]), ('Tag punches', 'false', True, [5, 5]))
    p.locator('.bcar-tag-on').click(); p.wait_for_function('document.querySelector(".bcar-tag-now") && document.querySelector(".bcar-tag-now").textContent.indexOf("Punch") >= 0')
    ok('pressing it opens the panel at the first punch, with who threw it and when', (p.inner_text('.bcar-tag-on'), head(p), done(p)), ('Stop tagging', 'Punch 1 of %d · %s · Round 1 · 2:58 left' % (N, side(EV[0])), '0 of %d tagged' % N))
    ok('with the six punches by the numbers coaches call them', [x.replace('\n', ' ') for x in p.locator('.bcar-tag-t').all_inner_texts()], ['1 Jab', '2 Cross', '3 Lead hook', '4 Rear hook', '5 Lead uppercut', '6 Rear uppercut'])
    ok('and the five things that can come of one, with a letter each', [x.replace('\n', ' ') for x in p.locator('.bcar-tag-c').all_inner_texts()], ['H Landed', 'M Didn’t land', 'T Punch, can’t tell', 'F Feint', 'N Not a punch'])
    p.wait_for_timeout(1500); ok('the punch is played from a little before it, in both players', (both(p)[2:], EV[0]['t'] - 1.3 < both(p)[0] < EV[0]['t'] + 0.8, abs(both(p)[0] - both(p)[1]) < 0.5), ([1, 1], True, True))
    p.wait_for_timeout(3000); v = both(p)
    ok('and the video waits a little after it for the tag', (v[2:], EV[0]['t'] + 0.6 < v[0] < EV[0]['t'] + 1.4, abs(v[0] - v[1]) <= 0.15), ([2, 2], True, True))
    ok('the bar shows which punch is being tagged', p.locator('.bcar-cur').count(), 1)
    shot(p, 'tagging-first')

    press(p, '2', 500)
    ok('2: a cross. Saved at once as a punch of that number, and the page stays on it', ([(r['verdict'], r['landed'], r['ptype']) for r in tags()], head(p).split(' · ')[0], done(p), p.locator('.bcar-tag-t[aria-pressed="true"]').inner_text().replace('\n', ' '), p.locator('.bcar-tag-c[aria-pressed="true"]').inner_text().replace('\n', ' ')),
       ([('punch', '', '2')], 'Punch 1 of %d' % N, '1 of %d tagged' % N, '2 Cross', 'T Punch, can’t tell'))
    press(p, 'h')
    ok('H: it landed. Saved for her, as a tag of the punch the analysis found, with its number kept', tags(), [{'kind': 'punch', 'who': EV[0]['who'], 't_cs': str(round(EV[0]['t'] * 100)), 'end_cs': '0', 'src': 'analysis', 'verdict': 'punch', 'landed': 'yes', 'ptype': '2', 'user_id': str(UID['ann'])}])
    ok('and on to the next punch, which plays', (head(p).split(' · ')[:2], done(p), both(p)[2] in (1, 3)), (['Punch 2 of %d' % N, side(EV[1])], '1 of %d tagged' % N, True))
    ok('the tagged punch shows on the bar', p.locator('.bcar-tick[data-i="0"].bcar-v-yes').count(), 1)
    press(p, '1', 300); press(p, 'f'); press(p, '3', 300); press(p, 'n'); press(p, 'm'); press(p, 't')
    ok('a feinted jab (1 then F), not a punch (N, which drops the number), M didn’t land, T can’t be told', [(r['t_cs'], r['verdict'], r['landed'], r['ptype']) for r in tags()],
       [(str(round(EV[0]['t'] * 100)), 'punch', 'yes', '2'), (str(round(EV[1]['t'] * 100)), 'feint', '', '1'), (str(round(EV[2]['t'] * 100)), 'none', '', '0'), (str(round(EV[3]['t'] * 100)), 'punch', 'no', '0'), (str(round(EV[4]['t'] * 100)), 'punch', '', '0')])
    ok('five tagged, and the sixth is up', (done(p), head(p).split(' · ')[0]), ('5 of %d tagged' % N, 'Punch 6 of %d' % N))
    want = {c: {'red': 0, 'blue': 0} for c in ('Landed', 'Didn’t land', 'Punch, can’t tell', 'Feint', 'Not a punch')}
    for e, c in zip(EV[:5], ('Landed', 'Feint', 'Not a punch', 'Didn’t land', 'Punch, can’t tell')): want[c][e['who']] += 1
    table = lambda sel: {r.locator('th').inner_text(): {'red': int(r.locator('td').nth(0).inner_text()), 'blue': int(r.locator('td').nth(1).inner_text())} for r in p.locator(sel + ' tr').all()[1:]}
    ok('her tags are counted for each boxer', table('.bcar-tag-table:not(.bcar-tag-types)'), want)
    nums = {k: {'red': 0, 'blue': 0} for k in ('1 Jab', '2 Cross', '3 Lead hook', '4 Rear hook', '5 Lead uppercut', '6 Rear uppercut', 'Number not said')}
    for e, k in ((EV[0], '2 Cross'), (EV[3], 'Number not said'), (EV[4], 'Number not said')): nums[k][e['who']] += 1
    ok('and her punches by their number (the feint and what was no punch are not punches)', table('.bcar-tag-types'), nums)
    ok('each kind of tag has its own look on the bar', [p.locator('.bcar-tick[data-i="%d"].bcar-v-%s' % (i, c)).count() for i, c in enumerate(('yes', 'feint', 'none', 'no', 'maybe'))], [1, 1, 1, 1, 1])

    press(p, 'j'); ok('J goes back to the punch before, with its tag showing', (head(p).split(' · ')[0], p.locator('.bcar-tag-c[aria-pressed="true"]').inner_text().replace('\n', ' ')), ('Punch 5 of %d' % N, 'T Punch, can’t tell'))
    press(p, '6', 500); a = [r['ptype'] for r in tags('t_cs = %d' % round(EV[4]['t'] * 100))]; press(p, '6', 500)
    ok('a number can be given afterwards, and the same digit again takes it back', (a, [r['ptype'] for r in tags('t_cs = %d' % round(EV[4]['t'] * 100))], head(p).split(' · ')[0]), (['6'], ['0'], 'Punch 5 of %d' % N))
    press(p, 'u'); ok('U removes her tag', (len(tags()), done(p), p.locator('.bcar-tag-c[aria-pressed="true"]').count(), p.locator('.bcar-tag-undo').is_disabled()), (4, '4 of %d tagged' % N, 0, True))
    press(p, 'l'); press(p, 'i', 300); ok('L goes on to the next, I plays it again', (head(p).split(' · ')[0], both(p)[2] in (1, 3)), ('Punch 6 of %d' % N, True))

    # the mouse works too, and the space bar stays the player's
    p.wait_for_timeout(3500); n0 = len(tags()); p.locator('.bcar-tag-c-yes').click(); p.wait_for_timeout(3600)
    st = both(p)[2]; p.keyboard.press(' '); p.wait_for_timeout(600)
    ok('a tag by a press of the mouse; the space bar after it still plays and pauses, and tags nothing', (len(tags()) - n0, st, both(p)[2] in (1, 3), head(p).split(' · ')[0]), (1, 2, True, 'Punch 7 of %d' % N))

    # ---- a punch the analysis missed
    quiet = next(x / 10 for x in range(1950, 3600) if all(abs(e['t'] - x / 10) > 0.6 for e in EV))
    goto(p, quiet); press(p, 'r')
    mine = [r for r in tags('src = \'hand\'')]
    ok('R adds a punch by the red boxer at the moment the video shows: a punch, by hand', [(r['who'], abs(int(r['t_cs']) - round(quiet * 100)) <= 2, r['verdict'], r['landed']) for r in mine], [('red', True, 'punch', '')])
    ok('it is now one of the punches, marked as added by hand', (head(p).split(' · ')[1], head(p).endswith('added by hand'), ' of %d' % (N + 1) in head(p), p.locator('.bcar-hand').count(), p.locator('.bcar-tag-c-none').is_disabled()), ('Ana Rouge', True, True, 1, True))
    press(p, 'n', 300); ok('“not a punch” can’t be said of a punch added by hand', [r['verdict'] for r in tags('src = \'hand\'')], ['punch'])
    press(p, '1', 400); press(p, 'h'); ok('which punch it was and what came of it can be said like for any other', [(r['verdict'], r['landed'], r['ptype']) for r in tags('src = \'hand\'')], [('punch', 'yes', '1')])
    e9 = EV[9]; goto(p, e9['t'] + 0.1); n0 = len(tags()); press(p, key(e9))
    ok('adding one where the analysis already has one goes to that punch and adds nothing', (len(tags()) - n0, 'already here' in p.inner_text('.bcar-tag-msg'), head(p).split(' · ')[1]), (0, True, side(e9)))

    # ---- a clinch
    goto(p, 310); press(p, 'g', 300)
    ok('G marks where a clinch starts', (p.inner_text('.bcar-tag-clinch').replace('\n', ' '), p.locator('.bcar-clinch-open').count(), len(tags('kind = \'clinch\''))), ('G Clinch ends here (it started at 5:10)', 1, 0))
    goto(p, 316.5); press(p, 'g')
    c = tags('kind = \'clinch\'')
    ok('and G again where it ends', [(abs(int(r['t_cs']) - 31000) <= 2, abs(int(r['end_cs']) - 31650) <= 2, r['who']) for r in c], [(True, True, '')])
    ok('it shows on the bar, and in the count with its length for each round', (p.locator('.bcar-clinch').count(), p.inner_text('.bcar-tag-sum')), (1, 'Clinches: 1 · 6.5 s in all · 6.5 s each on average · R1 6.5 s · R2 0.0 s · R3 0.0 s'))
    press(p, 'g', 200); press(p, 'g', 400)
    ok('one that lasts no time is not kept, and the page says so', (len(tags('kind = \'clinch\'')), 'too short' in p.inner_text('.bcar-tag-msg')), (1, True))
    press(p, 'g', 200); press(p, 'Escape', 200); ok('Escape takes back a start marked by mistake', (p.locator('.bcar-clinch-open').count(), p.get_attribute('.bcar-tag-clinch', 'aria-pressed')), (0, 'false'))
    shot(p, 'tagging')
    ok('a clinch can’t overlap another of hers, last a quarter of an hour, or end after the bout’s video', [rest('ann', 'POST', '/bouts/%s/tags' % TAG, x)[0] for x in ({'kind': 'clinch', 't': 314, 'end': 320}, {'kind': 'clinch', 't': 400, 'end': 1300}, {'kind': 'clinch', 't': 925, 'end': 990})], [400, 400, 400])

    # ---- what the server refuses
    post = lambda body, who='ann', tag=TAG: rest(who, 'POST', '/bouts/%s/tags' % tag, body)[0]
    ok('tags that make no sense are refused', [post(x) for x in ({'who': 'red', 't': EV[20]['t'], 'verdict': 'great'}, {'who': 'green', 't': EV[20]['t'], 'verdict': 'punch'}, {'who': 'red', 't': 'soon', 'verdict': 'punch'}, {'who': 'red', 't': 99999, 'verdict': 'punch'},
                                                            {'who': 'red', 't': EV[20]['t'], 'verdict': 'punch', 'landed': 'hard'}, {'who': 'red', 't': quiet + 5, 'verdict': 'none'}, {'verdict': 'punch'},
                                                            {'who': 'red', 't': EV[20]['t'], 'verdict': 'punch', 'type': 7}, {'who': 'red', 't': EV[20]['t'], 'verdict': 'punch', 'type': '2'})], [400] * 9)
    ok('and nothing of them was kept', len(tags()), n0 + 1)
    wp('BCAR_Store::change("%s", ["status" => "hidden"]);' % TAG0)
    ok('a hidden bout can’t be tagged by a coach, and answers as if it weren’t there', (rest('ann', 'GET', '/bouts/%s/tags' % TAG0)[0], post({'who': 'red', 't': 200, 'verdict': 'punch'}, tag=TAG0), rest('ann', 'GET', '/bouts/bout-nothinghere/tags')[0]), (404, 404, 404))
    wp('BCAR_Store::change("%s", ["status" => "shown"]);' % TAG0)
    ok('a feint can’t have landed: only the feint is kept', (rest('ann', 'POST', '/bouts/%s/tags' % TAG, {'who': EV[30]['who'], 't': EV[30]['t'], 'verdict': 'feint', 'landed': 'yes'})[1]['saved']['landed'], rest('ann', 'POST', '/bouts/%s/tags' % TAG, {'remove': {'kind': 'punch', 'who': EV[30]['who'], 't': EV[30]['t']}})), ('', (200, {'removed': True})))

    # ---- the tags are still there after a reload, and a page left open overnight still saves
    before = tags(); start(p)
    ok('after a reload her tags are back, and tagging takes up at the first punch without one', (done(p), head(p).split(' · ')[0], p.locator('.bcar-clinch').count(), p.locator('.bcar-hand').count(), tags() == before), ('%d of %d tagged' % (len(before) - 1, N + 1), 'Punch 5 of %d' % (N + 1), 1, 1, True))
    p.evaluate('BCARReview.cfg.tags.nonce = "stale"'); press(p, 't', 1500)
    ok('a page left open overnight gets a new pass by itself and saves', ([r['landed'] for r in tags('t_cs = %d' % round(EV[4]['t'] * 100))], p.locator('.bcar-tag-msg').is_hidden()), ([''], True))
    p.locator('.bcar-tag-chip .bcar-tag-x').click(); p.wait_for_timeout(600)
    ok('a clinch is removed with its ×', (len(tags('kind = \'clinch\'')), p.locator('.bcar-clinch').count(), p.inner_text('.bcar-tag-sum')), (0, 0, 'No clinch marked yet.'))
    p.locator('.bcar-tag-on').click()
    ok('Stop tagging puts the page back as it was', (p.inner_text('.bcar-tag-on'), p.locator('.bcar-tagging:not(.bcar-reftagging)').is_hidden(), p.locator('.bcar-cur, .bcar-hand, [class*="bcar-v-"]').count(), p.locator('.bcar-tick').count()), ('Tag punches', True, 0, N))

    # ---- a second coach has his own tags of the same bout
    q = open_as('cal'); start(q)
    ok('another coach sees none of hers', (done(q), head(q).split(' · ')[0], rest('cal', 'GET', '/bouts/%s/tags' % TAG)[1]), ('0 of %d tagged' % N, 'Punch 1 of %d' % N, {'tags': []}))
    press(q, 'm'); ok('and his tag of the same punch stands beside hers', [(r['user_id'], r['landed']) for r in tags('t_cs = %d' % round(EV[0]['t'] * 100))], [(str(UID['ann']), 'yes'), (str(UID['cal']), 'no')])

    # ---- a bout the analysis found no punches in
    q = open_as('cal'); start(q, TAG0, 'found no punches')
    ok('no punches found: the panel says so and nothing plays', (head(q), done(q), q.evaluate('TP["bcar-p1"].getPlayerState()')), ('The analysis found no punches in this bout. Add them by hand below.', '', 5))
    goto(q, 250); press(q, 'b')
    ok('they can be added by hand', (head(q).split(' · ')[:2], [(r['who'], r['src']) for r in tags('bout = \'%s\'' % TAG0)]), (['Punch 1 of 1', 'Bea Bleu'], [('blue', 'hand')]))

    # ---- what the analysis learns from
    ok('the export is for the people who manage', (rest('ann', 'GET', '/tags/export')[0], rest('admin', 'GET', '/tags/export')[0]), (403, 200))
    ex = rest('admin', 'GET', '/tags/export')[1]; bout = [x for x in ex['bouts'] if x['tag'] == TAG][0]; first = [e for e in bout['events'] if e['t'] == EV[0]['t']][0]
    ok('one entry for each tagged bout, with its video and rounds', (ex['format'], sorted(x['tag'] for x in ex['bouts']), bout['source_video'], [r['round'] for r in bout['rounds']], bout['data_sha']), ('bcar-tags/1', sorted([TAG, TAG0]), 'TESTvideo01', [1, 2, 3], 'first-1'))
    ok('a punch both coaches tagged: what each said, with the round, the clock and the distance of the analysis', ({k: first[k] for k in ('who', 'round', 'clock', 'dist_ft', 'found')}, [(x['tagger'], x['verdict'], x['landed'], x['type']) for x in first['tags']]),
       ({'who': EV[0]['who'], 'round': EV[0]['round'], 'clock': EV[0]['clock'], 'dist_ft': EV[0]['dist_ft'], 'found': True}, [(UID['ann'], 'punch', True, 2), (UID['cal'], 'punch', False, None)]))
    ok('the six numbers are named in the file', ex['types'], {'1': 'jab', '2': 'cross', '3': 'lead hook', '4': 'rear hook', '5': 'lead uppercut', '6': 'rear uppercut'})
    byhand = [e for e in bout['events'] if not e['found']]
    ok('the punch added by hand, with its round and the time left in it', [(e['who'], e['round'], abs(e['clock'] - (D['timeline'][0]['video_end_s'] - quiet)) < 0.05, e['dist_ft'], e['tags'][0]['landed']) for e in byhand], [('red', 1, True, None, True)])
    ok('a feinted jab and a “not a punch”', sorted((e['tags'][0]['verdict'], e['tags'][0]['landed'], e['tags'][0]['type']) for e in bout['events'] if e['t'] in (EV[1]['t'], EV[2]['t'])), [('feint', None, 1), ('none', None, None)])
    ann1 = [c for c in bout['coverage'] if c['tagger'] == UID['ann'] and c['round'] == 1][0]
    ok('how much of each round each person went through', (ann1['found'], ann1['tagged'], [c['tagged'] for c in bout['coverage'] if c['tagger'] == UID['cal']]), (len([e for e in EV if e['round'] == 1]), 6, [1, 0, 0]))
    ok('one bout can be asked for alone', [x['tag'] for x in js('BCAR_Tags::export("%s")["bouts"]' % TAG0)], [TAG0])
    text = json.dumps(ex, ensure_ascii=False)
    ok('people are a number there: no name, no address', [w in text for w in ('Ann', 'Cal', 'example.org', 'Rouge', 'Bleu')], [False] * 5)
    rest('ann', 'POST', '/bouts/%s/tags' % TAG, {'kind': 'clinch', 't': 500, 'end': 504.25})
    ok('clinches come with their round', [(c['tagger'], c['t_start'], c['t_end'], c['round']) for c in rest('admin', 'GET', '/tags/export')[1]['bouts'][0]['clinches'] + rest('admin', 'GET', '/tags/export')[1]['bouts'][1]['clinches']], [(UID['ann'], 500, 504.25, 2)])

    # ---- the manage page: how much is tagged, and the file
    m = open_as('admin'); m.goto('/athlete-review/manage/'); m.wait_for_selector('#m-tags'); total = len(tags())
    ok('the manage page says how much is tagged', (m.inner_text('#m-tags .bcu-count'), 'Tags: %d · Bouts tagged: 2 · People tagging: 2' % total in m.inner_text('#m-tags')), (str(total), True))
    with m.expect_download() as dl: m.click('#m-tags-get')
    got = json.load(open(dl.value.path()))
    ok('and gives the same file the analysis fetches', (dl.value.suggested_filename, got['format'], sum(len(e['tags']) for x in got['bouts'] for e in x['events']) + sum(len(x['clinches']) for x in got['bouts'])), ('athlete-review-tags.json', 'bcar-tags/1', total))
    m.wait_for_selector('#m-tags-get:not([disabled])'); ok('the page is as it was afterwards', (m.locator('#m-note').count(), m.locator('#m-save').is_enabled()), (0, True))
    shot(m, 'manage-tags')

    # ---- French, and a phone
    f = open_as('ann', lang='fr'); start(f, TAG, 'Coup'); f.wait_for_timeout(600); body = f.locator('.bcar-stage').inner_text()
    ok('tagging in French', [x for x in ['Arrêter d’annoter', 'Coup ', ' sur %d · ' % (N + 1), 'A touché', 'N’a pas touché', 'Feinte', 'Pas un coup', 'Jab', 'Direct arrière', 'Crochet avant', 'Uppercut arrière', 'Coups par numéro', 'Retirer mon annotation', 'L’accrochage commence ici', 'Vos annotations', 'sur %d annotés' % (N + 1), 'Accrochages : 1 · 4,3 s en tout', 'reste '] if x not in body], [])
    ok('and what the server answers', js('(function(){ $_GET["lang"] = "fr"; wp_set_current_user(%d); return BCAR_Tags::save(BCAR_Store::by_tag("%s"), %d, ["who"=>"red","t"=>99999,"verdict"=>"punch"])->get_error_message(); })()' % (UID['ann'], TAG, UID['ann'])), 'Cet instant ne fait pas partie de ce combat.')
    fm = open_as('admin', lang='fr'); fm.goto('/athlete-review/manage/'); fm.wait_for_selector('#m-tags'); ok('the manage page’s part in French', all(x in fm.inner_text('#m-tags') for x in ['Annotations', 'Combats annotés : 2', 'Télécharger les annotations']), True)
    ok('no word of the interface is missing in French', warns, [])
    shot(f, 'tagging-fr')
    ph = open_as('ann', size=(390, 844)); start(ph); ph.wait_for_timeout(500)
    ok('on a phone the panel fits and nothing spills sideways', (ph.evaluate('document.scrollingElement.scrollWidth <= window.innerWidth'), ph.locator('.bcar-tag-c').first.is_visible()), (True, True)); shot(ph, 'tagging-phone')

    # ---- deleting the plugin keeps the tags, unless everything is asked to go
    wp('define("WP_UNINSTALL_PLUGIN", true); include BCAR_DIR . "uninstall.php";')
    ok('deleting the plugin keeps what people tagged', len(tags()), total)
    gone = js('(function(){ define("WP_UNINSTALL_PLUGIN", true); define("BCAR_REMOVE_ALL_DATA", true); include BCAR_DIR . "uninstall.php"; return [%s, %s]; })()' % (there('BCAR_Tags::t()'), there('BCAR_Store::t()')))
    ok('with BCAR_REMOVE_ALL_DATA the tags go with the bouts', gone, [None, None])
    ok('no script error on any page', errors, [])
    b.close()
finally:
    wp('BCAR_Store::install(); $GLOBALS["wpdb"]->query("DELETE FROM ".BCAR_Tags::t()); $GLOBALS["wpdb"]->query("DELETE FROM ".BCAR_Store::t()); delete_option("bcar_settings"); BCAR_Store::install();')

print('\n%d FAILED: %s' % (len(fails), '; '.join(fails)) if fails else '\nAll checks passed')
sys.exit(1 if fails else 0)
