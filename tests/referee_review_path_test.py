"""The way into Referee review (the Athlete Review plugin) from the portal's Officials Programs: only for the people on
that plugin's "Who tags the referee" list, and it opens the referee's part only, whoever goes there.
python3 tests/referee_review_path_test.py   (CHROME=/usr/bin/google-chrome uses that browser; SHOTS=folder keeps pictures)"""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import all_sections, open_section, phone_open
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = os.environ.get('SITE') or 'http://localhost:8080'; SHOTS = os.environ.get('SHOTS')
DATA = os.path.join(HERE, 'athlete_review_data/bouts/bout-TESTvideo01/bout-data.json')
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
fails = []; errs = []
def check(what, got, want=True):
    print(('PASS ' if got == want else 'FAIL ') + what + ('' if got == want else f' - got {got!r}, want {want!r}'))
    if got != want: fails.append(what)
def grid(**show):   # Officials Programs is off for everyone but administrators until it's ticked
    php('$v = BCP_REST::hidden_tabs(); foreach (json_decode(\'%s\', true) as $r => $on) { $v[$r] = array_values(array_diff($v[$r], array("OFFPROG"))); if (!$on) $v[$r][] = "OFFPROG"; } $v["opt_in"] = BCP_REST::OPT_IN_ROUND; update_option("bcp_tab_access", $v);' % json.dumps(show))
php('''global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%bcp_login_%'"); delete_option("bcp_tab_access"); delete_option("bcp_hidden_tabs");
activate_plugin("boxing-canada-athlete-review/boxing-canada-athlete-review.php");
BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();''')
php('''BCAR_Store::install(); $GLOBALS["wpdb"]->query("DELETE FROM ".BCAR_Store::t());
BCAR_Store::save_settings(["viewers"=>"sarah.lin@example.ca marc.belanger@example.ca","referees"=>"grace.okafor@example.ca marc.belanger@example.ca claire.vance@example.ca"]);
BCAR_Store::put("bout-TESTvideo01", ["title"=>"Ana Rouge v Bea Bleu","red"=>"Ana Rouge","blue"=>"Bea Bleu","source_video"=>"TESTvideo01","analysed"=>"2026-12-31"], file_get_contents("%s"));''' % DATA)
try:
  with sync_playwright() as pw:
    b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None, args=['--no-sandbox'])
    def portal(login, size=(1366, 850), lang='en'):
        ctx = b.new_context(viewport={'width': size[0], 'height': size[1]}, is_mobile=size[0] < 500, has_touch=size[0] < 500)
        ctx.add_cookies([{'name': 'btm_lang', 'value': lang, 'url': BASE}]); ctx.route('**/iframe_api', lambda r: r.abort()); ctx.route('**/fonts.g*/**', lambda r: r.abort())
        r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': login + '@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}); assert r.ok, r.text()
        p = ctx.new_page(); p.set_default_timeout(15000); p.on('pageerror', lambda e: errs.append(str(e)))
        p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', state='attached'); p.wait_for_timeout(900); return p
    shot = lambda p, n: SHOTS and (os.makedirs(SHOTS, exist_ok=True), p.screenshot(path=os.path.join(SHOTS, n + '.png'), full_page=True))
    subs = lambda p: [x.strip() for x in p.locator('main [role=tablist] button').all_inner_texts()]
    link = lambda p: p.get_by_role('link', name='Open Referee review')

    p = portal('grace.okafor'); check('an official on the list gets Officials Programs though her type of access doesn’t have it', 'Officials Programs' in all_sections(p))
    open_section(p, 'Officials Programs'); p.wait_for_timeout(400)
    check('with Referee review and nothing else of the section', (link(p).count(), 'Officials pathway' in p.inner_text('main')), (1, False)); shot(p, 'path-official')
    link(p).click(); p.wait_for_selector('.bcar-card')
    check('it opens Referee review, with the bouts', (p.inner_text('.bcar h1'), p.title(), p.locator('.bcar-card').count(), 'for=referee' in p.url), ('Referee review', 'Referee review', 1, True))

    grid(official=True)
    p = portal('grace.okafor'); open_section(p, 'Officials Programs'); p.wait_for_timeout(400)
    check('given the whole section, Referee review is one more part of it', ('Officials pathway' in subs(p), subs(p)[-1:]), (True, ['Referee review']))
    p.locator('main [role=tablist] button', has_text='Referee review').click(); check('and its button is there', link(p).is_visible()); shot(p, 'path-official-all')
    php('BCAR_Store::save_settings(["referees"=>"marc.belanger@example.ca claire.vance@example.ca"]);')
    p = portal('grace.okafor'); open_section(p, 'Officials Programs'); p.wait_for_timeout(400)
    check('taken off the list, it is gone and the section stays', ('Officials pathway' in p.inner_text('main'), link(p).count(), 'Referee review' in p.content().split('<script')[0]), (True, 0, False))
    check('and the address by itself gives her nothing', p.goto(BASE + '/athlete-review/?for=referee').status, 403)
    grid(official=False)
    p = portal('grace.okafor'); check('without either, no Officials Programs at all', 'Officials Programs' in all_sections(p), False)

    p = portal('sarah.lin'); check('someone only on the athletes’ list has no way in', ('Officials Programs' in all_sections(p), p.evaluate('BCP_WP.refereeReview')), (False, None))
    p.goto(BASE + '/athlete-review/bout-TESTvideo01/?for=referee'); check('and the address gives them the athletes’ page, without the referee’s tools', (p.locator('.bcar-tag-on').count(), p.locator('.bcar-ref-on').count()), (1, 0))

    p = portal('marc.belanger'); open_section(p, 'Officials Programs'); link(p).click(); p.locator('.bcar-card').click(); p.wait_for_selector('.bcar-stage')
    check('someone on both lists gets the referee’s part only, coming from here', (p.locator('.bcar-ref-on').count(), p.locator('.bcar-tag-on').count(), p.locator('#bcar-punches').count(), p.evaluate('JSON.parse(document.getElementById("bcar-config").textContent).ref.open'), p.inner_text('.bcu-crumbs a')), (1, 0, 0, True, 'Referee review'))
    p.locator('.bcu-crumbs a').click(); p.wait_for_selector('.bcar-card'); check('going back stays in Referee review', p.inner_text('.bcar h1'), 'Referee review')
    p.locator('.bcu-lang a', has_text='FR').click(); p.wait_for_selector('.bcar-card'); check('and so does changing the language', p.inner_text('.bcar h1'), 'Revue de l’arbitrage')
    p.goto(BASE + '/athlete-review/?lang=en'); check('Athlete review itself is as it was', p.inner_text('.bcar h1'), 'Athlete review')

    for who in ('claire.vance', 'philippe.stlaurent'):   # a PTSO Administrator on the list, and an NSO Administrator (who manages it)
        p = portal(who); open_section(p, 'Officials Programs'); p.wait_for_timeout(500)
        t = subs(p); p.locator('main [role=tablist] button', has_text='Referee review').click(); check(who + ': it is one of the parts of Officials Programs, not the first', (t.index('Referee review') > 0, link(p).is_visible()), (True, True))

    p = portal('grace.okafor'); php('BCAR_Store::save_settings(["referees"=>"grace.okafor@example.ca"]);')
    p = portal('grace.okafor', lang='fr'); open_section(p, 'Programmes des officiels'); p.wait_for_timeout(400); body = p.inner_text('main')
    check('in French', [x for x in ('Revue de l’arbitrage', 'Ouvrir la Revue de l’arbitrage', 'Ouverte aux personnes choisies') if x not in body], [])
    p = portal('grace.okafor', size=(390, 844)); phone_open(p, 'Officials Programs'); check('on a phone', (link(p).is_visible(), p.evaluate('document.scrollingElement.scrollWidth <= innerWidth')), (True, True)); shot(p, 'path-phone')
    p = portal('claire.vance'); check('the other PTSO sections are untouched when she is off the list', p.evaluate('BCP_WP.refereeReview'), None)
    check('no script error', errs, [])
    b.close()
finally:
    php('delete_option("bcp_tab_access"); $GLOBALS["wpdb"]->query("DELETE FROM ".BCAR_Store::t()); delete_option("bcar_settings"); BCAR_Store::install();')
print(f'\n{len(fails)} FAILED' if fails else '\nAll checks passed'); sys.exit(1 if fails else 0)
