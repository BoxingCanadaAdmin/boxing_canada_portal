"""Test evaluation requests: a real coach's records, no payment, and the coach kept out of it."""
import json, sys
from cards_test_lib import Session, wp, check, reset, fails_count


def get(coll, id_):
    raw = wp(f'echo wp_json_encode(BCP_Store::get("{coll}", "{id_}"));')
    return json.loads(raw) if raw and raw != 'null' else None


def write(s, coll, doc):
    _, res = s.call('write', {'ops': [{'c': coll, 'id': doc['id'], 'data': doc}]})
    return res['results'][0]


reset()
certs_before = get('s_users', 'u-c4').get('certs')
nso = Session('philippe.stlaurent@example.ca')
coach = Session('priya.shah@example.ca')
ev = Session('sarah.lin@example.ca')

code, res = coach.call('evals/test', {'userId': 'u-c4', 'levelId': 'lv-cc'})
check(code == 403, f'only Boxing Canada can create a test request ({code})')
code, res = nso.call('evals/test', {'userId': 'u-c4', 'levelId': 'nope'})
check(code == 400, 'a level is required')

code, res = nso.call('evals/test', {'userId': 'u-c4', 'levelId': 'lv-cc'})
check(code == 200 and res.get('requestId'), f'test request created ({code})')
rid = res['requestId']
r = get('s_evalRequests', rid)
check(r['test'] is True and r['coachInvolved'] is False and r['status'] == 'paid', 'it is a paid-status test request, coach not involved')
check(r['nccp'] == '6630481', f'it uses the coach’s real NCCP # ({r["nccp"]})')
check(r['payment']['amount'] == 0 and r['payment']['provider'] == 'Test', 'nothing was paid')
intake = get('s_evalIntake', r['intakeId'])
check(intake and intake['source'] == 'test' and intake['requestId'] == rid, 'it shows in the order list as a test')
check(not any(n['to'] == 'u-c4' for n in coach.docs('s_notifications').values()), 'the coach got no notification')
check(rid not in coach.docs('s_evalRequests'), 'the coach can’t see the test request')

# Assign an evaluator: their email is marked TEST.
r['assignedEvaluatorId'] = 'u-c2'; r['status'] = 'assigned'
out = write(nso, 's_evalRequests', r)
check(out['status'] == 'ok', 'evaluator assigned')
mails = [m for m in nso.docs('s_outbox').values() if m.get('requestId') == rid and m.get('kind') == 'eval_assigned']
check(mails and mails[0]['subject'].startswith('[TEST]') and 'DEMANDE D’ÉVALUATION TEST' in mails[0]['body'], 'the evaluator’s assignment email is marked TEST (in French: an evaluator in Québec)')

# The evaluator emails the coach: it comes back to the evaluator.
check(rid in ev.docs('s_evalRequests'), 'the evaluator sees the request')
write(ev, 's_outbox', {'id': 'mail-t1', 'kind': 'eval_ready', 'requestId': rid, 'to': 'priya.shah@example.ca', 'userId': 'u-c4', 'subject': 'You’re ready', 'body': 'Hello'})
m = get('s_outbox', 'mail-t1')
check(m['to'] == 'sarah.lin@example.ca' and m['subject'].startswith('[TEST, serait envoyé à Priya Shah]'), f'email to the coach went to the evaluator ({m["to"]}: {m["subject"]})')

# Certifying doesn't change the coach's record.
r = get('s_evalRequests', rid)
r['status'] = 'completed'; r['outcome'] = {'result': 'certified', 'by': 'u-c2', 'date': '2026-12-05', 'at': '2026-12-05T12:00:00Z'}
write(ev, 's_evalRequests', r)
r = get('s_evalRequests', rid)
check(r['status'] == 'completed', 'the evaluator completed the test evaluation')
check(get('s_users', 'u-c4').get('certs') == certs_before, 'the coach’s certification didn’t change')
check(not r.get('cardMail'), 'no membership card task')

# Removing it at any stage.
code, res = nso.call('evals/remove', {'requestId': rid})
check(code == 200, f'a completed test request can be removed ({code})')
check(get('s_evalRequests', rid) is None, 'it is gone')

# With the coach's agreement, they see it.
code, res = nso.call('evals/test', {'userId': 'u-c4', 'levelId': 'lv-cc', 'includeCoach': True})
rid2 = res['requestId']
check(rid2 in coach.docs('s_evalRequests'), 'a coach who agreed to help can see the test request')
check(any(n['to'] == 'u-c4' for n in coach.docs('s_notifications').values()), 'and was notified')

print(f'{fails_count()} failure(s)')
sys.exit(1 if fails_count() else 0)
