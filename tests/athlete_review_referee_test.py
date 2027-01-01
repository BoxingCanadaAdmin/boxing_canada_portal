"""Athlete Review, tagging the referee (assets/referee.js, includes/class-bcar-referee.php) in a real browser: someone listed
only for the referee opens a bout from the menu, goes through the step-ins and says what the referee did, for whom and
why, adds one the analysis missed, and sees and reaches nothing that is about the boxers.

Needs the same as athlete_review_tagging_test.py, and uses the same made-up bout and stand-in for YouTube."""
import base64, json, os, subprocess, sys
from playwright.sync_api import sync_playwright

HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php')
SITE = os.environ.get('SITE') or 'http://localhost:8080'; SHOTS = os.environ.get('SHOTS')
DATA = os.path.join(HERE, 'athlete_review_data/bouts/bout-TESTvideo01/bout-data.json'); TAG = 'bout-TESTvideo01'
D = json.load(open(DATA)); ST = D['referee']['interventions']; N = len(ST)
fails, errors, warns = [], [], []

def ok(what, got, want=True):
    if got == want: print('ok  ', what)
    else: fails.append(what); print('FAIL', what, '- got', repr(got)[:500], 'want', repr(want)[:300])
def wp(code):
    r = subprocess.run(['php', WPCLI, code], capture_output=True, text=True)
    if r.returncode or 'Fatal' in r.stdout + r.stderr: print('PHP:', (r.stdout + r.stderr)[-1500:])
    return r.stdout
def js(code): return json.loads(wp('echo wp_json_encode(' + code + ');') or 'null')
def rest(who, method, path, body=None):
    code = 'wp_set_current_user(%s); $r = new WP_REST_Request("%s", "/bcar/v1%s");' % ('get_user_by("login","%s")->ID' % who if who else '0', method, path)
    if body is not None: code += '$r->set_header("content-type", "application/json"); $r->set_body(base64_decode("%s"));' % base64.b64encode(json.dumps(body).encode()).decode()
    out = json.loads(wp(code + '$a = rest_do_request($r); echo wp_json_encode([$a->get_status(), $a->get_data()]);') or '[0, null]')
    return out[0], out[1]
def tags(): return [tuple(r.values()) for r in js('$GLOBALS["wpdb"]->get_results("SELECT t_cs, src, verdict, action, directed, reason FROM ".BCAR_Referee::t()." ORDER BY t_cs, id", ARRAY_A)')]
T = lambda i: str(round(ST[i]['t_start'] * 100))

# ---- the site as version 0.3.0 left it, then a coach, a referee tagger, someone who is both, and someone who is neither
wp('''activate_plugin("boxing-canada-athlete-review/boxing-canada-athlete-review.php");
foreach(["ann"=>"Ann Coach","rae"=>"Rae Official","dot"=>"Dot Both","bob"=>"Bob Boxer"] as $l=>$n){ if(!username_exists($l)) wp_insert_user(["user_login"=>$l,"user_pass"=>"pw","user_email"=>"$l@example.org","display_name"=>$n,"role"=>"subscriber"]); }
global $wpdb; BCAR_Store::install(); foreach(["bcar_settings","bcar_log","bcar_last_import"] as $o) delete_option($o);
$wpdb->query("DELETE FROM ".BCAR_Tags::t()); $wpdb->query("DELETE FROM ".BCAR_Store::t()); $wpdb->query("DROP TABLE IF EXISTS ".BCAR_Referee::t()); update_option("bcar_db_version", "2");
$u=get_user_by("login","ann")->ID; $wpdb->insert(BCAR_Tags::t(), ["bout"=>"bout-TESTvideo01","user_id"=>$u,"kind"=>"punch","who"=>"red","t_cs"=>20000,"src"=>"hand","verdict"=>"punch","updated_at"=>"2027-01-01 00:00:00"]);''')
ok('the new version makes its table by itself and leaves the punches\u2019 tags alone', (js('BCAR_Referee::totals()'), js('BCAR_Tags::totals()')), ({'tags': 0, 'bouts': 0, 'people': 0}, {'tags': 1, 'bouts': 1, 'people': 1}))
wp('''global $wpdb; foreach (["start_cs","end_cs"] as $c) $wpdb->query("ALTER TABLE ".BCAR_Referee::t()." DROP COLUMN $c"); $wpdb->insert(BCAR_Referee::t(), ["bout"=>"bout-X","user_id"=>1,"t_cs"=>5000,"action"=>"count","updated_at"=>"2027-01-01 00:00:00"]); update_option("bcar_db_version", "3");''')
ok('a site with tags from 0.5.0 gets the columns for the times and keeps its tags', js('$GLOBALS["wpdb"]->get_results("SELECT t_cs, action, start_cs, end_cs FROM ".BCAR_Referee::t(), ARRAY_A)'), [{'t_cs': '5000', 'action': 'count', 'start_cs': None, 'end_cs': None}]); wp('$GLOBALS["wpdb"]->query("DELETE FROM ".BCAR_Referee::t());')
wp('''BCAR_Store::save_settings(["viewers"=>"ann@example.org dot@example.org"]);
$f = ["title"=>"Ana Rouge (AAA) v Bea Bleu (BBB)","event"=>"Test Cup","red"=>"Ana Rouge","blue"=>"Bea Bleu","referee"=>"Ref Example","result"=>"Win on points 5:0","animation_timeline"=>"source","analysed"=>"2026-12-31","data_sha"=>"first-1"];
BCAR_Store::put("%s", $f + ["source_video"=>"TESTvideo01","animation_video"=>"ANIMATION01"], file_get_contents("%s"));
BCAR_Store::put("bout-OTHERBOUT01", ["title"=>"Another bout","source_video"=>"OTHERBOUT01"] + $f, file_get_contents("%s"));''' % (TAG, DATA, DATA))
COOKIE = lambda who: json.loads(wp('$u=get_user_by("login","%s"); $e=time()+86400; $t=WP_Session_Tokens::get_instance($u->ID)->create($e); echo json_encode([LOGGED_IN_COOKIE=>wp_generate_auth_cookie($u->ID,$e,"logged_in",$t)]);' % who))
UID = {w: int(js('get_user_by("login","%s")->ID' % w)) for w in ('ann', 'rae', 'dot')}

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
    def open_as(who, lang='en', size=(1400, 1000)):
        c = b.new_context(viewport={'width': size[0], 'height': size[1]}, base_url=SITE, accept_downloads=True); c.set_default_timeout(15000)
        c.route('**/iframe_api', lambda r: r.fulfill(content_type='text/javascript', body=YT)); c.route('**/fonts.g*/**', lambda r: r.abort())
        c.add_cookies([{'name': 'btm_lang', 'value': lang, 'url': SITE}] + [{'name': k, 'value': v, 'url': SITE} for k, v in COOKIE(who).items()])
        p = c.new_page(); p.on('pageerror', lambda e: errors.append(str(e))); p.on('console', lambda m: 'No French' in m.text and warns.append(m.text))
        return p
    both = lambda p: p.evaluate('[TP["bcar-p1"].real(), TP["bcar-p2"].real(), TP["bcar-p1"].getPlayerState(), TP["bcar-p2"].getPlayerState()]')
    R = '.bcar-reftagging '
    head = lambda p: p.inner_text(R + '.bcar-tag-now')
    done = lambda p: p.inner_text(R + '.bcar-tag-done')
    lit = lambda p: [x.replace('\n', ' ') for x in p.locator(R + 'button[aria-pressed="true"]').all_inner_texts()]
    def press(p, k, ms=500): p.keyboard.press(k); p.wait_for_timeout(ms)
    def goto(p, sec): p.evaluate('t => { var s = BCARReview.sync(); s.pause(); BCARReview.go(t); }', sec); p.wait_for_timeout(1100)
    ready = lambda p, w='Step-in': p.wait_for_function('w => { var e = document.querySelector(".bcar-reftagging .bcar-tag-now"); return e && e.textContent.indexOf(w) >= 0; }', arg=w)

    # ---- the list of who tags the referee, apart from who sees the reviews
    m = open_as('admin'); m.goto('/athlete-review/manage/'); m.wait_for_selector('#m-referees')
    m.fill('#m-referees', 'Rae@example.org\ndot@example.org'); m.click('#m-ref-access'); m.wait_for_selector('#m-note.bcu-note-ok')
    ok('a manager lists who tags the referee, and the other list stays', (m.inner_text('#m-note'), m.input_value('#m-referees'), m.input_value('#m-viewers')), ('Saved: 2 people listed.', 'rae@example.org\ndot@example.org', 'ann@example.org\ndot@example.org'))
    ok('nothing to download yet', m.locator('#m-ref-tags-get').is_disabled(), True)

    # ---- who may do what, on the server
    one = {'t': ST[0]['t_start'], 'verdict': 'step', 'action': 'break'}; pt = {'who': 'red', 't': D['punch_events'][0]['t'], 'verdict': 'punch'}
    can = {w: (rest(w, 'GET', '/bouts/%s/referee-tags' % TAG)[0], rest(w, 'GET', '/bouts/%s/tags' % TAG)[0]) for w in (None, 'bob', 'ann', 'rae', 'dot', 'admin')}
    ok('the referee’s tags are for those listed for the referee, the punches’ for the others', can, {None: (401, 401), 'bob': (403, 403), 'ann': (403, 200), 'rae': (200, 403), 'dot': (200, 200), 'admin': (200, 200)})
    ok('writing too', (rest('ann', 'POST', '/bouts/%s/referee-tags' % TAG, one)[0], rest('rae', 'POST', '/bouts/%s/tags' % TAG, pt)[0], tags()), (403, 403, []))
    s, one_bout = rest('rae', 'GET', '/bouts/' + TAG)
    ok('a referee tagger gets the bout without the boxers’ figures', (s, sorted(k for k in ('punches', 'punch_events', 'distance', 'referee', 'timeline') if k in one_bout['data'])), (200, ['referee', 'timeline']))
    ok('a coach still gets all of it', 'punches' in rest('ann', 'GET', '/bouts/' + TAG)[1]['data'], True)
    wp('$s = get_option("bcar_settings"); $s["open_to"] = "signed_in"; update_option("bcar_settings", $s);')
    ok('open to everyone with an account: still not the punches for someone listed only for the referee', [rest(w, 'GET', '/bouts/%s/tags' % TAG)[0] for w in ('rae', 'bob')] + [rest('bob', 'GET', '/bouts/%s/referee-tags' % TAG)[0]], [403, 200, 403])
    wp('$s = get_option("bcar_settings"); $s["open_to"] = "listed"; update_option("bcar_settings", $s);')
    wp('BCAR_Store::change("bout-OTHERBOUT01", ["status" => "hidden"]);'); ok('a hidden bout stays hidden', rest('rae', 'GET', '/bouts/bout-OTHERBOUT01/referee-tags')[0], 404); wp('BCAR_Store::change("bout-OTHERBOUT01", ["status" => "shown"]);')

    # ---- from the menu, to a video, to tagging
    p = open_as('rae'); p.goto('/athlete-review/')
    ok('the menu has Athlete review, which lists every bout', (p.locator('.bcu-apps a[aria-current="page"]').inner_text(), p.locator('.bcar-card').count(), p.locator('.bcar-lead').inner_text()), ('Athlete review', 2, 'Choose a bout to watch its video beside the ring map and tag what the referee did.'))
    p.locator('.bcar-card', has_text='Ana Rouge').click(); ready(p); p.wait_for_timeout(900)
    ok('choosing one opens it ready to tag the referee, at the first step-in, and waits', (p.locator('.bcar-tagging:visible').count(), head(p), done(p), both(p)[2] in (2, 5), p.locator('.bcar-tag-on').count(), p.locator('.bcar-main, .bcar-anim').count()), (1, 'Step-in 1 of %d · Round 1 · 1:17 left' % N, '0 of %d tagged' % N, True, 0, 2))
    ok('nothing about the boxers’ punches is on the page', (p.locator('#bcar-punches, #bcar-distance, #bcar-scores, .bcar-report, .bcar-tick, .bcar-tag-c-yes').count(), p.locator('#bcar-referee').count(), p.evaluate('[BCARReview.cfg.punches.length, BCARReview.cfg.panels.length, BCARReview.cfg.tags]')), (0, 1, [0, 0, None]))
    ok('nor at the report’s address', '%PDF' in p.request.get('/athlete-review/%s/?report=1' % TAG).text() or 'could not be fetched' in p.request.get('/athlete-review/%s/?report=1' % TAG).text(), False)
    ok('what the referee can do, with the digits', [x.replace('\n', ' ') for x in p.locator('.bcar-ref-what button').all_inner_texts()], ['1 “Break”', '2 Stop only', '3 Word with a boxer', '4 Caution', '5 Warning (point off)', '6 Eight count', '7 Doctor called', '8 Ends the bout', '9 Something else'])
    keys = [x.split('\n')[0] for x in p.locator(R + 'kbd').all_inner_texts()]; ok('no key means two things', len(keys), len(set(keys)))
    shot(p, 'referee-first')

    press(p, 'i', 1600); ok('I plays it in both players', (both(p)[2:], ST[0]['t_start'] - 3.2 < both(p)[0] < ST[0]['t_start']), ([1, 1], True))
    p.wait_for_timeout(8500); ok('and it waits a little after the end of it', (both(p)[2:], ST[0]['t_end'] + 1.4 < both(p)[0] < ST[0]['t_end'] + 2.3), ([2, 2], True))
    press(p, '1'); ok('1: “Break”, for both boxers unless said otherwise, and it stays there', (tags(), lit(p), head(p).split(' · ')[0], done(p)), ([(T(0), 'analysis', 'step', 'break', 'both', '')], ['1 “Break”', 'X Both boxers'], 'Step-in 1 of %d' % N, '1 of %d tagged' % N))
    press(p, 'h'); press(p, 'l'); press(p, '4'); press(p, 'b'); press(p, 'd')
    ok('H: for holding. Then the next one: a caution for blue, for ducking low', tags(), [(T(0), 'analysis', 'step', 'break', 'both', 'holding'), (T(1), 'analysis', 'step', 'caution', 'blue', 'duck')])
    press(p, 'd'); ok('the same key again takes it back', tags()[1][3:], ('caution', 'blue', '')); press(p, 'w')
    press(p, 'l'); press(p, 'r'); ok('only for whom: kept, but not counted as tagged yet', (tags()[2][3:], done(p)), (('', 'red', ''), '2 of %d tagged' % N)); press(p, 'r')
    ok('taking back the last thing said removes the tag', len(tags()), 2)
    press(p, '5'); press(p, 'r'); press(p, 'p'); press(p, 'l'); press(p, 'n', 900)
    ok('a warning for red; N: no step-in there, and on to the next', (tags()[2:], head(p).split(' · ')[0]), ([(T(2), 'analysis', 'step', 'warning', 'red', 'pushing'), (T(3), 'analysis', 'none', '', '', '')], 'Step-in 5 of %d' % N))

    # ---- one the analysis missed
    goto(p, 600); press(p, 'm')
    ok('M adds one at the moment the video shows', [(abs(int(x[0]) - 60000) <= 2, x[1:]) for x in tags() if x[1] == 'hand'], [(True, ('hand', 'step', '', '', ''))])
    ok('placed in the order of the video, and it can’t be “not a step-in”', (head(p).split(' · ')[0], head(p).endswith('added by hand'), p.locator('.bcar-ref-none').is_disabled(), p.locator('.bcar-ref-hand').count()), ('Step-in 3 of %d' % (N + 1), True, True, 1))
    press(p, '6'); press(p, 'b'); press(p, 'f'); ok('an eight count for blue', [x[3:] for x in tags() if x[1] == 'hand'], [('count', 'blue', 'hurt')])
    press(p, 'm'); ok('adding it twice goes to the one that is there', (len(tags()), 'already here' in p.inner_text(R + '.bcar-tag-msg')), (5, True))
    ok('the count: what the referee did for each boxer', [' '.join(r.inner_text().split()) for r in p.locator('.bcar-ref-action tr').all()], ['What the referee did Ana Rouge Bea Bleu Both boxers', '“Break” 0 0 1', 'Caution 0 1 0', 'Warning (point off) 1 0 0', 'Eight count 0 1 0'])
    ok('and by round, with each one to go back to', (p.inner_text(R + '.bcar-tag-sum').split(' · ')[0], p.locator(R + '.bcar-tag-chip').count(), p.locator('.bcar-said').count()), ('Step-ins you tagged: 4', 4, 5))
    shot(p, 'referee-tagging')
    p.locator(R + '.bcar-tag-chip button').nth(1).click(); p.wait_for_timeout(500); ok('pressing one goes to it', (head(p).split(' · ')[0], lit(p)), ('Step-in 2 of %d' % (N + 1), ['4 Caution', 'B Bea Bleu', 'W Low blow']))
    press(p, ' ', 300); st = both(p)[2]; press(p, ' ', 400); ok('the space bar is still the player’s', (st, both(p)[2]) in ((2, 1), (2, 3), (1, 2)), True)

    # ---- refused, kept, removed
    post = lambda x: rest('rae', 'POST', '/bouts/%s/referee-tags' % TAG, x)[0]; n = len(tags())
    ok('tags that make no sense are refused', [post(x) for x in ({}, {'t': 'soon', 'verdict': 'step'}, {'t': 99999, 'verdict': 'step'}, {'t': 300, 'verdict': 'none'}, {'t': 300, 'verdict': 'step', 'action': 'dance'}, {'t': 300, 'verdict': 'step', 'to': 'green'}, {'t': 300, 'verdict': 'step', 'reason': 'mood'}, {'t': 300, 'verdict': 'step', 'action': ['break']})] + [len(tags())], [400] * 8 + [n])
    was = tags(); p.reload(); ready(p); p.wait_for_timeout(600)
    ok('after a reload the tags are back, at the first one without', (done(p), head(p).split(' · ')[0], tags() == was), ('%d of %d tagged' % (n, N + 1), 'Step-in 6 of %d' % (N + 1), True))
    p.evaluate('BCARReview.cfg.ref.nonce = "stale"'); press(p, '2', 1500); ok('a page left open overnight still saves', (len(tags()), p.locator(R + '.bcar-tag-msg').is_hidden()), (n + 1, True)); press(p, 'u')
    ok('U removes the tag', len(tags()), n)

    # ---- a start or an end that is off
    S, E = ST[4]['t_start'], ST[4]['t_end']; L = E - S
    times = lambda: [(r['t_cs'], r['start_cs'] and round(int(r['start_cs']) / 100, 1), r['end_cs'] and round(int(r['end_cs']) / 100, 1)) for r in js('$GLOBALS["wpdb"]->get_results("SELECT t_cs, start_cs, end_cs FROM ".BCAR_Referee::t()." WHERE t_cs = %s", ARRAY_A)' % T(4))]
    near = lambda a, b: len(a) == 1 and a[0][0] == T(4) and abs(a[0][1] - b[0]) < .11 and abs(a[0][2] - b[1]) < .11
    clock = lambda x: (lambda d: '%d:%02d.%d' % (d // 600, d // 10 % 60, d % 10))(int(round(x * 100) / 10 + .5))
    left = lambda: p.evaluate('n => parseFloat(document.querySelector(`.bcar-ref[data-i="${n}"]`).style.left)', 4); was_left = left()
    ok('its start and end are said, to a tenth of a second', p.inner_text(R + '.bcar-ref-times').split(' (')[0], clock(S) + ' to ' + clock(E))
    goto(p, S + .4); p.locator(R + 'button', has_text='Ahead 0.2 s').click(); p.wait_for_timeout(500); ok('the buttons move the video a fifth of a second', abs(both(p)[0] - S - .6) < .06); press(p, ',', 500)
    press(p, 'y'); ok('Y: it starts where the video is, and the end stays', near(times(), (S + .4, E)), True)
    ok('with what the analysis said beside it', (p.inner_text(R + '.bcar-ref-was'), p.locator('.bcar-ref-retime').is_visible(), done(p)), ('the analysis said %s to %s' % (clock(S), clock(E)), True, '%d of %d tagged' % (n, N + 1)))
    goto(p, E + 1); press(p, 'z'); ok('Z: it ends where the video is', near(times(), (S + .4, E + 1)), True)
    press(p, '4'); press(p, 'b'); ok('saying what it was keeps the times', near(times(), (S + .4, E + 1)) and [x[3:5] for x in tags() if x[0] == T(4)] == [('caution', 'blue')], True); shot(p, 'referee-times')
    press(p, 'i', 700); ok('played again from a little before the new start', S + .4 - 3.2 < both(p)[0] < S + .4 - 1.5, True)
    p.reload(); ready(p); p.wait_for_timeout(600); p.locator(R + '.bcar-tag-chip button', has_text='Caution').last.click(); p.wait_for_timeout(500)
    ok('after a reload the times are still the new ones', p.inner_text(R + '.bcar-ref-times').split(' (')[0], clock(times()[0][1]) + ' to ' + clock(times()[0][2]))
    far = E + 1 + 15; goto(p, far); press(p, 'y'); ok('a start past the end takes the end along', (near(times(), (far, far + L + .6)), 'The end moved along' in p.inner_text(R + '.bcar-tag-msg'), left() > was_left), (True, True, True))
    goto(p, S); press(p, 'm'); ok('where it was before, another can be added, and the moved one stays', (len(tags()), near(times(), (far, far + L + .6)), head(p).endswith('added by hand')), (n + 2, True, True)); press(p, 'u'); ok('and removed', len(tags()), n + 1)
    p.locator(R + '.bcar-tag-chip button', has_text='Caution').last.click(); p.wait_for_timeout(500); press(p, 'q')
    ok('Q: back to the times of the analysis, and what was said stays', (times(), [x[3:5] for x in tags() if x[0] == T(4)], p.locator('.bcar-ref-retime').is_hidden(), abs(left() - was_left) < .01), ([(T(4), None, None)], [('caution', 'blue')], True, True))
    press(p, 'u'); goto(p, S + .4); press(p, 'y'); press(p, 'q'); ok('with nothing else said, the tag goes', len(tags()), n)
    t0 = ST[4]['t_start']; ok('times that make no sense are refused', [post({'t': t0, 'verdict': 'step', 'start': a, 'end': z}) for a, z in ((t0, None), (None, t0), (t0 + 2, t0), ('soon', t0), (t0, 99999), ([1], [2]))] + [len(tags())], [400] * 6 + [n])
    goto(p, 600); p.locator(R + '.bcar-tag-chip button', has_text='Eight count').click(); p.wait_for_timeout(400); goto(p, 604); press(p, 'z')
    ok('one added by hand gets an end too', p.inner_text(R + '.bcar-ref-times').endswith('(4.0 s)'), True)

    # ---- someone who does both: one panel at a time, and the keys go to the open one
    q = open_as('dot'); q.goto('/athlete-review/%s/' % TAG); q.wait_for_selector('.bcar-ready')
    ok('someone on both lists has both buttons, and nothing opens by itself', (q.inner_text('.bcar-ref-on'), q.inner_text('.bcar-tag-on'), q.locator('.bcar-tagging:visible').count(), q.locator('#bcar-punches').count()), ('Tag the referee', 'Tag punches', 0, 1))
    q.locator('.bcar-tag-on').click(); q.wait_for_timeout(900); q.locator('.bcar-ref-on').click(); ready(q); q.wait_for_timeout(600)
    ok('opening the referee’s closes the punches’', (q.locator('.bcar-tagging:visible').count(), q.locator('.bcar-reftagging').is_visible(), q.inner_text('.bcar-tag-on'), done(q)), (1, True, 'Tag punches', '0 of %d tagged' % N))
    press(q, '3'); press(q, 'h'); ok('a 3 is then a word with a boxer, never a lead hook', (rest('dot', 'GET', '/bouts/%s/tags' % TAG)[1], [(x['action'], x['reason']) for x in rest('dot', 'GET', '/bouts/%s/referee-tags' % TAG)[1]['tags']]), ({'tags': []}, [('word', 'holding')]))
    q.locator('.bcar-tag-on').click(); q.wait_for_timeout(900); ok('and back', (q.locator('.bcar-reftagging').is_hidden(), q.locator('.bcar-tagging:visible').count(), q.locator('.bcar-said, .bcar-ref-hand').count()), (True, 1, 0))
    a = open_as('ann'); a.goto('/athlete-review/%s/' % TAG); a.wait_for_selector('.bcar-ready'); ok('a coach has no referee button', (a.locator('.bcar-ref-on').count(), a.locator('.bcar-tag-on').count(), a.evaluate('BCARReview.cfg.ref')), (0, 1, None))

    # ---- everyone's, as a file
    m.reload(); m.wait_for_selector('#m-ref-tags')
    ok('the manage page counts them apart from the punches', (m.inner_text('#m-ref-tags .bcu-count'), m.inner_text('#m-tags .bcu-count'), 'People tagging: 2' in m.inner_text('#m-ref-tags')), (str(n + 1), '1', True))
    with m.expect_download() as dl: m.click('#m-ref-tags-get')
    f = json.load(open(dl.value.path())); e = f['bouts'][0]['events']
    ok('the file: what each person said of each moment', (dl.value.suggested_filename, f['format'], f['bouts'][0]['referee'], f['bouts'][0]['found'], [(x['tagger'], x['action'], x['directed_at'], x['reason']) for x in e[0]['tags']], [x['found'] for x in e]),
       ('referee-tags.json', 'bcar-referee-tags/1', 'Ref Example', N, [(UID['rae'], 'break', 'both', 'holding'), (UID['dot'], 'word', None, 'holding')], [True, True, False, True, True]))
    ok('with the times a person gave', [(x['tags'][0]['t_start'] and round(x['tags'][0]['t_start']), x['tags'][0]['t_end'] and round(x['tags'][0]['t_end'])) for x in e], [(None, None), (None, None), (600, 604), (None, None), (None, None)])
    ok('people are a number there', [w in json.dumps(f) for w in ('Rae', 'Dot', 'example.org')], [False] * 3)
    ok('only for the people who manage', (rest('rae', 'GET', '/referee-tags/export')[0], rest('ann', 'GET', '/referee-tags/export')[0]), (403, 403))
    ok('and the punches’ file has none of them', [x['tags'][0]['verdict'] for x in rest('admin', 'GET', '/tags/export')[1]['bouts'][0]['events']], ['punch'])
    m.wait_for_selector('#m-ref-tags-get:not([disabled])'); shot(m, 'referee-manage')

    # ---- French, and a phone
    f = open_as('rae', lang='fr'); f.goto('/athlete-review/%s/' % TAG); ready(f, 'Intervention'); f.wait_for_timeout(600); body = f.locator('.bcar-stage').inner_text()
    ok('in French', [x for x in ['Arrêter d’annoter l’arbitre', '« Break »', 'Observation', 'Compte de huit', 'Tenue ou accrochage', 'Coup bas', 'Les deux', 'Ce que l’arbitre a fait', 'Pour qui', 'Pourquoi', 'Retirer mon annotation', 'Touches : 1 à 9', 'Quand', 'Commence ici', 'Se termine ici', 'Reculer de 0,2 s'] if x not in body], [])
    shot(f, 'referee-fr')
    fm = open_as('admin', lang='fr'); fm.goto('/athlete-review/manage/'); fm.wait_for_selector('#m-ref-tags'); ok('the manage page in French', all(x in fm.inner_text('#bcar-manage') for x in ['Qui annote l’arbitre', 'Annotations de l’arbitre', 'Télécharger les annotations de l’arbitre']), True)
    ok('no word is missing in French', warns, [])
    ph = open_as('rae', size=(390, 844)); ph.goto('/athlete-review/%s/' % TAG); ready(ph); ph.wait_for_timeout(600)
    ok('on a phone it fits and nothing spills sideways', (ph.evaluate('document.scrollingElement.scrollWidth <= window.innerWidth'), ph.locator('.bcar-ref-what button').first.is_visible()), (True, True)); shot(ph, 'referee-phone')
    ok('no script error on any page', errors, [])
    b.close()
finally:
    wp('foreach ([BCAR_Referee::t(), BCAR_Tags::t(), BCAR_Store::t()] as $t) $GLOBALS["wpdb"]->query("DELETE FROM $t"); delete_option("bcar_settings"); BCAR_Store::install();')

print('\n%d FAILED: %s' % (len(fails), '; '.join(fails)) if fails else '\nAll checks passed')
sys.exit(1 if fails else 0)
