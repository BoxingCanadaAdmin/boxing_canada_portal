"""Notifications on phones (includes/class-bcp-push.php): encryption, who gets what and the number on the icon, things to do,
turning it on and off in the portal, the worker, no more "the portal was updated", French.
The phones' own services (Apple, Google) are not called: what the website would send them is caught and decrypted here.

    python3 tests/push_test.py        # needs Playwright, and the test site running (README)
"""
import json, os, subprocess
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = os.environ.get('BCP_BASE', 'http://localhost:8080')
SHOTS = os.path.join(HERE, 'screenshots'); os.makedirs(SHOTS, exist_ok=True)
def php(code):
    r = subprocess.run(['php', WPCLI, code], capture_output=True, text=True); assert r.returncode == 0, r.stdout + r.stderr; return r.stdout
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)

# catches what is sent, and opens it with the key of the pretend phone
CATCH = r'''
$pem = get_option("t_phone_pem"); $GLOBALS["sent"] = array();
add_filter("pre_http_request", function ($r, $a, $url) use ($pem) {
  if (false === strpos($url, "push.apple.com") && false === strpos($url, "fcm.googleapis.com")) return array("response"=>array("code"=>200),"body"=>"","headers"=>array(),"cookies"=>array());
  $b = $a["body"]; $salt = substr($b,0,16); $as = substr($b,21,65); $c = substr($b,86);
  $ua = BCP_Push::unb64(get_option("t_phone_pub")); $auth = str_repeat("a",16);
  $spki = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin("3059301306072a8648ce3d020106082a8648ce3d030107034200").$as),64,"\n")."-----END PUBLIC KEY-----\n";
  $ikm = hash_hkdf("sha256", openssl_pkey_derive($spki, $pem, 32), 32, "WebPush: info\0".$ua.$as, $auth);
  $t = openssl_decrypt(substr($c,0,-16), "aes-128-gcm", hash_hkdf("sha256",$ikm,16,"Content-Encoding: aes128gcm\0",$salt), OPENSSL_RAW_DATA, hash_hkdf("sha256",$ikm,12,"Content-Encoding: nonce\0",$salt), substr($c,-16));
  // the signature is checked against the website's public key
  preg_match('/^vapid t=([^.]+\.([^.]+))\.([^,]+), k=(.+)$/', $a["headers"]["Authorization"], $m);
  $sig = BCP_Push::unb64($m[3]); $int = function ($x) { $x = ltrim($x,"\0"); if (ord($x[0]) > 127) $x = "\0".$x; return "\x02".chr(strlen($x)).$x; };
  $rs = $int(substr($sig,0,32)).$int(substr($sig,32)); $der = "\x30".chr(strlen($rs)).$rs;
  $pub = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin("3059301306072a8648ce3d020106082a8648ce3d030107034200").BCP_Push::unb64($m[4])),64,"\n")."-----END PUBLIC KEY-----\n";
  $GLOBALS["sent"][] = array("url"=>$url, "signed"=>1===openssl_verify($m[1],$der,$pub,OPENSSL_ALGO_SHA256), "jwt"=>json_decode(BCP_Push::unb64($m[2]),true), "ttl"=>$a["headers"]["TTL"]) + json_decode(rtrim($t,"\x02"), true);
  return array("response"=>array("code"=>strpos($url,"gone")?410:201),"body"=>"","headers"=>array(),"cookies"=>array());
}, 10, 3);
'''
def run(code): return json.loads(php(CATCH + code + ' echo "@@".wp_json_encode($GLOBALS["sent"]);').split('@@')[-1])
def note(to, text, more=''): return f'BCP_REST::notify("{to}", "{text}", "USERS");' + more

php('''global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%bcp_login_%' OR option_name LIKE '%bcp_push_test_%'");
BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();
$wpdb->query("DELETE FROM {$wpdb->prefix}bcp_push"); $wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key='bcp_push_due'");
$k = openssl_pkey_new(array("private_key_type"=>OPENSSL_KEYTYPE_EC,"curve_name"=>"prime256v1")); openssl_pkey_export($k,$pem); $d = openssl_pkey_get_details($k);
update_option("t_phone_pem",$pem); update_option("t_phone_pub", BCP_Push::b64("\\x04".str_pad($d["ec"]["x"],32,"\\0",STR_PAD_LEFT).str_pad($d["ec"]["y"],32,"\\0",STR_PAD_LEFT)));''')
PUB = php('echo get_option("t_phone_pub");').strip()

# ---- the standard's own example (RFC 8291, appendix A) ----
ok = php(r'''$u = function ($s) { return BCP_Push::unb64($s); };
$pub=$u("BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8"); $d=$u("yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw");
$der=hex2bin("30770201010420").$d.hex2bin("a00a06082a8648ce3d030107a144034200").$pub; $pem="-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($der),64,"\n")."-----END EC PRIVATE KEY-----\n";
echo BCP_Push::b64(BCP_Push::encrypt("When I grow up, I want to be a watermelon",$u("BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4"),$u("BTBZMqHH6r4Tts7J_aSIgg"),array($pem,$pub),$u("DGv6ra1nlYgDCS1FRnbzlw")));''')
check(ok.strip() == 'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN', 'messages are encrypted as in the standard’s own example')

AUTH = 'YWFhYWFhYWFhYWFhYWFhYQ'
def api(ctx, path, body=None):
    page = ctx.request.get(BASE + '/portal/').text(); nonce = json.loads(page.split('window.BCP_WP = ')[1].split(';</script>')[0])['nonce']
    h = {'X-WP-Nonce': nonce, 'Content-Type': 'application/json'}
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/' + path, data=json.dumps(body), headers=h) if body is not None else ctx.request.get(BASE + '/wp-json/bcp/v1/' + path, headers=h)
    return r.status, r.json()
def login(ctx, who):
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': who, 'password': 'Password123!'}), headers={'Content-Type': 'application/json'}); assert r.ok, r.text()
def dev(name, lang='en', label='iPhone', host='web.push.apple.com'): return {'endpoint': f'https://{host}/{name}', 'p256dh': PUB, 'auth': AUTH, 'lang': lang, 'label': label}

with sync_playwright() as pw:
    b = pw.chromium.launch(channel='chromium')   # the full browser: the small headless one has no notifications
    nso, coach, anon = b.new_context(), b.new_context(), b.new_context()
    login(nso, 'BC-NSO-0001'); login(coach, 'marc.belanger@example.ca')
    # ---- turning it on: who may, and only the phones' own services ----
    check(api(anon, 'push/add', dev('x'))[0] == 401, 'someone who isn’t signed in can’t add a device')
    bad = ['http://web.push.apple.com/x', 'https://localhost/x', 'https://push.apple.com.evil.example/x', 'https://web.push.apple.com:8443/x', 'https://u@web.push.apple.com/x']
    check(all(api(nso, 'push/add', {**dev('x'), 'endpoint': u})[0] == 400 for u in bad), 'only Apple’s, Google’s, Mozilla’s and Microsoft’s addresses are accepted')
    php(note('role:nsoadmin', 'Before anyone had turned it on.'))
    check(api(nso, 'push/add', dev('nso'))[0] == 200 and api(nso, 'push/add', dev('nso-fr', 'fr', 'Android', 'fcm.googleapis.com'))[0] == 200 and api(coach, 'push/add', dev('coach'))[0] == 200, 'devices are added')
    check([d['label'] for d in api(nso, 'push/list')[1]['devices']] == ['iPhone', 'Android'] and len(api(coach, 'push/list')[1]['devices']) == 1, 'each person sees their own devices only')
    check(run('BCP_Push::run_new(); BCP_Push::run_due(true);') == [], 'what was under the bell before isn’t sent')

    # ---- new notifications ----
    s = run(note('role:nsoadmin', 'Jo Li activated their portal account.') + 'BCP_Push::run_new();')
    check(sorted(x['body'] for x in s) == ['Jo Li a activé son compte du portail.', 'Jo Li activated their portal account.'], 'a notification for administrators reaches both of their devices, each in its language: ' + str([x['body'] for x in s]))
    check(all(x['signed'] and x['jwt']['aud'] in ('https://web.push.apple.com', 'https://fcm.googleapis.com') and x['jwt']['sub'].startswith('http') and int(x['ttl']) > 0 for x in s), 'each is signed with the website’s key for the right service')
    n1 = s[0]['badge']; s = run(note('role:nsoadmin', 'Another one.') + 'BCP_Push::run_new();')
    check(s[0]['badge'] == n1 + 1, f'the number on the icon goes up by one ({n1} to {s[0]["badge"]})')
    check(run('BCP_Push::run_new();') == [], 'nothing is sent twice')
    s = run(note('u-c1', 'For the coach only.') + 'BCP_Push::run_new();')
    check([x['url'][-5:] for x in s] == ['coach'], 'a notification for one person reaches only them')
    s = run(''.join(note('u-c1', f'Number {i}.') for i in range(5)) + 'BCP_Push::run_new();')
    check([x['body'] for x in s] == ['5 new notifications.'], 'more than three at once become one')
    s = run(note('u-c1', 'EMERGENCY. SCAT6 screening for Jo Li: a practitioner SCAT6 is required.') + 'BCP_Push::run_new();')
    check(len(s) == 1 and 'SCAT6' not in s[0]['body'] and 'Jo Li' not in s[0]['body'], 'a concussion check isn’t spelled out on the locked screen')
    s = run('BCP_Store::import_dataset(array("notifications"=>array(array("id"=>"old-1","to"=>"u-c1","text"=>"From a backup","at"=>gmdate("c"),"readBy"=>array())))); BCP_Push::run_new();')
    check(s == [], 'loading a backup sends nothing')

    # ---- things to do ----
    fresh = '$m = BCP_Store::get("meta","nccp"); $at = gmdate("Y-m-d\\TH:i:s\\Z"); $m["v"]["imports"] = array(); foreach (array("multi","events","cssp") as $k) $m["v"]["imports"][] = array("kind"=>$k,"at"=>$at); BCP_Store::put("meta","nccp",$m);'
    sync = lambda when: f'$u = BCP_Store::get("s_users","u-c1"); $u["trackieSyncedAt"] = gmdate("Y-m-d\\TH:i:s\\Z", time() - {when}); BCP_Store::put("s_users","u-c1",$u);'
    run(fresh + sync(0) + 'BCP_Push::run_due(true);')
    s = run(sync(8 * 86400) + 'BCP_Push::run_due(true);')
    check(sorted(x['id'] for x in s) == ['trackie-weekly'] * 2 and any('import this week’s Trackie registrations' in x['body'] for x in s) and any('inscriptions Trackie' in x['body'] for x in s), 'a week after the last Trackie import, administrators are reminded')
    due = s[0]['badge']
    check(run('BCP_Push::run_due(true);') == [], 'once, not every hour')
    s = run(sync(0) + 'BCP_Push::run_due(true);' + note('role:nsoadmin', 'After the import.') + 'BCP_Push::run_new();')
    check(s[0]['badge'] == due, 'after the import it no longer counts on the icon')
    check([x['id'] for x in run(sync(8 * 86400) + 'BCP_Push::run_due(true);')] == ['trackie-weekly'] * 2, 'the next week it is sent again')
    check(run('$m = BCP_Store::get("meta","nccp"); $m["v"]["reminder"] = array("enabled"=>false); BCP_Store::put("meta","nccp",$m);' + 'BCP_Push::run_due(true);') == [] and 'trackie-weekly' not in php('echo wp_json_encode(BCP_Push::due(BCP_Store::get("s_users","u-s1"), BCP_Accounts::wp_user_for(array("id"=>"u-s1"))->ID));'), 'weekly reminders can be turned off')
    php('$m = BCP_Store::get("meta","nccp"); $m["v"]["reminder"] = array("enabled"=>true); BCP_Store::put("meta","nccp",$m);')

    # ---- app updates ----
    php('update_option("bcp_announced_version", "0.0.1");'); nso.request.get(BASE + '/portal/')
    check('The portal was updated' not in php('echo wp_json_encode(BCP_Store::all("s_notifications"));'), 'an update of the portal no longer makes a notification')
    s = run(note('role:nsoadmin', 'The portal was updated from 0.38.3 to 0.39.0.') + 'BCP_Push::run_new();'); check(s == [], 'an old one isn’t sent')
    check('The portal was updated' not in json.dumps(api(nso, 'sync?since=0')[1]), 'and the old ones are gone from the bell')

    # ---- a phone that is gone; signing out ----
    api(nso, 'push/add', dev('gone')); run(note('role:nsoadmin', 'Hello.') + 'BCP_Push::run_new();')
    check(len(api(nso, 'push/list')[1]['devices']) == 2, 'a device that no longer accepts notifications is removed')
    api(coach, 'logout', {}); check(run(note('u-c1', 'After signing out.') + 'BCP_Push::run_new();') == [], 'after signing out, nothing more on that device')

    # ---- in the portal, on a phone ----
    errs = []
    FAKE = '''(() => { let on = false; const sub = { endpoint: 'https://web.push.apple.com/page', options: {}, toJSON: () => ({ endpoint: 'https://web.push.apple.com/page', keys: { p256dh: '%s', auth: '%s' } }), unsubscribe: async () => { localStorage.removeItem('t.sub'); return true; } };
      PushManager.prototype.subscribe = async () => { localStorage.setItem('t.sub', '1'); return sub; }; PushManager.prototype.getSubscription = async () => localStorage.getItem('t.sub') ? sub : null;
      window.__badge = null; navigator.setAppBadge = async n => { window.__badge = n; }; navigator.clearAppBadge = async () => { window.__badge = 0; }; })()''' % (PUB, AUTH)
    UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1'
    def phone(**k):
        c = b.new_context(viewport={'width': 390, 'height': 844}, user_agent=UA, has_touch=True, is_mobile=True, **k); return c
    def portal(c, path='/portal/'):
        c.set_default_timeout(8000); p = c.new_page(); p.on('pageerror', lambda e: errs.append(str(e))); p.goto(BASE + path); p.wait_for_selector('#bcu-phone', timeout=30000); p.wait_for_timeout(1500); return p
    c = phone(); login(c, 'BC-NSO-0001'); c.add_init_script('delete window.PushManager;'); p = portal(c)
    offer = p.locator('[data-testid="push-offer"]')
    check(offer.get_by_text('Add the portal to your Home Screen').is_visible(), 'in Safari on an iPhone, the offer is to add the portal to the Home Screen')
    offer.get_by_role('button', name='Show me how').click(); check(p.get_by_text('tap the Share button').is_visible(), 'with the steps'); p.screenshot(path=os.path.join(SHOTS, 'push-steps.png')); c.close()

    c = phone(permissions=['notifications']); login(c, 'BC-NSO-0001'); c.add_init_script(FAKE); p = portal(c)
    offer = p.locator('[data-testid="push-offer"]'); p.screenshot(path=os.path.join(SHOTS, 'push-offer.png'))
    unread = int(p.locator('#bcu-phone [data-do=bell] .bcu-ph-n').inner_text())
    check(p.evaluate('window.__badge') == unread and unread > 0, f'the icon shows the bell’s number ({unread})')
    offer.get_by_role('button', name='Turn on notifications').click(); p.wait_for_timeout(1500)
    check(offer.count() == 0 and any(d['label'] == 'iPhone' for d in api(c, 'push/list')[1]['devices']) and php('global $wpdb; echo $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bcp_push WHERE endpoint LIKE \'%/page\'");').strip() == '1', 'one tap turns it on')
    check(p.evaluate('navigator.serviceWorker.getRegistrations().then(l => l.map(r => new URL(r.scope).pathname).join())') == '/portal/', 'the worker only covers the portal')
    from navhelp import phone_account
    phone_account(p, 'My profile'); box = p.locator('[data-testid="push"]'); box.scroll_into_view_if_needed(); p.wait_for_timeout(600)
    check(box.get_by_text('On for this device').is_visible() and box.get_by_role('button', name='Send a test').is_visible() and box.get_by_text('Also on for').is_visible(), 'My profile shows it is on, a test and the other devices'); p.screenshot(path=os.path.join(SHOTS, 'push-profile.png'))

    # ---- the worker: shows it, and a tap opens what it is about ----
    man = p.evaluate('fetch(document.querySelector("link[rel=manifest]").href).then(r => r.json())')
    check(man['display'] == 'standalone' and man['start_url'].endswith('/portal/') and len(man['icons']) == 2, 'the portal can be added to the Home Screen as an app')
    cdp = c.new_cdp_session(p); regs = []; cdp.on('ServiceWorker.workerRegistrationUpdated', lambda e: regs.extend(e['registrations'])); cdp.send('ServiceWorker.enable'); p.wait_for_timeout(500)
    rid = [r['registrationId'] for r in regs if r['scopeURL'].endswith('/portal/')][0]
    php('BCP_Store::put("s_notifications","nt-tap",array("id"=>"nt-tap","to"=>"u-s1","text"=>"Tap me","tab"=>"USERS","at"=>gmdate("Y-m-d\\TH:i:s\\Z"),"readBy"=>array()));')
    cdp.send('ServiceWorker.deliverPushMessage', {'origin': BASE, 'registrationId': rid, 'data': json.dumps({'title': 'Boxing Canada', 'id': 'nt-tap', 'body': 'Tap me', 'badge': 3})}); p.wait_for_timeout(1000)
    shown = p.evaluate('navigator.serviceWorker.ready.then(r => r.getNotifications()).then(l => l.map(n => [n.title, n.body, n.data.id]))')
    check(shown == [['Boxing Canada', 'Tap me', 'nt-tap']], 'the worker shows the notification: ' + str(shown))
    p.close(); p = portal(c, '/portal/?open=n:nt-tap'); p.wait_for_timeout(2500)
    read = php('echo in_array("u-s1", BCP_Store::get("s_notifications","nt-tap")["readBy"]) ? "yes" : "no";').strip()
    title = p.locator('#bcu-phone').inner_text()
    check(read == 'yes' and 'Registered' in title, 'a tap opens what it is about and marks it read: ' + title.replace('\n', ' | '))
    check(p.evaluate('navigator.serviceWorker.ready.then(r => r.getNotifications()).then(l => l.length)') == 0, 'once read, it leaves the phone’s list')
    check('open=' not in p.url, 'the address is clean again')
    php('BCP_Store::put("s_notifications","nt-msg",array("id"=>"nt-msg","to"=>"u-s1","text"=>"Tap me too","tab"=>"DASHBOARD","at"=>gmdate("Y-m-d\\TH:i:s\\Z"),"readBy"=>array()));')
    p.evaluate("navigator.serviceWorker.dispatchEvent(new MessageEvent('message', { data: { bcpOpen: 'n:nt-msg' } }))"); p.wait_for_timeout(8000)
    check(php('echo in_array("u-s1", BCP_Store::get("s_notifications","nt-msg")["readBy"]) ? "yes" : "no";').strip() == 'yes', 'also when the portal is already open')
    phone_account(p, 'My profile'); box = p.locator('[data-testid="push"]'); box.get_by_role('button', name='Turn off').click(); p.wait_for_timeout(1200)
    check(box.get_by_role('button', name='Turn on notifications').is_visible() and not php('global $wpdb; echo $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bcp_push WHERE endpoint LIKE \'%/page\'");').strip() != '0', 'it can be turned off')
    c.add_cookies([{'name': 'btm_lang', 'value': 'fr', 'url': BASE}]); p.close(); p = portal(c); phone_account(p, 'Mon profil'); box = p.locator('[data-testid="push"]'); box.scroll_into_view_if_needed(); p.wait_for_timeout(500)
    t = box.inner_text(); check('Activer les notifications' in t and 'Notifications sur cet appareil' in t and 'Added' not in t and 'What shows' not in t, 'in French too'); p.screenshot(path=os.path.join(SHOTS, 'push-profile-fr.png'))
    wide = p.evaluate('document.documentElement.scrollWidth <= innerWidth'); check(wide, 'nothing is wider than the phone')
    check(not errs, 'no errors in the page: ' + str(errs[:3])); b.close()
print('\n%d failed' % len(fails) if fails else '\nAll passed'); raise SystemExit(1 if fails else 0)
