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
