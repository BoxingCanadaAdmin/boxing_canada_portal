"""Sign in to the portal with a membership card: card + password, or card + emailed code. A card alone never signs in."""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(code): return subprocess.run(['php', WPCLI, code], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\' OR option_name LIKE \'%bcp_cardsignin_%\' OR option_name LIKE \'%bcp_cardcode_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();')
card = json.loads(php('$c=BCP_Cards::issue("u-b1","u-s1"); echo wp_json_encode(array("id"=>$c["id"],"url"=>BCP_Cards::card_url($c["token"]),"token"=>$c["token"]));'))
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
with sync_playwright() as pw:
    b = pw.chromium.launch()
    # API: lookup tells only first name + initial; no password = no sign-in
    ctx = b.new_context(); r = ctx.request
    lk = r.post(BASE + '/wp-json/bcp/v1/cards/signin', data=json.dumps({'code': card['url'], 'step': 'lookup'}), headers={'Content-Type': 'application/json'}).json()
    check(lk.get('firstName') == 'Liam' and lk.get('lastInitial') == 'T' and 'lastName' not in lk and '•' in lk.get('email', ''), f'lookup shows only first name, initial and a masked email: {lk}')
    nop = r.post(BASE + '/wp-json/bcp/v1/cards/signin', data=json.dumps({'code': card['url'], 'step': 'finish'}), headers={'Content-Type': 'application/json'})
    check(nop.status == 403, 'the card alone doesn’t sign in')
    bad = r.post(BASE + '/wp-json/bcp/v1/cards/signin', data=json.dumps({'code': card['url'], 'step': 'finish', 'password': 'nope'}), headers={'Content-Type': 'application/json'})
    check(bad.status == 403 and 'password' in bad.json().get('message', ''), 'a wrong password is refused')
    fake = r.post(BASE + '/wp-json/bcp/v1/cards/signin', data=json.dumps({'code': 'ABCDEFGHJKLMNPQRSTUVWXYZ23', 'step': 'lookup'}), headers={'Content-Type': 'application/json'})
    check(fake.status == 404, 'a made-up card isn’t recognised')
    # UI: card + password
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_timeout(1500)
    p.get_by_role('button', name=re.compile('Sign in with my membership card')).click()
    p.get_by_label('Card code').fill(card['url']); p.get_by_role('button', name='Continue').click(); p.wait_for_timeout(800)
    check('Card of Liam T.' in p.inner_text('body'), 'after scanning: “Card of Liam T.”')
    p.get_by_label('Password', exact=True).fill('Password123!'); p.get_by_role('button', name='Sign in', exact=True).click()
    p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000)
    check(True, 'signed in with card + password')
    ctx.close()
    # from the card's check page (phone camera) → emailed code
    ctx = b.new_context(); p = ctx.new_page()
    p.goto(card['url']); p.wait_for_timeout(500)
    link = p.get_by_role('link', name='Sign in to the portal with it')
    check(link.count() == 1, 'the card check page offers “Sign in to the portal with it”')
    link.click(); p.wait_for_timeout(1800)
    check('Card of Liam T.' in p.inner_text('body'), 'the portal opens on the card sign-in, card already read')
    p.get_by_role('button', name=re.compile('Email me a sign-in code')).click(); p.wait_for_timeout(1200)
    check('We sent a 6-digit code' in p.inner_text('body'), 'a code is emailed')
    php(f'set_transient("bcp_cardcode_{card["id"]}", array("hash"=>wp_hash_password("482913"),"tries"=>0), 600);')  # the code in the (held) email
    p.get_by_label('Sign-in code').fill('111111'); p.get_by_role('button', name='Sign in', exact=True).click(); p.wait_for_timeout(1000)
    check('That code isn’t right' in p.inner_text('body'), 'a wrong code is refused')
    p.get_by_label('Sign-in code').fill('482913'); p.get_by_role('button', name='Sign in', exact=True).click()
    p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000)
    check(True, 'signed in with card + emailed code')
    used = ctx.request.post(BASE + '/wp-json/bcp/v1/cards/signin', data=json.dumps({'code': card['url'], 'step': 'finish', 'emailCode': '482913'}), headers={'Content-Type': 'application/json'})
    check(used.status == 403, 'a code works only once')
    log = php(f'global $wpdb; echo $wpdb->get_var("SELECT COUNT(*) FROM ".$wpdb->prefix."bcp_card_scans WHERE card_id=\'{card["id"]}\' AND result=\'signin\'");').strip()
    check(log == '2', f'each sign-in shows in the card’s scan history ({log})')
    # a replaced card can't sign in
    php(f'$c=BCP_Store::get("s_cards","{card["id"]}"); $c["revokedAt"]=gmdate("c"); BCP_Store::put("s_cards","{card["id"]}",$c);')
    rv = ctx.request.post(BASE + '/wp-json/bcp/v1/cards/signin', data=json.dumps({'code': card['url'], 'step': 'lookup'}), headers={'Content-Type': 'application/json'})
    check(rv.status == 403 and 'replaced' in rv.json().get('message', ''), 'a replaced card can’t be used')
    check(not errs, 'no page errors ' + '; '.join(errs[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
