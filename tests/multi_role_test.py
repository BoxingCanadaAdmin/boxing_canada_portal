"""Members with several roles (for example a Senior boxer who is also a coach).

    python3 tests/multi_role_test.py
Marc (a coach) is given the boxer role too, with Sarah as his coach.
"""
import json, os, re, subprocess, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from cards_test_lib import Session, wp, check, fails_count, reset  # noqa: E402

reset()
wp('$u = BCP_Store::get("s_users","u-c1"); $u["roles"] = array("coach","boxer"); $u["selectedCoachIds"] = array("u-c2"); $u["dob"] = "1990-05-01"; BCP_Store::put("s_users","u-c1",$u);')

marc = Session('BC-COA-1102')
sarah = Session('BC-COA-1145')
admin = Session('BC-NSO-0001')

check(marc.config()['activeRole'] == 'coach', 'Marc starts as a coach (his main role)')
code, r = marc.call('me/role', {'role': 'boxer'})
check(code == 200 and r['role'] == 'boxer', 'Marc switches to his boxer view')
marc.reload()
check(marc.config()['activeRole'] == 'boxer', 'the portal now opens as a boxer for Marc')
check(marc.call('me/role', {'role': 'official'})[0] == 403, 'he cannot switch to a role he does not hold')
marc.call('me/role', {'role': 'coach'}); marc.reload()
check(marc.config()['activeRole'] == 'coach' and wp('echo get_user_meta(BCP_Accounts::wp_user_for(array("id"=>"u-c1"))->ID, "bcp_active_role", true);') == '', 'switching back to the main role clears the choice')

users = sarah.docs('s_users')
check('u-c1' in users and users['u-c1'].get('dob') == '1990-05-01' and users['u-c1'].get('roles') == ['coach', 'boxer'], 'his coach Sarah sees Marc as one of her boxers (with his date of birth)')
ctx = json.loads(wp('wp_set_current_user(BCP_Accounts::wp_user_for(array("id"=>"u-c2"))->ID); echo wp_json_encode(BCP_Access::context()["coached"]);'))
check('u-c1' in ctx, 'Sarah’s coached boxers include Marc on the server')

# Members can't give themselves roles
own = marc.docs('s_users')['u-c1']
_, w = marc.call('write', {'ops': [{'c': 's_users', 'id': 'u-c1', 'data': {**own, 'roles': ['coach', 'boxer', 'official'], 'role': 'nsoadmin'}}]})
stored = json.loads(wp('echo wp_json_encode(BCP_Store::get("s_users","u-c1"));'))
check(stored['roles'] == ['coach', 'boxer'] and stored['role'] == 'coach', 'a member cannot change their own roles')
_, w = admin.call('write', {'ops': [{'c': 's_users', 'id': 'u-c1', 'data': {**stored, 'roles': ['coach', 'boxer', 'official']}}]})
check(json.loads(wp('echo wp_json_encode(BCP_Store::get("s_users","u-c1")["roles"]);')) == ['coach', 'boxer', 'official'], 'an NSO administrator can add a role')

# Card: a coach who also boxes shows competition details
out = json.loads(wp('$r = bcp_card_lookup(BCP_Cards::issue("u-c1","x")["token"], array("competition")); echo wp_json_encode($r["member"]);'))
check(out.get('eligibility') is not None and 'coaches' in out, 'his membership card shows eligibility to compete')

print('\n%d failure(s)' % fails_count())
sys.exit(1 if fails_count() else 0)
