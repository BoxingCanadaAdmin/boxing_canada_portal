"""Age categories of an event: U23, the U19/U17 names, Para, categories and weights an organizer adds, and events saved under the old names.
python3 tests/age_categories_test.py (test site running, see setup-wordpress.sh)"""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
from navhelp import open_section
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'; os.makedirs(SHOTS, exist_ok=True)
def php(c):
    r = subprocess.run(['php', WPCLI, c], capture_output=True, text=True)
    if r.returncode: sys.exit(r.stdout[-1500:] + r.stderr[-1500:])
    return r.stdout
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); update_option("bcp_hidden_tabs", array(), false); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();')
event = lambda i: json.loads(php('echo wp_json_encode(BCP_Store::get("s_events", "%s"));' % i))
def named(n): return json.loads(php('foreach (BCP_Store::all("s_events") as $e) if ($e["name"] === "%s") echo wp_json_encode($e);' % n) or 'null')
# an event saved before the rename
php('''$e = BCP_Store::get("s_events", "e-1"); $e["date"] = "2099-11-07"; $e["weightClasses"] = array("Elite Men 75 kg", "Youth Women 60 kg", "Junior Boys 54 kg", "Junior Girls 52 kg", "Youth Men 65 kg", "Novice Men 60 kg");
$e["bouts"][1]["weightClass"] = "Youth Women 60 kg"; $e["entries"] = array("u-b2" => array("weightClass" => "Youth Women 60 kg")); $e["classRequests"][0]["weightClass"] = "Junior Boys 57 kg"; BCP_Store::put("s_events", "e-1", $e, 0);''')
OLD = r'(Youth|Junior) (Men|Women|Boys|Girls)'
with sync_playwright() as pw:
    b = pw.chromium.launch(executable_path=os.environ.get('CHROME') or None)
    ctx = b.new_context(viewport={'width': 1280, 'height': 1000}); errors = []
    def portal(who):
        ctx.clear_cookies()
        r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}); assert r.ok, r.text()
        p = ctx.new_page(); p.on('pageerror', lambda e: errors.append(str(e)))
        p.goto(BASE + '/portal/?subtabs=off'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1500)
        return p
    p = portal('philippe.stlaurent@example.ca')
    open_section(p, 'Competition Events'); p.wait_for_timeout(800)
    p.get_by_role('button', name='Create New Event').first.click()
    d = p.get_by_role('dialog'); btn = lambda n: d.get_by_role('button', name=n, exact=True)
    weights = lambda: d.locator('button[aria-pressed].tabular-nums').all_inner_texts()
    cats = [x for x in d.locator('button').all_inner_texts() if re.match(r'(Elite|U\d\d|Masters|Para|Youth|Junior)', x)]
    check(cats == ['Elite Men', 'Elite Women', 'U23 Men', 'U23 Women', 'U19 Men', 'U19 Women', 'U17 Men', 'U17 Women', 'Masters Men', 'Masters Women', 'Para Men', 'Para Women'], 'categories offered: ' + ', '.join(cats))
    for g in ('Men', 'Women'):
        btn('Elite ' + g).click(); w = weights(); btn('U23 ' + g).click()
        check(len(w) == 10 and weights() == w, f'U23 {g} has the Elite {g} weights')
    check(d.get_by_label('Other weight in kg').count() == 0, 'standard categories keep their fixed weights')
    btn('60').click()
    btn('Para Women').click(); btn('54').click()
    d.get_by_label('Other weight in kg').fill('nonsense'); btn('Add weight').click()
    check(d.get_by_role('alert').count() == 1, 'a weight that is not a number is refused')
    d.get_by_label('Other weight in kg').fill('+92 kg'); btn('Add weight').click()
    btn('+ Add age category').click()
    p.screenshot(path=SHOTS + 'age-categories-add.png')
    d.get_by_label('Age category name').fill('junior boys'); d.get_by_label('Age category name').press('Enter')
    check(weights()[0] == '46' and btn('U17 Men').count() == 1, 'an old name opens the renamed category instead of a second one')
    btn('+ Add age category').click(); d.get_by_label('Age category name').fill('U15  Men'); d.get_by_label('Weight classes to offer').select_option('U17 Men'); btn('Add category').click()
    check(weights()[0] == '46' and len(weights()) == 13, 'an added category offers the chosen weights')
    btn('46').click()
    btn('+ Add age category').click(); d.get_by_label('Age category name').fill('Novice Open'); d.get_by_label('Weight classes to offer').select_option(''); btn('Add category').click()
    check(weights() == [], 'or only the weights typed'); d.get_by_label('Other weight in kg').fill('62,5'); d.get_by_label('Other weight in kg').press('Enter')
    d.get_by_label('Event name').fill('Age Cup'); d.locator('input[type=date]').fill('2099-05-01'); d.get_by_label('Venue and address').fill('Hall')
    p.screenshot(path=SHOTS + 'age-categories-create.png')
    btn('Create Event').click(); p.wait_for_timeout(2500)
    ev = named('Age Cup')
    check(ev and ev['weightClasses'] == ['U23 Women 60 kg', 'Para Women 54 kg', 'Para Women 92+ kg', 'U15 Men 46 kg', 'Novice Open 62.5 kg'], 'saved: ' + str(ev and ev['weightClasses']))
    # an event saved under the old names
    check('Youth Women 60 kg' in event('e-1')['weightClasses'], 'opening the portal does not rewrite saved events')
    card = p.locator('#event-e-1'); card.get_by_role('button', name='Show details').click() if card.get_by_role('button', name='Show details').count() else None
    p.wait_for_timeout(500)
    if card.get_by_role('button', name='Edit event details').count() == 0: card.get_by_role('button').first.click(); p.wait_for_timeout(500)
    txt = card.inner_text()
    check(not re.search(OLD, txt) and 'U19 Women 60 kg' in txt and 'U17 Men 54 kg' in txt, 'an older event shows the new names')
    card.get_by_role('button', name='Edit event details').click(); p.wait_for_timeout(300)
    check(btn('Novice Men (1)').count() == 1 and btn('U19 Women (1)').count() == 1, 'editing it finds its categories, the added one included')
    btn('Save changes').click(); p.wait_for_timeout(2500)
    e = event('e-1'); check(not re.search(OLD, json.dumps({k: v for k, v in e.items() if k != 'name'}).replace('Youth athletes', '')), 'and saving stores the new names everywhere in the event')
    p.close()
    # placing competitors: 19 to 22 may box Elite or U23, and a Para or added class is open to any age
    php("""$e = BCP_Store::get("s_events", "e-1"); $e["weightClasses"] = array("U23 Men 75 kg", "Para Women 54 kg", "Novice Men 60 kg"); $e["bouts"] = array(); $e["entries"] = array(); BCP_Store::put("s_events", "e-1", $e, 0);
    foreach (array("u-b1" => "2078-05-05", "u-b3" => "2069-05-05") as $id => $dob) { $u = BCP_Store::get("s_users", $id); $u["dob"] = $dob; $u["gender"] = "M"; BCP_Store::put("s_users", $id, $u, 0); }""")
    p = portal('philippe.stlaurent@example.ca'); open_section(p, 'Competition Events'); p.wait_for_timeout(800)
    card = p.locator('#event-e-1')
    if not card.get_by_role('button', name='Manage Competitors').count(): card.get_by_role('button').first.click(); p.wait_for_timeout(500)
    card.get_by_role('button', name='Manage Competitors').first.click(); p.wait_for_timeout(800)
    row = lambda i: p.locator('tr', has=p.locator(f'text={json.loads(php('echo wp_json_encode(BCP_Store::get("s_users","%s"));' % i))["lastName"]}')).first
    opts = lambda i: [x for x in row(i).locator('option').all_inner_texts() if 'kg' in x]
    check('Elite Men / U23 Men' in row('u-b1').inner_text() and opts('u-b1') == ['U23 Men 75 kg', 'Novice Men 60 kg'], 'a 21-year-old can be placed in U23: ' + str(opts('u-b1')))
    check('Ineligible' in row('u-b3').inner_text() and opts('u-b3') == ['Novice Men 60 kg'], 'a 30-year-old cannot, but fits the added class: ' + str(opts('u-b3')))
    p.screenshot(path=SHOTS + 'age-categories-manage.png')
    p.get_by_role('button', name='Request new age group').click(); d = p.get_by_role('dialog')
    d.get_by_label('Age group and category').select_option('Novice Men'); d.get_by_label('Age group and category').select_option('Para Men')
    check('U23 Women' in d.inner_text(), 'a request can name U23, Para or the added category')
    check(not errors, 'no page errors ' + str(errors))
    b.close()
print('\nFAILED: %d' % len(fails) if fails else '\nall age category tests passed'); sys.exit(1 if fails else 0)
