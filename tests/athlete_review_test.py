"""Athlete Review (athlete-review/boxing-canada-athlete-review) in a real browser: who may open what, the connection to
the bout-analysis repository, the import, the list, the two players kept in step from one set of controls, the
statistics, French, a phone, the shortcode and what deleting the plugin leaves behind.

Needs the test site (tests/setup-wordpress.sh, tests/sync-plugin.sh, served on localhost:8080) and Playwright.
CHROME=/usr/bin/google-chrome uses that browser instead of Playwright's own. SHOTS=/some/folder keeps screenshots.

GitHub is a stand-in: a small plugin of the test site answers for api.github.com from the files in tests/athlete_review_data/
(one bout with made-up names, in the shape of a real analysis) and records what it was asked. YouTube is a stand-in too: two made-up players whose clocks run
by themselves and that, like the real ones, report their time only four times a second and take a moment to obey."""
import json, os, shutil, subprocess, sys, tempfile
from playwright.sync_api import sync_playwright

HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php')
SITE = os.environ.get('SITE') or 'http://localhost:8080'; SHOTS = os.environ.get('SHOTS')
MU = os.path.join(HERE, '.wordpress/site/wp-content/mu-plugins'); MUF = os.path.join(MU, 'bcar-fake-github.php')
DATA = os.path.join(HERE, 'athlete_review_data'); TAG = 'bout-TESTvideo01'; TOKEN = 'github_pat_TESTtoken0123456789abcdefghij'
fails, errors, warns = [], [], []

def ok(what, got, want=True):
    if got == want: print('ok  ', what)
    else: fails.append(what); print('FAIL', what, '- got', repr(got)[:300], 'want', repr(want)[:120])
def wp(code):
    r = subprocess.run(['php', WPCLI, code], capture_output=True, text=True)
    if r.returncode or 'Fatal' in r.stdout + r.stderr: print('PHP:', (r.stdout + r.stderr)[-1500:])
    return r.stdout
def js(code): return json.loads(wp('echo wp_json_encode(' + code + ');') or 'null')

# ---- the stand-in repository: the example bout and a second bout made from it
repo = tempfile.mkdtemp()
shutil.copytree(os.path.join(DATA, 'bouts'), os.path.join(repo, 'bouts'))
index = json.load(open(os.path.join(repo, 'bouts/index.json')))
first = [e for e in index if e['tag'] == TAG][0]
d2 = json.load(open(os.path.join(repo, 'bouts', TAG, 'bout-data.json')))
d2['meta']['bout'] = 'Men’s 71 kg final — Éloïse Côté-O’Neil (CAN) v Test Boxer (USA)'; d2['meta']['bout_short'] = 'M71 kg · Côté-O’Neil v Boxer'; d2['punch_events'] = []
TAG2 = 'bout-Zz_9-AbCdEf'; os.makedirs(os.path.join(repo, 'bouts', TAG2)); json.dump(d2, open(os.path.join(repo, 'bouts', TAG2, 'bout-data.json'), 'w'))
second = dict(first, tag=TAG2, title=d2['meta']['bout'], event='Canadian Championships · Test City · 2026', red='Éloïse Côté-O’Neil', blue='Test Boxer', referee='Pat Ref', result='Win on points 3:2',
              source_video_id='Zz_9-AbCdEf', animation_branch=None, animation_video_id=None, analysed='2026-12-01', data_sha256='second-1', folder='bouts/' + TAG2)
def write_index(entries): json.dump(entries, open(os.path.join(repo, 'bouts/index.json'), 'w'))
write_index([first, second, {'tag': '../../etc/passwd', 'title': 'not a bout'}, 'nonsense'])

os.makedirs(MU, exist_ok=True)
open(MUF, 'w').write(r'''<?php
// Test only: answers for api.github.com from a folder, and records every request.
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( 0 !== strpos( $url, 'https://api.github.com/' ) ) { return $pre; }
	$say  = function ( $code, $body ) { return array( 'headers' => array(), 'body' => $body, 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null ); };
	$seen = get_option( 'bcar_test_seen', array() ); $seen[] = array( 'url' => $url, 'auth' => $args['headers']['Authorization'] ?? '', 'redirection' => $args['redirection'] ); update_option( 'bcar_test_seen', $seen, false );
	if ( false !== strpos( $url, '/git/matching-refs/tags/athlete-review-v' ) ) { return $say( 200, wp_json_encode( array( array( 'ref' => 'refs/tags/athlete-review-v0.0.9' ), array( 'ref' => 'refs/tags/athlete-review-v9.9.9' ) ) ) ); }
	if ( false !== strpos( $url, '/releases/tags/athlete-review-v9.9.9' ) ) { return $say( 200, wp_json_encode( array( 'html_url' => 'https://github.com/x/releases/9.9.9', 'body' => 'Notes', 'assets' => array( array( 'name' => 'boxing-canada-athlete-review.zip', 'browser_download_url' => 'https://github.com/x/boxing-canada-athlete-review.zip' ) ) ) ) ); }
	$cfg = get_option( 'bcar_test_github', array() );
	if ( 'POST' === ( $args['method'] ?? 'GET' ) && false !== strpos( $url, '/repos/BoxingCanadaAdmin/bout-analysis/issues' ) ) {
		if ( ( $args['headers']['Authorization'] ?? '' ) !== 'Bearer ' . $cfg['token'] ) { return $say( 401, '{}' ); }
		if ( empty( $cfg['issues'] ) ) { return $say( 403, '{"message":"Resource not accessible by personal access token"}' ); }
		update_option( 'bcar_test_issue', json_decode( $args['body'], true ), false );
		return $say( 201, wp_json_encode( array( 'number' => 7, 'html_url' => 'https://github.com/BoxingCanadaAdmin/bout-analysis/issues/7' ) ) );
	}
	if ( ! empty( $cfg['down'] ) ) { return new WP_Error( 'http_request_failed', 'cURL error 28: timed out' ); }
	if ( ( $args['headers']['Authorization'] ?? '' ) !== 'Bearer ' . $cfg['token'] ) { return $say( 401, '{"message":"Bad credentials"}' ); }
	$want = 'https://api.github.com/repos/BoxingCanadaAdmin/bout-analysis/contents/';
	if ( 0 !== strpos( $url, $want ) ) { return $say( 404, '{"message":"Not Found"}' ); }
	$file = realpath( $cfg['dir'] . '/' . substr( $url, strlen( $want ) ) );
	return $file && 0 === strpos( $file, realpath( $cfg['dir'] ) ) && is_file( $file ) ? $say( 200, file_get_contents( $file ) ) : $say( 404, '{"message":"Not Found"}' );
}, 10, 3 );
''')
github = lambda **k: wp('update_option("bcar_test_github", json_decode(\'%s\', true), false);' % json.dumps(dict({'token': TOKEN, 'dir': repo}, **k)))
seen = lambda: js('get_option("bcar_test_seen", array())')
forget = lambda: wp('delete_option("bcar_test_seen");')
# the server side as that person (a browser's own request needs a pass that only the manage page carries)
rest = lambda who, method, path: int(wp('wp_set_current_user(%s); echo rest_do_request(new WP_REST_Request("%s", "/bcar/v1%s"))->get_status();' % ('get_user_by("login","%s")->ID' % who if who else '0', method, path)) or 0)

wp('''activate_plugin("boxing-canada-athlete-review/boxing-canada-athlete-review.php");
foreach(["ann"=>"Ann Coach","bob"=>"Bob Boxer"] as $l=>$n){ if(!username_exists($l)) wp_insert_user(["user_login"=>$l,"user_pass"=>"pw","user_email"=>"$l@example.org","display_name"=>$n,"role"=>"subscriber"]); }
global $wpdb; $wpdb->query("DELETE FROM ".BCAR_Store::t()); foreach(["bcar_settings","bcar_log","bcar_last_import","bcar_test_seen"] as $o) delete_option($o); delete_transient("bcar_import_lock"); delete_site_transient("bcar_release");
BCAR_Store::install(); BCAR_Source::schedule();
foreach(["ar-test"=>"[boxing_canada_athlete_review]","ar-one"=>"[boxing_canada_athlete_review bout=\\"%s\\" lang=\\"fr\\"]"] as $slug=>$code){ $p=get_page_by_path($slug); if($p) wp_delete_post($p->ID,true); wp_insert_post(["post_type"=>"page","post_status"=>"publish","post_name"=>$slug,"post_title"=>"Reviews","post_content"=>$code]); }''' % TAG)
JREF = {str(p): {str(r): {'red': 10 if not (p == 3 and r == 2) else 9, 'blue': 9 if not (p == 3 and r == 2) else 10} for r in (1, 2, 3)} for p in (1, 2, 3, 4, 5)}
JV = [('Test Cup: W60 kg quarterfinal', 1, {'yt': 'TESTvideo01', 'red': 'Ana Rouge (AAA)', 'blue': 'Bea Bleu (BBB)', 'judges': 5, 'ref': JREF, 'warnings': [{'round': 2, 'corner': 'blue'}],
                                           'rounds': [{'start': 190.2, 'end': 369.7}, {'start': 429.6, 'end': 609.3}, {'start': 668.9, 'end': 848.9}]}),
      ('Nationals day 2: M75 kg semi-final', 0, {'yt': 'DAYvideo001', 'red': 'Petrov Vlad (ON)', 'blue': 'Al Test (QC)', 'judges': 3, 'ref': {p: JREF[p] for p in '123'}, 'warnings': [],
                                                 'rounds': [{'start': 3600.5, 'end': 3780.5}, {'start': 3840.5, 'end': 4020.5}, {'start': 4080.5, 'end': 4260.5}]}),
      ('No video yet', 1, {'yt': '', 'rounds': []})]
wp('global $wpdb; $t = $wpdb->prefix . "btm_training_videos"; $wpdb->query("DROP TABLE IF EXISTS $t"); $wpdb->query("CREATE TABLE $t (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, title varchar(255) NOT NULL DEFAULT \'\', data longtext NOT NULL, published tinyint(1) NOT NULL DEFAULT 0, sort int(10) NOT NULL DEFAULT 0, created_by bigint(20) unsigned NOT NULL DEFAULT 0, created_at datetime NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY  (id))"); delete_option("bcar_queue"); delete_option("bcar_test_issue");'
   + ''.join('$wpdb->insert($t, ["title" => %s, "published" => %d, "data" => %s, "created_at" => "2026-12-01 00:00:00", "updated_at" => "2026-12-01 00:00:00"]);' % (json.dumps(t), pub, json.dumps(json.dumps(d))) for t, pub, d in JV))
TAGD = 'bout-DAYvideo001-3600'
github()
COOKIE = lambda who: json.loads(wp('$u=get_user_by("login","%s"); $e=time()+86400; $t=WP_Session_Tokens::get_instance($u->ID)->create($e); echo json_encode([LOGGED_IN_COOKIE=>wp_generate_auth_cookie($u->ID,$e,"logged_in",$t)]);' % who))

# ---- the stand-in for YouTube's players. window.TP[id] is each player, for the test to look at and to trouble.
YT = r'''(function(){var TP=window.TP={};
function P(el,o){el=typeof el==='string'?document.getElementById(el):el;var me=this,box=document.createElement('div');box.id=el.id;box.setAttribute('data-video',o.videoId);
 box.style.cssText='position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#fff;font:600 20px monospace;background:'+(o.playerVars.controls===0?'#1d2b3a':'#3a2330');el.replaceWith(box);
 TP[el.id]=this;this.o=o;this.t=o.playerVars.start||0;this.at=performance.now();this.st=5;this.rate=1;this.rep=0;this.repAt=0;this.want='pause';this.frozen=0;this.muted=false;this.dur=o.videoId==='Zz_9-AbCdEf'?60:o.videoId==='DAYvideo001'?20000:o.videoId==='ANIMDAY0001'?700:931.08;this.calls=[];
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
 this.stall=function(ms){sync();me.frozen=now()+ms};this.fail=function(c){o.events.onError({data:c,target:me})};this.blocked=function(){o.events.onAutoplayBlocked({target:me})};
 setInterval(function(){box.textContent=(o.playerVars.controls===0?'ANIMATION ':'BOUT VIDEO ')+me.real().toFixed(1)+' s'+(me.st===1?' ▶':me.st===3?' …':' ❚❚')},100);
 setTimeout(function(){if(window.TPFAIL&&window.TPFAIL[el.id]){o.events.onReady({target:me});o.events.onError({data:window.TPFAIL[el.id],target:me})}else o.events.onReady({target:me})},60)}
window.YT={Player:P};setTimeout(function(){if(window.onYouTubeIframeAPIReady)window.onYouTubeIframeAPIReady()},30)})();'''

def shot(p, name):
    if SHOTS: os.makedirs(SHOTS, exist_ok=True); p.screenshot(path=os.path.join(SHOTS, name + '.png'), full_page=True)

try:
  with sync_playwright() as pw:
    b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None, args=['--no-sandbox'])
    def open_as(who=None, lang='en', size=(1400, 900), fail=None):
        c = b.new_context(viewport={'width': size[0], 'height': size[1]}, base_url=SITE); c.set_default_timeout(15000)
        c.route('**/iframe_api', lambda r: r.fulfill(content_type='text/javascript', body=YT)); c.route('**/fonts.g*/**', lambda r: r.abort())
        c.add_cookies([{'name': 'btm_lang', 'value': lang, 'url': SITE}] + ([{'name': k, 'value': v, 'url': SITE} for k, v in COOKIE(who).items()] if who else []))
        if fail: c.add_init_script('window.TPFAIL = %s;' % json.dumps(fail))
        p = c.new_page(); p.on('pageerror', lambda e: errors.append(str(e))); p.on('console', lambda m: 'No French' in m.text and warns.append(m.text))
        return p
    both = lambda p: p.evaluate('[TP["bcar-p1"].real(), TP["bcar-p2"].real(), TP["bcar-p1"].getPlayerState(), TP["bcar-p2"].getPlayerState()]')
    apart = lambda p: (lambda v: abs(v[0] - v[1]))(both(p))
    def settle(p, want=0.2, ms=6000):   # in step within a few seconds
        p.wait_for_timeout(ms); return apart(p) <= want

    # ---- nobody sees anything without signing in; an account that isn't listed sees nothing either
    p = open_as(); r = p.request.get('/athlete-review/%s/' % TAG, max_redirects=0)
    ok('signed out: sent to the sign-in, to come back to the same page', (r.status, 'wp-login.php' in r.headers.get('location', ''), 'athlete-review%2F' + TAG in r.headers.get('location', '')), (302, True, True))
    ok('signed out: the bouts can’t be read', (p.request.get('/wp-json/bcar/v1/bouts').status, rest(None, 'GET', '/bouts'), rest(None, 'GET', '/state')), (401, 401, 401))
    p.goto('/ar-test/'); ok('signed out: a page with the shortcode asks to sign in', 'Sign in to see the bout reviews.' in p.locator('#athlete-review').inner_text())
    p = open_as('bob'); ok('an account that isn’t listed gets 403', p.goto('/athlete-review/').status, 403)
    ok('and is told why', 'Ask Boxing Canada to add you' in p.locator('main').inner_text())
    ok('and can’t read the bouts from the server either', (rest('bob', 'GET', '/bouts'), rest('bob', 'GET', '/bouts/' + TAG), rest('bob', 'GET', '/state')), (403, 403, 403))
    ok('nor open the manage page', p.goto('/athlete-review/manage/').status, 403)

    # ---- the administrator connects the repository
    p = open_as('admin'); p.goto('/athlete-review/')
    ok('no bouts yet, and where to go', 'No bouts yet. Connect the repository under Manage, then import.' in p.locator('main').inner_text())
    ok('Athlete review is in the site header for those who may open it', p.locator('.bcu-apps a', has_text='Athlete review').count(), 1)
    p.get_by_role('link', name='Manage').first.click(); p.wait_for_selector('#m-repo')
    ok('the repository is filled in', p.input_value('#m-repo'), 'BoxingCanadaAdmin/bout-analysis')
    ok('no import without a token', p.locator('#m-import').is_disabled())
    ok('no hourly import without a token', js('wp_next_scheduled("bcar_import")'), False)
    p.fill('#m-token', 'short'); p.click('#m-save'); p.wait_for_selector('#m-note')
    ok('something that isn’t a token is refused', 'doesn’t look like a GitHub token' in p.inner_text('#m-note'))
    p.fill('#m-repo', 'not a repository'); p.click('#m-save'); p.wait_for_selector('#m-note'); ok('so is a repository that isn’t owner/name', 'owner/name' in p.inner_text('#m-note'))
    p.fill('#m-repo', 'https://github.com/BoxingCanadaAdmin/bout-analysis.git'); p.fill('#m-token', 'github_pat_WRONGtoken0123456789abcdefghij'); p.click('#m-save'); p.wait_for_selector('#m-note.bcu-note-ok')
    ok('a repository pasted as an address is understood', p.input_value('#m-repo'), 'BoxingCanadaAdmin/bout-analysis')
    ok('the token is not shown again', p.input_value('#m-token') == '' and 'A token is saved' in p.get_attribute('#m-token', 'placeholder'))
    p.click('#m-import'); p.wait_for_selector('#m-note.bcu-note-bad')
    ok('a token GitHub refuses: said in plain words', 'GitHub refused the token (401)' in p.inner_text('#m-note'))
    github(down=True); p.click('#m-import'); p.wait_for_selector('#m-note.bcu-note-bad'); ok('GitHub out of reach: said too', 'GitHub could not be reached' in p.inner_text('#m-note')); github()
    p.fill('#m-token', TOKEN); forget(); p.click('#m-save'); p.wait_for_selector('#m-note.bcu-note-ok')
    ok('with a token the hourly import is on', bool(js('wp_next_scheduled("bcar_import")')))
    p.click('#m-import'); p.wait_for_selector('#m-note.bcu-note-ok')
    ok('the import brings in both bouts and skips what isn’t one', p.inner_text('#m-note'), 'Import: 2 new, 0 updated, 0 unchanged.')
    asked = seen()
    ok('GitHub was asked for the index and each bout’s data, with the token', [a['url'].split('/contents/')[1] for a in asked] == ['bouts/index.json', 'bouts/%s/bout-data.json' % TAG, 'bouts/%s/bout-data.json' % TAG2] and all(a['auth'] == 'Bearer ' + TOKEN for a in asked), True)
    ok('the token never follows a redirect to another address', all(a['redirection'] == 0 for a in asked))
    state = p.request.get('/wp-json/bcar/v1/state', headers={'X-WP-Nonce': p.evaluate('JSON.parse(document.getElementById("bcar-config").textContent).nonce')})
    ok('the server never sends the token back', state.ok and TOKEN not in state.text() and 'token' not in state.json()['settings'] and state.json()['settings']['has_token'], True)
    ok('nor is it in the page', TOKEN in p.content(), False)
    ok('the token is not loaded with every page', js('$GLOBALS["wpdb"]->get_var("SELECT autoload FROM {$GLOBALS[\'wpdb\']->options} WHERE option_name = \'bcar_settings\'")') in ('no', 'off'), True)
    forget(); p.click('#m-import'); p.wait_for_selector('#m-note.bcu-note-ok')
    ok('a second import finds nothing new', p.inner_text('#m-note'), 'Import: 0 new, 0 updated, 2 unchanged.')
    ok('and fetches only the index', len(seen()), 1)
    d2['meta']['bout_short'] = 'M71 kg · changed'; json.dump(d2, open(os.path.join(repo, 'bouts', TAG2, 'bout-data.json'), 'w')); write_index([first, dict(second, data_sha256='second-2')])
    p.click('#m-import'); p.wait_for_selector('#m-note.bcu-note-ok'); ok('a bout that was analysed again is refreshed', p.inner_text('#m-note'), 'Import: 0 new, 1 updated, 1 unchanged.')
    ok('the bouts are listed for the manager', p.locator('.bcar-bouts tbody tr[data-tag]').count(), 2)
    p.locator('summary').click(); ok('what the imports did is kept', p.locator('.bcar-log li').count() >= 4 and 'Import: 0 new, 1 updated' in p.locator('.bcar-log li').first.inner_text(), True)
    ok('when the last import ran and when the next one will', 'Last import: ' in p.locator('main').inner_text() and 'Next one: ' in p.locator('main').inner_text() and '..' not in p.locator('main').inner_text(), True)
    shot(p, 'manage')

    # who may see the reviews
    p.fill('#m-viewers', 'Ann@Example.org\nnot-an-address, ann@example.org'); p.click('#m-access'); p.wait_for_selector('#m-note.bcu-note-ok')
    ok('people are listed by the email address of their account', (p.inner_text('#m-note'), p.input_value('#m-viewers')), ('Saved: 1 person listed.', 'ann@example.org'))

    # the animation's link, and hiding a bout
    row = p.locator('tr[data-tag="%s"]' % TAG)
    row.locator('.m-anim').fill('see attached'); row.locator('.m-anim-save').click(); p.wait_for_selector('#m-note.bcu-note-bad'); ok('an animation link that isn’t YouTube is refused', 'doesn’t look like a YouTube link' in p.inner_text('#m-note'))
    row = p.locator('tr[data-tag="%s"]' % TAG); row.locator('.m-anim').fill('https://youtu.be/TESTvideo01'); row.locator('.m-anim-save').click(); p.wait_for_selector('#m-note.bcu-note-bad'); ok('so is the bout video’s own link', 'bout video itself' in p.inner_text('#m-note'))
    row = p.locator('tr[data-tag="%s"]' % TAG); row.locator('.m-anim').fill('https://www.youtube.com/watch?v=ANIMATION01&t=5s'); row.locator('.m-anim-save').click(); p.wait_for_selector('#m-note.bcu-note-ok')
    ok('the animation’s link is kept as its video ID', js('BCAR_Store::by_tag("%s", false)["animation_video"]' % TAG), 'ANIMATION01')
    write_index([dict(first, animation_video_id='FROMAGENT01', data_sha256='x'), dict(second, data_sha256='second-2', animation_video_id='FROMAGENT02')]); p.click('#m-import'); p.wait_for_selector('#m-note.bcu-note-ok')
    ok('a link typed here is not overwritten by the import; an empty one is filled in', [js('BCAR_Store::by_tag("%s", false)["animation_video"]' % t) for t in (TAG, TAG2)], ['ANIMATION01', 'FROMAGENT02'])
    p.locator('tr[data-tag="%s"] .m-show' % TAG2).click(); p.wait_for_selector('#m-note.bcu-note-ok'); ok('a bout can be hidden', js('BCAR_Store::by_tag("%s", false)["status"]' % TAG2), 'hidden')
    p.goto('/athlete-review/'); ok('the manager still sees the hidden bout, marked', (p.locator('.bcar-card').count(), p.locator('.bcar-flag', has_text='Hidden').count()), (2, 1))
    shot(p, 'list')

    # ---- Judging practice: its videos listed, an analysis asked for, the bout arriving
    p.goto('/athlete-review/manage/'); p.wait_for_selector('#m-judging')
    ex = p.locator('#m-judging tbody tr', has_text='W60 kg quarterfinal'); day = p.locator('#m-judging tbody tr', has_text='M75 kg semi-final')
    ok('the Judging practice videos with a YouTube link and round times are listed', p.locator('#m-judging tbody tr').count(), 2)
    ok('the example bout shows as analysed, with the way to it', ex.get_by_role('link', name='Analysed: open it').get_attribute('href').endswith('/athlete-review/%s/' % TAG), True)
    ok('a draft is marked, with both names, and its link starts at the bout', ('Draft in Judging practice' in day.inner_text(), 'Petrov Vlad (ON) v Al Test (QC)' in day.inner_text(), day.locator('a').first.get_attribute('href')), (True, True, 'https://youtu.be/DAYvideo001?t=3600'))
    day.locator('.m-ask').click(); p.wait_for_selector('#m-note.bcu-note-bad')
    ok('a token that may not add queue items: said, with what to change', 'Issues: Read and write' in p.inner_text('#m-note'))
    github(issues=True); p.locator('#m-judging tbody tr', has_text='M75 kg semi-final').locator('.m-ask').click(); p.wait_for_selector('#m-note.bcu-note-ok')
    issue = js('get_option("bcar_test_issue")'); ask = json.loads(issue['body'].split('```json\n')[1].split('\n```')[0])
    ok('asking adds a queue item with all the agent needs', (issue['labels'], issue['title'], ask['tag'], ask['youtube_id'], ask['rounds'][0], len(ask['scores']), ask['source'], 'https://youtu.be/DAYvideo001?t=3600' in issue['body']),
       (['queue'], 'Analyse: Nationals day 2: M75 kg semi-final', TAGD, 'DAYvideo001', {'start': 3600.5, 'end': 3780.5}, 3, 'judging-practice', True))
    day = p.locator('#m-judging tbody tr', has_text='M75 kg semi-final'); ok('the video now shows as asked, with its queue item', ('Asked ' in day.inner_text(), day.locator('a', has_text='Queue item 7').get_attribute('href'), day.locator('.m-ask').count()), (True, 'https://github.com/BoxingCanadaAdmin/bout-analysis/issues/7', 0))
    ok('a bout can’t be asked for twice, nor one that is analysed, nor a video that isn’t there, nor by someone who doesn’t manage', (rest('admin', 'POST', '/judging/2/request'), rest('admin', 'POST', '/judging/1/request'), rest('admin', 'POST', '/judging/99/request'), rest('ann', 'POST', '/judging/2/request')), (409, 409, 404, 403))
    SH = 3410.34; d3 = json.load(open(os.path.join(DATA, 'bouts', TAG, 'bout-data.json')))   # the analysis arrives: the same figures, at this bout's place in the day-long video
    for r in d3['timeline']: r['video_start_s'] = round(r['video_start_s'] + SH, 2); r['video_end_s'] = round(r['video_end_s'] + SH, 2)
    for e in d3['punch_events']: e['t'] = round(e['t'] + SH, 2)
    for i in d3['referee']['interventions']: i['t_start'] = round(i['t_start'] + SH, 2)
    d3.update(video_span_s=[3590, 4270], animation_offset_s=3590, video_duration_s=20000); d3['meta'].update(bout='Nationals day 2: M75 kg semi-final', bout_short='M75 kg · Vlad v Test', red={'name': 'Petrov Vlad', 'team': 'ON'}, blue={'name': 'Al Test', 'team': 'QC'})
    os.makedirs(os.path.join(repo, 'bouts', TAGD)); json.dump(d3, open(os.path.join(repo, 'bouts', TAGD, 'bout-data.json'), 'w'))
    third = dict(first, tag=TAGD, title=d3['meta']['bout'], event='Nationals · Test City · 2026', red='Petrov Vlad', blue='Al Test', referee='', result='', source_video_id='DAYvideo001', animation_video_id='ANIMDAY0001', analysed='2026-11-15', data_sha256='third-1')
    write_index([dict(first, animation_video_id='FROMAGENT01', data_sha256='x'), dict(second, data_sha256='second-2', animation_video_id='FROMAGENT02'), third]); p.click('#m-import'); p.wait_for_selector('#m-note.bcu-note-ok')
    ok('when the analysis arrives the video shows as analysed and the request is forgotten', (p.inner_text('#m-note'), p.locator('#m-judging tbody tr', has_text='M75 kg semi-final').get_by_role('link', name='Analysed: open it').count(), js('get_option("bcar_queue")')), ('Import: 1 new, 0 updated, 2 unchanged.', 1, []))
    shot(p, 'manage-judging')

    # ---- a listed coach: the list, then the bout with its two players
    p = open_as('ann'); p.goto('/athlete-review/')
    ok('the coach sees the bout that is shown, not the hidden one, and no Manage', (p.locator('.bcar-card').count(), p.get_by_role('link', name='Manage').count()), (2, 0))
    ok('a hidden bout answers 404 for her', p.goto('/athlete-review/%s/' % TAG2).status, 404)
    ok('so does an address that names nothing', p.goto('/athlete-review/bout-nothinghere/').status, 404)
    ok('and the same tag in other capitals (YouTube IDs differ by them)', p.goto('/athlete-review/%s/' % TAG.lower()).status, 404)
    ok('the manage page and its server side are closed to her', (p.goto('/athlete-review/manage/').status, rest('ann', 'POST', '/import'), rest('ann', 'POST', '/settings'), rest('ann', 'GET', '/state'), rest('ann', 'POST', '/bouts/' + TAG)), (403, 403, 403, 403, 403))
    ok('while she can read the bouts that are shown', (rest('ann', 'GET', '/bouts'), rest('ann', 'GET', '/bouts/' + TAG), rest('ann', 'GET', '/bouts/' + TAG2)), (200, 200, 404))
    p.goto('/athlete-review/'); p.locator('.bcar-card[href$="/%s/"]' % TAG).click(); p.wait_for_url('**/%s/' % TAG); p.wait_for_selector('.bcar-ready')
    body = p.locator('main').inner_text()
    ok('the bout’s heading, result and referee', all(x in body for x in ['Ana Rouge (AAA) v Bea Bleu (BBB)', 'Result: Ana Rouge, win on points 5:0', 'Referee: Ref Example']))
    ok('two players: the bout video and the animation', p.evaluate('[document.getElementById("bcar-p1").dataset.video, document.getElementById("bcar-p2").dataset.video, TP["bcar-p2"].muted, TP["bcar-p2"].o.playerVars.controls]'), ['TESTvideo01', 'ANIMATION01', True, 0])
    ok('the bar shows 3 rounds, 192 punches and 5 step-ins', [p.locator(s).count() for s in ('.bcar-band', '.bcar-tick.bcar-r', '.bcar-tick.bcar-b', '.bcar-ref')], [3, 119, 73, 5])
    ok('the punches table has the counts', [p.locator('#bcar-punches table').nth(i).locator('tbody tr').first.inner_text().split() for i in (0, 1)], [['Punches', 'counted', '43', '51', '25', '119'], ['Punches', 'counted', '26', '34', '13', '73']])
    ok('the distance and the rate by distance', all(x in body for x in ['4.7 ft (4.0–5.2)', 'Punches per minute at each distance', '54 (44–66)', 'Measured for 73% of the round time.']))
    ok('the referee’s five step-ins', (p.locator('#bcar-referee tbody tr').count(), 'The referee stepped in 5 times: 1 at Ana Rouge, 1 at Bea Bleu, 3 at both.' in body), (5, True))
    ok('nothing plays until asked', both(p)[2:], [5, 5])
    ok('the judges’ scores from Judging practice, with the warning taken off the totals', (p.locator('#bcar-scores tbody tr').count(), p.locator('#bcar-scores tbody tr').nth(0).inner_text().split(), p.locator('#bcar-scores tbody tr').nth(2).inner_text().split(), 'Warning with a point off: round 2, Bea Bleu.' in body, 'Cards for Ana Rouge: 5. Cards for Bea Bleu: 0.' in body),
       (5, ['Judge', '1', '10–9', '10–9', '10–9', '30–26'], ['Judge', '3', '10–9', '9–10', '10–9', '29–27'], True, True))
    over = p.locator('.bcar-over'); bar = p.locator('.bcar-track').bounding_box(); press = lambda sec: (p.mouse.click(bar['x'] + bar['width'] * sec / 931.08, bar['y'] + bar['height'] / 2), p.wait_for_timeout(900))
    ok('during a round the animation shows', over.is_hidden())
    press(400); ok('in the break after round 1 its window shows that round, red beside blue, with the judges’ scores of the round', (over.is_visible(), over.locator('strong').inner_text(), over.locator('.bcar-over-row').count(), over.locator('.bcar-over-row').first.inner_text().split(), over.locator('.bcar-over-note').inner_text(), over.locator('.bcar-over-red').inner_text(), over.locator('.bcar-over-blue').inner_text()),
       (True, 'Round 1', 7, ['Punches', 'counted', '43', '26'], 'Judges this round: 10–9 · 10–9 · 10–9 · 10–9 · 10–9', 'Ana Rouge', 'Bea Bleu'))
    w = p.evaluate('Array.from(document.querySelectorAll(".bcar-over-row")[0].querySelectorAll("i")).map(e => e.getBoundingClientRect().width)'); ok('with bars to scale', (abs(w[1] / w[0] - 26 / 43) < 0.03, w[0] > 80), (True, True))
    shot(p, 'bout-break')
    press(640); ok('after round 2, round 2', (over.locator('strong').inner_text(), over.locator('.bcar-over-row').first.inner_text().split()[-2:], '9–10' in over.locator('.bcar-over-note').inner_text()), ('Round 2', ['51', '34'], True))
    press(900); ok('after the last round, the whole bout with the judges’ totals', (over.locator('strong').inner_text(), over.locator('.bcar-over-row').first.inner_text().split()[-2:], over.locator('.bcar-over-note').inner_text()), ('Whole bout', ['119', '73'], 'Judges’ totals: 30–26 · 30–26 · 29–27 · 30–26 · 30–26'))
    press(500); ok('and back in a round the animation shows again', over.is_hidden()); p.locator('.bcar-seek').focus(); p.keyboard.press('Home'); p.wait_for_timeout(900)

    p.locator('.bcar-play').click(); ok('Play starts both, in step', settle(p, ms=4000) and both(p)[2:] == [1, 1], True)
    ok('the button now says Pause and the page says in step', (p.inner_text('.bcar-play'), p.inner_text('.bcar-sync')), ('Pause', 'in step'))
    t0 = both(p)[0]; p.locator('.bcar-fwd').click(); ok('+5 s moves both', settle(p, ms=3500) and 7.5 < both(p)[0] - t0 < 10, True)
    t0 = both(p)[0]; p.locator('.bcar-back').click(); ok('−5 s moves both', settle(p, ms=3500) and -2.5 < both(p)[0] - t0 < 0, True)
    p.get_by_role('button', name='Round 2').click(); ok('a round’s button goes to its start', settle(p, ms=3500) and 429 < both(p)[0] < 435, True)
    ok('the page says which round', (p.inner_text('.bcar-where'), p.locator('.bcar-goto[aria-current]').inner_text()), ('Round 2', 'Round 2'))
    p.select_option('.bcar-rate', '0.5'); ok('half speed for both, still in step', settle(p, ms=4000) and p.evaluate('[TP["bcar-p1"].rate, TP["bcar-p2"].rate]') == [0.5, 0.5], True)
    p.select_option('.bcar-rate', '1'); p.wait_for_timeout(1500)
    box = p.locator('.bcar-track').bounding_box(); p.mouse.click(box['x'] + box['width'] * 0.5, box['y'] + box['height'] / 2)
    ok('a press on the bar goes there', settle(p, ms=3500) and abs(both(p)[0] - 931.08 / 2 - 3.5) < 6, True)
    p.locator('.bcar-seek').focus(); p.keyboard.press('ArrowRight'); p.wait_for_timeout(1500); t0 = both(p)[0]; p.keyboard.press('Home')
    ok('the bar works from the keyboard', settle(p, ms=3000) and both(p)[0] < 6 and t0 > 460, True)
    p.locator('.bcar-at').nth(1).click(); ok('pressing a step-in plays from three seconds before it', settle(p, ms=3500) and 513 < both(p)[0] < 521 and both(p)[2] == 1, True)
    p.locator('h1').click(); p.keyboard.press(' '); p.wait_for_timeout(2500)
    ok('the space bar pauses both on the same moment', (both(p)[2:], apart(p) <= 0.1, p.inner_text('.bcar-play')), ([2, 2], True, 'Play'))
    p.keyboard.press('ArrowRight'); p.wait_for_timeout(2500); ok('an arrow key steps both while paused', (apart(p) <= 0.1, both(p)[2:]), (True, [2, 2]))
    p.keyboard.press('k'); p.wait_for_timeout(3000); p.evaluate('TP["bcar-p1"].stall(6000)'); p.wait_for_timeout(4500)
    ok('an advert on the bout video: the animation waits', (both(p)[3], apart(p) <= 0.3), (2, True))
    p.wait_for_timeout(5500); ok('and carries on with it afterwards', (both(p)[2:], apart(p) <= 0.2), ([1, 1], True))
    p.evaluate('TP["bcar-p1"].pauseVideo()'); p.wait_for_timeout(2000); ok('pausing in the bout video itself stops the animation', both(p)[3], 2)
    p.evaluate('TP["bcar-p1"].playVideo()'); p.wait_for_timeout(2500); shot(p, 'bout-playing')
    ok('the animation’s player took no command that a person could have clicked', p.evaluate('getComputedStyle(document.querySelector(".bcar-shield")).position'), 'absolute')
    p.evaluate('TP["bcar-p2"].blocked()'); ok('a browser that won’t start the animation by itself: the page says to press play in it, and lets the press through', ('Press play in the ring map once' in p.inner_text('.bcar-msg'), p.locator('.bcar-shield').is_hidden()), (True, True))
    p.locator('.bcar-full').click(); p.wait_for_timeout(600); full = p.evaluate('[!!document.fullscreenElement, document.querySelector(".bcar-stage").classList.contains("bcar-isfull"), document.querySelector(".bcar-full").textContent]')
    if full[0]:
        fr = [p.locator(x + ' .bcar-frame').bounding_box() for x in ('.bcar-main', '.bcar-anim')]; bar = p.locator('.bcar-controls').bounding_box(); vp = p.viewport_size
        ok('full screen: both players side by side with the controls under them, all on the screen', (full[1:], abs(fr[0]['y'] - fr[1]['y']) < 2, fr[1]['x'] > fr[0]['x'] + fr[0]['width'] - 1, bar['y'] + bar['height'] <= vp['height'] + 1, bar['y'] > fr[0]['y'] + fr[0]['height']), ([True, 'Leave full screen'], True, True, True, True))
        shot(p, 'bout-full'); p.locator('.bcar-full').click(); p.wait_for_timeout(500); ok('and back', p.evaluate('!!document.fullscreenElement'), False)
    else: print('note: this browser gave no full screen, so that layout was not checked')
    p.evaluate('TP["bcar-p2"].fail(150)'); p.wait_for_timeout(1500)
    ok('when the animation can’t play, the bout video carries on alone and the page says so', ('can’t be played here (YouTube error 150)' in p.inner_text('.bcar-msg'), both(p)[2], p.locator('.bcar-stage.bcar-one').count()), (True, 1, 1))

    # a bout inside a day-long video, with an animation that starts at the bout
    p = open_as('ann'); p.goto('/athlete-review/%s/' % TAGD); p.wait_for_selector('.bcar-ready'); p.wait_for_timeout(1500)
    ok('a bout inside a day-long video opens at the bout, and the time shown is the bout’s own', (p.evaluate('TP["bcar-p1"].o.playerVars.start'), round(p.evaluate('TP["bcar-p1"].real()')), p.inner_text('.bcar-time'), p.locator('.bcar-band').count(), p.locator('#bcar-scores tbody tr').count()), (3590, 3590, '0:00 / 11:20', 3, 3))
    p.locator('.bcar-play').click(); p.wait_for_timeout(4500); v = both(p)
    ok('its animation, which starts at the bout, plays in step', (abs(v[0] - (v[1] + 3590)) <= 0.2, v[2:], 3593 < v[0] < 3597), (True, [1, 1], True))
    p.get_by_role('button', name='Round 2').click(); p.wait_for_timeout(3500); v = both(p); ok('and stays in step after a jump', (abs(v[0] - (v[1] + 3590)) <= 0.2, 3840 < v[0] < 3846), (True, True))
    p.locator('.bcar-seek').focus(); p.keyboard.press('Home'); p.wait_for_timeout(1500); p.locator('.bcar-back').click(); p.wait_for_timeout(2500); ok('the controls don’t leave the bout', 3589.5 < both(p)[0] < 3597, True)
    p.locator('.bcar-seek').focus(); p.keyboard.press('End'); p.wait_for_timeout(4000); ok('and the video stops where the bout’s part of it ends', (both(p)[2], 4268 < both(p)[0] < 4274), (2, True))

    p = open_as('ann', fail={'bcar-p1': 150}); p.goto('/athlete-review/%s/' % TAG); p.wait_for_selector('.bcar-msg:not([hidden])')
    ok('a bout video that may not be embedded: said, with the way to YouTube', ('doesn’t allow it to play on other websites' in p.inner_text('.bcar-msg'), p.locator('.bcar-msg a').get_attribute('href')), (True, 'https://www.youtube.com/watch?v=TESTvideo01'))
    p = open_as('ann', fail={'bcar-p2': 100}); p.goto('/athlete-review/%s/' % TAG); p.wait_for_selector('.bcar-ready'); p.locator('.bcar-play').click(); p.wait_for_timeout(1500)
    ok('an animation that fails from the start: the bout video still plays', (p.evaluate('TP["bcar-p1"].getPlayerState()'), 'plays alone' in p.inner_text('.bcar-msg')), (1, True))

    # the report comes through the website, for those who may see the bout
    r = p.request.get('/athlete-review/%s/?report=1' % TAG)
    ok('the PDF report', (r.status, r.headers.get('content-type'), r.body()[:4]), (200, 'application/pdf', b'%PDF'))
    ok('not for an account that isn’t listed', open_as('bob').request.get('/athlete-review/%s/?report=1' % TAG).status, 403)

    # a bout without an animation yet, and one whose animation is the older short form
    wp('global $wpdb; $wpdb->update(BCAR_Store::t(), ["status"=>"shown","animation_video"=>"","animation_by"=>""], ["tag"=>"%s"]);' % TAG2)
    p = open_as('ann'); p.goto('/athlete-review/%s/' % TAG2); p.wait_for_selector('.bcar-ready')
    ok('no animation yet: the bout video alone, and the page says why', (p.locator('#bcar-p2').count(), 'not on YouTube yet, so the bout video plays alone' in p.inner_text('.bcar-noanim'), 'paste its link' in p.inner_text('.bcar-noanim')), (0, True, False))
    ok('and no box for its link, for someone who doesn’t manage', p.locator('.bcar-addanim').count(), 0)
    p.locator('.bcar-play').click(); p.wait_for_timeout(1500); p.locator('.bcar-fwd').click(); p.wait_for_timeout(1500); ok('and the controls work on it', (p.evaluate('TP["bcar-p1"].getPlayerState()'), p.evaluate('TP["bcar-p1"].real()') > 5), (1, True))
    m = open_as('admin'); m.goto('/athlete-review/%s/' % TAG2); m.wait_for_selector('.bcar-ready'); shot(m, 'bout-add-animation')
    m.fill('#bcar-anim-link', 'not a link'); m.click('.bcar-addanim button'); m.wait_for_selector('.bcar-addanim .bcu-note:not([hidden])'); ok('a manager can paste the animation’s link on the bout’s page; a wrong one is refused', 'doesn’t look like a YouTube link' in m.inner_text('.bcar-addanim'))
    m.fill('#bcar-anim-link', 'https://youtu.be/PASTEDHERE1'); m.press('#bcar-anim-link', 'Enter'); m.wait_for_selector('#bcar-p2'); ok('the right one is kept and the page comes back with both players', (js('BCAR_Store::by_tag("%s", false)["animation_video"]' % TAG2), m.locator('.bcar-addanim').count()), ('PASTEDHERE1', 0))
    m.goto('/athlete-review/manage/'); m.wait_for_selector('#m-bouts'); ok('the bouts come first under Manage', m.locator('#bcar-manage section').first.get_attribute('id'), 'm-bouts')
    m.set_viewport_size({'width': 390, 'height': 844}); bx = m.locator('.m-anim').first.bounding_box(); sv = m.locator('.m-anim-save').first.bounding_box(); ok('on a phone the link’s box and its button are in sight', bx['x'] >= 0 and sv['x'] + sv['width'] <= 390, True); shot(m, 'manage-phone')
    wp('global $wpdb; $wpdb->update(BCAR_Store::t(), ["animation_video"=>"OLDSHORT001","animation_timeline"=>"rounds"], ["tag"=>"%s"]);' % TAG2)
    p.goto('/athlete-review/%s/' % TAG2); ok('the older short animation is not played beside the video', (p.locator('#bcar-p2').count(), 'older short form' in p.inner_text('.bcar-noanim')), (0, True))

    # ---- the ring map drawn live: a bout whose data holds the positions (here two boxers walking circles, a referee standing still)
    import math
    d4 = json.load(open(os.path.join(DATA, 'bouts', TAG, 'bout-data.json'))); TAGL = 'bout-LIVEvideo01'; W = lambda a, r: [round(1000 + r * math.cos(a + i / 20)) for i in range(1080)]
    move = {}
    for r in d4['timeline']:
        m = '1' * 600 + '0' * 480
        move[str(r['round'])] = {'t': [round(i * 1000 / 6) for i in range(1080)], 'zero_s': r['video_end_s'] + 0.6 if r['round'] == 1 else None, 'red': {'x': W(0, 400), 'y': W(-math.pi / 2, 400), 'm': m},
                                 'blue': {'x': W(math.pi, 200), 'y': W(math.pi / 2, 200), 'm': m}, 'ref': {'x': [300] * 1080, 'y': [None] * 5 + [1500] * 1075, 'm': '1' * 1080}}
    d4['movement'] = {'version': 1, 'ring_ft': 20, 'grid_ft': 2, 'accuracy_ft': 1, 'corners': {'NL': 'red', 'FR': 'blue'}, 'camera_side': 'main camera side', 'rounds': move}
    d4['distance']['punch_range'] = {w: {'longest_ft': 5.5, 'most_frequent_ft': 4.2, 'shortest_ft': 2.1} for w in ('red', 'blue')}
    # the wireframes: everyone standing still, red at 30%, blue at 60%, the referee at 80% of the picture's width, and a camera cut in the middle
    AB = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_'; c2 = lambda v: AB[int(v * 4000) >> 6] + AB[int(v * 4000) & 63]
    BODY = [(0, .3), (0, .29), (0, .29), (.01, .3), None, (-.03, .38), (.03, .38), (-.05, .45), (.05, .45), (-.06, .4), (.06, .4), (-.02, .55), (.02, .55), (-.03, .67), (.03, .67), (-.04, .8), (.04, .8)]
    stand = lambda x: ''.join('____' if q is None else c2(x + q[0]) + c2(q[1]) for q in BODY)
    d4['poses'] = {'version': 1, 'size': [1600, 900], 'rounds': {str(r['round']): {'t': [round(i * 1000 / 15) for i in range(2700)], 'cut': [1350], 'red': {'on': '1' * 2700, 'xy': stand(.3) * 2700}, 'blue': {'on': '1' * 2700, 'xy': stand(.6) * 2700},
                                                                             'ref': {'on': '1' * 1000 + '0' * 1700, 'xy': stand(.8) * 1000}} for r in d4['timeline']}}
    cr = lambda a, c: {'crossings': {'behind': a, 'between': 0}, 'hidden_times': c, 'hidden_s': c * .6, 'hidden_share': c / 100, 'seconds_measured': 90.0, 'to_red_ft': [7.1, 8.2, 9.3], 'to_blue_ft': [7.0, 9.4, 9.9]}
    mm = lambda a, pp: {'metres': a, 'per_minute': a / 3, 'per_punch': pp}
    first_s = d4['timeline'][0]['video_start_s']
    d4['measures'] = {'version': 1, 'movement': {'red': {'rounds': {'1': mm(58.2, .78), '2': mm(67.1, .83), '3': {'metres': None, 'per_minute': None, 'per_punch': None}}, 'bout': mm(190.0, 1.01)},
                                                 'blue': {'rounds': {k: mm(71.0, 1.4) for k in '123'}, 'bout': mm(213.0, 1.42)}, 'ref': {'rounds': {k: mm(109.0, None) for k in '123'}, 'bout': mm(327.0, None)}},
                      'referee': {'rounds': {'1': cr(1, 2), '2': cr(2, 2), '3': cr(4, 5)}, 'bout': cr(7, 9), 'crossings': [{'t': first_s + 30, 'kind': 'behind', 'round': 1, 'clock': 150.0}], 'hidden': [[first_s + 29.5, first_s + 31]]}}
    st = lambda n, w, a: {'est_count': n, 'est_toward': w, 'est_away': a, 'est_side': None if n is None else n - w - a, 'clear': n is not None}
    d4['measures'].update(video_fps=25.0, steps={'version': 1, 'red': {'rounds': {'1': st(251, 127, 73), '2': st(198, 52, 84), '3': st(None, None, None)}, 'bout': st(None, None, None)}, 'blue': {'rounds': {k: st(305, 92, 106) for k in '123'}, 'bout': st(915, 276, 318)}})
    def store(d):
        json.dump(d, open(os.path.join(repo, 'live.json'), 'w'))
        wp('echo BCAR_Store::put("%s", ["title"=>"Live bout","event"=>"Test","red"=>"Ana","blue"=>"Bea","source_video"=>"LIVEvideo01","animation_video"=>"ANIMATION01","data_sha"=>"l","analysed"=>"2026-12-02"], wp_json_encode(json_decode(file_get_contents("%s"), true)));' % (TAGL, os.path.join(repo, 'live.json')))
    store(d4); R1 = d4['timeline'][0]['video_start_s']
    p = open_as('ann'); p.goto('/athlete-review/%s/' % TAGL); p.wait_for_selector('.bcar-ready'); p.wait_for_selector('#bcar-map svg')
    ok('a bout with positions: one video and the map, even when an animation is on YouTube too', (p.locator('#bcar-p1').count(), p.locator('#bcar-p2').count(), p.locator('.bcar-noanim').count()), (1, 0, 0))
    mapt = lambda p: float(p.get_attribute('#bcar-map svg', 'data-t')); words = lambda p: p.evaluate('[].filter.call(document.querySelectorAll("#bcar-map text"), function(e){return e.getAttribute("visibility")!=="hidden"}).map(function(e){return e.textContent}).join("|")')
    dot = lambda p, c: p.evaluate('(function(c){var e=[].filter.call(document.querySelectorAll("#bcar-map circle"),function(e){return e.getAttribute("visibility")==="visible"&&(e.getAttribute("r")==="13"||e.getAttribute("r")==="12")&&(e.getAttribute("fill")===c||e.getAttribute("stroke")===c)})[0];return e&&[+e.getAttribute("cx"),+e.getAttribute("cy"),e.getAttribute("fill")]})(%s)' % json.dumps(c))
    def at(p, s): p.wait_for_selector('.bcar-ready'); p.evaluate('BCARReview.sync().seek(%f)' % s); p.wait_for_timeout(700)
    at(p, R1 + 20); i = 120 / 20; want = [60 + 31 * (10 + 4 * math.cos(i)), 50 + 31 * (10 + 4 * math.cos(i - math.pi / 2))]; got = dot(p, '#E03131')
    ok('each boxer stands where the positions say, at the time the video shows', got and (abs(got[0] - want[0]) < 1.5, abs(got[1] - want[1]) < 1.5, got[2]), (True, True, '#E03131'))
    w = words(p); n = len([1 for e in d4['punch_events'] if e['who'] == 'red' and e['t'] <= R1 + 20]); ok('the round, its clock fitted to the broadcast, the names and the counts', ('ROUND 1' in w, '2:40' in w or '2:39' in w, 'Distance between boxers' in w, '|%d|%d|' % (n, n) in w, '5.5 · 4.2 · 2.1' in w), (True,) * 5)
    zone = lambda p: p.evaluate('[].filter.call(document.querySelectorAll("#bcar-map .bcar-zone"), function(e){return e.getAttribute("visibility")==="visible"}).map(function(e){return [e.getAttribute("fill"), +e.getAttribute("transform").split("rotate(")[1].slice(0,-1), e.getAttribute("d").split("A").length]})')
    b2 = [60 + 31 * (10 + 2 * math.cos(i + math.pi)), 50 + 31 * (10 + 2 * math.cos(i + math.pi / 2))]; turn = math.degrees(math.atan2(b2[1] - want[1], b2[0] - want[0])); z = zone(p); off = lambda a, b: abs((a - b + 180) % 360 - 180)
    ok('the punch ranges are half circles, each boxer’s turned toward the other', (len(z), all(off(v[1], turn if v[0] == '#E03131' else turn + 180) < 3 and v[2] == 2 for v in z)), (6, True))
    gap = lambda q: ((300 - (q[0] - 60) / 31 * 100) ** 2 + (1500 - (q[1] - 50) / 31 * 100) ** 2) ** .5 / 100; sight = '#bcar-map .bcar-sight'
    say = [x for x in w.split('|') if x.startswith('to red')][0]; num = [float(x.split(' ft')[0].split(' ')[-1]) for x in say.split(' · ')]
    ok('the referee’s distance to each boxer, live', (abs(num[0] - gap(want)) < .15, abs(num[1] - gap(b2)) < .15, 'blocked' in say, p.get_attribute(sight, 'visibility')), (True, True, False, 'hidden'))
    at(p, R1 + 30); ok('while one boxer hides the other: said, with the line of sight', ('view blocked' in words(p), p.get_attribute(sight, 'visibility')), (True, 'visible')); shot(p, 'bout-live-blocked')
    at(p, R1 + 130); ok('with a place that is only estimated the distance is left open', 'to red – · to blue –' in words(p), True)
    t = lambda sel, n: p.locator(sel + ' tbody tr').nth(n).inner_text().split('\t'); ok('the distances travelled, and a round without one', (t('#bcar-movement', 0), t('#bcar-movement', 2)), (['Distance travelled', '58 m', '67 m', '–', '190 m'], ['Metres for each punch thrown', '0.8', '0.8', '–', '1.0']))
    ok('the steps, to the nearest ten, and the round where the feet were not clear enough', ([t('#bcar-movement', n) for n in (3, 4, 5)], t('#bcar-movement', 9), 'Where a dash stands' in p.locator('.bcar-steps-poor').inner_text()),
       ([['Steps (estimate)', '250', '200', '–', '–'], ['Steps toward the opponent', '130', '50', '–', '–'], ['Steps away from the opponent', '70', '80', '–', '–']], ['Steps (estimate)', '310', '310', '310', '920'], True))
    # one picture at a time (this video: 25 a second)
    at(p, R1 + 20); real = lambda: p.evaluate('TP["bcar-p1"].real()'); pic = lambda: math.floor(real() * 25 + .01); f0 = pic(); p.locator('.bcar-next').click(); p.wait_for_timeout(600); ok('one picture forward', pic() - f0, 1)
    ok('and the map goes along', abs(mapt(p) - real()) < .01, True)
    for _ in range(5): p.locator('.bcar-next').click()
    p.wait_for_timeout(600); ok('five quick presses are five pictures', pic() - f0, 6)
    for _ in range(7): p.locator('.bcar-prev').click(); p.wait_for_timeout(300)
    p.wait_for_timeout(600); ok('and back again, one by one', pic() - f0, -1)
    p.evaluate('document.activeElement.blur()'); p.keyboard.press('.'); p.keyboard.press('.'); p.keyboard.press(','); p.wait_for_timeout(600); ok('with the keys . and , too', pic() - f0, 0)
    p.locator('.bcar-play').click(); p.wait_for_timeout(900); p.locator('.bcar-next').click(); p.wait_for_timeout(700); a = real(); p.wait_for_timeout(400); ok('while it plays, a press stops it there', (real() == a, 20 < a - R1 < 23), (True, True))
    p.locator('.bcar-tag-on').click(); p.wait_for_timeout(500); p.evaluate('BCARReview.sync().pause()'); at(p, R1 + 20); p.evaluate('document.activeElement.blur()'); a = real(); p.keyboard.press('.'); p.wait_for_timeout(600); ok('while tagging, the key moves a fifth of a second, once', round(real() - a, 2), .2); p.locator('.bcar-tag-on').click(); p.wait_for_timeout(300)
    ok('what the referee could see', [t('.bcar-sightings', n) for n in (0, 1, 2, 4, 5)], [['Crossed the line through both boxers', '1', '2', '4', '7'], ['Times one boxer hid the other', '2', '2', '5', '9'], ['Share of the time', '2%', '2%', '5%', '9%'], ['Usual distance to the blue boxer'] + ['9.4 ft'] * 4, ['Distance travelled'] + ['109 m'] * 3 + ['327 m']])
    p.locator('.bcar-crossings .bcar-at').click(); p.wait_for_timeout(900); ok('a crossing can be played, from two seconds before it', 27.5 < p.evaluate('TP["bcar-p1"].real()') - R1 < 29.5, True); p.evaluate('TP["bcar-p1"].pauseVideo()')
    # the wireframe in place of the map, and back, while the video is anywhere
    asked = []; p.on('request', lambda r: '/poses' in r.url and asked.append(r.url)); wirebtn = p.locator('.bcar-view button[data-view=wire]'); mapbtn = p.locator('.bcar-view button[data-view=map]')
    ok('the wireframes are not fetched before they are asked for', (len(asked), p.evaluate('JSON.stringify(BCARReview.cfg).indexOf("\\"xy\\"")'), mapbtn.get_attribute('aria-pressed')), (0, -1, 'true'))
    at(p, R1 + 20); p.locator('.bcar-play').click(); p.wait_for_timeout(500); wirebtn.click(); p.wait_for_selector('.bcar-wire'); p.wait_for_timeout(700)
    ok('the wireframe takes the map’s place while the video plays on', (p.locator('.bcar-wire').is_visible(), p.locator('#bcar-map svg').first.is_visible(), wirebtn.get_attribute('aria-pressed'), p.evaluate('TP["bcar-p1"].getPlayerState()')), (True, False, 'true', 1))
    ok('and runs with the video', max(p.evaluate('Math.abs(TP["bcar-p1"].real() - document.querySelector(".bcar-wire").getAttribute("data-t"))') for _ in range(5)) <= .15, True); p.locator('.bcar-play').click(); at(p, R1 + 20)
    head = lambda who: p.evaluate('(function(w){var g=document.querySelector(".bcar-wire g[data-who="+w+"]"),c=g.lastChild;return g.getAttribute("visibility")==="visible"?[+c.getAttribute("cx"),+c.getAttribute("cy")]:null})(%s)' % json.dumps(who)); h = [head(x) for x in ('red', 'blue', 'ref')]
    ok('three people, as far apart as in the picture', h[0][0] < h[1][0] < h[2][0] and abs((h[1][0] - h[0][0]) / (h[2][0] - h[1][0]) - 1.5) < .02 and abs(h[0][1] - h[2][1]) < 1, True)
    box = p.evaluate('(function(){var b=document.querySelector(".bcar-wire g[data-who=red]").getBBox(),c=document.querySelector(".bcar-wire g[data-who=ref]").getBBox();return [b.x,b.y,c.x+c.width,b.y+b.height]})()'); ok('all of them inside the picture, under the heading', box[0] > 0 and box[1] > 84 and box[2] < 1280 and box[3] < 720, True)
    ok('with the round and the clock', ('ROUND 1' in words(p), p.locator('.bcar-wire text').nth(1).text_content() in ('2:40', '2:39')), (True, True)); shot(p, 'bout-wire')
    at(p, R1 + 100); ok('someone the camera didn’t show is left out', (bool(head('red')), head('ref')), (True, None))
    at(p, d4['timeline'][0]['video_end_s'] + 10); ok('the figures between the rounds still cover it', p.locator('.bcar-over').is_visible())
    at(p, R1 + 20); mapbtn.click(); p.wait_for_timeout(200); wirebtn.click(); mapbtn.click(); p.wait_for_timeout(300); ok('back to the map, fetched once in all', (p.locator('.bcar-wire').is_visible(), p.locator('#bcar-map svg').first.is_visible(), len(asked)), (False, True, 1))
    p.evaluate('document.querySelector(".bcar-wire").remove()')
    at(p, R1 + 130); ok('a place that was estimated is drawn hollow', dot(p, '#E03131')[2], 'none')
    at(p, R1 + 20); p.locator('.bcar-play').click(); p.wait_for_timeout(2500); gaps = []
    for _ in range(12): gaps.append(p.evaluate('Math.abs(TP["bcar-p1"].real() - document.querySelector("#bcar-map svg").getAttribute("data-t"))')); p.wait_for_timeout(130)
    ok('while it plays the map stays within 0.15 s of the video', max(gaps) <= 0.15 or gaps, True)
    steps = p.evaluate('new Promise(function(done){var a=[],s=document.querySelector("#bcar-map svg");(function f(){a.push(+s.getAttribute("data-t"));a.length<60?requestAnimationFrame(f):done(a)})()})'); ok('and runs forward smoothly', all(0 <= b - a < 0.2 for a, b in zip(steps, steps[1:])) and len(set(steps)) > 30, True)
    p.select_option('.bcar-rate', '0.25'); p.wait_for_timeout(800); a = mapt(p); p.wait_for_timeout(2000); ok('in slow motion too', 0.3 < mapt(p) - a < 0.8, True)
    p.evaluate('TP["bcar-p1"].stall(2500)'); p.evaluate('TP["bcar-p1"].pauseVideo()'); p.wait_for_timeout(900); a = mapt(p); p.wait_for_timeout(600); ok('paused, it stands still', mapt(p), a)
    bar = p.locator('.bcar-seek').bounding_box(); p.mouse.move(bar['x'] + bar['width'] * .3, bar['y'] + 8); p.mouse.down(); p.mouse.move(bar['x'] + bar['width'] * .5, bar['y'] + 8); p.wait_for_timeout(200); a = mapt(p); p.mouse.move(bar['x'] + bar['width'] * .6, bar['y'] + 8); p.wait_for_timeout(200); ok('while the bar is dragged the map shows the moment under the finger', mapt(p) > a + 20, True); p.mouse.up(); p.wait_for_timeout(500)
    at(p, d4['timeline'][0]['video_end_s'] + 10); ok('between the rounds the round’s figures cover it', p.locator('.bcar-over').is_visible()); at(p, R1 + 20); ok('and back in the round the map shows', p.locator('.bcar-over').is_hidden()); shot(p, 'bout-live')
    p.click('.bcar-full'); p.wait_for_timeout(700); a, c = p.locator('#bcar-map svg').bounding_box(), p.locator('.bcar-main .bcar-frame').bounding_box(); ok('in full screen the map is beside the video', a['width'] > 500 and a['x'] >= c['x'] + c['width'] - 1, True); shot(p, 'bout-live-full')
    p = open_as('ann', size=(390, 844)); p.goto('/athlete-review/%s/' % TAGL); p.wait_for_selector('#bcar-map svg'); at(p, R1 + 20); a, c = p.locator('.bcar-main .bcar-frame').bounding_box(), p.locator('#bcar-map svg').bounding_box()
    ok('on a phone it is under the video', (c['y'] > a['y'] + a['height'] - 1, abs(c['width'] / c['height'] - 16 / 9) < .03, p.evaluate('document.scrollingElement.scrollWidth <= window.innerWidth')), (True, True, True)); shot(p, 'bout-live-phone')
    p = open_as('ann', lang='fr'); p.goto('/athlete-review/%s/' % TAGL); p.wait_for_selector('#bcar-map svg'); at(p, R1 + 20); w = words(p); ok('the map in French', all(x in w for x in ['COIN ROUGE', 'COUPS COMPTÉS', 'Arbitre', '5,5 · 4,2 · 2,1', 'vidéo source', 'côté de la caméra principale', 'ring de 20 pi']) and ' ft' not in w, True); shot(p, 'bout-live-fr')
    txt = p.locator('main').inner_text(); ok('the new figures in French', all(x in txt for x in ['Distance parcourue', 'Passages par la ligne', 'Mètres par coup lancé', '0,8', 'Silhouettes filaires', 'Pas vers l’adversaire', '+1 image', 'Un tiret à la place des pas']) and 'au rouge' in w, True); p.locator('.bcar-view button[data-view=wire]').click(); p.wait_for_selector('.bcar-wire'); p.wait_for_timeout(300); ok('the wireframe’s words too', 'au rouge' in p.locator('.bcar-wire').text_content(), True); shot(p, 'bout-wire-fr')
    wide = p.evaluate('[].filter.call(document.querySelectorAll("#bcar-map text"),function(e){var b=e.getBBox();return e.getAttribute("visibility")!=="hidden"&&(b.x<0||b.x+b.width>1280)}).map(function(e){return e.textContent})'); ok('no line of it runs off the map', wide, [])
    wp('BCAR_Store::save_settings(["referees"=>"bob@example.org"]);'); p = open_as('bob'); p.goto('/athlete-review/%s/' % TAGL); p.wait_for_selector('#bcar-map svg'); at(p, R1 + 20); w = words(p); cfg = p.evaluate('BCARReview.cfg.map')
    ok('someone who only tags the referee sees where the three stand, and no figures of the boxers', (bool(dot(p, '#338AED')), 'PUNCHES' in w, 'Distance' in w, 'Punch range' in w, cfg['stats'], cfg['zones'], any('dist' in r or 'clear' in r for r in cfg['rounds'])), (True, False, False, False, False, None, False))
    got = js('(function(){wp_set_current_user(get_user_by("login","bob")->ID); return rest_do_request(new WP_REST_Request("GET","/bcar/v1/bouts/%s"))->get_data()["data"];})()' % TAGL)
    ok('nor how far they moved, on the page or from the server; the referee’s figures are there', (p.locator('#bcar-movement').count(), p.locator('.bcar-sightings tbody tr').count(), list(got['measures']['movement']), 'steps' in got['measures'], 'poses' in got), (0, 7, ['ref'], False, False))
    p.locator('.bcar-view button[data-view=wire]').click(); p.wait_for_selector('.bcar-wire'); p.wait_for_timeout(300); ok('the wireframe is for them too, without a count of punches', p.locator('.bcar-wire text').count(), 4)
    ok('signed out, nobody gets the wireframes', (rest(None, 'GET', '/bouts/%s/poses' % TAGL), rest('ann', 'GET', '/bouts/%s/poses' % TAGL), rest('ann', 'GET', '/bouts/%s/poses' % TAG)), (401, 200, 404)); wp('BCAR_Store::save_settings(["referees"=>""]);')
    m = open_as('admin'); m.goto('/athlete-review/manage/'); m.wait_for_selector('#m-bouts'); row = m.locator('tr[data-tag="%s"]' % TAGL); ok('under Manage it asks for no animation link', ('Not needed' in row.inner_text(), row.locator('.m-anim').count()), (True, 0))
    d4['movement']['rounds']['1']['red']['x'].pop(); d4['movement']['rounds']['2']['t'] = 'x'; [r['red'].update(xy='short') for r in d4['poses']['rounds'].values()]; d4['measures']['referee']['hidden'] = 'x'; d4['measures'].update(video_fps='x', steps={w: {'rounds': {k: st(None, None, None) for k in '123'}, 'bout': st(None, None, None)} for w in ('red', 'blue')}); store(d4); p = open_as('ann'); p.goto('/athlete-review/%s/' % TAGL); p.wait_for_selector('#bcar-map svg'); at(p, R1 + 20)
    ok('a video too poor for the steps: said, without rows of dashes', (p.locator('#bcar-movement tbody tr').count(), 'does not show the feet clearly enough' in p.locator('.bcar-steps-poor').inner_text(), p.evaluate('BCARReview.cfg.fps')), (6, True, 30))
    ok('positions that don’t add up are left out, the rest is drawn', (dot(p, '#E03131'), bool(dot(p, '#338AED')), [r['round'] for r in p.evaluate('BCARReview.cfg.map.rounds')]), (None, True, [1, 3]))
    p.locator('.bcar-view button[data-view=wire]').click(); p.wait_for_selector('.bcar-wire'); p.wait_for_timeout(300); ok('nor is a wireframe that doesn’t add up drawn', p.evaluate('["red","blue"].map(function(w){return document.querySelector(".bcar-wire g[data-who="+w+"]").getAttribute("visibility")})'), ['hidden', 'visible'])
    wp('$GLOBALS["wpdb"]->delete(BCAR_Store::t(), ["tag"=>"%s"]);' % TAGL)

    # ---- French
    p = open_as('ann', lang='fr'); p.goto('/athlete-review/%s/' % TAG); p.wait_for_selector('.bcar-ready'); body = p.locator('main').inner_text()
    ok('the review in French', all(x in body for x in ['Revue des athlètes', 'Lecture', 'Vidéo du combat', 'Plan du ring', 'Coups comptés', '4,7 pi (4,0–5,2)', 'L’arbitre est intervenu 5 fois', 'Plein écran', 'Résultat : Ana Rouge, victoire aux points 5:0', 'Notes des juges', 'Avertissement avec un point en moins : round 2, Bea Bleu.']), True)
    p.locator('.bcar-play').click(); p.wait_for_timeout(2500); ok('and its moving words', (p.inner_text('.bcar-play'), p.inner_text('.bcar-sync'), p.inner_text('.bcar-where')), ('Pause', 'synchronisé', 'Avant le combat'))
    shot(p, 'bout-fr')
    p = open_as('admin', lang='fr'); p.goto('/athlete-review/manage/'); p.wait_for_selector('#m-repo'); ok('the manage page in French', all(x in p.locator('main').inner_text() for x in ['Gérer la Revue des athlètes', 'Jeton GitHub', 'Qui peut voir les revues', 'Importer maintenant', 'Demander une analyse', 'Analysé : l’ouvrir']), True)
    p.goto('/athlete-review/'); ok('the list in French', 'Chaque vidéo de combat se lit à côté de son plan du ring' in p.locator('main').inner_text())
    ok('no word of the interface is missing in French', warns, [])

    # ---- a phone
    p = open_as('ann', size=(390, 844)); p.goto('/athlete-review/%s/' % TAG); p.wait_for_selector('.bcar-ready')
    a, c = p.locator('.bcar-main .bcar-frame').bounding_box(), p.locator('.bcar-anim .bcar-frame').bounding_box()
    ok('on a phone the two players stack and nothing spills sideways', (c['y'] > a['y'] + a['height'] - 1, p.evaluate('document.scrollingElement.scrollWidth <= window.innerWidth')), (True, True))
    p.locator('.bcar-play').click(); ok('and play in step', settle(p, ms=3500) and both(p)[2:] == [1, 1], True); shot(p, 'bout-phone')
    p.goto('/athlete-review/'); ok('the list fits a phone', p.evaluate('document.scrollingElement.scrollWidth <= window.innerWidth')); shot(p, 'list-phone')

    # ---- in a page of the website
    p = open_as('ann'); p.goto('/ar-test/'); ok('the shortcode shows the list in a page', p.locator('#athlete-review .bcar-card').count(), 3)
    p.locator('#athlete-review .bcar-card').first.click(); p.wait_for_selector('.bcar-ready'); ok('and a bout inside that page', ('ar=' + TAG in p.url, p.locator('#bcar-p1').count()), (True, 1))
    p.locator('.bcar-play').click(); ok('where the two players play in step too', settle(p, ms=3500) and both(p)[2:] == [1, 1], True)
    p.goto('/ar-one/'); p.wait_for_selector('.bcar-ready'); ok('one bout fixed by the shortcode, in the language it names', 'Revue des athlètes' in p.locator('#athlete-review').inner_text())
    p = open_as('bob'); p.goto('/ar-test/'); ok('the shortcode shows nothing to an account that isn’t listed', (p.locator('#athlete-review .bcar-card').count(), 'Ask Boxing Canada to add you' in p.locator('#athlete-review').inner_text()), (0, True))

    # ---- the size of the ring: asked until someone confirms it, and every distance follows
    one = lambda path: js('(function(){$d=BCAR_Store::by_tag("%s")["data"];foreach(explode("|","%s") as $k){$d=$d[$k]??null;}return $d;})()' % (TAGL, path)); near = lambda a, b, e=0.011: a is not None and abs(a - b) <= e
    d4['distance']['series'] = {str(r['round']): {'t': [round(r['video_start_s'] + i / 6, 3) for i in range(1080)], 'd': [3.04 + .5 * (i % 7) for i in range(1080)], 'basis': ['ring'] * 1080} for r in d4['timeline']}
    d4['clear_view'] = {str(r['round']): {w: [[r['video_start_s'], r['video_end_s']]] for w in ('red', 'blue')} for r in d4['timeline']}
    for w in ('red', 'blue'): d4['distance']['punch_rate'][w]['seconds_by_band'] = [0, 0, 0, 1, 1, 1, 1, 0, 0]   # not what the moments add up to, so counting again shows
    store(d4); mid0 = one('distance|time|bout|percentiles_ft|2'); x0 = one('movement|rounds|1|red|x|7'); kept = lambda: [one(k) for k in ('measures|referee|bout|crossings|behind', 'measures|steps', 'punches', 'timeline', 'poses|size')]; same0 = kept()
    p = open_as('ann'); p.goto('/athlete-review/%s/' % TAGL); p.wait_for_selector('.bcar-ready'); ok('someone who only looks sees that the ring is assumed, and no question', ('Ring: 20 ft × 20 ft assumed' in p.inner_text('.bcar-ring-line'), p.locator('.bcar-ringsize').count()), (True, 0))
    got = p.evaluate('(async function(){var c=JSON.parse(document.getElementById("bcar-config").textContent);var r=await fetch(c.tags.rest.replace(/\\/tags$/,""),{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-WP-Nonce":c.tags.nonce},body:JSON.stringify({ring_ft:18})});return [r.status,c.save]})()'); ok('and can’t set it', got, [403, None])
    p = open_as('admin'); p.goto('/athlete-review/%s/' % TAGL); p.wait_for_selector('.bcar-ready'); ok('a manager is asked, with the assumed size filled in', ('How big was the ring?' in p.inner_text('.bcar-ring-ask'), p.input_value('#bcar-ring-ft')), (True, '20')); shot(p, 'ring-ask')
    p.fill('#bcar-ring-ft', '180'); p.click('.bcar-ringsize button'); p.wait_for_selector('.bcar-ringsize .bcu-note:not([hidden])'); ok('a size no ring has is refused', 'from 12 to 26' in p.inner_text('.bcar-ringsize'))
    p.fill('#bcar-ring-ft', '18'); p.click('.bcar-ringsize button'); p.wait_for_selector('details.bcar-ring-line'); p.wait_for_selector('.bcar-ready'); ok('the right one is kept, and the question goes', ('18 ft × 18 ft, confirmed' in p.inner_text('.bcar-ring-line'), p.locator('.bcar-ring-ask').count()), (True, 0))
    ok('the map is drawn for it', '18 ft × 18 ft ring' in words(p)); shot(p, 'ring-confirmed')
    ok('the distances, places and metres follow', (near(one('distance|time|bout|percentiles_ft|2'), mid0 * .9), near(one('movement|rounds|1|red|x|7'), x0 * .9, .51), near(one('measures|movement|red|bout|metres'), 190 * .9, .06), near(one('measures|referee|bout|to_red_ft|1'), 8.2 * .9), one('measures|movement|red|bout|per_punch')), (True, True, True, True, .91))
    sec = sum(min(r['video_end_s'] - r['video_start_s'], 1e9) for r in d4['timeline']); rate1 = one('distance|punch_rate|red|seconds_by_band'); share = [0] * 9
    for i in range(7): share[int((3.04 + .5 * i) * .9)] += 1 / 7
    ok('the table by distance is counted again from the distance at each moment', all(near(v / sum(rate1), share[i], .01) for i, v in enumerate(rate1)) and sum(rate1) > .9 * sec)
    ok('what doesn’t depend on it stays', kept(), same0)
    store(d4); ok('a new import keeps the size', (js('BCAR_Store::by_tag("%s", false)["ring"]' % TAGL)), {'ft': 18, 'used': 20, 'sure': True})
    wp('global $wpdb; $wpdb->update(BCAR_Store::t(), ["event"=>"Test"], ["tag"=>"%s"]);' % TAG2)
    p.goto('/athlete-review/%s/' % TAG2); p.wait_for_selector('.bcar-ringsize'); ok('another bout of the event is offered the size confirmed there', (p.input_value('#bcar-ring-ft'), 'confirmed at 18 ft' in p.inner_text('.bcar-ring-ask')), ('18', True))
    p.goto('/athlete-review/manage/'); row = 'tr[data-tag="%s"]' % TAG2; p.wait_for_selector(row); ok('under Manage it waits beside the bout', ('Ring not confirmed: 20 ft assumed' in p.inner_text(row), p.input_value(row + ' .m-ring')), (True, '18')); shot(p, 'ring-manage')
    p.fill(row + ' .m-ring', '19,5'); p.click(row + ' .m-ring-save'); p.wait_for_selector('#m-note.bcu-note-ok'); ok('and can be confirmed there, also with a comma', (js('BCAR_Store::by_tag("%s", false)["ring"]["ft"]' % TAG2), 'Ring size confirmed' in p.inner_text(row)), (19.5, True))
    d5 = dict(d4, ring_ft=18, ring_ft_source='confirmed'); d5['movement'] = dict(d4['movement'], ring_ft=18); wp('global $wpdb; $wpdb->update(BCAR_Store::t(), ["ring_ft"=>""], ["tag"=>"%s"]);' % TAGL); store(d5)
    ok('a size confirmed in the analysis is not asked again, and nothing is changed twice', (js('BCAR_Store::by_tag("%s", false)["ring"]' % TAGL), one('distance|time|bout|percentiles_ft|2')), ({'ft': 18, 'used': 18, 'sure': True}, mid0)); ok('the list of bouts says the same', js('array_values(array_filter(BCAR_Store::all(true), function($b){return $b["tag"]==="%s";}))[0]["ring"]' % TAGL), {'ft': 18, 'used': 18, 'sure': True})
    store(d4); p = open_as('admin', 'fr', (390, 844)); p.goto('/athlete-review/%s/' % TAGL); p.wait_for_selector('.bcar-ringsize'); ok('in French on a phone, without sliding sideways', ('Quelle était la taille du ring' in p.inner_text('.bcar-ring-ask'), p.evaluate('document.documentElement.scrollWidth<=innerWidth')), (True, True)); shot(p, 'ring-ask-fr-phone')
    p.goto('/athlete-review/manage/'); p.wait_for_selector('.m-ring'); ok('nor under Manage', p.evaluate('document.documentElement.scrollWidth<=innerWidth')); shot(p, 'ring-manage-fr-phone')
    js('$GLOBALS["wpdb"]->delete(BCAR_Store::t(), ["tag"=>"%s"])' % TAGL); p = open_as('bob')

    # ---- everyone with an account, when the settings say so
    wp('BCAR_Store::save_settings(["open_to"=>"signed_in"]);'); ok('"everyone with an account" lets the unlisted account in', p.goto('/athlete-review/').status, 200)
    ok('but still not into managing', p.goto('/athlete-review/manage/').status, 403); wp('BCAR_Store::save_settings(["open_to"=>"listed"]);')

    # ---- updates, removing the token, deleting the plugin
    wp('delete_site_transient("bcar_release"); delete_site_transient("update_plugins"); wp_update_plugins();')
    ok('a newer release on GitHub shows as an update', js('get_site_transient("update_plugins")->response["boxing-canada-athlete-review/boxing-canada-athlete-review.php"]->new_version ?? null'), '9.9.9')
    p = open_as('admin'); p.goto('/athlete-review/manage/'); p.wait_for_selector('#m-clear'); p.on('dialog', lambda d: d.accept()); p.click('#m-clear'); p.wait_for_selector('#m-note.bcu-note-ok')
    ok('removing the token stops the hourly import and keeps the bouts', (js('BCAR_Store::settings()["token"]'), js('wp_next_scheduled("bcar_import")'), len(js('BCAR_Store::all(true)'))), ('', False, 3))
    wp('BCAR_Store::save_settings(["token"=>"%s"]); define("WP_UNINSTALL_PLUGIN", true); include BCAR_DIR . "uninstall.php";' % TOKEN)
    ok('deleting the plugin removes the token and keeps the bouts', (js('get_option("bcar_settings")'), int(js('$GLOBALS["wpdb"]->get_var("SELECT COUNT(*) FROM ".BCAR_Store::t())')), js('get_option("bcar_queue")')), (False, 3, False))
    ok('no script error on any page', errors, [])
    b.close()
finally:
    if os.path.exists(MUF): os.remove(MUF)
    wp('delete_option("bcar_test_github"); delete_option("bcar_test_seen"); delete_option("bcar_test_issue"); $GLOBALS["wpdb"]->query("DROP TABLE IF EXISTS {$GLOBALS[\'wpdb\']->prefix}btm_training_videos"); BCAR_Store::install();')
    shutil.rmtree(repo, ignore_errors=True)

print('\n%d FAILED: %s' % (len(fails), '; '.join(fails)) if fails else '\nAll checks passed')
sys.exit(1 if fails else 0)
