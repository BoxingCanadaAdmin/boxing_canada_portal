"""The Hall of Fame (hall-of-fame/boxing-canada-hall-of-fame) as a section of the portal: in the menu by the access grid, not in the
site header, moving around and managing it inside the portal. python3 tests/hof_portal_test.py (CHROME=... for another browser)"""
import json, os, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import all_sections, open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c):
    r = subprocess.run(['php', WPCLI, c], capture_output=True, text=True)
    if r.returncode: sys.exit(r.stdout[-1500:] + r.stderr[-1500:])
    return r.stdout
RESET = 'global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); delete_option("bcp_tab_access"); update_option("bcp_hidden_tabs", array(), false); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
php('activate_plugin("boxing-canada-hall-of-fame/boxing-canada-hall-of-fame.php");'); php(RESET)
php('if(!BCHOF_Store::by_slug("test-boxer")) BCHOF_Store::add(array("first"=>"Test","last"=>"Boxer","year"=>"2001","cats"=>array("athlete"),"bio"=>"First line.","bio_fr"=>"Première ligne."),"test","shown"); if(!BCHOF_Store::by_slug("lennox-lewis")) BCHOF_Store::add(array("first"=>"Lennox","last"=>"Lewis","year"=>"1989","cats"=>array("athlete")),"test","shown"); BCHOF_Store::save_settings(array("embed"=>false)+BCHOF_Store::settings());')
C, A = 'National champions', 'Awards'
COACH, NSO, H, fails, errs = 'marc.belanger@example.ca', 'philippe.stlaurent@example.ca', 'Hall of Fame', [], []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
try:
    h = json.loads(php('echo wp_json_encode(BCP_REST::hidden_tabs());'))
    check(all('HOF' not in x for x in h.values() if x is not h['coachevaluator'] and x is not h['clubauditor']), 'every type of access has it at first')
    php('$h=BCP_REST::hidden_tabs(); $h["boxer"][]="EVENTS"; BCP_REST::save_tab_access($h); $v=get_option("bcp_tab_access"); update_option("bcp_tab_access",$v);')
    with sync_playwright() as pw:
        b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None, args=['--no-sandbox'])
        def portal(who, q='', size=(1400, 900), lang='en'):
            ctx = b.new_context(viewport={'width': size[0], 'height': size[1]})
            ctx.add_cookies([{'name': 'btm_lang', 'value': lang, 'url': BASE}])
            assert ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}).ok
            p = ctx.new_page(); p.on('pageerror', lambda e: errs.append(str(e)))
            p.goto(BASE + '/portal/' + q); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000, state='attached'); p.wait_for_timeout(700); return ctx, p
        frame = lambda p: next((f for f in p.frames if 'hall-of-fame' in f.url), None)
        ctx, p = portal(COACH)
        check(H in all_sections(p), 'a coach has the section')
        check(H not in p.evaluate('BCP_WP.apps.map(a => a.label)'), 'the site header doesn’t have it')
        p.get_by_role('button', name=H).first.click(); p.wait_for_timeout(1500); f = frame(p)
        check(f.locator('.bchof-card').count() > 0 and f.locator('.bcu-appbar').count() == 0, 'the list opens in the portal, without a second header, even when other websites may not show it')
        check(f.locator('.bchof-staff, .bchof-lang, .bchof-from').count() == 0, 'without staff buttons or a second language switch')
        f.locator('.bchof-card', has_text='Boxer').last.click(); p.wait_for_timeout(1200); f = frame(p)
        check('/portal/' in p.url and f.locator('.bchof-profile').count() == 1, 'a profile opens in the same place')
        f.locator('.bchof-ask a').click(); p.wait_for_timeout(1000); check('/portal/' in p.url and frame(p).locator('.bchof-form').count() == 1, 'and so does the suggestion form')
        ctx.close()
        ctx, p = portal(COACH, size=(390, 844), lang='fr'); check('Panthéon' in p.evaluate('BCP_WP.links.map(l => l.labelFr)'), 'Panthéon in French')
        check('Champions nationaux' in p.evaluate('BCP_WP.links.map(l => l.labelFr)'), 'Champions nationaux in French'); p.goto(p.evaluate('BCP_WP.links.find(x => x.key === "national-champions").url')); p.wait_for_selector('.bchof-champs')
        check(p.evaluate('document.documentElement.scrollWidth <= innerWidth'), 'the champions fit a phone')
        p.select_option('[name=year]', '1988'); p.locator('.bchof-champs li:visible a', has_text='Lennox Lewis').click(); p.wait_for_selector('.bchof-profile'); p.locator('.bchof-back a', has_text='Champions nationaux').click(); p.wait_for_selector('.bchof-champs:visible')
        check(p.locator('.bchof-champs h2:visible').inner_text() == '1988', 'a champion’s profile leads back to the same year')
        p.locator('.bchof-views button').nth(1).click(); p.locator('.bchof-pills [data-k="m+90"]').click(); p.locator('[data-key="lennox lewis"]').click(); p.locator('.bchof-tip a').click(); p.wait_for_selector('.bchof-profile'); p.locator('.bchof-back a', has_text='Champions nationaux').click(); p.wait_for_selector('.bchof-lane[data-k="m+90"]')
        check(p.locator('.bchof-lane').count() == 3, 'and to the same timeline'); ctx.close()

        ctx, p = portal(NSO)
        check(H in all_sections(p), 'NSO Administrators have it'); open_section(p, H); p.wait_for_timeout(1500)
        check(' '.join(p.locator('body').inner_text().split()).find('Resources › Hall of Fame') >= 0, 'under Resources')
        check(frame(p).locator('.bchof-tabs').count() == 0, 'the Hall of Fame no longer holds the champions')
        frame(p).locator('.bchof-staff a').click(); p.wait_for_timeout(1800); f = frame(p)
        check('Champions' not in f.locator('.bcu-tabs').inner_text(), 'nor their management')
        check('/manage/' in f.url and f.locator('.m-table a').count() > 0 and f.locator('.bcu-appbar').count() == 0, 'and manage it inside the portal')
        f.locator('.bcu-tabs a', has_text='Share').click(); p.wait_for_timeout(900)
        check('/portal/' in p.url and frame(p).locator('h1.bcu-title').inner_text() == 'Share', 'the management tabs stay in the portal')
        p.screenshot(path='/tmp/hof-portal.png')
        frame(p).get_by_role('link', name='See the Hall of Fame').click(); p.wait_for_timeout(1200)
        check('/portal/' in p.url and frame(p).locator('.bchof-card').count() > 0, 'and back to the list')
        check(C in all_sections(p), 'National champions is a section'); open_section(p, C); p.wait_for_timeout(1500); f = frame(p)
        check('Resources › National champions' in ' '.join(p.locator('body').inner_text().split()), 'under Resources too'); check(f.locator('.bchof-champs li:visible').count() > 5 and f.locator('.bchof-tabs').count() == 0, 'it opens on the champions')
        p.screenshot(path='/tmp/champions-portal.png')
        f.locator('.bchof-manage').click(); p.wait_for_timeout(1800); f = frame(p); p.screenshot(path='/tmp/champions-manage.png')
        check(f.locator('.m-years a').count() > 50 and f.locator('.bcu-tabs').count() == 0 and f.locator('.bcu-app').inner_text() == C, 'managed there, with the champions alone')
        f.locator('.m-years a').first.click(); p.wait_for_timeout(1000); check(frame(p).locator('.m-champ').count() > 5, 'a year opens to edit')
        frame(p).locator('.bcu-head-end a').click(); p.wait_for_timeout(1200); check(frame(p).locator('.bchof-champs').count() > 50, 'and back to the champions'); ctx.close()
        ctx, p = portal(NSO); check(A in all_sections(p), 'Awards is a section'); open_section(p, A, True); p.wait_for_timeout(1500); f = frame(p)
        check('Resources › Awards' in ' '.join(p.locator('body').inner_text().split()), 'under Resources, a sub-tab of its own'); check(f.locator('.bchof-award').count() >= 5 and f.locator('.bchof-tabs').count() == 0, 'it opens on the awards')
        p.screenshot(path='/tmp/awards-portal.png')
        f.locator('.bchof-manage').click(); p.wait_for_timeout(1800); f = frame(p); p.screenshot(path='/tmp/awards-manage.png')
        check(f.locator('.m-table a').count() >= 5 and f.locator('.bcu-tabs').count() == 0 and f.locator('.bcu-app').inner_text() == A, 'managed there, with the awards alone')
        f.locator('.m-table a').first.click(); p.wait_for_timeout(1000); check(frame(p).locator('.m-win').count() > 1, 'an award opens to edit'); p.screenshot(path='/tmp/award-edit.png')
        frame(p).locator('.bcu-head-end a').click(); p.wait_for_timeout(1200); check(frame(p).locator('.bchof-award').count() >= 5, 'and back to the awards'); ctx.close()
        ctx, p = portal(COACH, size=(390, 844), lang='fr'); u = p.evaluate('(BCP_WP.links.find(x => x.key === "awards") || {})'); check(u.get('labelFr') == 'Prix', 'Prix in French, for a coach'); p.goto(u['url']); p.wait_for_selector('.bchof-award')
        check(p.evaluate('document.documentElement.scrollWidth <= innerWidth') and p.locator('.bchof-manage').count() == 0, 'the awards fit a phone, and a coach cannot manage them'); p.screenshot(path='/tmp/awards-phone.png'); ctx.close()
        coach = json.loads(php('foreach(BCP_Store::all("s_users") as $u) if($u["email"]==="%s") echo wp_json_encode($u["id"]);' % COACH))
        php('BCP_Plugin::settings(); $s=get_option("bcp_settings",array()); $s=is_array($s)?$s:array(); $s["view_as"]=1; update_option("bcp_settings",$s);')
        ctx, p = portal(NSO, '?view_as=' + coach); p.get_by_role('button', name=H).first.click(); p.wait_for_timeout(1500)
        check(frame(p).locator('.bchof-card').count() > 0 and frame(p).locator('.bchof-staff, .bchof-manage').count() == 0, 'viewed as a coach: no management buttons'); ctx.close()

        php('$h=BCP_REST::hidden_tabs(); $h["coach"][]="HOF"; BCP_REST::save_tab_access($h);')
        ctx, p = portal(COACH); s = all_sections(p); check(H not in s and C in s, 'unticked for coaches, it leaves their menu, and the champions stay')
        v = json.loads(php('$old=get_option("bcp_tab_access"); $v=$old; $v["opt_in"]=4; $v["coach"]=array("HOF"); update_option("bcp_tab_access",$v,false); $h=BCP_REST::hidden_tabs(); update_option("bcp_tab_access",$old,false); echo wp_json_encode(array(in_array("CHAMPS",$h["coach"],true),in_array("CHAMPS",$h["boxer"],true)));')); check(v == [True, False], 'an older grid: the champions follow the Hall of Fame at first')
        v = json.loads(php('$old=get_option("bcp_tab_access"); $v=$old; $v["opt_in"]=5; $v["coach"]=array("HOF"); update_option("bcp_tab_access",$v,false); $h=BCP_REST::hidden_tabs(); update_option("bcp_tab_access",$old,false); echo wp_json_encode(array(in_array("AWARDS",$h["coach"],true),in_array("AWARDS",$h["boxer"],true)));')); check(v == [True, False], 'an older grid: the awards follow the Hall of Fame at first')
        page = ctx.request.get(BASE + '/hall-of-fame/'); check(page.ok and 'bcu-appbar' in page.text() and '>Hall of Fame</a>' not in page.text().split('</nav>')[0], 'the public page stays, and its header doesn’t have it either'); ctx.close()
        ctx = b.new_context(viewport={'width': 1500, 'height': 900}); p = ctx.new_page(); p.goto(BASE + '/wp-login.php'); p.fill('#user_login', 'admin'); p.fill('#user_pass', 'adminpass123'); p.click('#wp-submit'); p.wait_for_timeout(1200)
        p.goto(BASE + '/wp-admin/admin.php?page=bcp'); box = lambda r: p.locator('input[name="show[%s][HOF]"]' % r)
        check(box('coach').count() == 1 and not box('coach').is_checked() and box('boxer').is_checked(), 'the grid in the settings has its column')
        box('coach').check(); p.get_by_role('button', name='Save sections').click(); p.wait_for_timeout(1200); check(box('coach').is_checked(), 'and saves it'); ctx.close()
        check(not errs, 'no page errors ' + '; '.join(errs[:2])); b.close()
finally:
    php(RESET); php('BCHOF_Store::save_settings(array("embed"=>true)+BCHOF_Store::settings());')
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
