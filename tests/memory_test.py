"""Memory at the live site's size (about 6,000 members with full Trackie records, 4,400 Locker
records, 1,400 emails: 61 MB of records), under the live server's 256 MB PHP limit.

    python3 tests/memory_test.py
Before 0.5.7 an administrator's data load needed about 460 MB and PHP stopped with
"There has been a critical error on this website". Leaves the large data set on the test site.
"""
import os, subprocess, sys
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
from cards_test_lib import check, fails_count  # noqa: E402


def php(code, limit='256M'):
    r = subprocess.run(['php', '-d', 'memory_limit=' + limit, os.path.join(HERE, 'wpcli.php'), code], capture_output=True, text=True)
    return (r.stdout + r.stderr).strip()


print(php(open(os.path.join(HERE, 'real-size-data.inc')).read(), '1G'))
for login in ['BC-NSO-0001', 'BC-PTSO-4405', 'BC-COA-1102', 'BC-2025-8821']:
    out = php('$u = get_user_by("login","%s"); wp_set_current_user($u->ID); $q = new WP_REST_Request("GET","/bcp/v1/sync"); $q->set_param("since",0); BCP_REST::sync($q); echo round(memory_get_peak_usage()/1048576);' % login)
    check(out.isdigit() and int(out) < 128, '%s: full data load peaks at %s MB (under 128 MB)' % (login, out if out.isdigit() else out[-200:]))
out = php('$t = BCP_Frontend::config(); echo round(memory_get_peak_usage()/1048576);')
check(out.isdigit() and int(out) < 96, 'portal page settings peak at %s MB (under 96 MB)' % (out if out.isdigit() else out[-200:]))
print('\n%d failure(s)' % fails_count())
sys.exit(1 if fails_count() else 0)
