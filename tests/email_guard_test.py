"""The email safety switch (Tools › Boxing Canada Portal › Email): hold, redirect, live.

    python3 tests/email_guard_test.py
Each check runs in WordPress with a recorder on pre_wp_mail (after the guard) that captures what
would really leave the website, instead of sending it.
"""
import json, os, subprocess, sys

HERE = os.path.dirname(os.path.abspath(__file__))
fails = 0


def check(cond, msg):
    global fails
    print(('PASS ' if cond else 'FAIL ') + msg)
    fails += 0 if cond else 1


def run(code):
    php = r'''
$GLOBALS["sent"] = array();
add_filter("pre_wp_mail", function ($r, $a) { if (null === $r) { $GLOBALS["sent"][] = array("to" => $a["to"], "subject" => $a["subject"], "message" => $a["message"], "headers" => $a["headers"]); return true; } return $r; }, 99, 2);
BCP_Mail_Guard::clear();
''' + code + r'''
echo "\n@@" . wp_json_encode(array("sent" => $GLOBALS["sent"], "log" => BCP_Mail_Guard::entries()));'''
    out = subprocess.run(['php', os.path.join(HERE, 'wpcli.php'), php], capture_output=True, text=True).stdout
    return json.loads(out.split('@@')[-1])


def settings(**kw):
    return 'BCP_Plugin::update_settings(%s);' % ('array(' + ', '.join('"%s" => "%s"' % kv for kv in kw.items()) + ')')


# Upgrade from 0.5.1: emails were off, and this test site also runs the Tournament App.
subprocess.run(['php', os.path.join(HERE, 'wpcli.php'), '$s = get_option("bcp_settings"); unset($s["email_mode"], $s["email_scope"], $s["email_test_to"]); $s["send_emails"] = 0; update_option("bcp_settings", $s);'])
r = subprocess.run(['php', os.path.join(HERE, 'wpcli.php'), 'BCP_Plugin::init(); $s = BCP_Plugin::settings(); echo $s["email_mode"], " ", $s["email_scope"];'], capture_output=True, text=True).stdout.strip()
check(r == 'hold portal' if subprocess.run(['php', os.path.join(HERE, 'wpcli.php'), 'echo defined("BTM_VERSION") ? 1 : 0;'], capture_output=True, text=True).stdout.strip() == '1' else r == 'hold site', 'upgrade from 0.5.1 with emails off: held (' + r + ')')

member = 'BCP_REST::queue_mail(array("kind" => "activation", "to" => "liam.tremblay@example.ca", "userId" => "u-b1", "code" => "X", "subject" => "Activate your account", "body" => "Hi Liam"));'

# Hold
res = run(settings(email_mode='hold', email_scope='site', email_test_to='tester@boxingcanada.org') + member)
check(res['sent'] == [] and res['log'][0]['result'] == 'held' and res['log'][0]['to'] == 'liam.tremblay@example.ca' and res['log'][0]['body'] == 'Hi Liam', 'hold: a portal email to a member is not sent, and is kept in the log')
res = run('wp_mail("someone@example.com", "Other plugin", "Hello");')
check(res['sent'] == [] and res['log'][0]['source'] == 'website', 'hold (whole website): another plugin’s email is held too')
res = run('wp_mail(get_option("admin_email"), "Password reset", "Link");')
check(len(res['sent']) == 1, 'hold: email to the site administrator still goes through')
res = run('wp_mail("tester@boxingcanada.org", "Hi", "x", array("Cc: liam.tremblay@example.ca"));')
check(res['sent'] == [] and 'liam.tremblay@example.ca' in res['log'][0]['to'], 'hold: a member in Cc is caught')
res = run(settings(email_scope='portal') + 'wp_mail("someone@example.com", "Tournament notice", "Hello");' + member)
check(len(res['sent']) == 1 and res['sent'][0]['to'] == 'someone@example.com' and res['log'][0]['source'] == 'portal', 'portal scope: other plugins send normally, portal emails are held')

# Redirect
res = run(settings(email_mode='redirect', email_scope='site') + 'BCP_REST::send_mail(array("to" => "liam.tremblay@example.ca", "userId" => "u-b1", "subject" => "Activate", "body" => "Hi Liam", "cc" => "coach@boxingcanada.org"));')
s = res['sent'][0] if res['sent'] else {}
check(len(res['sent']) == 1 and s['to'] == ['tester@boxingcanada.org'] and s['subject'].startswith('[TEST for liam.tremblay@example.ca]') and 'would have gone to: liam.tremblay@example.ca, coach@boxingcanada.org' in s['message'] and not any('cc:' in h.lower() for h in s['headers']), 'redirect: goes to the test address only, Cc removed, real recipients noted')
check(res['log'][0]['result'] == 'redirected', 'redirect: logged')
res = run(settings(email_mode='redirect', email_test_to='') + member)
check(res['sent'] == [] and res['log'][0]['result'] == 'held', 'redirect with no test address: held')

# Live
res = run(settings(email_mode='live', email_test_to='tester@boxingcanada.org') + member)
check(len(res['sent']) == 1 and res['sent'][0]['to'] == 'liam.tremblay@example.ca' and res['log'] == [], 'live: sent to the member')
res = run('BCP_REST::send_mail(array("to" => "stranger@example.com", "userId" => "u-b1", "subject" => "x", "body" => "y"));')
check(res['sent'] == [], 'live: the portal still only emails the member concerned')

# Limited testing: testers get their own emails for real; everyone else stays held or redirected
res = run(settings(email_mode='redirect', email_scope='site', email_test_to='tester@boxingcanada.org', email_live_to='liam.tremblay@example.ca, Marc.Belanger@example.ca') + member)
check(len(res['sent']) == 1 and res['sent'][0]['to'] == 'liam.tremblay@example.ca' and res['sent'][0]['subject'] == 'Activate your account' and res['log'][0]['result'] == 'sent to tester', 'testers: an email to a tester goes to them for real, unchanged')
res = run('BCP_REST::queue_mail(array("kind" => "activation", "to" => "grace.okafor@example.ca", "userId" => "u-o2", "code" => "X", "subject" => "Activate your account", "body" => "Hi"));')
check(len(res['sent']) == 1 and res['sent'][0]['to'] == ['tester@boxingcanada.org'] and res['log'][0]['result'] == 'redirected', 'testers: an email to anyone else is still redirected (' + json.dumps(res['sent'])[:120] + ')')
res = run('wp_mail("marc.belanger@example.ca", "Evaluation", "x", array("Cc: liam.tremblay@example.ca", "Cc: stranger@example.com"));')
h = ' '.join(res['sent'][0]['headers']).lower() if res['sent'] else ''
check(len(res['sent']) == 1 and res['sent'][0]['to'] == 'marc.belanger@example.ca' and 'liam.tremblay@example.ca' in h and 'stranger@example.com' not in h, 'testers: copies go only to other testers, never to anyone else')
res = run('wp_mail(array("marc.belanger@example.ca", "stranger@example.com"), "Both", "x");')
check(len(res['sent']) == 1 and res['sent'][0]['to'] == ['tester@boxingcanada.org'], 'testers: an email addressed to a tester and someone else is redirected whole')
res = run(settings(email_mode='hold') + member + 'wp_mail("stranger@example.com", "x", "y");')
check(len(res['sent']) == 1 and res['sent'][0]['to'] == 'liam.tremblay@example.ca' and res['log'][0]['result'] == 'held', 'testers: works in hold mode too; others are held')

res = run(settings(email_mode='hold', email_copy_to='boss@boxingcanada.org') + member + 'wp_mail("stranger@example.com", "x", "y");')
h = ' '.join(res['sent'][0]['headers']).lower() if res['sent'] else ''
check(len(res['sent']) == 1 and 'bcc: boss@boxingcanada.org' in h and 'boss@boxingcanada.org' in res['log'][1]['to'], 'testers: every email to a tester also goes to the copy address (hidden copy)')
check(res['log'][0]['result'] == 'held' and 'boss' not in res['log'][0]['to'], 'the copy address gets nothing for emails that are held')

run(settings(email_mode='hold', email_scope='site', email_test_to='', email_live_to='', email_copy_to=''))
print('\n%d failure(s)' % fails)
sys.exit(1 if fails else 0)
