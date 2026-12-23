"""Passkeys (Face ID, Touch ID, fingerprint, Windows Hello): adding one, signing in with it, removing it, and what is refused.
Uses Chromium's virtual authenticator in place of a real phone."""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'; API = BASE + '/wp-json/bcp/v1/'
IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1'
SHOTS = os.path.join(HERE, 'screenshots'); os.makedirs(SHOTS, exist_ok=True)
def php(code): return subprocess.run(['php', WPCLI, code], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\' OR option_name LIKE \'%bcp_passkey_%\'"); $wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE \'bcp_passkey%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
def device(ctx, p, verified=True):
    s = ctx.new_cdp_session(p); s.send('WebAuthn.enable')
    a = s.send('WebAuthn.addVirtualAuthenticator', {'options': {'protocol': 'ctap2', 'transport': 'internal', 'hasResidentKey': True, 'hasUserVerification': True, 'isUserVerified': verified, 'automaticPresenceSimulation': True}})['authenticatorId']
    return s, a
def password_signin(p):
    p.get_by_label(re.compile('^Email address or Boxing')).fill('liam.tremblay@example.ca'); p.get_by_label('Password', exact=True).fill('Password123!')
    p.get_by_role('button', name='Sign in', exact=True).click(); p.wait_for_selector('nav[aria-label="Sections"]', state='attached', timeout=20000)
def signed_in(p):
    try: p.wait_for_selector('nav[aria-label="Sections"]', state='attached', timeout=15000); return True
    except Exception: return False
post = lambda ctx, path, body, nonce=None: ctx.request.post(API + path, data=json.dumps(body), headers={'Content-Type': 'application/json', **({'X-WP-Nonce': nonce} if nonce else {})})
nonce = lambda p: p.evaluate('BCP_WP.nonce')
# In the page: get a signed answer for a fresh challenge without sending it
ANSWER = '''async (opts) => { const {publicKey} = await wpApi('passkeys/signin/options', {}); if (pkPending) pkPending.abort();
  const c = await navigator.credentials.get({publicKey: {...publicKey, challenge: pkBytes(publicKey.challenge)}}); const a = c.response;
  return {id: c.id, userHandle: pkText(a.userHandle), clientDataJSON: pkText(a.clientDataJSON), authenticatorData: pkText(a.authenticatorData), signature: pkText(a.signature)}; }'''
OFF_QUIET = 'if (window.PublicKeyCredential) PublicKeyCredential.isConditionalMediationAvailable = async () => false;'
with sync_playwright() as pw:
    b = pw.chromium.launch()
    # ---------- a phone: offered after a password sign-in, then used
    ctx = b.new_context(user_agent=IPHONE, viewport={'width': 390, 'height': 844}); ctx.add_init_script(OFF_QUIET)
    p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e))); s, auth = device(ctx, p)
    p.goto(BASE + '/portal/?subtabs=off'); btn = p.get_by_role('button', name='Sign in with Face ID or a passkey'); btn.wait_for(); btn.scroll_into_view_if_needed(); p.wait_for_timeout(200)
    p.screenshot(path=SHOTS + '/passkey-signin-phone.png')
    password_signin(p)
    offer = p.get_by_text('Next time, sign in with Face ID instead of your password.'); offer.wait_for(timeout=15000)
    p.wait_for_timeout(500); check(p.evaluate('scrollY') == 0 and offer.bounding_box()['y'] < 844, 'after a password sign-in the phone offers Face ID, in view at the top'); p.screenshot(path=SHOTS + '/passkey-offer-phone.png')
    p.get_by_role('button', name='Set it up').click(); p.get_by_text('Your passkey is ready').wait_for(timeout=10000)
    creds = s.send('WebAuthn.getCredentials', {'authenticatorId': auth})['credentials']
    check(len(creds) == 1 and creds[0]['isResidentCredential'], 'the passkey is on the device')
    check(offer.count() == 0, 'the offer goes away')
    meta = json.loads(php('$w=get_user_by("email","liam.tremblay@example.ca"); echo wp_json_encode(get_user_meta($w->ID,"bcp_passkey"));'))
    check(len(meta) == 1 and meta[0]['label'] == 'iPhone' and 'PUBLIC KEY' in meta[0]['key'], 'the website stores one public key, labelled iPhone')
    ctx.clear_cookies(); p.goto(BASE + '/portal/?subtabs=off'); btn.wait_for()
    check(btn.bounding_box()['y'] < p.get_by_label('Password', exact=True).bounding_box()['y'], 'next time, the Face ID button comes first')
    p.get_by_label('Password', exact=True).scroll_into_view_if_needed(); p.screenshot(path=SHOTS + '/passkey-signin-phone-returning.png')
    btn.click(); check(signed_in(p) and p.evaluate('BCP_WP.portalUserId') == 'u-b1', 'signed in with the passkey, no email or password')
    check(p.get_by_text('instead of your password.').count() == 0, 'no offer once a passkey exists')
    # ---------- what is refused
    ans = p.evaluate(ANSWER); out = b.new_context()
    bad = dict(ans); sig = bad['signature']; bad['signature'] = sig[:20] + ('A' if sig[20] != 'A' else 'B') + sig[21:]
    check(post(out, 'passkeys/signin', bad).status == 403, 'a changed signature is refused')
    other = php('$w=get_user_by("email",BCP_Store::get("s_users","u-c1")["email"]); update_user_meta($w->ID,"bcp_passkey_handle",bin2hex(str_repeat("x",16))); echo $w->ID;').strip()
    check(post(out, 'passkeys/signin', {**ans, 'userHandle': 'eHh4eHh4eHh4eHh4eHh4eA'}).status == 404, 'it can’t be used for someone else’s account')
    r1 = post(out, 'passkeys/signin', ans); r2 = post(b.new_context(), 'passkeys/signin', ans)
    check(r1.status == 200 and r2.status == 403, f'the same answer works only once ({r1.status}, {r2.status})')
    ev = php('$_SERVER["REMOTE_ADDR"]="1"; $w=get_user_by("email","liam.tremblay@example.ca"); $m=new ReflectionMethod("BCP_Passkeys","check_origin"); $m->setAccessible(true); foreach(array("http://localhost:8080","http://localhost:9999","https://evil.boxingcanada.org","http://localhost:8080.evil.com") as $o) echo $m->invoke(null, wp_json_encode(array("origin"=>$o)))?"1":"0";').strip()
    check(ev == '1000', f'only this website’s own address is accepted ({ev})')
    forged = post(out, 'passkeys/signin', {**ans, 'clientDataJSON': 'eyJ0eXBlIjoid2ViYXV0aG4uZ2V0IiwiY2hhbGxlbmdlIjoiQUFBQSJ9'})
    check(forged.status == 403, 'a made-up challenge is refused')
    s.send('WebAuthn.setUserVerified', {'authenticatorId': auth, 'isUserVerified': False})
    unv = p.evaluate('''async () => { try { await (%s)(); return 'signed'; } catch (e) { return e.name; } }''' % ANSWER)
    check(unv == 'NotAllowedError', f'no answer from a device that didn’t check the person ({unv})')
    s.send('WebAuthn.setUserVerified', {'authenticatorId': auth, 'isUserVerified': True})
    check(post(b.new_context(), 'passkeys/add/options', {}).status == 401, 'adding a passkey needs a sign-in')
    check(ctx.request.get(API + 'passkeys/list').status == 401, 'and the page’s security token')
    # ---------- a portal left open: the password is needed again
    php('$w=get_user_by("email","liam.tremblay@example.ca"); $t=get_user_meta($w->ID,"session_tokens",true); foreach($t as &$x) $x["login"]=time()-3600; update_user_meta($w->ID,"session_tokens",$t);')
    p.goto(BASE + '/portal/?subtabs=off'); signed_in(p); n = nonce(p)
    check(post(ctx, 'passkeys/add/options', {}, n).json().get('code') == 'bcp_confirm', 'an hour after signing in, adding one asks for the password')
    check(post(ctx, 'passkeys/add/options', {'password': 'nope'}, n).status == 403, 'a wrong password is refused')
    check(post(ctx, 'passkeys/add/options', {'password': 'Password123!'}, n).status == 200, 'the right password is accepted')
    # ---------- My profile: the list, removing
    p.get_by_role('button', name='Account menu').click(); p.get_by_role('menuitem', name='My profile').click()
    box = p.get_by_test_id('passkeys'); box.get_by_text('iPhone').wait_for(); p.wait_for_timeout(400); p.screenshot(path=SHOTS + '/passkey-profile-phone.png')
    box.get_by_role('button', name='Add this device').click(); box.get_by_label(re.compile('Enter your password')).fill('Password123!'); box.get_by_role('button', name='Continue').click()
    box.get_by_text('This device already has a passkey').wait_for(timeout=10000); check(True, 'the same device isn’t added twice')
    ans = p.evaluate(ANSWER)
    box.get_by_role('button', name='Remove').click(); box.get_by_text('None set up yet.').wait_for(timeout=10000)
    check(post(out, 'passkeys/signin', ans).status == 404, 'a removed passkey no longer signs in')
    # ---------- an account that isn't active any more
    php('$w=get_user_by("email","liam.tremblay@example.ca"); $t=get_user_meta($w->ID,"session_tokens",true); foreach($t as &$x) $x["login"]=time(); update_user_meta($w->ID,"session_tokens",$t);')
    s.send('WebAuthn.clearCredentials', {'authenticatorId': auth}); p.evaluate('pkAdd()'); ans = p.evaluate(ANSWER)
    php('$u=BCP_Store::get("s_users","u-b1"); $u["status"]="declined"; BCP_Store::put("s_users","u-b1",$u);')
    check(post(out, 'passkeys/signin', ans).json().get('code') == 'bcp_status', 'a passkey doesn’t open an account that isn’t active')
    php('$u=BCP_Store::get("s_users","u-b1"); $u["status"]="approved"; BCP_Store::put("s_users","u-b1",$u);')
    check(not errs, f'no page errors {errs[:2]}'); keep = s.send('WebAuthn.getCredentials', {'authenticatorId': auth})['credentials'][0]; ctx.close()
    # ---------- passkey suggested by the browser when the sign-in page opens, and French
    ctx = b.new_context(); p = ctx.new_page(); s, auth = device(ctx, p)
    s.send('WebAuthn.addCredential', {'authenticatorId': auth, 'credential': keep})
    p.goto(BASE + '/portal/?subtabs=off'); check(signed_in(p), 'the browser’s own passkey suggestion signs in too')
    ctx.close()
    ctx = b.new_context(user_agent=IPHONE, viewport={'width': 390, 'height': 844}); ctx.add_init_script(OFF_QUIET); p = ctx.new_page()
    p.goto(BASE + '/portal/?subtabs=off'); p.get_by_role('button', name=re.compile('Français|^FR$')).first.click()
    p.get_by_role('button', name='Se connecter avec Face ID ou une clé d’accès').wait_for(timeout=8000); check(True, 'in French')
    ctx.close()
    # ---------- a browser without passkeys: nothing changes
    ctx = b.new_context(); ctx.add_init_script('delete window.PublicKeyCredential'); p = ctx.new_page()
    p.goto(BASE + '/portal/?subtabs=off'); p.get_by_role('button', name='Sign in', exact=True).wait_for()
    check(p.get_by_role('button', name=re.compile('passkey')).count() == 0, 'a browser without passkeys doesn’t show the button')
    password_signin(p); check(True, 'and signs in with the password as before'); ctx.close(); b.close()
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE \'bcp_passkey%\'");')
print(f'{len(fails)} failed' if fails else 'All passed'); sys.exit(1 if fails else 0)
