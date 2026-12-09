"""Members › Batch printing › Batch Shipping Report: a page per province, categories with counts, a tick box per member."""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright
HERE = os.path.dirname(os.path.abspath(__file__)); WPCLI = os.path.join(HERE, 'wpcli.php'); BASE = 'http://localhost:8080'
SHOTS = os.path.join(HERE, 'screenshots') + '/'
def php(code): return subprocess.run(['php', WPCLI, code], capture_output=True, text=True, check=True).stdout
# 220 fictional Ontario members on top of the demo data, so one province needs more than a page of 200
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%bcp_login_%\'"); BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();'
    ' $types=array("Senior","U17 (Junior C)","U15 (Junior B)","Coach","Official","Senior  Official"); for($i=1;$i<=220;$i++){ $id="u-ship".$i; BCP_Store::put("s_users",$id,array("id"=>$id,"firstName"=>"Test".$i,"lastName"=>"Shipper".str_pad($i,3,"0",STR_PAD_LEFT),"role"=>$i%5==0?"official":"boxer","status"=>"approved","province"=>"ON","email"=>"ship".$i."@example.ca",'
    ' "trackie"=>array("MEMBER #"=>"ON-2026-CS-M-".(70000+$i)."-".(800000+$i),"NSO EXPIRY"=>"2026-12-31","REGISTRATION DATE"=>"2026-02-03 10:00:00","MEMBERSHIP TYPE"=>$types[$i%6],"NEED BOXING BOOK"=>$i%4==0?"Yes":"","ADDRESS"=>"1 Test St","CITY"=>"Ottawa","PROVINCE/TERRITORY/STATE"=>"Ontario","POSTAL CODE"=>"K1A0A1","COUNTRY"=>"Canada"))); }')
fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
with sync_playwright() as pw:
    b = pw.chromium.launch(); ctx = b.new_context(viewport={'width': 1400, 'height': 1000})
    ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'philippe.stlaurent@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
    p = ctx.new_page(); errors = []; p.on('pageerror', lambda e: errors.append(str(e)))
    p.goto(BASE + '/portal/'); p.wait_for_selector('nav[aria-label="Sections"]', timeout=20000); p.wait_for_timeout(1000)
    p.locator('nav[aria-label="Sections"]').get_by_role('button', name='Members', exact=True).click(); p.wait_for_timeout(500)
    sec = p.locator('section', has_text='Batch printing').first
    sec.get_by_role('button', name='Open batch printing').click(); p.wait_for_timeout(800)
    sec.get_by_role('button', name='Bought between dates').click()
    sec.get_by_label('From', exact=True).fill('2026-02-01'); sec.get_by_label('To', exact=True).fill('2026-02-07'); p.wait_for_timeout(500)
    p.evaluate("""() => { window.__frames = []; const a = document.body.appendChild.bind(document.body); document.body.appendChild = n => { const r = a(n); if (n && n.tagName === 'IFRAME') { window.__frames.push(n); try { n.contentWindow.print = () => {}; } catch (e) {} } return r; }; }""")
    btn = sec.get_by_role('button', name=re.compile(r'^Batch Shipping Report'))
    check(btn.count() == 1, 'Batch Shipping Report button: ' + (btn.inner_text() if btn.count() else ''))
    btn.click(); p.wait_for_timeout(800)
    html = p.evaluate("window.__frames[0].contentDocument.documentElement.outerHTML")
    r = p.context.new_page(); r.set_content(html); r.wait_for_timeout(300)
    pdf = SHOTS + 'shipping_report.pdf'; r.pdf(path=pdf, format='Letter', prefer_css_page_size=True)
    info = subprocess.run(['pdfinfo', pdf], capture_output=True, text=True).stdout
    pages = int(re.search(r'Pages:\s+(\d+)', info).group(1))
    provs = r.evaluate("[...new Set([...document.querySelectorAll('.page .p')].map(e=>e.textContent))]")
    on_pages = r.evaluate("[...document.querySelectorAll('.page')].filter(p=>p.querySelector('.p').textContent==='Ontario').length")
    rows = r.evaluate("document.querySelectorAll('.r').length"); boxes = r.evaluate("document.querySelectorAll('.r .b').length")
    first = r.evaluate("document.querySelector('.page').querySelectorAll('.r').length")
    print('pages', pages, 'provinces', provs, 'rows', rows, 'first page rows', first)
    check(pages == r.evaluate("document.querySelectorAll('.page').length"), 'each report page prints on exactly one sheet')
    check(on_pages == 1 and first >= 200, f'over 200 members fit on one page ({first})')
    check(rows == boxes and rows >= 220, 'every member has a tick box')
    check('ON-2026-CS-M-70001-800001' in html and 'Shipper001, Test1' in html, 'name and full Trackie member #')
    t = r.inner_text('body')
    check(re.search(r'Senior: \d+', t) and 'Senior + Official' in t, 'categories with counts, including combined memberships')
    check(len(provs) >= 1 and provs == sorted(provs), 'one page per province')
    subprocess.run(['pdftoppm', '-png', '-r', '70', '-f', '1', '-l', '1', pdf, SHOTS + 'shipping_report'], check=True)
    check(not errors, 'no page errors ' + '; '.join(errors[:2]))
    b.close()
print('FAILED' if fails else 'ALL PASSED'); sys.exit(1 if fails else 0)
