"""Small helpers shared by the newer API tests (sessions against the local test site)."""
import http.cookiejar, json, os, re, subprocess, urllib.request, urllib.error

HERE = os.path.dirname(os.path.abspath(__file__))
BASE = 'http://localhost:8080'
API = BASE + '/wp-json/bcp/v1/'
_fails = [0]


def wp(code):
    return subprocess.run(['php', os.path.join(HERE, 'wpcli.php'), code], capture_output=True, text=True).stdout.strip()


def check(cond, msg):
    print(('PASS ' if cond else 'FAIL ') + msg)
    if not cond:
        _fails[0] += 1


def fails_count():
    return _fails[0]


def reset():
    wp('BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins(); global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'_transient%bcp_%\'"); $wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key = \'bcp_active_role\'");')


class Session:
    def __init__(self, login=None):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
        self.nonce, self.cfg = None, {}
        if login:
            self.call('login', {'login': login, 'password': 'Password123!'})
            self.reload()

    def reload(self):
        html = self.op.open(BASE + '/portal/').read().decode()
        self.nonce = re.search(r'"nonce":"([a-f0-9]+)"', html).group(1)
        m = re.search(r'"activeRole":("?[a-z]*"?|null)', html)
        self.cfg = {'activeRole': json.loads(m.group(1)) if m else None}

    def config(self):
        return self.cfg

    def call(self, path, body=None):
        data = json.dumps(body).encode() if body is not None else None
        req = urllib.request.Request(API + path, data=data, method='POST' if data is not None else 'GET')
        req.add_header('Content-Type', 'application/json')
        if self.nonce:
            req.add_header('X-WP-Nonce', self.nonce)
        try:
            r = self.op.open(req)
            return r.status, json.loads(r.read())
        except urllib.error.HTTPError as e:
            raw = e.read()
            try:
                return e.code, json.loads(raw or b'{}')
            except ValueError:
                return e.code, {}

    def docs(self, coll):
        _, res = self.call('sync?since=0')
        return {d['id']: d['data'] for d in res['docs'] if d['c'] == coll}
