/* Boxing Canada Hall of Fame, for the people who run it: members, suggestions, sharing and settings. */
(function () {
  'use strict';
  var C = window.BCHOF_CFG, fr = C.lang === 'fr', root = document.getElementById('bchof-app'), data = null, dirty = false, seq = 0;

  function t(s, vars) {
    var out = fr && window.BCHOF_FR[s] || s;
    if (fr && !window.BCHOF_FR[s]) console.warn('No French for: ' + s);
    return vars ? out.replace(/\{(\w+)\}/g, function (m, k) { return k in vars ? vars[k] : m; }) : out;
  }
  /** h('button.bcu-btn', { onclick: f }, 'Text', child, [children]) */
  function h(tag, attrs) {
    var p = tag.split('.'), e = document.createElement(p[0]), kids = [].slice.call(arguments, 1);
    if (p.length > 1) e.className = p.slice(1).join(' ');
    if (attrs && typeof attrs === 'object' && !attrs.nodeType && !Array.isArray(attrs)) {
      kids.shift();
      Object.keys(attrs).forEach(function (k) {
        var v = attrs[k];
        if (v === null || v === undefined || v === false) return;
        if (k === 'value' || k === 'checked' || k === 'disabled' || k.slice(0, 2) === 'on') e[k] = v; else e.setAttribute(k, v === true ? '' : v);
      });
    }
    (function add(l) { l.forEach(function (c) { if (Array.isArray(c)) add(c); else if (c !== null && c !== undefined && c !== false) e.appendChild(c.nodeType ? c : document.createTextNode(c)); }); })(kids);
    if (e.tagName === 'SELECT' && attrs && attrs.value !== undefined) e.value = attrs.value;
    return e;
  }

  /* ---- server ---- */
  function api(method, path, body, again) {
    var o = { method: method, credentials: 'same-origin', headers: { 'X-WP-Nonce': C.nonce } };
    if (body instanceof FormData) o.body = body;
    else if (body) { o.body = JSON.stringify(body); o.headers['Content-Type'] = 'application/json'; }
    return fetch(C.rest + (C.rest.indexOf('?') >= 0 ? path.replace('?', '&') : path), o).catch(function () { throw new Error(t('No connection to the website. Check your internet and try again.')); }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (d) {
        if (r.ok) return d;
        if (d.code === 'rest_cookie_invalid_nonce' && !again) {   // the page was open for a long time
          return fetch(C.page + (C.page.indexOf('?') < 0 ? '?' : '&') + 'fresh=1', { credentials: 'same-origin' }).then(function (x) { return x.json(); }).then(function (x) {
            if (!x.nonce) throw new Error(t('You have been signed out. Reload the page to sign in again.'));
            C.nonce = x.nonce; return api(method, path, body, true);
          });
        }
        throw new Error(d.message ? t(d.message) : t('Something went wrong on the website. Try again.'));
      });
    });
  }

  /* ---- small pieces ---- */
  var toasts = h('div.m-toasts', { role: 'status', 'aria-live': 'polite' });
  document.body.appendChild(toasts);
  function toast(s, bad) { var n = h('div.m-toast' + (bad ? '.bad' : ''), s); toasts.appendChild(n); setTimeout(function () { n.remove(); }, bad ? 9000 : 4000); }
  function oops(e) { toast(e.message || String(e), true); }
  function btn(label, cls, fn, attrs) {
    var b = h('button.bcu-btn' + (cls ? '.' + cls : ''), Object.assign({ type: 'button' }, attrs || {}), label);
    b.onclick = function () { var p = fn(b); if (p && p.then) { b.disabled = true; p.catch(oops).then(function () { b.disabled = false; }); } };
    return b;
  }
  function ask(text, yes, danger) {
    return new Promise(function (done) {
      var d = h('dialog.m-ask', h('p', text), h('div.m-row', btn(yes, danger ? 'bcu-btn-danger' : 'bcu-btn-primary', function () { d.returnValue = '1'; d.close('1'); }), btn(t('Cancel'), '', function () { d.close(''); })));
      d.onclose = function () { d.remove(); done(d.returnValue === '1'); };
      document.body.appendChild(d); d.showModal();
    });
  }
  function field(label, input, hint) { return h('label.m-field', h('span', label), input, hint ? h('small', hint) : null); }
  function input(o, k, attrs, tag) {
    return h((tag || 'input') + '.bcu-field' + (attrs && attrs.cls ? '.' + attrs.cls : ''), Object.assign({ type: tag ? null : 'text', value: o[k] || '', oninput: function () { o[k] = this.value; dirty = true; } }, attrs || {}, { cls: null }));
  }
  function when(s) { return new Date(s.replace(' ', 'T')).toLocaleString(fr ? 'fr-CA' : 'en-CA', { dateStyle: 'medium', timeStyle: 'short' }); }
  function pic(file) { return C.photo.replace('FILE', encodeURIComponent(file)); }
  function profile(slug) { return C.profile.replace('member-name', slug); }
  function nameOf(d) { return (d.first + ' ' + d.last).trim(); }
  function plain(s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f’'"“”]/g, ''); }
  function copy(text) { return navigator.clipboard.writeText(text).then(function () { toast(t('Copied.')); }, function () { throw new Error(t('Select the text and copy it.')); }); }

  /* ---- frame ---- */
  var TABS = [['members', 'Members'], ['champions', 'Champions'], ['awards', 'Awards'], ['suggestions', 'Suggestions'], ['share', 'Share'], ['settings', 'Settings']].filter(function (x) { return !C.part || (C.part === 'members' ? C.away.indexOf(x[0]) < 0 : x[0] === C.part); });
  // in the Portal the champions and the awards are sections of their own, with nothing else in them
  var HOME = TABS[0][0], NAME = { champions: 'National champions', awards: 'Awards' }[C.part] || 'Hall of Fame';
  function frame(tab, crumbs, title, body) {
    dirty = false;
    if (crumbs.length > 1 && crumbs[0][0] === t(NAME)) crumbs = crumbs.slice(1);   // the section already has that name
    root.replaceChildren(
      h('div.bcu-head', h('div.bcu-head-in', h('a.bcu-app', { href: '#' + HOME }, t(NAME)), h('div.bcu-head-end', h('a.bcu-btn.bcu-btn-sm', C.portal ? { href: C.portal } : { href: C['public'], target: '_blank' }, t(C.part && C.part !== 'members' ? 'See the page' : 'See the Hall of Fame')))),
        TABS.length < 2 ? null : h('nav.bcu-tabs', TABS.map(function (x) { return h('a', { href: '#' + x[0], 'aria-current': x[0] === tab ? 'page' : null }, t(x[1]), x[0] === 'suggestions' && data.waiting ? h('span.bcu-count', data.waiting) : null); }))),
      h('main.m-in', h('nav.bcu-crumbs', h('a', { href: '#' + HOME }, t(NAME)), crumbs.length === 1 && crumbs[0][0] === t(NAME) ? null : crumbs.map(function (c, i) { return [h('span.bcu-sep', '›'), i === crumbs.length - 1 ? h('span', { 'aria-current': 'page' }, c[0]) : h('a', { href: c[1] }, c[0])]; })), h('h1.bcu-title', title), body));
    document.title = title + ' – ' + t(NAME);
  }
  var here = location.hash;
  window.addEventListener('beforeunload', function (e) { if (dirty) e.preventDefault(); });
  window.addEventListener('hashchange', function () {
    if (location.hash === here) return;
    if (!dirty) { here = location.hash; return go(); }
    var to = location.hash;
    history.replaceState(null, '', here || '#' + HOME);
    ask(t('Your changes on this page are not saved.'), t('Leave without saving'), true).then(function (y) { if (y) { dirty = false; here = to; history.replaceState(null, '', to); go(); } });
  });
  function go() {
    var p = location.hash.slice(1).split('/'), me = ++seq;
    here = location.hash;
    var show = { members: members, member: member, champions: champions, champion: champion, awards: awards, award: award, suggestions: suggestions, share: share, settings: settings }[p[0]] || { champions: champions, awards: awards }[HOME] || members;
    api('GET', '/manage').then(function (d) { data = d; if (me === seq) return show(p[1], function () { return me === seq; }, p[2]); }).catch(oops).then(function () { if (me === seq) window.scrollTo(0, 0); });
  }

  /* ---- members ---- */
  var find = { q: '', what: '' };
  var SHOWS = [['', 'Everyone'], ['notes', 'To check'], ['nobio', 'No biography'], ['nohead', 'No headshot'], ['noboxing', 'No boxing photo'], ['lang', 'English or French missing'], ['hidden', 'Hidden']];
  function fits(m, w) { var c = m.card; return !w || (w === 'notes' ? c.notes : w === 'nobio' ? !c.bio : w === 'nohead' ? !c.head : w === 'noboxing' ? !c.boxing : w === 'lang' ? Object.keys(c.missing).length : m.status === 'hidden'); }
  function members() {
    var body = h('tbody'), n = h('span.m-hint');
    function draw() {
      var l = data.members.filter(function (m) { return fits(m, find.what) && plain(nameOf(m.card) + ' ' + m.card.year).indexOf(plain(find.q.trim())) >= 0; });
      n.textContent = l.length === 1 ? t('1 member') : t('{n} members', { n: l.length });
      body.replaceChildren.apply(body, l.map(function (m) {
        var c = m.card;
        return h('tr', h('td', c.photo ? h('img.m-face', { src: pic(c.photo.file), alt: '', loading: 'lazy', style: 'object-position:' + c.photo.pos }) : h('span.m-face')),
          h('td', h('a', { href: '#member/' + m.id }, nameOf(c)), h('div', h('small', C.cats.filter(function (x) { return c.cats.indexOf(x[0]) >= 0; }).map(function (x) { return x[1]; }).join(', ')))), h('td', c.year || ''),
          h('td.m-wide', m.status === 'hidden' ? h('span.m-pill.bad', t('Hidden')) : null, c.notes ? h('span.m-pill.warn', t('To check')) : null, !c.bio ? h('span.m-pill', t('No biography')) : null, !c.head ? h('span.m-pill', t('No headshot')) : null, !c.boxing ? h('span.m-pill', t('No boxing photo')) : null, Object.keys(c.missing).length ? h('span.m-pill', t('English or French missing')) : null));
      }));
    }
    frame('members', [[t('Members')]], t('Members'), h('section.bcu-card',
      h('div.m-row', h('input.bcu-field', { type: 'search', placeholder: t('Name or year'), 'aria-label': t('Name or year'), value: find.q, oninput: function () { find.q = this.value; draw(); } }),
        h('select.bcu-field', { 'aria-label': t('Show'), value: find.what, onchange: function () { find.what = this.value; draw(); } }, SHOWS.map(function (x) { return h('option', { value: x[0] }, t(x[1]) + ' (' + data.members.filter(function (m) { return fits(m, x[0]); }).length + ')'); })), n,
        h('a.bcu-btn.bcu-btn-primary', { href: '#member/new' }, t('Add a member'))),
      h('div.m-scroll', h('table.m-table', h('thead', h('tr', h('th'), h('th', t('Name')), h('th', t('Inducted')), h('th.m-wide'))), body))));
    draw();
  }

  /** Two boxes, English and French, with a button that translates into an empty French box. */
  function pair(o, k, label, big, hint) {
    var a = input(o, k, { cls: big ? 'tall' : '', rows: big ? 6 : 1 }, 'textarea'), b = input(o, k + '_fr', { cls: big ? 'tall' : '', rows: big ? 6 : 1 }, 'textarea'), tr = null;
    function look() { a.classList.toggle('is-missing', !a.value.trim() && !!b.value.trim()); b.classList.toggle('is-missing', !b.value.trim() && !!a.value.trim()); if (tr) tr.hidden = !a.value.trim() || !!b.value.trim(); }
    if (C.translate) tr = btn(t('Translate from English'), 'bcu-btn-sm', function () {
      return translate(a.value.trim()).then(function (s) { b.value = o[k + '_fr'] = s; dirty = true; look(); toast(t('Read the translation before you save.')); });
    });
    a.addEventListener('input', look); b.addEventListener('input', look); look();
    var box = h('div.m-pair', field(label + ' – ' + t('English'), a, hint), h('div', field(label + ' – ' + t('French'), b), tr));
    box.boxes = [a, b]; box.look = look;
    return box;
  }
  /** A long text goes to the service in pieces of whole lines. */
  function translate(text) {
    var parts = [];
    text.split('\n').forEach(function (l) { if (parts.length && (parts[parts.length - 1] + l).length < 3000) parts[parts.length - 1] += '\n' + l; else parts.push(l); });
    var out = [];
    return (function next() { return api('POST', '/translate', { texts: parts.slice(out.length) }).then(function (r) { if (!r.done.length) throw new Error(t('Something went wrong on the website. Try again.')); out = out.concat(r.done); return out.length < parts.length ? next() : out.join('\n'); }); })();
  }

  /** places: where a photo can show; without them, the places on a profile. */
  function photoCard(p, list, redraw, places) {
    var dot = h('i.m-dot'), at = p.pos.split(' ');
    dot.style.left = at[0]; dot.style.top = at[1];
    var img = h('img', { src: pic(p.file), alt: p.caption || '' });
    var wrap = places ? h('span', { style: 'cursor:auto' }, img) : h('span', { onclick: function (e) {
      var r = img.getBoundingClientRect(), pc = function (v) { return Math.round(Math.min(1, Math.max(0, v)) * 100) + '%'; };
      p.pos = pc((e.clientX - r.left) / r.width) + ' ' + pc((e.clientY - r.top) / r.height);
      dot.style.left = p.pos.split(' ')[0]; dot.style.top = p.pos.split(' ')[1]; dirty = true;
    } }, img, dot);
    return h('div.m-photo', h('div.m-pic', wrap),
      h('select.bcu-field', { 'aria-label': t('Where it shows'), value: p.slot, onchange: function () {
        var s = this.value; dirty = true;
        if (s !== 'more') list.forEach(function (x) { if (x !== p && x.slot === s) x.slot = 'more'; });
        p.slot = s; redraw();
      } }, (places || [['head', 'Headshot'], ['boxing', 'Boxing photo'], ['more', 'More photos']]).map(function (x) { return h('option', { value: x[0] }, t(x[1])); })),
      field(t('Caption, English'), input(p, 'caption')), field(t('Caption, French'), input(p, 'caption_fr')), field(t('Photo credit'), input(p, 'credit')),
      btn(t('Remove photo'), 'bcu-btn-sm', function () { list.splice(list.indexOf(p), 1); dirty = true; redraw(); }));
  }

  /** The button that adds photos to a list, each in the first place that is still free. */
  function adder(list, slots, redraw) {
    var up = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', multiple: true, hidden: true, onchange: function () {
      var files = [].slice.call(up.files); up.value = '';
      b.disabled = true;
      files.reduce(function (chain, f) {
        return chain.then(function () { var x = new FormData(); x.append('photo', f); return api('POST', '/photo', x); }).then(function (r) {
          var free = slots.filter(function (s) { return s === 'more' || !list.some(function (p) { return p.slot === s; }); })[0];
          list.push({ file: r.file, slot: free, caption: '', caption_fr: '', credit: '', pos: '50% 25%' }); dirty = true; redraw();
        });
      }, Promise.resolve()).catch(oops).then(function () { b.disabled = false; });
    } });
    var b = btn(t('Add photos'), '', function () { up.click(); });
    return [b, up];
  }

  function member(id, still) {
    if (id === 'new') return addMember();
    return api('GET', '/member/' + (+id)).then(function (m) {
      if (!still()) return;
      var d = m.doc, title = nameOf(d) + (d.year ? ' (' + d.year + ')' : '');
      var links = h('div'), photos = h('div.m-photos');
      function drawLinks() {
        links.replaceChildren.apply(links, d.links.map(function (l, i) {
          return h('div.m-link', input(l, 'url', { placeholder: 'https://', 'aria-label': t('Web address') }), input(l, 'title', { placeholder: t('Name, English'), 'aria-label': t('Name, English') }), input(l, 'title_fr', { placeholder: t('Name, French'), 'aria-label': t('Name, French') }), btn(t('Remove'), '', function () { d.links.splice(i, 1); dirty = true; drawLinks(); }));
        }));
      }
      function drawPhotos() { photos.replaceChildren.apply(photos, d.photos.map(function (p) { return photoCard(p, d.photos, drawPhotos); })); }
      drawLinks(); drawPhotos();
      var add = adder(d.photos, ['head', 'boxing', 'more'], drawPhotos);
      function save(status) {
        d.links = d.links.filter(function (l) { return l.url.trim(); });
        return api('POST', '/member/' + m.id, { doc: d, rev: m.rev, status: status || m.status }).then(function () { dirty = false; toast(t('Saved.')); go(); });
      }
      var old = h('details.bcu-card', h('summary', t('Earlier versions') + ' (' + m.versions.length + ')'), m.versions.map(function (v) {
        return h('div.m-row', h('span', when(v.at) + (v.by ? ' – ' + v.by : '')), btn(t('Go back to this version'), 'bcu-btn-sm', function () {
          return ask(t('Put this version back? The version of today is kept in this list.'), t('Put it back')).then(function (y) {
            return y && api('GET', '/member/' + m.id + '/version/' + v.id).then(function (r) { r.doc.notes = d.notes; return api('POST', '/member/' + m.id, { doc: r.doc, rev: m.rev, status: m.status }); }).then(function () { dirty = false; toast(t('Saved.')); go(); });
          });
        }));
      }));
      frame('members', [[t('Members'), '#members'], [nameOf(d)]], title, h('div',
        m.status === 'hidden' ? h('div.bcu-note.bcu-note-warn', t('This profile is hidden: visitors don’t see it yet.')) : null,
        h('section.bcu-card', h('h2', t('To check')), field(t('Notes for the people who run the Hall of Fame. Visitors never see them.'), input(d, 'notes', { rows: 2 }, 'textarea'))),
        h('section.bcu-card', h('h2', t('Who')), h('div.m-three', field(t('First name'), input(d, 'first')), field(t('Last name'), input(d, 'last')), field(t('Year of induction'), input(d, 'year', { inputmode: 'numeric', maxlength: 4 }))),
          h('div.m-checks', { role: 'group', 'aria-label': t('Category') }, C.cats.map(function (c) { return h('label', h('input', { type: 'checkbox', checked: d.cats.indexOf(c[0]) >= 0, onchange: function () { dirty = true; d.cats = d.cats.filter(function (x) { return x !== c[0]; }).concat(this.checked ? [c[0]] : []); } }), c[1]); })),
          pair(d, 'born', t('Born')), pair(d, 'died', t('Died')), field(t('Boxing clubs, one per line'), input(d, 'clubs', { rows: 2 }, 'textarea'))),
        h('section.bcu-card', h('h2', t('Photos')), h('p.m-hint', t('One headshot and one boxing photo show at the top of the profile; the others show under More photos. Click on a photo to mark what must stay in view when it is cropped.')), photos, add),
        h('section.bcu-card', h('h2', t('Texts')), pair(d, 'bio', t('Biography'), true, t('Each line is a paragraph. Start a line with * for a list.')), pair(d, 'record', t('Boxing record'), false)),
        h('section.bcu-card', h('h2', t('Links')), links, btn(t('Add a link'), '', function () { d.links.push({ url: '', title: '', title_fr: '' }); drawLinks(); links.lastChild.querySelector('input').focus(); })),
        old,
        h('p.m-hint', t('Last change: {at}', { at: when(m.updated_at) + (m.updated_by ? ' – ' + m.updated_by : '') })),
        h('div.m-save', btn(t('Save'), 'bcu-btn-primary', function () { return save(); }),
          m.status === 'hidden' ? btn(t('Save and show to visitors'), '', function () { return save('shown'); }) : null,
          h('a.bcu-btn', { href: profile(m.slug), target: '_blank' }, t('See the profile')),
          h('span.m-end', m.status === 'shown' ? btn(t('Hide this profile'), 'bcu-btn-quiet', function () { return ask(t('Visitors won’t see this profile any more. You can show it again later.'), t('Hide')).then(function (y) { return y && save('hidden'); }); })
            : C.settings ? btn(t('Delete for good'), 'bcu-btn-danger', function () { return ask(t('Delete {n} with the photos, earlier versions and suggestions? This can’t be undone.', { n: nameOf(d) }), t('Delete for good'), true).then(function (y) { return y && api('DELETE', '/member/' + m.id).then(function () { dirty = false; location.hash = '#members'; }); }); }) : null))));
    });
  }
  function addMember() {
    var d = { first: '', last: '', year: String(new Date().getFullYear()), cats: [] };
    frame('members', [[t('Members'), '#members'], [t('Add a member')]], t('Add a member'), h('section.bcu-card',
      h('div.m-three', field(t('First name'), input(d, 'first')), field(t('Last name'), input(d, 'last')), field(t('Year of induction'), input(d, 'year', { inputmode: 'numeric', maxlength: 4 }))),
      h('p.m-hint', t('The profile starts hidden. Add the texts and photos, then show it to visitors.')),
      btn(t('Add'), 'bcu-btn-primary', function () { return api('POST', '/member', { doc: d }).then(function (m) { dirty = false; location.hash = '#member/' + m.id; }); })));
  }

  /* ---- the national champions ---- */
  function champions(level) {
    level = C.levels.filter(function (l) { return l[0] === level; })[0] || C.levels[0];
    function hide(yes) {
      var l = data.settings.hidden_levels.filter(function (k) { return k !== level[0]; }).concat(yes ? [level[0]] : []);
      return api('POST', '/settings', { hidden_levels: l }).then(function () { toast(t('Saved.')); go(); });
    }
    var of = function (k) { return data.champions.filter(function (e) { return e.level === k; }); }, list = of(level[0]);
    frame('champions', [[t('Champions')]], t('National champions'), h('div', h('div.bcu-seg', { 'data-bcu': 'choice', 'data-bcu-label': t('Show') }, C.levels.map(function (l) { return h('a', { href: '#champions/' + l[0], 'aria-current': l === level ? 'page' : null }, l[1] + ' (' + of(l[0]).length + ')'); })),
      data.settings.hidden_levels.indexOf(level[0]) >= 0 ? h('div.bcu-note.bcu-note-warn', h('p', t('{l} is hidden: visitors don’t see these champions yet. Check them here first.', { l: level[1] })), C.settings ? btn(t('Show {l} to visitors', { l: level[1] }), '', function () {
        return ask(t('Show the {l} champions to visitors, with name, club and province?', { l: level[1] }), t('Show')).then(function (y) { return y && hide(false); });
      }) : null) : null,
      h('section.bcu-card', h('div.m-row.between', h('a', { href: profile(level[2]), target: '_blank' }, t('See the page')), h('a.bcu-btn.bcu-btn-primary', { href: '#champion/new/' + level[0] }, t('Add a year'))),
        list.length ? h('table.m-table.m-years', h('thead', h('tr', h('th', t('Year')), h('th', t('Where')), h('th', t('Champions')))), h('tbody', list.map(function (e) {
          return h('tr', h('td', h('a', { href: '#champion/' + e.id }, e.year)), h('td', e.place), h('td', e.n, ' ', e.check ? h('span.m-pill.warn', t('To check') + ': ' + e.check) : null));
        }))) : h('p', t('No champions yet.'))),
      C.settings && data.settings.hidden_levels.indexOf(level[0]) < 0 ? btn(t('Hide {l} from visitors', { l: level[1] }), 'bcu-btn-quiet', function () { return hide(true); }) : null, details()));
  }
  /** Clubs and provinces that were put together in a file. They only fill what is empty. */
  function details() {
    var pick = h('input', { type: 'file', accept: '.json,application/json', hidden: true, 'aria-label': t('Load clubs and provinces from a file') }), b;
    pick.onchange = function () {
      var f = pick.files[0]; pick.value = '';
      if (!f) return;
      b.disabled = true;
      f.text().then(function (s) { try { return JSON.parse(s); } catch (e) { throw new Error(t('This is not a file with details of champions.')); } }).then(function (d) { return api('POST', '/champions/details', { list: d }); }).then(function (r) {
        said = [t('Champions completed: {n}.', { n: r.changed }), r.unknown.length ? t('Not in the list: {n}.', { n: r.unknown.join(', ') }) : ''].join(' ').trim();
        return go();
      }).catch(oops).then(function () { b.disabled = false; });
    };
    b = btn(t('Load clubs and provinces from a file'), '', function () { pick.click(); });
    var out = h('p.m-hint', { role: 'status' }, said || t('Fills in only what is empty. Nothing you wrote is replaced.')); said = '';
    return h('div.m-load', b, pick, out);
  }
  var said = '';
  /** Lines copied from a spreadsheet or typed: a weight class, a name and a province, in cells or with commas or spaces. */
  function readLines(text, sex) {
    var bad = [], rows = [];
    text.split('\n').forEach(function (line) {
      if (!line.trim()) return;
      var r = { sex: sex, kg: '', name: '', prov: '', club: '', check: '' };
      var rest = line.replace(/\t/g, ' , ').replace(/(^|[\s,;])(men|women|hommes?|femmes?)(?=[\s,;]|$)/i, function (all, a, w) { r.sex = /^[wf]/i.test(w) ? 'w' : 'm'; return a; });
      var x = /^[\s,;]*(\+?\s?\d{2,3}(?:[.,]\d)?\s?\+?)\s*(?:kg)?\s*(?:\+)?[\s,;]+(.*)$/i.exec(rest + ' ');
      if (!x) { bad.push(line.trim()); return; }
      r.kg = x[1].replace(/\s/g, '') + (/kg\s*\+/i.test(rest) ? '+' : '');
      var c = new RegExp('^(.*[\\s,;(](?:' + C.provinces.join('|') + ')\\)?)\\s*[,;]\\s*([^,;].*?)[\\s,;]*$').exec(' ' + x[2]);   // a club after the province
      if (c) { r.club = c[2].replace(/\s+/g, ' '); x[2] = c[1]; }
      var p = new RegExp('[\\s,;(]+(' + C.provinces.join('|') + ')\\)?[\\s,;]*$').exec(' ' + x[2]);
      r.prov = p ? p[1] : '';
      r.name = (p ? (' ' + x[2]).slice(0, p.index) : x[2]).replace(/^[\s,;]+|[\s,;]+$/g, '').replace(/\s+/g, ' ');
      rows.push(r);
    });
    return { rows: rows, bad: bad };
  }
  function champion(id, still, level) {
    var get = id === 'new' ? Promise.resolve({ id: 0, rev: 0, level: level || 'elite', year: new Date().getFullYear(), doc: { place: '', place_fr: '', dates: '', dates_fr: '', results: '', rows: [] } }) : api('GET', '/champions/' + (+id));
    return get.then(function (e) {
      if (!still()) return;
      var d = e.doc, l = C.levels.filter(function (x) { return x[0] === e.level; })[0] || C.levels[0], box = h('div'), paste = { text: '', sex: 'm' };
      d.level = l[0]; d.year = String(e.year);
      function pick(r, k, label, opts) { return h('select.bcu-field', { 'aria-label': label, value: r[k], onchange: function () { r[k] = this.value; dirty = true; } }, opts.map(function (x) { return h('option', { value: x[0] }, x[1]); })); }
      function draw() {
        box.replaceChildren.apply(box, d.rows.map(function (r) {
          var name = input(r, 'name', { 'aria-label': t('Name'), placeholder: t('Uncontested') });
          name.addEventListener('input', function () { r.member = ''; });
          return h('div.m-champ' + (r.check ? '.warn' : ''), pick(r, 'sex', t('Men or women'), [['m', t('Men')], ['w', t('Women')]]), input(r, 'kg', { 'aria-label': t('Weight class'), placeholder: 'kg', maxlength: 8 }), name,
            pick(r, 'prov', t('Province'), [['', '–']].concat(C.provinces.map(function (p) { return [p, p]; }))), input(r, 'club', { 'aria-label': t('Boxing club'), placeholder: t('Boxing club') }), input(r, 'check', { 'aria-label': t('To check'), placeholder: t('To check') }),
            btn(t('Remove'), 'bcu-btn-quiet', function () { d.rows.splice(d.rows.indexOf(r), 1); dirty = true; draw(); }));
        }));
      }
      draw();
      var area = input(paste, 'text', { rows: 4, placeholder: '54, ' + t('First name') + ' ' + t('Last name') + ', ON, ' + t('Boxing club') }, 'textarea');
      var title = l[1] + ' ' + (e.id ? e.year : '– ' + t('Add a year'));
      frame('champions', [[t('Champions'), '#champions/' + l[0]], [e.id ? title : t('Add a year')]], title, h('div',
        h('section.bcu-card', h('div.m-short', field(t('Year'), input(d, 'year', { inputmode: 'numeric', maxlength: 4 }))), pair(d, 'place', t('Where')), pair(d, 'dates', t('Dates')),
          field(t('Link to the published results'), input(d, 'results', { inputmode: 'url', maxlength: 1000, placeholder: 'https://', autocapitalize: 'none', spellcheck: 'false' }), t('A page, PDF or spreadsheet that everyone can open without signing in. It shows under the year.'))),
        h('section.bcu-card', h('h2', t('Champions')), h('p.m-hint', t('Leave the name empty when a weight class was uncontested. Visitors don’t see what is under To check. A champion with the same name as a member of the Hall of Fame gets a link to the profile.')), box,
          btn(t('Add a champion'), '', function () { d.rows.push({ sex: d.rows.length ? d.rows[d.rows.length - 1].sex : 'm', kg: '', name: '', prov: '', club: '', check: '' }); dirty = true; draw(); box.lastChild.querySelectorAll('input')[0].focus(); })),
        h('section.bcu-card', h('h2', t('Paste a list')), h('p.m-hint', t('Copy the rows from a spreadsheet, or write one champion per line: weight class, name, province, club.')),
          h('div.m-short', field(t('Men or women'), pick(paste, 'sex', t('Men or women'), [['m', t('Men')], ['w', t('Women')]]))), area,
          h('div.m-row', btn(t('Add these champions'), 'bcu-btn-rope', function () {
            var r = readLines(paste.text, paste.sex);
            d.rows = d.rows.concat(r.rows); paste.text = area.value = r.bad.join('\n'); dirty = true; draw();
            toast(r.bad.length ? t('Some lines have no weight class. They are still in the box.') : t('Added: {n}. Read them before you save.', { n: r.rows.length }), !!r.bad.length);
          }))),
        e.id ? h('p.m-hint', t('Last change: {at}', { at: when(e.updated_at) + (e.updated_by ? ' – ' + e.updated_by : '') })) : null,
        h('div.m-save', btn(t('Save'), 'bcu-btn-primary', function () {
          return api('POST', '/champions/' + e.id, { doc: d, rev: e.rev }).then(function (x) { dirty = false; toast(t('Saved.')); if (e.id) go(); else location.hash = '#champion/' + x.id; });
        }), e.id ? h('a.bcu-btn', { href: profile(l[2]) + '#y' + e.year, target: '_blank' }, t('See the page')) : null,
          e.id && C.settings ? h('span.m-end', btn(t('Delete this year'), 'bcu-btn-danger', function () {
            return ask(t('Delete the champions of {y}? This can’t be undone.', { y: l[1] + ' ' + e.year }), t('Delete'), true).then(function (y) { return y && api('DELETE', '/champions/' + e.id).then(function () { dirty = false; location.hash = '#champions/' + l[0]; }); });
          })) : null)));
    });
  }

  /* ---- the awards ---- */
  function awards() {
    var l = data.awards;
    function move(i, by) {
      var ids = l.map(function (a) { return a.id; });
      ids.splice(i + by, 0, ids.splice(i, 1)[0]);
      return api('POST', '/awards/order', { ids: ids }).then(go);
    }
    frame('awards', [[t('Awards')]], t('Awards'), h('section.bcu-card',
      h('div.m-row.between', h('a', { href: profile('awards'), target: '_blank' }, t('See the page')), h('a.bcu-btn.bcu-btn-primary', { href: '#award/new' }, t('Add an award'))),
      l.length ? h('table.m-table', h('tbody', l.map(function (a, i) {
        var name = fr && a.name_fr || a.name || a.name_fr;
        return h('tr', h('td', a.photo ? h('img.m-face', { src: pic(a.photo), alt: '', loading: 'lazy' }) : h('span.m-face')),
          h('td', h('a', { href: '#award/' + a.id }, name), h('div', h('small', a.last ? t('Latest: {w}', { w: a.last }) + ' · ' + (a.n === 1 ? t('1 winner') : t('{n} winners', { n: a.n })) : t('No winners yet.'))),
            h('div', a.status === 'hidden' ? h('span.m-pill.bad', t('Hidden')) : null, a.photo ? null : h('span.m-pill', t('No picture')), a.check ? h('span.m-pill.warn', t('To check') + ': ' + a.check) : null)),
          h('td.m-move', btn('↑', 'bcu-btn-quiet', function () { return move(i, -1); }, { 'aria-label': t('Move up') + ': ' + name, style: i ? null : 'visibility:hidden' }), btn('↓', 'bcu-btn-quiet', function () { return move(i, 1); }, { 'aria-label': t('Move down') + ': ' + name, style: i < l.length - 1 ? null : 'visibility:hidden' })));
      }))) : h('p', t('No awards yet.'))));
  }
  function award(id, still) {
    var get = id === 'new' ? Promise.resolve({ id: 0, rev: 0, status: 'hidden', doc: { name: '', name_fr: '', about: '', about_fr: '', notes: '', photos: [], winners: [] } }) : api('GET', '/awards/' + (+id));
    return get.then(function (a) {
      if (!still()) return;
      var d = a.doc, box = h('div'), photos = h('div.m-photos'), name = fr && d.name_fr || d.name || d.name_fr || t('Add an award');
      function drawPhotos() { photos.replaceChildren.apply(photos, d.photos.map(function (p) { return photoCard(p, d.photos, drawPhotos, [['head', 'Main picture'], ['more', 'More photos']]); })); }
      function draw() {
        box.replaceChildren.apply(box, d.winners.map(function (w) {
          var who = input(w, 'name', { 'aria-label': t('Name'), placeholder: t('Not awarded') });
          who.addEventListener('input', function () { w.member = ''; });
          return h('div.m-win' + (w.check ? '.warn' : ''), input(w, 'year', { 'aria-label': t('Year'), placeholder: t('Year'), inputmode: 'numeric', maxlength: 4 }), who,
            h('select.bcu-field', { 'aria-label': t('Province'), value: w.prov || '', onchange: function () { w.prov = this.value; dirty = true; } }, [''].concat(C.provinces).map(function (p) { return h('option', { value: p }, p || '–'); })),
            btn(t('Remove'), 'bcu-btn-quiet', function () { d.winners.splice(d.winners.indexOf(w), 1); dirty = true; draw(); }),
            input(w, 'what', { 'aria-label': t('For what, English'), placeholder: t('For what, English') }), input(w, 'what_fr', { 'aria-label': t('For what, French'), placeholder: t('For what, French') }), input(w, 'check', { 'aria-label': t('To check'), placeholder: t('To check') }));
        }));
      }
      draw(); drawPhotos();
      function save(status) {
        return api('POST', '/awards/' + a.id, { doc: d, rev: a.rev, status: status || a.status }).then(function (x) { dirty = false; toast(t('Saved.')); if (a.id) go(); else location.hash = '#award/' + x.id; });
      }
      frame('awards', [[t('Awards'), '#awards'], [name]], name, h('div',
        a.status === 'hidden' ? h('div.bcu-note.bcu-note-warn', t('This award is hidden: visitors don’t see it yet.')) : null,
        h('section.bcu-card', h('div.m-row.between', h('h2', t('Winners')), btn(t('Add a winner'), 'bcu-btn-rope', function () { d.winners.unshift({ year: String(new Date().getFullYear()), name: '', prov: '', what: '', what_fr: '', member: '', check: '' }); dirty = true; draw(); box.firstChild.querySelectorAll('input')[1].focus(); })),
          h('p.m-hint', t('The newest year shows first. Leave the name empty when the award was not given that year. Visitors don’t see what is under To check. A winner with the same name as a member of the Hall of Fame gets a link to the profile.')), box),
        h('section.bcu-card', h('h2', t('Pictures')), h('p.m-hint', t('The main picture shows beside the winners, the others under it.')), photos, adder(d.photos, ['head', 'more'], drawPhotos)),
        h('section.bcu-card', h('h2', t('The award')), pair(d, 'name', t('Name')), pair(d, 'about', t('What it is given for')), field(t('Notes for the people who run the awards. Visitors never see them.'), input(d, 'notes', { rows: 2 }, 'textarea'))),
        a.id ? h('p.m-hint', t('Last change: {at}', { at: when(a.updated_at) + (a.updated_by ? ' – ' + a.updated_by : '') })) : null,
        h('div.m-save', btn(t('Save'), 'bcu-btn-primary', function () { return save(); }),
          a.status === 'hidden' ? btn(t('Save and show to visitors'), '', function () { return save('shown'); }) : null,
          a.id ? h('a.bcu-btn', { href: profile('awards') + '#a' + a.id, target: '_blank' }, t('See the page')) : null,
          h('span.m-end', !a.id ? null : a.status === 'shown' ? btn(t('Hide this award'), 'bcu-btn-quiet', function () { return ask(t('Visitors won’t see this award any more. You can show it again later.'), t('Hide')).then(function (y) { return y && save('hidden'); }); })
            : C.settings ? btn(t('Delete for good'), 'bcu-btn-danger', function () { return ask(t('Delete {n} with its winners and pictures? This can’t be undone.', { n: name }), t('Delete for good'), true).then(function (y) { return y && api('DELETE', '/awards/' + a.id).then(function () { dirty = false; location.hash = '#awards'; }); }); }) : null))));
    });
  }

  /* ---- suggestions ---- */
  var PARTS = { bio: 'Biography', record: 'Boxing record', clubs: 'Boxing clubs', dates: 'Birth or death', other: 'Something else' };
  var SLOTS = { head: 'Headshot', boxing: 'Boxing photo', more: 'More photos' };
  /** What was taken out and put in, word by word. Null when the texts are too long to compare here. */
  function diff(a, b) {
    var x = a.split(/(\s+)/), y = b.split(/(\s+)/), s = 0, e = 0, i, j;
    while (s < x.length && s < y.length && x[s] === y[s]) s++;
    while (e < x.length - s && e < y.length - s && x[x.length - 1 - e] === y[y.length - 1 - e]) e++;
    var p = x.slice(s, x.length - e), q = y.slice(s, y.length - e);
    if (p.length * q.length > 4e6) return null;
    var L = []; for (i = p.length; i >= 0; i--) { L[i] = new Uint16Array(q.length + 1); if (i < p.length) for (j = q.length - 1; j >= 0; j--) L[i][j] = p[i] === q[j] ? L[i + 1][j + 1] + 1 : Math.max(L[i + 1][j], L[i][j + 1]); }
    var out = [x.slice(0, s).join('')], put = function (tag, w) { var l = out[out.length - 1]; if (l.tagName === tag) l.textContent += w; else out.push(h(tag.toLowerCase(), w)); };
    for (i = 0, j = 0; i < p.length || j < q.length;) {
      if (i < p.length && j < q.length && p[i] === q[j]) { out.push(p[i]); i++; j++; }
      else if (i < p.length && (j >= q.length || L[i + 1][j] >= L[i][j + 1])) put('DEL', p[i++]);
      else put('INS', q[j++]);
    }
    return out.concat(x.slice(x.length - e).join(''));
  }
  function decide(s, n, yes, change) { return api('POST', '/suggestion/' + s.id, Object.assign({ item: n, yes: yes }, change || {})).then(function () { toast(yes ? t('Added to the profile.') : t('Declined.')); return go(); }); }

  function textItem(s, x, n, m) {
    var o = Object.assign({}, m.doc), sfx = s.lang === 'fr' ? '_fr' : '', part = x.part === 'other' ? 'bio' : x.part, edit = h('div');
    var now = x.part === 'clubs' ? m.doc.clubs : m.doc[x.part + sfx] || '';
    function draw() {
      var fresh = Object.assign({}, m.doc);
      Object.keys(fresh).forEach(function (k) { o[k] = fresh[k]; });
      if (part === 'dates') { edit.replaceChildren(pair(o, 'born', t('Born')), pair(o, 'died', t('Died'))); return; }
      var k = part === 'clubs' ? 'clubs' : part + sfx;
      o[k] = x.replace && part === x.part ? x.text : (o[k] ? o[k] + '\n' : '') + x.text;
      edit.replaceChildren(part === 'clubs' ? field(t('Boxing clubs, one per line'), input(o, 'clubs', { rows: 3 }, 'textarea')) : pair(o, part, t(PARTS[part]), true));
    }
    draw();
    return h('div.m-item', h('h3', t('Text') + ' – ' + t(PARTS[x.part])),
      x.replace ? h('p.m-hint', t('A corrected version of the current text. Red is taken out, green is new.')) : h('p.m-hint', t('To add:')),
      h('blockquote.m-quote', x.replace ? diff(now, x.text) || x.text : x.text),
      field(t('Where it goes'), h('select.bcu-field', { value: part, onchange: function () { part = this.value; draw(); } }, ['bio', 'record', 'clubs', 'dates'].map(function (k) { return h('option', { value: k }, t(PARTS[k])); }))),
      h('p.m-hint', part === 'dates' ? t('Write the dates in the profile’s own words, then add them.') : t('This is how the text on the profile will read. Change anything you like first, in both languages.')), edit,
      h('div.m-row', btn(t('Approve and add to the profile'), 'bcu-btn-primary', function () {
        var fields = {}; (part === 'clubs' ? ['clubs'] : part === 'dates' ? ['born', 'born_fr', 'died', 'died_fr'] : [part, part + '_fr']).forEach(function (k) { fields[k] = o[k]; });
        return decide(s, n, true, { rev: m.rev, fields: fields });
      }), btn(t('Decline'), '', function () { return decide(s, n, false); })));
  }
  var KINDS = { text: 'Text', link: 'Link', photo: 'Photo', profile: 'Profile' };
  /* A prepared text from a file: everything can be changed before it goes on the profile. */
  function profileItem(s, x, n, m) {
    var o = Object.assign({}, x.fields), has = function (k) { return k in x.fields; };
    function now(k) { var v = k === 'cats' ? catNames(m.doc.cats) : m.doc[k]; return v && v !== (k === 'cats' ? catNames(o.cats) : o[k]) ? t('On the profile now: ') + v : null; }
    function both(k, label, big) {
      if (!has(k) && !has(k + '_fr')) return null;
      return [pair(o, k, label, big), [k, k + '_fr'].map(function (f) { return has(f) && now(f) ? h('p.m-hint.m-now', now(f)) : null; })];
    }
    return h('div.m-item.m-prepared', h('h3', t('Profile')), h('p.m-hint', t('Read it and change anything you like, in both languages. It shows to visitors once you approve it.')),
      x.new && m.status === 'hidden' ? h('p.bcu-note', t('This is a new member. Visitors see the profile once you approve this part.')) : null,
      x.check ? h('p.m-verify', h('strong', t('To check') + ': '), x.check) : null,
      has('first') || has('last') ? h('div.m-pair', has('first') ? field(t('First name'), input(o, 'first'), now('first')) : null, has('last') ? field(t('Last name'), input(o, 'last'), now('last')) : null) : null,
      has('cats') ? [h('div.m-checks', { role: 'group', 'aria-label': t('Category') }, C.cats.map(function (c) { return h('label', h('input', { type: 'checkbox', checked: o.cats.indexOf(c[0]) >= 0, onchange: function () { dirty = true; o.cats = o.cats.filter(function (y) { return y !== c[0]; }).concat(this.checked ? [c[0]] : []); } }), ' ' + c[1]); })), now('cats') ? h('p.m-hint', now('cats')) : null] : null,
      both('born', t('Born')), both('died', t('Died')), both('bio', t(PARTS.bio), true), both('record', t(PARTS.record), true),
      has('clubs') ? field(t('Boxing clubs, one per line'), input(o, 'clubs', { rows: 2 }, 'textarea'), now('clubs')) : null,
      x.sources.length ? h('div', h('strong', t('Where this comes from')), h('ul.m-sources', x.sources.map(function (u) { return h('li', /^https?:\/\//.test(u) ? h('a', { href: u, target: '_blank', rel: 'noopener noreferrer' }, u) : u); }))) : null,
      h('div.m-row', btn(t('Approve and add to the profile'), 'bcu-btn-primary', function () { return decide(s, n, true, { rev: m.rev, fields: o }); }), btn(t('Decline'), '', function () { return decide(s, n, false); })));
  }
  function catNames(l) { return C.cats.filter(function (c) { return l.indexOf(c[0]) >= 0; }).map(function (c) { return c[1]; }).join(', '); }
  function loader() {
    var pick = h('input', { type: 'file', accept: '.json,application/json', hidden: true, 'aria-label': t('Load suggestions from a file') }), out = h('p.m-hint', { role: 'status' }), b;
    pick.onchange = function () {
      var f = pick.files[0]; pick.value = '';
      if (!f) return;
      b.disabled = true;
      f.text().then(function (s) { try { return JSON.parse(s); } catch (e) { throw new Error(t('This is not a file with Hall of Fame suggestions.')); } }).then(function (d) { return api('POST', '/suggestions/load', d); }).then(function (r) {
        loaded = [t('Suggestions added: {n}.', { n: r.added }), r.again ? t('Already here before: {n}.', { n: r.again }) : '', r.unknown.length ? t('No profile found for: {n}.', { n: r.unknown.join(', ') }) : '', r.photos ? t('Photos that could not be read: {n}.', { n: r.photos }) : ''].join(' ').trim();
        return go();
      }).catch(oops).then(function () { b.disabled = false; });
    };
    b = btn(t('Load suggestions from a file'), '', function () { pick.click(); });
    out.textContent = loaded || t('For texts and photos that were prepared in a file. Each one waits here until you approve it.'); loaded = '';
    return h('div.m-load', b, pick, out);
  }
  var loaded = '';
  function linkItem(s, x, n, m) {
    var l = { url: x.url, title: s.lang === 'fr' ? '' : x.title, title_fr: x.title_fr || (s.lang === 'fr' ? x.title : '') };
    return h('div.m-item', h('h3', t('Link')), h('p', h('a', { href: x.url, target: '_blank', rel: 'noopener noreferrer' }, x.url), h('br'), h('small', t('Opens in a new tab. Check where it goes before you add it.'))),
      h('div.m-pair', field(t('Name, English'), input(l, 'title')), field(t('Name, French'), input(l, 'title_fr'))),
      h('div.m-row', btn(t('Approve and add to the profile'), 'bcu-btn-primary', function () { return decide(s, n, true, { rev: m.rev, link: l }); }), btn(t('Decline'), '', function () { return decide(s, n, false); })));
  }
  function photoItem(s, x, n, m) {
    var p = { slot: x.slot, caption: s.lang === 'fr' ? '' : x.caption, caption_fr: x.caption_fr || (s.lang === 'fr' ? x.caption : ''), credit: x.credit }, warn = h('p.m-hint');
    function look() { warn.textContent = p.slot !== 'more' && m.doc.photos.some(function (y) { return y.slot === p.slot; }) ? t('The photo that is there now moves to More photos.') : ''; }
    look();
    return h('div.m-item.m-sent', h('h3', t('Photo')), h('a', { href: pic(x.file), target: '_blank' }, h('img', { src: pic(x.file), alt: t('The photo that was sent') })),
      x.check ? h('p.m-verify', h('strong', t('To check') + ': '), x.check) : null,
      field(t('Where it goes'), h('select.bcu-field', { value: p.slot, onchange: function () { p.slot = this.value; look(); } }, ['head', 'boxing', 'more'].map(function (k) { return h('option', { value: k }, t(SLOTS[k])); }))), warn,
      h('div.m-pair', field(t('Caption, English'), input(p, 'caption')), field(t('Caption, French'), input(p, 'caption_fr'))), field(t('Photo credit'), input(p, 'credit')),
      h('div.m-row', btn(t('Approve and add to the profile'), 'bcu-btn-primary', function () { return decide(s, n, true, { rev: m.rev, photo: p }); }),
        btn(t('Decline'), '', function () { return ask(t('Decline this photo? It is deleted.'), t('Decline'), true).then(function (y) { return y && decide(s, n, false); }); })));
  }
  function suggestions(id, still) {
    var done = id === 'done', open = id && !done ? +id : 0;
    return api('GET', '/suggestions?state=' + (done ? 'done' : 'waiting')).then(function (list) {
      var who = {}; data.members.forEach(function (m) { who[m.id] = m; });
      if (!open) {
        if (!still()) return;
        frame('suggestions', [[t('Suggestions')]], t('Suggestions'), h('div', h('div.bcu-seg', { 'data-bcu': 'choice', 'data-bcu-label': t('Show') }, h('a', { href: '#suggestions', 'aria-current': done ? null : 'page' }, t('Waiting') + ' (' + data.waiting + ')'), h('a', { href: '#suggestions/done', 'aria-current': done ? 'page' : null }, t('Decided'))),
          h('section.bcu-card', list.length ? h('div.m-scroll', h('table.m-table', h('tbody', list.map(function (s) {
            var m = who[s.member_id], kinds = {};
            s.items.forEach(function (x) { kinds[x.type] = (kinds[x.type] || 0) + 1; });
            return h('tr', h('td', m && m.card.photo ? h('img.m-face', { src: pic(m.card.photo.file), alt: '', style: 'object-position:' + m.card.photo.pos }) : h('span.m-face')),
              h('td', done ? h('strong', m ? nameOf(m.card) : '') : h('a', { href: '#suggestions/' + s.id }, m ? nameOf(m.card) : ''), h('div', h('small', t('From {n}', { n: s.name }) + ', ' + when(s.sent_at)))),
              h('td', done ? s.items.map(function (x) { return h('span.m-pill.' + (x.state === 'added' ? 'ok' : 'bad'), t(KINDS[x.type]) + ': ' + t(x.state === 'added' ? 'added' : 'declined')); }) : [kinds.profile ? h('span.m-pill', t('Profile')) : null, kinds.text ? h('span.m-pill', t('Text')) : null, kinds.link ? h('span.m-pill', t('Links') + ': ' + kinds.link) : null, kinds.photo ? h('span.m-pill', t('Photos') + ': ' + kinds.photo) : null]),
              h('td.m-wide', done ? [h('small', s.done_by + ', ' + when(s.done_at) + ' '), btn(t('Delete'), 'bcu-btn-sm', function () { return ask(t('Delete this suggestion with the sender’s name and email? What was added to the profile stays.'), t('Delete'), true).then(function (y) { return y && api('DELETE', '/suggestion/' + s.id).then(go); }); })] : null));
          })))) : h('p', t(done ? 'Nothing was decided yet.' : 'No suggestions are waiting.'))), done ? null : loader()));
        return;
      }
      var s = list.filter(function (x) { return x.id === open; })[0];
      if (!s) { if (still()) location.hash = '#suggestions'; return; }
      return api('GET', '/member/' + s.member_id).then(function (m) {
        if (!still()) return;
        frame('suggestions', [[t('Suggestions'), '#suggestions'], [nameOf(m.doc)]], t('Suggestion for {n}', { n: nameOf(m.doc) }), h('section.bcu-card',
          h('p', h('strong', s.name), ' ', s.email ? h('a', { href: 'mailto:' + s.email }, s.email) : null, h('br'), h('small', when(s.sent_at) + (s.email ? ' – ' + t(s.lang === 'fr' ? 'Written in French' : 'Written in English') : ''))),
          s.source ? h('p', h('strong', t('How they know: ')), s.source) : null,
          h('p', h('a', { href: profile(m.slug), target: '_blank' }, t('See the profile as it is now'))),
          s.items.map(function (x, n) {
            if (x.state !== 'waiting') return h('div.m-item', h('span.m-pill.' + (x.state === 'added' ? 'ok' : 'bad'), t(KINDS[x.type]) + ': ' + t(x.state === 'added' ? 'added' : 'declined')));
            return { text: textItem, link: linkItem, photo: photoItem, profile: profileItem }[x.type](s, x, n, m);
          })));
      });
    });
  }

  /* ---- share ---- */
  function share() {
    var o = { lang: 'en', what: '' }, code = h('textarea.bcu-field.m-code', { readonly: true, rows: 4, 'aria-label': t('Code for another website') }), frameCode = h('textarea.bcu-field.m-code', { readonly: true, rows: 4, 'aria-label': t('Code without scripts') }), short = h('input.bcu-field.m-code', { readonly: true, 'aria-label': 'Shortcode' });
    function esc(s) { return s.replace(/&/g, '&amp;').replace(/"/g, '&quot;'); }
    function draw() {
      var w = o.what.split('=');
      var u = new URL(C.embed);
      if (w[0] === 'member') u = new URL(profile(w[1]));
      u.searchParams.set('embed', 1); u.searchParams.set('lang', o.lang);
      if (w[0] === 'category') u.searchParams.set('cat', w[1]);
      code.value = '<script async src="' + C.script + '" data-src="' + esc(C.embed) + '" data-lang="' + o.lang + '"' + (o.what ? ' data-' + w[0] + '="' + w[1] + '"' : '') + '><\/script>';
      frameCode.value = '<iframe src="' + esc(u.href) + '" title="' + (o.lang === 'fr' ? 'Panthéon de Boxe Canada' : 'Boxing Canada Hall of Fame') + '" style="width:100%;height:1200px;border:0"></iframe>';
      short.value = '[boxing_canada_hall_of_fame' + (o.what ? ' ' + w[0] + '="' + w[1] + '"' : '') + ']';
    }
    frame('share', [[t('Share')]], t('Share'), h('div',
      data.settings.embed ? null : h('div.bcu-note.bcu-note-warn', t('Showing the Hall of Fame on other websites is switched off in Settings.')),
      h('section.bcu-card', h('div.m-pair', field(t('What to show'), h('select.bcu-field', { onchange: function () { o.what = this.value; draw(); } }, h('option', { value: '' }, t('The entire Hall of Fame')),
        data.awards.some(function (a) { return a.status === 'shown'; }) ? h('option', { value: 'member=awards' }, t('Awards')) : null,
        h('optgroup', { label: t('National champions') }, C.levels.filter(function (l) { return data.settings.hidden_levels.indexOf(l[0]) < 0; }).map(function (l) { return h('option', { value: 'member=' + l[2] }, t('National champions') + ', ' + l[1]); })),
        h('optgroup', { label: t('Category') }, C.cats.map(function (c) { return h('option', { value: 'category=' + c[0] }, c[1]); })), h('optgroup', { label: t('One profile') }, data.members.filter(function (m) { return m.status === 'shown'; }).map(function (m) { return h('option', { value: 'member=' + m.slug }, nameOf(m.card)); })))),
        field(t('Language on other websites'), h('select.bcu-field', { onchange: function () { o.lang = this.value; draw(); } }, h('option', { value: 'en' }, t('English')), h('option', { value: 'fr' }, t('French')))))),
      h('section.bcu-card', h('h2', t('In a page of this website')), h('p', t('Paste this shortcode in the page. It follows the language of the page.')), short, h('div.m-row', btn(t('Copy'), '', function () { return copy(short.value); }))),
      h('section.bcu-card', h('h2', t('On another website')), h('p', t('Send this code to the other website. Changes made here show there by themselves, and the height adjusts itself.')), code, h('div.m-row', btn(t('Copy'), 'bcu-btn-primary', function () { return copy(code.value); })),
        h('h3', t('If that website doesn’t accept scripts')), h('p', t('This version has a fixed height, with its own scroll bar.')), frameCode, h('div.m-row', btn(t('Copy'), '', function () { return copy(frameCode.value); }))),
      h('section.bcu-card', h('h2', t('Links')), h('p', t('The entire Hall of Fame: '), h('a', { href: C['public'], target: '_blank' }, C['public'])), h('p.m-hint', t('Every profile has its own address too. Open it with “See the profile”.')))));
    draw();
  }

  /* ---- settings ---- */
  function settings() {
    if (!C.settings) return frame('settings', [[t('Settings')]], t('Settings'), h('p', t('Only NSO Administrators change the settings.')));
    var s = Object.assign({}, data.settings); s.reviewers = s.reviewers.join('\n'); s.notify = s.notify.join('\n');
    function check(k, label, hint) { return h('label.m-check', h('input', { type: 'checkbox', checked: s[k], onchange: function () { s[k] = this.checked; dirty = true; } }), h('span', label, h('small', hint))); }
    frame('settings', [[t('Settings')]], t('Settings'), h('div',
      h('section.bcu-card', h('h2', t('Introduction above the list')), pair(s, 'intro', t('Text'), false)),
      h('section.bcu-card', h('h2', t('Suggestions')), check('suggest', t('Visitors may suggest changes and additions'), t('Nothing changes on a profile before someone approves it.')),
        field(t('Send an email to these email addresses when a new suggestion is received for the HOF'), input(s, 'notify', { rows: 2 }, 'textarea'), t('One email address per line. Leave it empty to send no email: the number of waiting suggestions always shows here.'))),
      h('section.bcu-card', h('h2', t('Who may approve and edit')), h('p', t('NSO Administrators and WordPress administrators always can. Add others, such as the Hall of Fame Committee, with the email address of their account on this website.')), field(t('Email addresses, one per line'), input(s, 'reviewers', { rows: 3 }, 'textarea'))),
      h('section.bcu-card', h('h2', t('Other websites')), check('embed', t('Other websites may show the Hall of Fame'), t('The code for them is under Share.'))),
      h('div.m-save', btn(t('Save'), 'bcu-btn-primary', function () { return api('POST', '/settings', s).then(function () { dirty = false; toast(t('Saved.')); go(); }); }))));
  }

  go();
})();
