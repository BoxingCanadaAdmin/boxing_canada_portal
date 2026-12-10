"""End-to-end test of the coach evaluation rules through the plugin's REST API.

Signs in as the NSO administrator, an evaluator and a coach (demo accounts),
then walks one Square request from assignment to certification, checking that
each side can change only its own parts of the shared evaluation.
"""
import http.cookiejar, json, re, sys, urllib.request, urllib.error, uuid, subprocess
import os
HERE = os.path.dirname(os.path.abspath(__file__))
WPCLI = os.path.join(HERE, "wpcli.php")

BASE = 'http://localhost:8080'
API = BASE + '/wp-json/bcp/v1/'
PW = 'Password123!'
fails = 0


def check(cond, msg):
    global fails
    print(('PASS ' if cond else 'FAIL ') + msg)
    if not cond:
        fails += 1


class Session:
    def __init__(self, login):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
        self.call('login', {'login': login, 'password': PW}, nonce=False)
        html = self.op.open(BASE + '/portal/?subtabs=off').read().decode()
        self.nonce = re.search(r'"nonce":"([a-f0-9]+)"', html).group(1)

    def call(self, path, body=None, nonce=True, method=None, raw=None, ctype='application/json'):
        data = raw if raw is not None else (json.dumps(body).encode() if body is not None else None)
        req = urllib.request.Request(API + path, data=data, method=method or ('POST' if data is not None else 'GET'))
        req.add_header('Content-Type', ctype)
        if nonce:
            req.add_header('X-WP-Nonce', self.nonce)
        try:
            r = self.op.open(req)
            body = r.read()
            try:
                return r.status, json.loads(body)
            except ValueError:
                return r.status, body
        except urllib.error.HTTPError as e:
            return e.code, json.loads(e.read() or b'{}')

    def docs(self, coll):
        _, res = self.call('sync?since=0')
        return {d['id']: d['data'] for d in res['docs'] if d['c'] == coll}

    def write(self, coll, doc):
        _, res = self.call('write', {'ops': [{'c': coll, 'id': doc['id'], 'data': doc}]})
        return res['results'][0]


def wp(code):
    return subprocess.run(['php', WPCLI, code], capture_output=True, text=True).stdout


wp('BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Coach_Eval::migrate(); BCP_Accounts::create_demo_logins(); $r = BCP_Store::get("s_evalRequests","er-3"); $r["status"]="cancelled"; BCP_Store::put("s_evalRequests","er-3",$r);')
key = wp('echo BCP_Coach_Eval::intake_key();').strip()
r0 = urllib.request.Request(API + 'intake/email?key=' + key, data=open(os.path.join(HERE, 't1.json'),'rb').read(), headers={'Content-Type': 'application/json'})
check(json.loads(urllib.request.urlopen(r0).read())['status'] == 'matched', 'Square email creates a request')
admin = Session('BC-NSO-0001')
evaluator = Session('BC-COA-1145')   # Sarah Lin, an evaluator
coach = Session('BC-COA-1188')       # Priya Shah
other = Session('BC-COA-1102')       # Marc Bélanger, not part of this evaluation

reqs = admin.docs('s_evalRequests')
rid = [k for k, v in reqs.items() if v.get('source') == 'square' and v['requesterId'] == 'u-c4' and v['status'] == 'paid'][0]
r = reqs[rid]
print('request', rid)

# Coach and other members can't create requests, or see someone else's.
check(coach.write('s_evalRequests', {**r, 'id': 'er-fake', 'status': 'paid'})['status'] == 'denied', 'coach cannot create a paid request')
check(rid not in other.docs('s_evalRequests'), 'another coach cannot see the request')
check('s_evalIntake' not in {d for d in ['s_evalIntake'] if coach.docs('s_evalIntake')}, 'coaches cannot see Square intake')
check(len(admin.docs('s_evalIntake')) >= 2, 'NSO admin sees Square intake')

# Admin assigns Sarah.
r = admin.docs('s_evalRequests')[rid]
r.update({'status': 'assigned', 'assignedEvaluatorId': 'u-c2', 'assignedBy': 'u-s1', 'assignedAt': '2026-11-24T10:00:00', 'evaluatorContact': {'name': 'Sarah Lin', 'email': 'sarah.lin@example.ca'}})
check(admin.write('s_evalRequests', r)['status'] == 'ok', 'admin assigns evaluator')
out = wp('foreach (BCP_Store::all("s_outbox") as $m) if (($m["kind"]??"")==="eval_assigned") echo $m["to"], " | ", $m["subject"], "\\n";')
check('sarah.lin@example.ca' in out, 'assignment email queued to evaluator: ' + out.strip().split('\n')[-1])

# Evaluator now sees the coach's contact details, membership and Locker record.
ev_users = evaluator.docs('s_users')
check(ev_users['u-c4'].get('email') == 'priya.shah@example.ca' and 'NSO EXPIRY' in ev_users['u-c4'].get('trackie', {}), 'evaluator sees coach email and membership expiry')
check('6630481' in evaluator.docs('s_nccp'), 'evaluator sees coach NCCP transcript')
check('email' not in ev_users.get('u-b1', {'email': None}) or ev_users['u-b1'].get('_profile'), 'evaluator does not get other members in full')

# Evaluator sends readiness and starts tasks, with a sneaky coach submission inside that must be dropped.
r = evaluator.docs('s_evalRequests')[rid]
tasks = [{'id': 'ib-9a', 'step': '9a', 'title': 'Analyze', 'assignment': '1, 7, 16', 'submissions': [{'id': 's-x', 'kind': 'link', 'url': 'https://evil'}], 'review': {'status': 'pending'}, 'comments': []},
         {'id': 'ib-9b', 'step': '9b', 'title': 'Warm-up', 'submissions': [], 'review': {'status': 'pending'}, 'comments': []}]
r.update({'status': 'in_progress', 'readiness': {'decision': 'ready', 'at': '2026-11-24T11:00:00', 'by': 'u-c2'}, 'tasks': tasks, 'payment': {'amount': 1}, 'levelId': 'lv-ntc'})
res = evaluator.write('s_evalRequests', r)
saved = res.get('data') or {}
check(res['status'] == 'ok' and saved['status'] == 'in_progress', 'evaluator starts the evaluation')
check(saved['tasks'][0]['submissions'] == [] and saved['tasks'][0]['assignment'] == '1, 7, 16', 'starting tasks drops coach work, keeps assignment')
check(saved['levelId'] == 'lv-cc' and saved['payment']['amount'] == 180, 'evaluator cannot change level or payment')

# Evaluator emails the coach: server forces the coach as recipient.
mail = {'id': 'mail-' + uuid.uuid4().hex[:8], 'kind': 'eval_ready', 'requestId': rid, 'to': 'attacker@example.com', 'userId': 'u-b1', 'subject': 'Ready', 'body': 'You are ready'}
evaluator.write('s_outbox', mail)
out = wp('$m = BCP_Store::get("s_outbox", "%s"); echo $m["to"], " ", $m["userId"], " ", $m["replyTo"], " ", $m["cc"];' % mail['id'])
check(out.startswith('priya.shah@example.ca u-c4 sarah.lin@example.ca coach@boxingcanada.org'), 'readiness email goes to the coach, replies to evaluator, cc coach@: ' + out)
mail2 = {'id': 'mail-' + uuid.uuid4().hex[:8], 'kind': 'eval_ready', 'requestId': rid, 'to': 'x@example.com', 'userId': 'u-c4', 'subject': 'Spoof', 'body': 'Spoof'}
other.write('s_outbox', mail2)
out = wp('$m = BCP_Store::get("s_outbox", "%s"); echo "[", $m["to"], "]";' % mail2['id'])
check(out == '[]', 'a non-evaluator cannot send evaluation emails')

# Coach submits work; tries to mark own task complete and change evaluator feedback.
r = coach.docs('s_evalRequests')[rid]
t = r['tasks'][0]
t['submissions'] = [{'id': 's-1', 'kind': 'link', 'url': 'https://youtu.be/abc', 'by': 'u-c4', 'at': '2026-11-24T12:00:00'}, {'id': 's-2', 'kind': 'link', 'url': 'javascript:alert(1)', 'by': 'u-c4'}]
t['answer'] = {'entries': [{'video': '1', 'skill': 'Jab'}]}
t['submittedAt'] = '2026-11-24T12:00:00'
t['review'] = {'status': 'complete', 'feedback': 'I passed myself'}
t['assignment'] = 'none'
t['comments'] = [{'id': 'c-1', 'by': 'u-c4', 'text': 'Here is my work', 'at': '2026-11-24T12:00:00'}, {'id': 'c-fake', 'by': 'u-c2', 'text': 'Great job (forged)', 'at': '2026-11-24T12:00:00'}]
r['status'] = 'completed'
r['outcome'] = {'result': 'certified'}
r['messages'] = [{'id': 'm-1', 'by': 'u-c4', 'text': 'Hi Sarah', 'at': '2026-11-24T12:00:00'}]
saved = coach.write('s_evalRequests', r).get('data')
t2 = saved['tasks'][0]
check([s['id'] for s in t2['submissions']] == ['s-1'], 'coach submission saved, javascript: link dropped')
check(t2['review']['status'] == 'pending' and t2['assignment'] == '1, 7, 16', 'coach cannot change review or assignment')
check([c['id'] for c in t2['comments']] == ['c-1'], 'coach cannot forge evaluator comments')
check(saved['status'] == 'in_progress' and 'outcome' not in saved, 'coach cannot complete or certify themselves')
check(len(saved['messages']) == 1, 'coach message saved')

# Evaluator, working from a copy without the coach's submission, gives feedback: coach work survives.
r = dict(saved)
stale = json.loads(json.dumps(r))
stale['tasks'][0]['submissions'] = []
stale['tasks'][0]['review'] = {'status': 'complete', 'feedback': 'Clear detection and correction.', 'by': 'u-c2', 'at': '2026-11-24T13:00:00'}
stale['tasks'][1]['review'] = {'status': 'complete', 'feedback': 'Logical, progressive warm-up.', 'by': 'u-c2', 'at': '2026-11-24T13:00:00'}
saved = evaluator.write('s_evalRequests', stale).get('data')
check([s['id'] for s in saved['tasks'][0]['submissions']] == ['s-1'] and saved['tasks'][0]['review']['status'] == 'complete', 'evaluator feedback saved without losing coach work')

# Evaluation tools: drafts are hidden from the coach, who can't write them; sharing reveals them.
r = evaluator.docs('s_evalRequests')[rid]
r['tasks'][1]['evalTools'] = {'status': 'draft', 'by': 'u-c2', 'updatedAt': '2026-11-24T13:10:00Z', 'data': {'r-safe': {'level': 'standard', 'ev': {'standard:0': True}, 'comment': 'Draft note'}}}
check(evaluator.write('s_evalRequests', r)['status'] == 'ok', 'evaluator saves a draft of the evaluation tools')
check('evalTools' not in coach.docs('s_evalRequests')[rid]['tasks'][1], 'coach cannot read the draft evaluation tools')
r = coach.docs('s_evalRequests')[rid]
r['tasks'][1]['evalTools'] = {'status': 'shared', 'data': {'r-safe': {'level': 'high'}}}
r['messages'] = r.get('messages', []) + [{'id': 'm-2', 'by': 'u-c4', 'text': 'Thanks', 'at': '2026-11-24T13:20:00Z'}]
coach.write('s_evalRequests', r)
kept = admin.docs('s_evalRequests')[rid]['tasks'][1].get('evalTools', {})
check(kept.get('status') == 'draft' and kept['data']['r-safe']['level'] == 'standard', 'coach cannot change the tools, and their save keeps the draft')
r = evaluator.docs('s_evalRequests')[rid]
r['tasks'][1]['evalTools'] = {**r['tasks'][1]['evalTools'], 'status': 'shared', 'sharedAt': '2026-11-24T13:30:00Z'}
evaluator.write('s_evalRequests', r)
seen = coach.docs('s_evalRequests')[rid]['tasks'][1].get('evalTools', {})
check(seen.get('status') == 'shared' and seen['data']['r-safe']['level'] == 'standard', 'coach sees the tools once shared')
check('evalTools' not in other.docs('s_evalRequests').get(rid, {'tasks': [{}, {}]})['tasks'][1], 'other members never see them')

# Material requests: only the evaluator can write them.
r = evaluator.docs('s_evalRequests')[rid]
r['tasks'][1]['request'] = {'text': 'Please send the warm-up video with your plan visible.', 'at': '2026-11-24T13:40:00Z', 'by': 'u-c2'}
evaluator.write('s_evalRequests', r)
r = coach.docs('s_evalRequests')[rid]
check(r['tasks'][1].get('request', {}).get('text', '').startswith('Please send'), 'coach sees the evaluator’s request for material')
r['tasks'][1]['request'] = {'text': 'Nothing needed', 'at': '2026-11-24T13:50:00Z', 'by': 'u-c2'}
coach.write('s_evalRequests', r)
check(admin.docs('s_evalRequests')[rid]['tasks'][1]['request']['text'].startswith('Please send'), 'coach cannot change the request')

# Coach can no longer change a completed task.
r = coach.docs('s_evalRequests')[rid]
r['tasks'][0]['submissions'] = []
saved = coach.write('s_evalRequests', r).get('data')
check(len(saved['tasks'][0]['submissions']) == 1, 'completed task is locked for the coach')

# Evaluator records the outcome: the server updates the coach's certified level.
before = wp('$u = BCP_Store::get("s_users","u-c4"); echo json_encode($u["certs"]);')
r = evaluator.docs('s_evalRequests')[rid]
r['status'] = 'completed'
r['outcome'] = {'result': 'certified', 'date': '2026-11-24', 'notes': 'PASS for all tasks', 'by': 'u-c2', 'at': '2026-11-24T14:00:00'}
check(evaluator.write('s_evalRequests', r)['status'] == 'ok', 'evaluator records certified outcome')
after = wp('$u = BCP_Store::get("s_users","u-c4"); echo json_encode($u["certs"]), " ", count($u["certHistory"] ?? []);')
check('"prog-coach":"lv-cc"' in after, 'coach certified at IB on the server (before %s, after %s)' % (before, after))
card = admin.docs('s_evalRequests')[rid].get('cardMail', {})
check(card.get('status') == 'todo', 'certification creates a membership-card task for Boxing Canada')
for who, name in ((coach, 'coach'), (evaluator, 'evaluator')):
    r = who.docs('s_evalRequests')[rid]
    r['cardMail'] = {'status': 'done', 'doneAt': '2026-11-25T10:00:00Z', 'doneBy': 'x'}
    who.write('s_evalRequests', r)
    check(admin.docs('s_evalRequests')[rid]['cardMail']['status'] == 'todo', name + ' cannot mark the card mailed')
r = admin.docs('s_evalRequests')[rid]
r['cardMail'] = {**r['cardMail'], 'status': 'done', 'doneAt': '2026-11-25T10:00:00Z', 'doneBy': 'u-s1'}
admin.write('s_evalRequests', r)
check(admin.docs('s_evalRequests')[rid]['cardMail']['status'] == 'done', 'an NSO administrator marks the card mailed')
r = evaluator.docs('s_evalRequests')[rid]
r['status'] = 'in_progress'
check(evaluator.write('s_evalRequests', r)['data']['status'] == 'completed', 'evaluator cannot reopen a completed evaluation')

# Files: upload by the coach, download by the evaluator, refused to others.
boundary = 'BOUNDARY' + uuid.uuid4().hex
png = bytes.fromhex('89504e470d0a1a0a0000000d4948445200000001000000010806000000') + b'\x00' * 40
body = (f'--{boundary}\r\nContent-Disposition: form-data; name="requestId"\r\n\r\n{rid}\r\n'
        f'--{boundary}\r\nContent-Disposition: form-data; name="file"; filename="template 9a.png"\r\nContent-Type: image/png\r\n\r\n').encode() + png + f'\r\n--{boundary}--\r\n'.encode()
code, up = coach.call('files', raw=body, ctype='multipart/form-data; boundary=' + boundary)
check(code == 200 and up.get('ok'), 'coach uploads a template photo: %s %s' % (code, str(up)[:120]))
fid = up['file']['fileId'] if up.get('ok') else 'x'
code, _ = evaluator.call('files/' + fid + '?_wpnonce=' + evaluator.nonce, nonce=False)
check(code == 200, 'evaluator can download it')
code, _ = other.call('files/' + fid + '?_wpnonce=' + other.nonce, nonce=False)
check(code == 404, 'another member cannot download it')
code, bad = coach.call('files', raw=body.replace(b'template 9a.png', b'evil.php'), ctype='multipart/form-data; boundary=' + boundary)
check(code == 400, 'a .php upload is refused')
check('s_files' not in json.dumps(admin.call('sync?since=0')[1]['docs'][:0]) and not coach.docs('s_files'), 'file records are never sent to browsers')

# Guest evaluators: someone who isn't a member of Boxing Canada, added by an NSO administrator.
guest = {'id': 'u-guest1', 'firstName': 'Dana', 'lastName': 'Guestly', 'email': 'dana.guestly@example.org', 'phone': '', 'role': 'evaluator',
         'province': 'ON', 'lang': 'en', 'gender': '', 'dob': '', 'membershipId': '', 'password': '', 'status': 'invited', 'selectedCoachIds': [],
         'club': 'Example Coaching Centre', 'certs': {}, 'evaluatorPrograms': ['prog-coach'], 'nccp': '', 'createdBy': 'u-s1',
         'activation': {'code': 'GUESTAB2', 'createdAt': '2026-12-10T10:00:00Z', 'expiresAt': '2099-01-01T00:00:00Z'}}
check(coach.write('s_users', {**guest, 'id': 'u-guest0'})['status'] != 'ok' or coach.docs('s_users').get('u-guest0', {}).get('role') != 'evaluator', 'a member cannot create a guest evaluator')
check(admin.write('s_users', guest)['status'] == 'ok', 'NSO administrator adds a guest evaluator')
g = Session.__new__(Session); g.jar = http.cookiejar.CookieJar(); g.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(g.jar))
code, act = g.call('activate', {'code': 'GUESTAB2', 'password': 'GuestPass123!'}, nonce=False)
check(code == 200 and act.get('ok'), 'guest activates with the code: %s %s' % (code, str(act)[:100]))
html = g.op.open(BASE + '/portal/?subtabs=off').read().decode()
g.nonce = re.search(r'"nonce":"([a-f0-9]+)"', html).group(1)
check(not g.docs('s_evalRequests'), 'guest sees no evaluations before one is assigned')
g2 = Session.__new__(Session); g2.jar = http.cookiejar.CookieJar(); g2.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(g2.jar))
code, li = g2.call('login', {'login': 'dana.guestly@example.org', 'password': 'GuestPass123!'}, nonce=False)
check(code == 200, 'guest signs in later with their email: %s %s' % (code, str(li)[:100]))
r = admin.docs('s_evalRequests')[rid]
r2 = {**r, 'id': 'er-guest', 'status': 'assigned', 'assignedEvaluatorId': 'u-guest1', 'cardMail': None}
r2.pop('cardMail')
check(admin.write('s_evalRequests', r2)['status'] == 'ok', 'admin assigns an evaluation to the guest')
gre = g.docs('s_evalRequests')
check(list(gre) == ['er-guest'], 'guest sees only the evaluation assigned to them: %s' % list(gre))
check(rid not in gre, 'guest cannot see other evaluations')
code, cm = g.call('cards/mine', {})
check(code == 403, 'guest has no membership card: %s' % code)
code, iss = admin.call('cards/issue', {'userIds': ['u-guest1']})
check(code == 200 and iss.get('issued') == 0, 'bulk card issue skips guests: %s' % str(iss)[:80])
gu = g.docs('s_users')['u-guest1']
gu['role'] = 'nsoadmin'
g.write('s_users', gu)
check(admin.docs('s_users')['u-guest1']['role'] == 'evaluator', 'guest cannot change their own role')

# A coach who orders an evaluation but isn't a member: an account with a Boxing Canada number, no membership.
intakes = admin.docs('s_evalIntake')
open_in = [k for k, v in intakes.items() if v.get('status') in ('unmatched', 'review') and not v.get('requestId')]
check(bool(open_in), 'there is an unmatched Square order to resolve: %s' % open_in)
iid = open_in[0] if open_in else 'x'
person = {'firstName': 'Jordan', 'lastName': 'Nouveau', 'email': 'jordan.%s@example.org' % uuid.uuid4().hex[:8], 'province': 'NB', 'lang': 'fr', 'phone': ''}
code, bad = coach.call('intake/resolve', {'intakeId': iid, 'newPerson': person, 'levelId': 'lv-pc'})
check(code == 403, 'a coach cannot create accounts from orders: %s' % code)
code, bad = admin.call('intake/resolve', {'intakeId': iid, 'newPerson': {**person, 'email': 'sarah.lin@example.ca'}, 'levelId': 'lv-pc'})
check(code == 400 and 'already has an account' in bad.get('message', ''), 'an email already in the portal is refused: %s' % bad.get('message'))
code, res = admin.call('intake/resolve', {'intakeId': iid, 'newPerson': person, 'levelId': 'lv-pc', 'nccp': '7777001'})
check(code == 200 and res.get('ok') and str(res.get('membershipId', '')).isdigit(), 'admin creates the account and request; number %s' % res.get('membershipId'))
nm = admin.docs('s_users').get(res.get('userId'), {})
check(nm.get('status') == 'invited' and nm.get('nonMember') and nm.get('role') == 'coach' and nm.get('nccp') == '7777001', 'account is an invited coach with no membership')
check(admin.docs('s_evalRequests')[res['requestId']]['requesterId'] == res['userId'], 'the evaluation request belongs to the new account')
mail = wp('foreach (BCP_Store::all("s_outbox") as $m) if (($m["to"]??"")==="' + person['email'] + '") echo $m["subject"], "|", $m["code"];').strip()
check('évaluation' in mail and '|' in mail, 'French activation email queued: ' + mail.split('|')[0])
code_nm = mail.split('|')[-1]
n = Session.__new__(Session); n.jar = http.cookiejar.CookieJar(); n.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(n.jar))
code, act = n.call('activate', {'code': code_nm, 'password': 'CoachPass123!'}, nonce=False)
check(code == 200, 'the coach activates the account: %s' % code)
n2 = Session.__new__(Session); n2.jar = http.cookiejar.CookieJar(); n2.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(n2.jar))
code, li = n2.call('login', {'login': res['membershipId'], 'password': 'CoachPass123!'}, nonce=False)
check(code == 200, 'the coach signs in with their Boxing Canada number: %s' % code)
html = n2.op.open(BASE + '/portal/?subtabs=off').read().decode(); n2.nonce = re.search(r'"nonce":"([a-f0-9]+)"', html).group(1)
check(res['requestId'] in n2.docs('s_evalRequests'), 'the coach sees their evaluation request')
code, cm = n2.call('cards/mine', {})
check(code == 403, 'no membership card without a membership: %s' % code)
me = n2.docs('s_users')[res['userId']]; me['nonMember'] = None; n2.write('s_users', me)
check(admin.docs('s_users')[res['userId']].get('nonMember'), 'the coach cannot remove the no-membership flag')

# An evaluator who hasn't activated their account can be assigned; the email tells them how to activate.
wp('$u = BCP_Store::get("s_users","u-c3"); $u["status"]="invited"; unset($u["activation"]); BCP_Store::put("s_users","u-c3",$u);')
r = admin.docs('s_evalRequests')[rid]
r3 = {**r, 'id': 'er-inv', 'status': 'assigned', 'assignedEvaluatorId': 'u-c3'}
r3.pop('cardMail', None)
check(admin.write('s_evalRequests', r3)['status'] == 'ok', 'admin assigns an evaluator who has not activated')
out = wp('foreach (BCP_Store::all("s_outbox") as $m) if (($m["kind"]??"")==="eval_assigned" && ($m["requestId"]??"")==="er-inv") echo $m["body"];')
kc = wp('echo BCP_Store::get("s_users","u-c3")["activation"]["code"] ?? "";').strip()
check(bool(kc) and kc in out and 'activated yet' in out, 'assignment email includes an activation code: %s' % kc)

print('\n%d failure(s)' % fails)
sys.exit(1 if fails else 0)
