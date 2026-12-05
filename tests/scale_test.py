"""Speed at real size: 10,000 fictional members and 4,400 Locker records.

    python3 tests/scale_test.py
Fails if saving 200 member records (one batch of an import) or a club manager's
data load gets slow again. Leaves the large data set on the test site.
"""
import json, os, sys, time
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from cards_test_lib import Session, wp, check, fails_count  # noqa: E402

HERE = os.path.dirname(os.path.abspath(__file__))
print(wp(open(os.path.join(HERE, 'scale-data.inc')).read()))
admin = Session('BC-NSO-0001')
users = json.loads(wp('echo wp_json_encode(array_values(array_slice(BCP_Store::all("s_users"), 20, 200)));'))
ops = [{'c': 's_users', 'id': u['id'], 'data': {**u, 'trackieSyncedAt': '2026-12-05T00:00:00'}} for u in users]
t = time.time(); code, r = admin.call('write', {'ops': ops}); dt = time.time() - t
check(code == 200 and sum(1 for x in r['results'] if x['status'] == 'ok') == 200 and dt < 3, f'an administrator saves 200 member records in {dt:.1f}s (under 3s)')
for login, label in [('BC-COA-1102', 'a club manager'), ('BC-NSO-0001', 'an NSO administrator'), ('BC-2025-8821', 'a boxer')]:
    s = Session(login)
    t = time.time(); code, r = s.call('sync?since=0'); dt = time.time() - t
    check(code == 200 and dt < 2, f'{label} loads {len(r["docs"])} records in {dt:.1f}s (under 2s)')
    t = time.time(); code, r = s.call('sync?since=%d&scope=%s' % (r['rev'], r['scope'])); dt = time.time() - t
    check(code == 200 and dt < 1, f'{label}’s regular check for changes takes {dt:.2f}s (under 1s)')
print('\n%d failure(s)' % fails_count())
sys.exit(1 if fails_count() else 0)
