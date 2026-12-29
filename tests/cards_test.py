"""End-to-end test of membership cards through the plugin's REST API and scan page.

Run against the local test site (see tests/README or INSTALL.md):
    python3 tests/cards_test.py
Covers: issuing, what each kind of scanner sees, connected-app keys and scopes,
cards surviving renewal, replacing a lost card, the PHP lookup for other plugins,
the scan log, rate limiting and that browsers can't forge or edit cards.
"""
import http.cookiejar, json, os, re, subprocess, sys, urllib.request, urllib.error

HERE = os.path.dirname(os.path.abspath(__file__))
WPCLI = os.path.join(HERE, 'wpcli.php')
BASE = 'http://localhost:8080'
API = BASE + '/wp-json/bcp/v1/'
PW = 'Password123!'
fails = 0


def check(cond, msg):
    global fails
    print(('PASS ' if cond else 'FAIL ') + msg)
    if not cond:
        fails += 1


def wp(code):
    return subprocess.run(['php', WPCLI, code], capture_output=True, text=True).stdout


def clear_limits():
    wp('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'_transient%bcp_cardrl%\' OR option_name LIKE \'_transient%bcp_login%\'");')


class Session:
    def __init__(self, login=None):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
        self.nonce = None
        if login:
            self.call('login', {'login': login, 'password': PW})
            html = self.op.open(BASE + '/portal/?subtabs=off').read().decode()
            self.nonce = re.search(r'"nonce":"([a-f0-9]+)"', html).group(1)

    def call(self, path, body=None, method=None, headers=None):
        data = json.dumps(body).encode() if body is not None else None
        req = urllib.request.Request(API + path, data=data, method=method or ('POST' if data is not None else 'GET'))
        req.add_header('Content-Type', 'application/json')
        if self.nonce:
            req.add_header('X-WP-Nonce', self.nonce)
        for k, v in (headers or {}).items():
            req.add_header(k, v)
        try:
            r = self.op.open(req)
            return r.status, json.loads(r.read())
        except urllib.error.HTTPError as e:
            raw = e.read()
            try:
                return e.code, json.loads(raw or b'{}')
            except ValueError:
                return e.code, {}

    def page(self, url):
        try:
            r = self.op.open(urllib.request.Request(url, headers={'Accept-Language': 'en-CA'}))
            return r.status, r.read().decode()
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode()

    def docs(self, coll):
        _, res = self.call('sync?since=0')
        return {d['id']: d['data'] for d in res['docs'] if d['c'] == coll}


wp('BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins(); global $wpdb; $wpdb->query("DELETE FROM ".BCP_Cards::log_table()); delete_option("bcp_card_apps"); BCP_Plugin::update_settings(array("card_public_view" => "status_name"));')
clear_limits()

liam = Session('BC-2025-8821')      # boxer, Ontario
sofia = Session('BC-2025-5502')     # boxer, Quebec
coach = Session('BC-COA-1102')      # coach (not a scanner role)
official = Session('BC-OFF-2207')   # official
medical = Session('BC-MED-3310')    # medical official
ptso = Session('BC-PTSO-4405')      # Ontario PTSO
admin = Session('BC-NSO-0001')      # NSO administrator
public = Session()

# --- Issuing -------------------------------------------------------------
code, mine = liam.call('cards/mine', {})
check(code == 200 and mine['url'].startswith(BASE) and '?mc=' in mine['url'], 'a member gets their own card: ' + str(mine.get('url')))
token = mine['card']['token']
check(len(token) == 26 and re.fullmatch(r'[A-Z2-9]+', token), 'the token is 26 random characters')
check(liam.call('cards/mine', {})[1]['card']['id'] == mine['card']['id'], 'asking again returns the same card')
check(public.call('cards/mine', {})[0] == 401, 'not signed in: no card')
check(list(liam.docs('s_cards')) == [mine['card']['id']], 'the member syncs only their own card')
check(not coach.docs('s_cards'), 'other members never receive card tokens')
sofia.call('cards/mine', {})
check(mine['card']['id'] in ptso.docs('s_cards') and len(ptso.docs('s_cards')) == 1, 'the Ontario PTSO sees Ontario cards only')
check(len(admin.docs('s_cards')) == 2, 'the NSO administrator sees every card')

code, res = coach.call('cards/issue', {'userIds': ['u-b2']})
check(code == 403, 'a coach cannot issue cards')
code, res = ptso.call('cards/issue', {'userIds': ['u-b2', 'u-b4', 'u-b1']})
check({k: res[k] for k in ('issued', 'skipped')} == {'issued': 1, 'skipped': 1} and [c['userId'] for c in res['cards']] == ['u-b2'], 'the PTSO issues for Ontario only, skipping Quebec and members who have one: ' + str(res))

# Browsers can't forge, edit or delete cards.
c = dict(mine['card'])
_, w = admin.call('write', {'ops': [{'c': 's_cards', 'id': c['id'], 'data': {**c, 'userId': 'u-s1'}}]})
check(w['results'][0]['status'] == 'denied', 'even an administrator cannot edit a card through sync')
_, w = liam.call('write', {'ops': [{'c': 's_cards', 'id': 'card-fake', 'data': {'id': 'card-fake', 'userId': 'u-b1', 'token': 'A' * 26}}]})
check(w['results'][0]['status'] == 'denied', 'a member cannot create a card')
_, w = admin.call('write', {'ops': [{'c': 's_cards', 'id': c['id'], 'data': None}]})
check(w['results'][0]['status'] == 'denied', 'cards cannot be deleted through sync')

# --- What each scanner sees ----------------------------------------------
url = mine['url']
code, r = public.call('cards/verify', {'code': url})
check(code == 200 and r.get('public') and r['member']['current'] is True and r['member']['displayName'] == 'Liam T.', 'the public sees current + first name and last initial: ' + json.dumps(r['member']))
check('membershipId' not in r['member'] and 'email' not in r['member'] and 'dob' not in r['member'] and 'id' not in r['member'], 'the public sees no other details')
code, r = coach.call('cards/verify', {'code': url})
check(r.get('public') is True, 'a coach (not a scanner role) gets the public answer')
code, r = official.call('cards/verify', {'code': url})
m = r['member']
check(m['firstName'] == 'Liam' and m['membershipId'] == 'BC-2025-8821' and m['eligibility'] is not None and 'email' not in m, 'an official sees identity and competition details, not contact')
check(m['membershipType'] and m['expiresOn'] == '2026-12-31' and m['status'] == 'current', 'membership type and expiry: %s %s' % (m['membershipType'], m['expiresOn']))
code, r = medical.call('cards/verify', {'code': token.lower()})
check(code == 200 and 'eligibility' in r['member'] and 'certifications' not in r['member'], 'medical staff can scan the bare token; they see competition, not credentials')
code, r = admin.call('cards/verify', {'code': url})
check(r['member']['email'] == 'liam.tremblay@example.ca' and r['fields']['full_name'] == 'Liam Tremblay' and r['fields']['province'] == 'ON', 'administrators see everything, with flat fields for forms')
code, r = admin.call('cards/verify', {'code': url, 'scopes': ['identity']})
check('email' not in r['member'] and 'gender' not in r['member'], 'scanners can ask for less')

code, r = public.call('cards/verify', {'code': BASE + '/?mc=' + 'B' * 26})
check(code == 404 and r['code'] == 'bcp_card_unknown', 'an unknown token is refused')
code, r = public.call('cards/verify', {'code': 'hello'})
check(code == 404, 'text that is not a card is refused')

# Settings: the public view.
wp('BCP_Plugin::update_settings(array("card_public_view" => "status"));')
check('displayName' not in public.call('cards/verify', {'code': url})[1]['member'], 'setting "status": no name for the public')
wp('BCP_Plugin::update_settings(array("card_public_view" => "login"));')
r = public.call('cards/verify', {'code': url})[1]['member']
check(r == {'current': None, 'status': 'sign_in_required'}, 'setting "login": nothing but sign in')
wp('BCP_Plugin::update_settings(array("card_public_view" => "status_name"));')

# --- The page a phone camera opens --------------------------------------
code, html = public.page(url)
check(code == 200 and 'Current registered participant' in html and 'Liam T.' in html and 'BC-2025-8821' not in html, 'scan page for the public')
code, html = official.page(url)
check('BC-2025-8821' in html and 'Eligible to compete' in html, 'scan page for a signed-in official shows details')
code, html = liam.page(url)
check('This is your own card' in html and 'BC-2025-8821' in html, 'the member sees their own card details')
code, html = public.page(url + '&lang=fr')
check('Participant inscrit en règle' in html, 'the scan page in French')
code, html = public.page(BASE + '/?mc=' + 'C' * 26)
check('Not a valid Boxing Canada card' in html, 'scan page for an unknown card')

# --- Expiry and renewal: the same card follows the membership -------------
wp('$u = BCP_Store::get("s_users","u-b1"); $u["trackie"]["NSO EXPIRY"] = "2026-03-31"; BCP_Store::put("s_users","u-b1",$u);')
m = official.call('cards/verify', {'code': url})[1]['member']
check(m['current'] is False and m['status'] == 'expired', 'an expired membership shows as expired')
check('Membership expired' in public.page(url)[1], 'scan page shows expired')
wp('$u = BCP_Store::get("s_users","u-b1"); $u["trackie"]["NSO EXPIRY"] = "2027-12-31"; $u["trackie"]["MEMBER #"] = "ON-2027-CH-M-7499-000001"; BCP_Store::put("s_users","u-b1",$u);')
m = admin.call('cards/verify', {'code': url})[1]['member']
check(m['current'] and m['trackieNumber'] == 'ON-2027-CH-M-7499-000001', 'after renewal (new Trackie number) the same card shows current')

# --- Replacing a lost card ----------------------------------------------
code, res = coach.call('cards/revoke', {'cardId': mine['card']['id'], 'reason': 'x'})
check(code == 403, 'a coach cannot cancel someone else’s card')
code, res = ptso.call('cards/revoke', {'cardId': mine['card']['id'], 'reason': 'Lost', 'reissue': True})
check(code == 200 and res['newCard']['token'] != token, 'the PTSO replaces a lost card')
code, r = official.call('cards/verify', {'code': url})
check(code == 410 and r['code'] == 'bcp_card_revoked', 'the old card is refused')
check('This card has been cancelled' in public.page(url)[1], 'scan page says the card was cancelled')
check(liam.call('cards/mine', {})[1]['card']['token'] == res['newCard']['token'], 'the member sees the new card')
check(mine['card']['id'] not in liam.docs('s_cards'), 'the member no longer syncs the cancelled card')
notes = liam.docs('s_notifications')
check(any('participant card was cancelled' in n.get('text', '') for n in notes.values()), 'the member is told')
new_url = liam.call('cards/mine', {})[1]['url']

# --- Printing -----------------------------------------------------------
cid = liam.call('cards/mine', {})[1]['card']['id']
check(coach.call('cards/printed', {'cardIds': [cid]})[0] == 403, 'only administrators mark cards printed')
check(ptso.call('cards/printed', {'cardIds': [cid]})[0] == 403, 'a PTSO administrator can’t mark cards printed')
check(admin.call('cards/printed', {'cardIds': [cid]})[1]['marked'] == 1 and admin.docs('s_cards')[cid]['printedAt'], 'administrators mark cards printed')

# --- Connected apps (other websites) ------------------------------------
key = wp('list($a, $k) = BCP_Cards::create_app("Tournament Manager", array("identity", "competition", "bogus")); echo $k;').strip()
check(key.startswith('bcpk_') and len(key) > 30, 'an app key is created')
apps = json.loads(wp('echo wp_json_encode(BCP_Cards::apps());'))
check(apps[0]['scopes'] == ['identity', 'competition'] and key not in json.dumps(apps), 'only known scopes are kept, and the key itself is not stored')
code, r = public.call('cards/verify', {'code': new_url}, headers={'Authorization': 'Bearer ' + key})
check(code == 200 and r['member']['firstName'] == 'Liam' and 'eligibility' in r['member'] and 'email' not in r['member'], 'the app gets its scopes and no more')
code, r = public.call('cards/verify', {'code': new_url, 'scopes': ['identity']}, headers={'X-BCP-Key': key})
check(code == 200 and 'eligibility' not in r['member'], 'the app can ask for less (X-BCP-Key header)')
code, r = public.call('cards/verify', {'code': new_url}, headers={'X-BCP-Key': 'bcpk_wrong'})
check(code == 401, 'a wrong key is refused, not treated as public')
wp('BCP_Cards::delete_app(BCP_Cards::apps()[0]["id"]);')
check(public.call('cards/verify', {'code': new_url}, headers={'X-BCP-Key': key})[0] == 401, 'a removed app’s key stops working')

# --- Other plugins on the same website ----------------------------------
out = wp('$r = bcp_card_lookup("%s", array("identity","contact"), "Committees"); echo wp_json_encode(array($r["member"]["current"], $r["fields"]["full_name"], $r["fields"]["email"], isset($r["member"]["gender"])));' % new_url)
check(json.loads(out) == [True, 'Liam Tremblay', 'liam.tremblay@example.ca', False], 'bcp_card_lookup() fills fields for another plugin: ' + out)
out = wp('$r = bcp_card_lookup("%s"); echo is_wp_error($r) ? $r->get_error_code() : "ok";' % url)
check(out == 'bcp_card_revoked', 'bcp_card_lookup() refuses a cancelled card')
out = wp('add_action("bcp_card_scanned", function($r,$via,$actor){ echo "hook:".$via.":".$actor; }, 10, 3); bcp_card_lookup("%s", array(), "Tournament");' % new_url)
check(out == 'hook:plugin:plugin:Tournament', 'the bcp_card_scanned action fires')

# --- The scan log -------------------------------------------------------
code, res = liam.call('cards/scans?userId=u-b1')
whos = {s['who'] for s in res['scans']}
check(code == 200 and len(res['scans']) >= 10 and 'Tournament' in whos and 'Someone not signed in' in whos and 'Tournament Manager' in whos, 'the member sees who checked their card: ' + ', '.join(sorted(whos)))
check(any(s['result'] == 'revoked' for s in res['scans']) and any(s['result'] == 'expired' for s in res['scans']), 'the log keeps the result of each scan')
check(coach.call('cards/scans?userId=u-b1')[0] == 403, 'a coach cannot see someone else’s scans')
check(ptso.call('cards/scans?userId=u-b1')[0] == 200 and ptso.call('cards/scans?userId=u-b4')[0] == 403, 'the PTSO sees scans for their province only')
ips = wp('global $wpdb; echo wp_json_encode($wpdb->get_col("SELECT DISTINCT ip_hash FROM ".BCP_Cards::log_table()));')
check('127.0.0.1' not in ips and all(len(x) == 16 for x in json.loads(ips)), 'IP addresses are stored only as a hash')

# --- Rate limit for anonymous scanning ----------------------------------
clear_limits()
codes = [public.call('cards/verify', {'code': BASE + '/?mc=' + 'D' * 26})[0] for _ in range(32)]
check(codes[:30] == [404] * 30 and codes[-1] == 429, 'guessing is rate-limited after 30 tries from one device')
check(official.call('cards/verify', {'code': new_url})[0] == 200, 'signed-in scanners have their own, higher limit')
clear_limits()

print('\n%d failure(s)' % fails)
sys.exit(1 if fails else 0)
