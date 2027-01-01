"""The footer: "Online services for members" on computers, in both languages; no footer on phones, in the portal or the theme's pages."""
import json, sys, datetime
from playwright.sync_api import sync_playwright
BASE = 'http://localhost:8080'; fails = []
def check(ok, msg):
    print(('PASS ' if ok else 'FAIL ') + msg)
    if not ok: fails.append(msg)
shots = sys.argv[1] if len(sys.argv) > 1 else None
with sync_playwright() as pw:
    b = pw.chromium.launch()
    for lang, words in (('en', 'Boxing Canada. Online services for members'), ('fr', 'Boxe Canada. Services en ligne pour les membres')):
        for name, w, h in (('computer', 1280, 900), ('phone', 390, 844)):
            ctx = b.new_context(viewport={'width': w, 'height': h}); ctx.add_cookies([{'name': 'btm_lang', 'value': lang, 'url': BASE}])
            ctx.request.post(BASE + '/wp-json/bcp/v1/login', data=json.dumps({'login': 'liam.tremblay@example.ca', 'password': 'Password123!'}), headers={'Content-Type': 'application/json'})
            p = ctx.new_page(); p.goto(BASE + '/portal/'); p.wait_for_selector('main', timeout=20000); p.wait_for_selector('footer', state='attached'); p.wait_for_timeout(1000)
            f = p.locator('footer'); text = f.text_content()
            check('%d %s' % (datetime.date.today().year, words) in text and 'Record Book' not in text, '%s %s: the new words (%s)' % (lang, name, text))
            check(f.is_visible() == (name == 'computer'), '%s %s: footer %s' % (lang, name, 'shows' if name == 'computer' else 'hidden'))
            if shots: p.evaluate('scrollTo(0, document.body.scrollHeight)'); p.wait_for_timeout(300); p.screenshot(path='%s/%s-%s.png' % (shots, lang, name))
            p.goto(BASE + '/'); p.evaluate("document.body.insertAdjacentHTML('beforeend', '<footer class=\"bc-foot\">x</footer>')")
            check(p.locator('.bc-foot').is_visible() == (name == 'computer'), '%s %s: the theme footer' % (lang, name)); ctx.close()
    b.close()
print('ALL PASS' if not fails else '%d FAILED' % len(fails)); sys.exit(bool(fails))
