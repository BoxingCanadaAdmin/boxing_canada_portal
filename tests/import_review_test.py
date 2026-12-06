"""Imported records matched by hand: who can see and change them."""
import json, sys
from cards_test_lib import Session, wp, check, reset, fails_count

reset()
wp('BCP_Store::put("s_importReview", "ir-t1", array("id"=>"ir-t1","kind"=>"cssp","key"=>"someone@example.com","name"=>"Some One","email"=>"someone@example.com","state"=>"open"));')
nso = Session('philippe.stlaurent@example.ca')
coach = Session('marc.belanger@example.ca')
ptso = Session('claire.vance@example.ca')

check('ir-t1' in nso.docs('s_importReview'), 'Boxing Canada sees the records to match')
check('ir-t1' not in coach.docs('s_importReview'), 'a coach doesn’t')
check('ir-t1' not in ptso.docs('s_importReview'), 'a PTSO doesn’t')

_, res = coach.call('write', {'ops': [{'c': 's_importReview', 'id': 'ir-t2', 'data': {'id': 'ir-t2', 'kind': 'cssp', 'key': 'x', 'state': 'matched', 'userId': 'u-c1'}}]})
check(res['results'][0]['status'] == 'denied', 'a coach can’t add a match')

me = coach.docs('s_users')['u-c1']
_, res = coach.call('write', {'ops': [{'c': 's_users', 'id': 'u-c1', 'data': {**me, 'cssp': {'status': 'complete', 'date': '2026-01-01'}, 'nccpLinked': '123'}}]})
stored = json.loads(wp('echo wp_json_encode(BCP_Store::get("s_users","u-c1"));'))
check('cssp' not in stored and 'nccpLinked' not in stored, 'a member can’t set their own Safe Sport status or NCCP link')

# A manual NCCP link: the coach sees the linked Locker record, and the server uses it.
wp('$u = BCP_Store::get("s_users","u-c4"); $u["nccpLinked"] = "3390112"; BCP_Store::put("s_users","u-c4",$u);')
priya = Session('priya.shah@example.ca')
check('3390112' in priya.docs('s_nccp'), 'a member sees the Locker record Boxing Canada linked to them')
check(wp('echo BCP_Access::nccp_of(BCP_Store::get("s_users","u-c4"));') == '3390112', 'the server uses the linked NCCP #')

print(f'{fails_count()} failure(s)')
sys.exit(1 if fails_count() else 0)
