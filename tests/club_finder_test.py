"""Club maps: the portal's public club list and address lookup, the editor's map, and the separate Club Finder plugin
reading the list live (fictional clubs; the map service is replaced by a stand-in that returns made-up coordinates)."""
import json, os, re, shutil, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section, section_button
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
SITE = os.path.join(HERE, '.wordpress/site/wp-content'); MU = os.path.join(SITE, 'mu-plugins')
REPO = os.path.dirname(HERE)
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
os.makedirs(MU, exist_ok=True)
# Stand-in for OpenStreetMap's address search: counts calls, knows a few fictional places, nothing else.
open(os.path.join(MU, 'bcp-test-geocode.php'), 'w').write(r'''<?php
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( false === strpos( $url, 'nominatim.openstreetmap.org' ) ) return $pre;
	update_option( 'bcp_test_geo_calls', (int) get_option( 'bcp_test_geo_calls', 0 ) + 1 );
	update_option( 'bcp_test_geo_ua', isset( $args['headers']['User-Agent'] ) ? $args['headers']['User-Agent'] : '' );
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q ); $s = strtolower( isset( $q['q'] ) ? $q['q'] : '' );
	$known = array( '12 harbour lane' => array( 44.2312, -76.4860 ), 'k7l' => array( 44.2400, -76.5000 ), 'kingston' => array( 44.2300, -76.4800 ), 'longueuil' => array( 45.5312, -73.5180 ), 'toronto' => array( 43.6532, -79.3832 ), 'ottawa' => array( 45.4215, -75.6972 ) );
	$hit = array();
	foreach ( $known as $k => $ll ) { if ( false !== strpos( $s, $k ) ) { $hit = array( array( 'lat' => (string) $ll[0], 'lon' => (string) $ll[1], 'display_name' => ucwords( $k ) . ', Canada' ) ); break; } }
	return array( 'headers' => array(), 'body' => wp_json_encode( $hit ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array() );
}, 10, 3 );
''')
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\' OR option_name LIKE \'%bcp_geo%\' OR option_name LIKE \'%bccf_%\'"); delete_option("bcp_tab_access"); delete_option("bcp_hidden_tabs"); delete_option("bcp_test_geo_calls"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
    ' $n=gmdate("c"); foreach(array('
    ' array("id"=>"club-a","name"=>"Lakeshore Boxing Academy","province"=>"ON","city"=>"Kingston","address"=>"12 Harbour Lane","postal"=>"K7L 1A1","email"=>"hello@lakeshore.example","phone"=>"613-555-0100","website"=>"lakeshore.example","headCoach"=>"Sam Example","programs"=>array("children","competition"),"notes"=>"Classes in English and French"),'
    ' array("id"=>"club-b","name"=>"Club de boxe Rive-Sud","province"=>"QC","city"=>"Longueuil","programs"=>array("women","adults")),'
    ' array("id"=>"club-c","name"=>"Queen Street Boxing","province"=>"ON","city"=>"Toronto","programs"=>array("adults","fitness"))'
    ' ) as $c){ $c["createdAt"]=$n; $c["createdBy"]="test"; BCP_Store::put("s_clubs",$c["id"],$c);}')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def club(i): return json.loads(php('echo wp_json_encode(BCP_Store::get("s_clubs","%s"));' % i))
def calls(): return int(php('echo (int) get_option("bcp_test_geo_calls", 0);') or 0)
def login(b, who, path='/portal/?subtabs=off'):
    ctx = b.new_context(viewport={'width': 1366, 'height': 950})
    if who: ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.route(re.compile(r'https://tile\.openstreetmap\.org/.*'), lambda r: r.fulfill(status=204, body=''))
    p.goto(BASE + path)
    return ctx, p, errs
with sync_playwright() as pw:
    b = pw.chromium.launch(); allerr = []
    # ---- the public list ----
    ctx = b.new_context(); r = ctx.request.get(BASE + '/wp-json/bcp/v1/clubs'); d = r.json()
    check(r.status == 200 and r.headers.get('access-control-allow-origin') == '*', 'the club list is public, for other websites')
    names = sorted(c['name'] for c in d['clubs'])
    check(names == ['Club de boxe Rive-Sud', 'Lakeshore Boxing Academy', 'Queen Street Boxing'], 'it lists every club')
    a = [c for c in d['clubs'] if c['id'] == 'club-a'][0]
    check(a.get('phone') == '613-555-0100' and a.get('notes') and 'createdBy' not in a and 'createdAt' not in a and a['lat'] is None, 'public fields only (not who edited it), no location yet')
    check(any(p['key'] == 'women' and p['fr'] for p in d['programs']), 'program names come in English and French')
    on = ctx.request.get(BASE + '/wp-json/bcp/v1/clubs?province=ON').json()
    check(sorted(c['name'] for c in on['clubs']) == ['Lakeshore Boxing Academy', 'Queen Street Boxing'], 'and can be limited to a province')
    g = ctx.request.post(BASE + '/wp-json/bcp/v1/clubs/geocode', data=json.dumps({'city': 'Kingston', 'province': 'ON'}), headers={'Content-Type': 'application/json'})
    check(g.status in (401, 403), 'the address lookup is for portal administrators only')
    ctx.close()
    # ---- the editor map (PTSO Ontario) ----
    ctx, p, e = login(b, 'claire.vance@example.ca'); allerr += e
    p.wait_for_selector('nav[aria-label="Sections"]', timeout=30000); p.wait_for_timeout(600)
    open_section(p, 'Clubs', exact=True); p.wait_for_timeout(600)
    t = p.inner_text('main')
    check('2 clubs have an address but no map location yet' in t, 'administrators are told which of their clubs aren’t on the map (own province only)')
    check('Not on the map yet' in t, 'cards say so too')
    p.get_by_role('button', name='Edit Lakeshore Boxing Academy').click(); dlg = p.locator('[role=dialog]').last
    p.wait_for_selector('[role=dialog] .leaflet-container', timeout=15000)
    check(dlg.locator('.leaflet-container').count() == 1, 'the club editor shows an OpenStreetMap map')
    dlg.get_by_role('button', name='Find on the map').click(); p.wait_for_timeout(1500)
    check('Found the address' in dlg.inner_text() and '44.23120, -76.48600' in dlg.inner_text(), 'Find on the map finds the street address')
    check('BoxingCanadaPortal/' in php('echo get_option("bcp_test_geo_ua");'), 'the map service is told who is asking (its usage policy)')
    n0 = calls(); dlg.get_by_role('button', name='Find on the map').click(); p.wait_for_timeout(1200)
    check(calls() == n0, 'the same address isn’t looked up twice (cached)')
    box = dlg.locator('.leaflet-container').bounding_box(); p.mouse.click(box['x'] + box['width'] / 2 + 60, box['y'] + box['height'] / 2 + 20); p.wait_for_timeout(400)
    moved = dlg.inner_text(); check('44.23120, -76.48600' not in moved and re.search(r'44\.\d{5}, -76\.\d{5}', moved), 'clicking the map moves the pin')
    dlg.get_by_role('button', name='Save', exact=True).click(); p.wait_for_timeout(1500)
    c = club('club-a'); check(c and abs(c['lat'] - 44.2312) < 0.01 and c.get('geoPrecision') == 'pin', 'the location is saved with the club')
    t = p.inner_text('main'); check('1 club has an address but no map location yet' in t, 'one club left to place')
    p.get_by_role('button', name='Find their locations').click(); p.wait_for_timeout(3500)
    c = club('club-c'); check(c and abs(c['lat'] - 43.6532) < 0.001 and c.get('geoPrecision') == 'city', 'Find their locations places the rest (by city when there’s no address)')
    check(club('club-b').get('lat') is None, 'other provinces’ clubs are left to their PTSO')
    ctx.close()
    php('BCP_Store::put("s_clubs","club-b", array_merge(BCP_Store::get("s_clubs","club-b"), array("lat"=>45.5312,"lng"=>-73.518,"geoPrecision"=>"city","certifiedOn"=>gmdate("Y-m-d"),"certifiedUntil"=>gmdate("Y-m-d",time()+30*86400))));')
    php('BCP_Store::put("s_clubs","club-c", array_merge(BCP_Store::get("s_clubs","club-c"), array("certifiedOn"=>"2024-01-01","certifiedUntil"=>"2024-12-31")));')
    # ---- the Club Finder plugin on another website (here: the same test site) ----
    dest = os.path.join(SITE, 'plugins', 'boxing-canada-club-finder'); shutil.rmtree(dest, ignore_errors=True)
    shutil.copytree(os.path.join(REPO, 'club-finder', 'boxing-canada-club-finder'), dest)
    php('activate_plugin("boxing-canada-club-finder/boxing-canada-club-finder.php"); update_option("bccf_settings", array("portal"=>"http://localhost:8080","province"=>"","minutes"=>15,"tiles"=>"https://tile.openstreetmap.org/{z}/{x}/{y}.png"));'
        ' foreach(get_posts(array("post_type"=>"page","post_status"=>"any","post_name__in"=>array("find-a-club","trouver-un-club"))) as $x) wp_delete_post($x->ID,true);'
        ' wp_insert_post(array("post_type"=>"page","post_status"=>"publish","post_name"=>"find-a-club","post_title"=>"Find a club","post_content"=>"[boxing_club_finder]"));'
        ' wp_insert_post(array("post_type"=>"page","post_status"=>"publish","post_name"=>"trouver-un-club","post_title"=>"Trouver un club","post_content"=>"[boxing_club_finder province=\\"QC\\" lang=\\"fr\\"]"));')
    ctx, p, e = login(b, None, '/find-a-club/'); allerr += e
    p.wait_for_selector('.bccf-list .bccf-item', timeout=20000); p.wait_for_timeout(500)
    st = p.inner_text('.bccf-status'); check(st.startswith('3 clubs'), 'the finder shows the portal’s clubs: ' + st)
    check(p.locator('.bccf .leaflet-marker-icon').count() == 3, 'all three on the map')
    check('Classes in English and French' in p.inner_text('.bccf') and 'test' not in p.inner_text('.bccf-list').lower().split(), 'the club’s notes show; who edited it doesn’t')
    check(p.locator('.bccf-list .bccf-cert').count() == 1 and 'Boxing Canada Certified Club' in p.locator('.bccf-item', has_text='Rive-Sud').inner_text(), 'a certified club is marked, one whose certification has ended isn’t')
    p.get_by_role('button', name='Certified clubs only').click(); p.wait_for_timeout(300); check(p.locator('.bccf-item').count() == 1, 'and visitors can show certified clubs only')
    p.screenshot(path=os.path.join(HERE, 'screenshots', 'club_finder_certified.png')); p.get_by_role('button', name='Certified clubs only').click(); p.wait_for_timeout(300)
    p.fill('.bccf-q', 'K7L 1A1'); p.click('.bccf-bar button[type=submit]'); p.wait_for_timeout(1500)
    st = p.inner_text('.bccf-status'); first = p.locator('.bccf-item').first.inner_text()
    check(st.startswith('1 club near K7L 1A1') and 'Lakeshore Boxing Academy' in first and ' km' in first, 'a postal code search lists clubs nearby with distances: ' + st)
    p.select_option('.bccf-r', '250'); p.wait_for_timeout(300)
    check(p.inner_text('.bccf-status').startswith('2 clubs') and 'Lakeshore' in p.locator('.bccf-item').nth(0).inner_text() and 'Queen Street' in p.locator('.bccf-item').nth(1).inner_text(), 'a larger distance adds more, nearest first')
    p.select_option('.bccf-r', '0'); p.get_by_role('button', name='Women only').click(); p.wait_for_timeout(300)
    check(p.inner_text('.bccf-status').startswith('1 club') and 'Rive-Sud' in p.locator('.bccf-item').first.inner_text(), 'program filters work')
    p.get_by_role('button', name='Women only').click()
    p.fill('.bccf-q', 'Queen'); p.click('.bccf-bar button[type=submit]'); p.wait_for_timeout(1200)
    check('Queen Street' in p.inner_text('.bccf-list') and p.locator('.bccf-item').count() == 1, 'a place that isn’t found falls back to matching club names')
    p.fill('.bccf-q', 'K7L 1A1'); p.click('.bccf-bar button[type=submit]'); p.wait_for_timeout(1200)
    p.locator('.bccf-item').first.get_by_role('button', name='Show on map').click(); p.wait_for_timeout(800)
    pop = p.locator('.leaflet-popup-content').inner_text() if p.locator('.leaflet-popup-content').count() else ''
    check('Lakeshore Boxing Academy' in pop and 'Directions' in pop and '613-555-0100' in pop, 'Show on map opens the club’s details with directions')
    p.set_viewport_size({'width': 390, 'height': 844}); p.wait_for_timeout(400)
    os.makedirs(os.path.join(HERE, 'screenshots'), exist_ok=True)
    p.screenshot(path=os.path.join(HERE, 'screenshots', 'club_finder_phone.png'), full_page=True)
    p.set_viewport_size({'width': 1366, 'height': 950}); p.wait_for_timeout(400)
    p.screenshot(path=os.path.join(HERE, 'screenshots', 'club_finder.png'), full_page=True)
    ctx.close()
    ctx, p, e = login(b, None, '/trouver-un-club/'); allerr += e
    p.wait_for_selector('.bccf-list .bccf-item', timeout=20000)
    check(p.inner_text('.bccf-status').startswith('1 club') and 'Rive-Sud' in p.inner_text('.bccf-list') and p.get_by_role('button', name='Rechercher').count() == 1 and 'Club certifié de Boxe Canada' in p.inner_text('.bccf-list'), 'province="QC" lang="fr" shows Québec clubs in French')
    ctx.close()
    # the portal is down: the last copy is still shown
    php('delete_transient("bccf_clubs_".md5("http://localhost:8080|")); $s=get_option("bccf_settings"); $s["portal"]="http://localhost:9"; update_option("bccf_settings",$s);'
        ' update_option("bccf_clubs_backup_".md5("http://localhost:9|"), get_option("bccf_clubs_backup_".md5("http://localhost:8080|")));')
    ctx, p, e = login(b, None, '/find-a-club/'); allerr += e
    p.wait_for_selector('.bccf-list .bccf-item', timeout=20000)
    check(p.inner_text('.bccf-status').startswith('3 clubs'), 'if the portal can’t be reached, the last copy is shown')
    ctx.close()
    ctx = b.new_context(); r = ctx.request.get(BASE + '/wp-json/bccf/v1/geocode?q=zz'); check(r.status == 400, 'the finder’s search refuses junk'); ctx.close()
    check(not allerr, 'no page errors ' + '; '.join(allerr[:2]))
    b.close()
php('deactivate_plugins("boxing-canada-club-finder/boxing-canada-club-finder.php"); foreach(get_posts(array("post_type"=>"page","post_status"=>"any","post_name__in"=>array("find-a-club","trouver-un-club"))) as $x) wp_delete_post($x->ID,true);')
shutil.rmtree(os.path.join(SITE, 'plugins', 'boxing-canada-club-finder'), ignore_errors=True); os.remove(os.path.join(MU, 'bcp-test-geocode.php'))
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
