"""Open a portal section by its name. Administrators' sections sit inside grouped main tabs
(Participants, Competition, Programs, Resources): when the section's button isn't showing, open each group in turn."""
GROUPS = ['Participants', 'Competition', 'Programs', 'Resources']
def _btn(p, name, exact):
    loc = p.locator('nav[aria-label="Sections"]').get_by_role('button', name=name, exact=exact)
    for i in range(loc.count()):
        if loc.nth(i).is_visible(): return loc.nth(i)
    return None
def section_button(p, name, exact=False):
    b = _btn(p, name, exact)
    if b: return b
    main = p.locator('nav[aria-label="Sections"] > div').first
    for g in GROUPS:
        gb = main.get_by_role('button', name=g, exact=True)
        if not gb.count():
            import re
            gb = main.get_by_role('button', name=re.compile('^' + g + r'\d*$'))
        if not gb.count() or not gb.first.is_visible(): continue
        gb.first.click(); p.wait_for_timeout(300)
        b = _btn(p, name, exact)
        if b: return b
    return p.locator('nav[aria-label="Sections"]').get_by_role('button', name=name, exact=exact).first
def open_section(p, name, exact=False):
    section_button(p, name, exact).click()
def all_sections(p):
    """Every section name the signed-in person can open (main tabs, and the sections inside each group), then back to where they were."""
    main = p.locator('nav[aria-label="Sections"] > div').first
    row = lambda: [t.strip() for t in p.locator('[data-testid="group-sections"] button').all_inner_texts()]
    cur = p.locator('nav[aria-label="Sections"] > div').first.locator('button[aria-current="page"]')
    start = cur.inner_text().strip() if cur.count() else None
    names = []
    btns = main.locator('button')
    labels = [t.strip() for t in btns.all_inner_texts()]
    for i, lab in enumerate(labels):
        btns.nth(i).click(); p.wait_for_timeout(250)
        r = row()
        names += r if r else [lab]
    if start is not None:
        for i, lab in enumerate(labels):
            if lab == start: btns.nth(i).click(); p.wait_for_timeout(250)
    return names
# ---- phones: the bar, its menu and the row of choices (assets/js/bcu.js) ----
PHONE_MENU = '#bcu-phone [data-do=menu]'
def _row(p, name):
    import re
    return p.locator('#bcu-over .bcu-ph-row:not(.is-group)').filter(has=p.locator('span', has_text=name if hasattr(name, 'pattern') else re.compile('^' + re.escape(name)))).first
def phone_open(p, name):
    """Open a section from the menu; administrators' sections are inside groups."""
    p.locator(PHONE_MENU).click(); groups = p.locator('#bcu-over [data-group]')
    for i in range(groups.count()):
        if _row(p, name).count(): break
        if groups.nth(i).get_attribute('aria-expanded') != 'true': groups.nth(i).click()
        p.wait_for_timeout(100)
    _row(p, name).click(); p.wait_for_timeout(500)
def phone_choose(p, name, i=0):
    """Pick something in the i-th drop-down of the row under the bar."""
    p.locator(f'#bcu-phone [data-do=c{i}]').click(); _row(p, name).click(); p.wait_for_timeout(400)
def phone_account(p, name):
    p.locator('#bcu-phone [data-do=account]').click(); _row(p, name).click(); p.wait_for_timeout(400)
