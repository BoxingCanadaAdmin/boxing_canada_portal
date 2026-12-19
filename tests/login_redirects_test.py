"""Signing in on this website goes through the portal, not WordPress's login page."""
import json, os, re, subprocess, sys
from urllib.parse import unquote
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
def php(c): return subprocess.run(['php', WPCLI, c], capture_output=True, text=True, check=True).stdout
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
    ' require_once ABSPATH."wp-admin/includes/user.php"; $u=get_user_by("login","committee.only"); if($u) wp_delete_user($u->ID); wp_insert_user(array("user_login"=>"committee.only","user_email"=>"committee.only@example.ca","user_pass"=>"Committee123!","role"=>"subscriber"));')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
page = BASE + '/remote-judging/'
with sync_playwright() as pw:
    b = pw.chromium.launch()
    ctx = b.new_context(); p = ctx.new_page(); errs = []; p.on('pageerror', lambda e: errs.append(str(e)))
    # a link to the login page on the way to a page of the site
    p.goto(BASE + '/wp-login.php?redirect_to=' + page); p.wait_for_timeout(1500)
    check('/portal/' in p.url and 'wp-login' not in p.url and 'return=' in p.url, 'a login link for a page of the site opens the portal sign-in (' + p.url[:90] + ')')
    check('Sign in to continue to' in p.inner_text('body'), 'which says where it will go next')
    # the plain login page (site administrators) is left alone
    p.goto(BASE + '/wp-login.php'); p.wait_for_timeout(500)
    check('wp-login.php' in p.url and p.locator('#user_login').count() == 1, 'the plain WordPress login page still works for site administrators')
    # every "Forgot your password?" link
    lp = php('echo wp_lostpassword_url("' + page + '");').strip()
    check('/portal/' in lp and 'forgot=1' in lp, 'Forgot-your-password links point to the portal: ' + lp)
    p.goto(lp); p.wait_for_timeout(1200)
    check(p.get_by_role('button', name='Email me a link').count() == 1, 'and open the portal’s “Forgot your password?”')
    # another plugin's sign-in box (the Ring's judging practice page) is now one portal button
    p.goto(page); p.wait_for_timeout(800)
    btn = p.get_by_role('link', name='Sign in with Boxing Canada')
    if btn.count() == 1:
        check(btn.is_visible() and not p.locator('#user_login').is_visible() and not p.locator('#user_pass').is_visible(), 'the Ring sign-in box shows only the “Sign in with Boxing Canada” button')
        btn.click(); p.wait_for_timeout(1500)
        check('/portal/' in p.url and 'return=' in p.url, 'which opens the portal sign-in (' + p.url[:80] + ')')
        # a wrong password sent to WordPress's login from a page of the site (an old bookmark or another form)
        p.goto(page); p.wait_for_timeout(500)
        p.evaluate("""() => { const f = document.querySelector('#loginform'); f.querySelector('#user_login').value = 'liam.tremblay@example.ca'; f.querySelector('#user_pass').value = 'wrong-password'; f.submit(); }""")
        p.wait_for_timeout(1500)
        check('/portal/' in p.url and 'wp-login' not in p.url, 'a wrong password still lands on the portal sign-in, not WordPress (' + p.url[:80] + ')')
        check('isn’t right' in p.inner_text('body') and p.get_by_label('Email address or Boxing Canada Participant ID').input_value() == 'liam.tremblay@example.ca', 'with the error and the name already filled in')
        p.get_by_label('Password', exact=True).fill('Password123!'); p.get_by_role('button', name='Sign in', exact=True).click(); p.wait_for_timeout(2500)
        check(p.url.rstrip('/').endswith('/remote-judging'), 'signing in there goes back to the page they wanted (' + p.url + ')')
    else:
        check(False, 'portal button not found in the Ring sign-in box')
    fr = php('echo wp_login_form(array("echo"=>false,"redirect"=>home_url("/x/"),"form_id"=>"fv-gov-login"));')
    check('Sign in with Boxing Canada' in fr and '#fv-gov-login>' in fr and 'return=' in fr, 'Committees-style sign-in boxes (their own form id) get the button too')
    ad = php('echo wp_login_form(array("echo"=>false,"redirect"=>admin_url()));')
    check('Sign in with Boxing Canada' not in ad, 'a sign-in box for the dashboard is left alone')
    ctx.close()
    # someone with a website account but no membership (for example a committee member)
    ctx = b.new_context(); p = ctx.new_page()
    p.goto(BASE + '/wp-login.php?redirect_to=' + BASE + '/'); p.wait_for_timeout(1200)
    p.get_by_label('Email address or Boxing Canada Participant ID').fill('committee.only@example.ca'); p.get_by_label('Password', exact=True).fill('Committee123!')
    p.get_by_role('button', name='Sign in', exact=True).click(); p.wait_for_timeout(2000)
    check('/portal/' not in p.url and 'wp-login' not in p.url and php('$u=get_user_by("login","committee.only"); echo $u ? "y":"n";').strip() == 'y', 'a website-only account signs in through the portal and goes on to its page (' + p.url + ')')
    ctx.close()
    ctx = b.new_context()
    r = ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'committee.only@example.ca', 'password': 'Committee123!', 'return': 'https://evil.example.com/'}), headers={'Content-Type': 'application/json'})
    check(r.status == 403, 'a return address on another website is never used')
    check(not errs, 'no page errors ' + '; '.join(errs[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
