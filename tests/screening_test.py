"""Screening Policy rules through the plugin's REST API.

Who can see screening records and files, what a member may change on their own record (answers and
new files only), and that reviewed files stay on record. Run against the test site (see README).
"""
import http.cookiejar, json, os, re, subprocess, sys, urllib.error, urllib.request, uuid

HERE = os.path.dirname(os.path.abspath(__file__))
BASE = 'http://localhost:8080'
API = BASE + '/wp-json/bcp/v1/'
_fails = [0]


def wp(code):
    return subprocess.run(['php', os.path.join(HERE, 'wpcli.php'), code], capture_output=True, text=True).stdout


def check(cond, msg):
    print(('PASS ' if cond else 'FAIL ') + msg)
    if not cond:
        _fails[0] += 1


def fails_count():
    return _fails[0]


class Session:
    def __init__(self, login):
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.nonce = None
        self.call('login', {'login': login, 'password': 'Password123!'})
        html = self.op.open(BASE + '/portal/').read().decode()
        self.nonce = re.search(r'"nonce":"([a-f0-9]+)"', html).group(1)

    def call(self, path, body=None, method=None, raw=None, ctype='application/json'):
        data = raw if raw is not None else (json.dumps(body).encode() if body is not None else None)
        req = urllib.request.Request(API + path, data=data, method=method or ('POST' if data is not None else 'GET'))
        req.add_header('Content-Type', ctype)
        if self.nonce:
            req.add_header('X-WP-Nonce', self.nonce)
        try:
            r = self.op.open(req)
            body = r.read()
            try:
                return r.status, json.loads(body)
            except ValueError:
                return r.status, body
        except urllib.error.HTTPError as e:
            raw = e.read()
            try:
                return e.code, json.loads(raw or b'{}')
            except ValueError:
                return e.code, {}

    def docs(self, coll):
        _, res = self.call('sync?since=0')
        return {d['id']: d['data'] for d in res['docs'] if d['c'] == coll}

    def write(self, coll, doc):
        _, res = self.call('write', {'ops': [{'c': coll, 'id': doc['id'], 'data': doc}]})
        return res['results'][0]


wp('BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins();')
os.environ['BCP_SCREEN_FX'] = os.path.join(HERE, 'fixtures', 'screening-demo.json')
wp('foreach (json_decode(file_get_contents(getenv("BCP_SCREEN_FX")), true) as $x) { BCP_Store::put("s_screening", $x["id"], $x); }')  # a Level 3 coach partway through, and a staff member who hasn't answered yet
wp('$x = BCP_Store::get("s_screening","u-c1"); $x["internalNote"] = "admin only"; BCP_Store::put("s_screening","u-c1",$x);')

admin = Session('BC-NSO-0001')
marc = Session('BC-COA-1102')    # Marc Bélanger: in screening (demo)
sarah = Session('BC-COA-1145')   # Sarah Lin: not in screening
ptso = Session('BC-PTSO-4405')   # Claire Vance, PTSO

# Reading
a = admin.docs('s_screening')
check(set(a) >= {'u-c1', 'u-s1'}, 'NSO admin sees every screening record')
check(a['u-c1'].get('internalNote') == 'admin only', 'NSO admin sees the internal note')
m = marc.docs('s_screening')
check(list(m) == ['u-c1'], 'a member sees only their own screening record')
check('internalNote' not in m['u-c1'], 'the member never sees the internal note')
check(sarah.docs('s_screening') == {}, 'a member not in screening sees none')
check(ptso.docs('s_screening') == {}, 'a PTSO administrator sees none')

# A member may answer the questions, nothing else
mine = m['u-c1']
mine.pop('_o', None)
w = marc.write('s_screening', {**mine, 'answers': {**mine['answers'], 'fullTime': 'yes'}, 'levelOverride': 1, 'decision': {'outcome': 'passed'}, 'abstractRequested': False,
                                'items': {**mine['items'], 'epic': {**mine['items']['epic'], 'status': 'approved', 'expiresAt': '2099-01-01'}}})
check(w['status'] != 'denied', 'member can save their answers')
s = admin.docs('s_screening')['u-c1']
check(s['answers']['fullTime'] == 'yes', 'answers are saved')
check(not s.get('levelOverride') and not s.get('decision'), 'member cannot set their level or the decision')
check(s['items']['epic']['status'] == 'rejected' and 'expiresAt' not in s['items']['epic'], 'member cannot approve their own document')
check(marc.write('s_screening', {'id': 'u-c1x', 'userId': 'u-c1x', 'items': {}})['status'] == 'denied', 'member cannot create a screening record')
check(sarah.write('s_screening', {**s, 'answers': {}})['status'] == 'denied', 'another member cannot change someone else’s record')


def upload(sess, who, name='epic.pdf'):
    b = uuid.uuid4().hex
    body = (f'--{b}\r\nContent-Disposition: form-data; name="screeningFor"\r\n\r\n{who}\r\n'
            f'--{b}\r\nContent-Disposition: form-data; name="file"; filename="{name}"\r\nContent-Type: application/pdf\r\n\r\n').encode() + b'%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n' + f'\r\n--{b}--\r\n'.encode()
    return sess.call('files', raw=body, ctype='multipart/form-data; boundary=' + b)


st, r = upload(sarah, 'u-c1')
check(st == 403, 'another member cannot upload into someone’s screening')
st, r = upload(sarah, 'u-o2')
check(st == 403, 'no uploads for people who are not in screening')
st, r = upload(marc, 'u-c1')
check(st == 200 and r.get('ok'), 'member uploads a screening document')
fid = r['file']['fileId']

cur = marc.docs('s_screening')['u-c1']; cur.pop('_o', None)
epic = cur['items']['epic']
new_subs = epic['submissions'] + [{'id': 'sub-new', 'fileId': fid, 'name': 'x'}, {'id': 'sub-fake', 'fileId': 'abcdefgh12345678', 'name': 'not mine'}]
marc.write('s_screening', {**cur, 'items': {**cur['items'], 'epic': {**epic, 'submissions': new_subs}}})
e = admin.docs('s_screening')['u-c1']['items']['epic']
ids = [x['id'] for x in e['submissions']]
check('sub-new' in ids and 'sub-fake' not in ids, 'only files the member uploaded for screening can be attached')
check(e['status'] == 'submitted', 'a new file puts the requirement back in the review queue')
check(any(x['id'] == 'sub-e1' for x in e['submissions']), 'the reviewed file stays on record')

# Reviewed files cannot be withdrawn
cur = marc.docs('s_screening')['u-c1']; cur.pop('_o', None)
app = cur['items']['application']
marc.write('s_screening', {**cur, 'items': {**cur['items'], 'application': {**app, 'submissions': []}}})
check(len(admin.docs('s_screening')['u-c1']['items']['application']['submissions']) == 1, 'member cannot remove a reviewed file')

# Files: the member and Boxing Canada only
st, _ = marc.call('files/' + fid, method='GET')
check(st == 200, 'member opens their own screening file')
st, _ = admin.call('files/' + fid, method='GET')
check(st == 200, 'NSO admin opens the file')
st, _ = sarah.call('files/' + fid, method='GET')
check(st == 404, 'another member cannot open it')
st, _ = ptso.call('files/' + fid, method='GET')
check(st == 404, 'a PTSO administrator cannot open it')

# Admin approves; the member can no longer delete the file
s = admin.docs('s_screening')['u-c1']; s.pop('_o', None)
s['items']['epic'].update({'status': 'approved', 'lastDecision': 'approved', 'reviewedAt': '2999-01-01T00:00:00Z', 'approvedAt': '2026-12-01T00:00:00Z', 'expiresAt': '2029-12-01'})
check(admin.write('s_screening', s)['status'] != 'denied', 'NSO admin records an approval')
st, _ = marc.call('files/' + fid, method='DELETE')
check(st == 403, 'member cannot delete a reviewed file')

# Settings: Boxing Canada only
check(ptso.write('meta', {'id': 'screeningConfig', 'links': {'epic': 'https://example.com'}})['status'] == 'denied', 'PTSO cannot change screening links')

print('FAILED' if fails_count() else 'ALL PASSED', fails_count())
sys.exit(1 if fails_count() else 0)
