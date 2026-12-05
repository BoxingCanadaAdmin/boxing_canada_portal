"""Removing an evaluation request that has no evaluator yet (Boxing Canada administrators only)."""
import json, sys
from cards_test_lib import Session, wp, check, reset, fails_count

reset()
# One unassigned request from a Square order, and one already assigned.
wp('''BCP_Store::put("s_evalIntake", "in-test1", array("id"=>"in-test1","status"=>"matched","requestId"=>"er-free1","userId"=>"u-c1","parsed"=>array("fullName"=>"Marc Belanger"),"notes"=>array(),"at"=>"2026-12-01T10:00:00Z"));
BCP_Store::put("s_evalRequests", "er-free1", array("id"=>"er-free1","programId"=>"prog-coach","levelId"=>"","requesterId"=>"u-c1","status"=>"paid","intakeId"=>"in-test1","createdAt"=>"2026-12-01T10:00:00Z","payment"=>array("provider"=>"Square","transactionId"=>"#1001","amount"=>50),"tasks"=>array(),"history"=>array()));
BCP_Store::put("s_evalRequests", "er-free2", array("id"=>"er-free2","programId"=>"prog-coach","levelId"=>"","requesterId"=>"u-c2","status"=>"paid","createdAt"=>"2026-12-01T10:00:00Z","tasks"=>array(),"history"=>array()));
BCP_Store::put("s_evalRequests", "er-taken", array("id"=>"er-taken","programId"=>"prog-coach","levelId"=>"","requesterId"=>"u-c2","status"=>"assigned","assignedEvaluatorId"=>"u-c1","createdAt"=>"2026-12-01T10:00:00Z","tasks"=>array(),"history"=>array()));''')

coach = Session('marc.belanger@example.ca')
code, res = coach.call('evals/remove', {'requestId': 'er-free1'})
check(code == 403, f'a coach can’t remove a request ({code})')

nso = Session('philippe.stlaurent@example.ca')
code, res = nso.call('evals/remove', {'requestId': 'er-taken'})
check(code == 400 and 'evaluator' in res.get('message', ''), f'a request with an evaluator can’t be removed ({code} {res.get("message")})')
check('er-taken' in nso.docs('s_evalRequests'), 'the assigned request is still there')

code, res = nso.call('evals/remove', {'requestId': 'er-free1', 'reopenOrder': True})
check(code == 200 and res.get('reopened') is True, f'unassigned request removed and its order reopened ({code} {res})')
check('er-free1' not in nso.docs('s_evalRequests'), 'the removed request is gone from sync')
intake = json.loads(wp('echo wp_json_encode(BCP_Store::get("s_evalIntake","in-test1"));'))
check(intake['status'] == 'review' and not intake.get('requestId'), f'the Square order is back to match ({intake["status"]})')

code, res = nso.call('evals/remove', {'requestId': 'er-free2'})
check(code == 200 and res.get('reopened') is False, 'a request with no Square order is removed')
code, res = nso.call('evals/remove', {'requestId': 'er-free2'})
check(code == 404, 'removing it again says not found')

print(f'{fails_count()} failure(s)')
sys.exit(1 if fails_count() else 0)
