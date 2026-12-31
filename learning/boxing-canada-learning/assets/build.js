/* Boxing Canada Learning: making and running courses. Changes are saved by themselves to the draft; learners see them after Publish. */
(function () {
  'use strict';
  var B = window.BCL, h = B.h, t = B.t, tx = B.tx;

  /* ------------------------------------------------ all courses */

  B.screens.manage = function (p, on) {
    if (p[0]) return B.api('GET', '/manage/courses/' + p[0]).then(function (c) { if (on()) editor(c, p[1] || 'content', on); });
    return Promise.all([B.api('GET', '/manage/courses'), B.cfg.manages ? B.api('GET', '/manage/settings') : null]).then(function (r) {
      if (!on()) return;
      var name = h('input.bcu-field', { type: 'text', maxlength: 190, placeholder: t('Name of the new course'), 'aria-label': t('Name of the new course') });
      var add = B.btn(t('Create course'), 'bcu-btn-primary', function () {
        return B.api('POST', '/manage/courses', { title: name.value, title_fr: french.value }).then(function (c) { location.hash = '#/manage/' + c.id; });
      });
      name.onkeydown = function (e) { if (e.key === 'Enter') add.click(); };
      var french = h('input.bcu-field', { type: 'text', maxlength: 190, placeholder: t('Name in French'), 'aria-label': t('Name in French') });
      B.page({ tab: 'manage', title: t('Manage courses'), body: h('div',
        B.cfg.manages ? h('div.bcu-card.bcl-new', name, french, add, h('div.bcu-note.bcu-note-warn', h('b', t('Every course needs a French version.')), ' ', t('It must be complete before the course can be offered. The course’s French page helps you make it: it lists every text beside its French, and can draw French slides from your PowerPoint.'))) : null,
        r[0].length ? h('div.bcu-card.bcl-scroll', h('table.bcl-table.bcu-stack', h('thead', h('tr', [t('Course'), t('Status'), t('People'), t('Passed'), t('Last change')].map(function (x) { return h('th', x); }))),
          h('tbody', r[0].map(function (c) {
            return h('tr', h('td', h('a', { href: '#/manage/' + c.id }, tx(c, 'title'))), h('td', c.status === 'published' ? h('span.bcl-pill.ok', t('Published')) : h('span.bcl-pill', t('Draft'))), h('td', String(c.learners)), h('td', String(c.passed)), h('td', B.date(c.updated)));
          })))) : h('p.bcl-hint', t('There are no courses yet.')),
        r[1] ? videoSettings(r[1]) : null) });
    });
  };

  function videoSettings(s) {
    var key = h('input.bcu-field', { type: 'password', autocomplete: 'off', 'aria-label': t('Daily API key'), placeholder: t('Daily API key') });
    function save(v) { return B.api('POST', '/manage/settings', { daily_key: v }).then(function () { B.toast(t('Saved')); B.reload(); }); }
    return h('details.bcu-card.bcl-set', h('summary', t('Video for live classes') + ': ' + (s.daily ? t('Daily is connected') : t('not set up'))),
      h('p', t('Live classes can show a video call beside the slides. Create an account at daily.co, copy the API key from its Developers page, and paste it here. Without it, you can still use any meeting link.')),
      h('div.bcl-row', key, B.btn(t('Save'), 'bcu-btn-primary', function () { return save(key.value); }), s.daily ? B.btn(t('Disconnect'), '', function () { return save(''); }) : null));
  }

  /* ------------------------------------------------ one course */

  function editor(c, tab, on) {
    var map = c.map, set = c.settings, timer = null, saving = null, dirty = false, dead = false;
    var stateEl = h('span.bcl-hint', { role: 'status' }), head = h('div.bcl-row'), probs = h('div'), pane = h('div'), flow = h('div.bcl-flow');
    var shape = {};   // each picture's proportions, so its place is kept while it loads
    var open = null;   // id of the item being edited
    var ro = !c.manages, frNote = h('div');
    map.mt = map.mt || []; map.files = map.files || [];
    if (!map.copied || Array.isArray(map.copied)) map.copied = {};   // the website writes an empty list for "none"
    var french = B.frenchPart({ c: c, map: map, set: set, ro: ro, on: on, pane: pane, changed: changed, setName: setName, deckBox: deckBox, match: match });

    /* ---- saving ---- */
    function changed() {
      if (ro || dead) return;
      dirty = true;
      stateEl.textContent = t('Saving…');
      clearTimeout(timer);
      timer = setTimeout(quiet, 700);
    }
    function save() {
      clearTimeout(timer);
      if (saving) return saving.then(function () { return dirty ? save() : null; });
      if (!dirty || dead) return Promise.resolve();
      dirty = false;
      french.track();
      saving = B.api('POST', '/manage/courses/' + c.id, { rev: c.rev, map: map, settings: set }).then(function (r) {
        c.rev = r.rev; c.changed = r.changed; c.problems = r.problems; c.french = r.french; c.version = r.version; c.status = r.status;
        saving = null;
        if (!dirty) stateEl.textContent = t('All changes saved');
        header();
      }, function (e) {
        saving = null; dirty = true;
        stateEl.textContent = t('Not saved');
        if (e.status === 409) dead = true;
        throw e;
      });
      return saving.catch(function (e) { B.oops(e); return Promise.reject(e); });
    }
    function quiet() { save().catch(function () {}); }
    function warn(e) { if (dirty || saving) { e.preventDefault(); e.returnValue = ''; } }
    window.addEventListener('beforeunload', warn);
    B.onLeave(function () { window.removeEventListener('beforeunload', warn); return save().catch(function () {}); });

    /* ---- top of the page ---- */
    function header() {
      if (ro) return;
      var live = c.status === 'published';
      head.replaceChildren(
        live ? h('span.bcl-pill.ok', t('Published')) : h('span.bcl-pill', t('Draft')), stateEl, h('span.bcl-grow'),
        B.btn(t('Preview'), '', function () { return save().then(function () { location.hash = '#/preview/' + c.id; }); }),
        live ? B.btn(t('Unpublish'), '', function () { return save().then(function () { return B.api('POST', '/manage/courses/' + c.id + '/publish', { off: true }); }).then(function (r) { c.status = r.status; header(); }); }) : '',
        B.btn(live ? (c.changed ? t('Publish changes') : t('Up to date')) : t('Publish'), 'bcu-btn-primary', function () {
          return save().then(function () { return B.api('POST', '/manage/courses/' + c.id + '/publish', {}); }).then(function (r) {
            c.status = r.status; c.version = r.version; c.changed = r.changed; header(); B.toast(t('Published. People who already started finish the version they began.'));
          });
        }));
      if (live && !c.changed) head.lastChild.disabled = true;
      frNote.replaceChildren(c.french.length && tab !== 'french' ? h('div.bcu-note.bcu-note-warn', live ? t('Changes can’t be published before the French version is complete.') : t('This course can’t be offered before its French version is complete.'), ' ', h('a', { href: '#/manage/' + c.id + '/french' }, t('Go to the French version'))) : '');
      probs.replaceChildren(c.problems.length && map.sets.length ? h('div.bcu-note.bcu-note-warn', h('b', t('Before you can publish:')), h('ul', c.problems.slice(0, 6).map(function (p) {
        return h('li', p.set === 'files' ? h('a', { href: '#/manage/' + c.id + '/files' }, (p.name ? p.name + ': ' : '') + t(p.text)) : p.item || p.set ? h('a', { href: '#', onclick: function (e) { e.preventDefault(); if (tab !== 'content') return; open = p.item || null; content(); var x = document.getElementById(p.item ? 'edit-' + p.item : 'set-' + p.set); if (x) x.scrollIntoView({ block: 'center' }); } }, (p.name ? p.name + ': ' : '') + t(p.text)) : t(p.text));
      }))) : '');
      drawFlow();
    }

    /* ---- fields: English with French beside it (free: not part of the course's draft) ---- */
    function field(label, o, k, opt) {
      opt = opt || {};
      var i = h(opt.long ? 'textarea.bcu-field' : 'input.bcu-field', { value: o[k] === undefined ? '' : o[k], rows: opt.long ? opt.long : null, type: opt.long ? null : opt.type || 'text', min: opt.min, max: opt.max, step: opt.step, placeholder: opt.ph, disabled: ro && !opt.free, oninput: function () {
        o[k] = opt.type === 'number' ? parseFloat(this.value) || 0 : this.value; if (!opt.free) changed(); if (opt.then) opt.then();
      } });
      if (opt.key && /_fr$/.test(k)) copyMark(i, opt.key);
      return h('label.bcl-field', h('span', label), i, opt.hint ? h('small', opt.hint) : null);
    }
    /** Shows in a French field that it still holds the copied English. */
    function copyMark(i, key) {
      function mark() { i.classList.toggle('is-missing', french.isCopy(key, i.value)); }
      i.addEventListener('input', mark); mark();
    }
    /** With opt.key there is a button between the two that copies the English into the French. */
    function pair(en, fr, o, k, opt) {
      var a = field(en, o, k, opt), b = field(fr, o, k + '_fr', opt), copy = opt && opt.key ? french.copyOne(opt.key, function () { return o[k] || ''; }, b.querySelector('.bcu-field')) : null;
      return h('div.bcl-pair' + (copy ? '.has-copy' : ''), a, copy, b);
    }
    function check(label, o, k, hint, then) {
      return h('label.bcl-check', h('input', { type: 'checkbox', checked: !!o[k], disabled: ro, onchange: function () { o[k] = this.checked; changed(); if (then) then(); } }), h('span', label, hint ? h('small', hint) : null));
    }

    /* ---- the course as a picture: slide sets and the paths between them ---- */
    function setName(s, i) { return tx(s, 'name') || t('Slide set {n}', { n: i + 1 }); }
    function targets(n) {
      if (n.type === 'set') return [[n.to, '']];
      if (n.type === 'score') return [[n.pass, '≥ ' + B.pct(n.min)], [n.fail, '< ' + B.pct(n.min)]];
      if (n.type === 'choice') return n.options.map(function (o) { return [o.to, tx(o, 'label')]; });
      return [['finish', '']];
    }
    function drawFlow() {
      if (tab !== 'content') return;
      flow.replaceChildren();
      if (map.sets.length < 2) return;
      var ix = {}, col = {}, rows = {}, W = 168, H = 44, GX = 96, GY = 18;
      map.sets.forEach(function (s, i) { ix[s.id] = i; });
      // paths that lead back to an earlier set are left aside; then every set goes after all the sets that lead to it
      var on = {}, seen = {}, ahead = [];
      (function walk(id) {
        seen[id] = on[id] = true;
        targets(map.sets[ix[id]].next).forEach(function (x) {
          if (ix[x[0]] === undefined || on[x[0]]) return;
          ahead.push([id, x[0]]);
          if (!seen[x[0]]) walk(x[0]);
        });
        on[id] = false;
      })(map.start);
      col[map.start] = 0;
      for (var more = true; more;) {
        more = false;
        ahead.forEach(function (e) { if (col[e[0]] !== undefined && !(col[e[1]] > col[e[0]])) { col[e[1]] = col[e[0]] + 1; more = true; } });
      }
      var last = Math.max.apply(null, Object.keys(col).map(function (k) { return col[k]; }));
      map.sets.forEach(function (s) { if (col[s.id] === undefined) { col[s.id] = 0; s._lost = true; } else delete s._lost; });
      col.finish = last + 1;
      var order = map.sets.map(function (s) { return s.id; }).sort(function (a, b) { return (map.sets[ix[a]]._lost ? 1 : 0) - (map.sets[ix[b]]._lost ? 1 : 0); }).concat('finish');
      var pos = {};
      order.forEach(function (k) { var r = rows[col[k]] = (rows[col[k]] || 0) + 1; pos[k] = { x: col[k] * (W + GX) + 2, y: (r - 1) * (H + GY) + 8 }; });
      var tall = Math.max.apply(null, Object.keys(rows).map(function (k) { return rows[k]; })) * (H + GY) + 26, lane = tall, wide = (last + 2) * (W + GX) - GX + 4;
      var NS = 'http://www.w3.org/2000/svg';
      function el(tag, a, text) { var e = document.createElementNS(NS, tag); Object.keys(a).forEach(function (k) { e.setAttribute(k, a[k]); }); if (text !== undefined) e.textContent = text; return e; }
      function cut(x, n) { return x.length > n ? x.slice(0, n - 1) + '…' : x; }
      var svg = el('svg', { width: wide, height: tall, viewBox: '0 0 ' + wide + ' ' + tall, role: 'img', 'aria-label': t('Map of the course') });
      var defs = el('defs', {}), mk = el('marker', { id: 'bcl-arr', viewBox: '0 0 8 8', refX: 7, refY: 4, markerWidth: 7, markerHeight: 7, orient: 'auto' });
      mk.appendChild(el('path', { d: 'M0 0L8 4L0 8z', class: 'arr' })); defs.appendChild(mk); svg.appendChild(defs);
      map.sets.forEach(function (s) {
        var a = pos[s.id], list = targets(s.next);
        list.forEach(function (x, k) {
          var b = pos[x[0]]; if (!b) return;
          var y1 = a.y + H / 2 + (k - (list.length - 1) / 2) * 9, x1 = a.x + W, y2 = b.y + H / 2, d, lx, ly;
          if (b.x > a.x + W + GX + 1) {   // past other boxes: go round underneath them
            lane += 14; d = 'M' + x1 + ' ' + y1 + 'C' + (x1 + 40) + ' ' + y1 + ' ' + (x1 + 10) + ' ' + (lane - 14) + ' ' + (x1 + GX) + ' ' + (lane - 14) + 'L' + (b.x - GX) + ' ' + (lane - 14) + 'C' + (b.x - 10) + ' ' + (lane - 14) + ' ' + (b.x - 50) + ' ' + y2 + ' ' + (b.x - 2) + ' ' + y2;
            lx = b.x - GX; ly = lane - 18;
          } else if (b.x > a.x) { d = 'M' + x1 + ' ' + y1 + 'C' + (x1 + 44) + ' ' + y1 + ' ' + (b.x - 44) + ' ' + y2 + ' ' + (b.x - 2) + ' ' + y2; lx = b.x - 8; ly = y2 - 5; }
          else { var dip = Math.max(a.y, b.y) + H + 12; d = 'M' + (a.x + W / 2) + ' ' + (a.y + H) + 'C' + (a.x + W / 2) + ' ' + dip + ' ' + (b.x + W / 2) + ' ' + dip + ' ' + (b.x + W / 2) + ' ' + (b.y + H + 2); lx = (a.x + b.x + W) / 2; ly = dip + 4; }
          svg.appendChild(el('path', { d: d, class: 'edge', 'marker-end': 'url(#bcl-arr)' }));
          if (x[1]) svg.appendChild(el('text', { x: lx, y: ly, class: 'lbl', 'text-anchor': 'end' }, cut(x[1], 14)));
        });
      });
      svg.setAttribute('height', lane); svg.setAttribute('viewBox', '0 0 ' + wide + ' ' + lane);
      order.forEach(function (k) {
        var p = pos[k], s = map.sets[ix[k]], g = el('g', { class: 'node' + (k === 'finish' ? ' end' : s._lost ? ' lost' : k === map.start ? ' first' : '') });
        g.appendChild(el('rect', { x: p.x, y: p.y, width: W, height: H, rx: 6 }));
        g.appendChild(el('text', { x: p.x + 10, y: p.y + (k === 'finish' ? 27 : 19), class: 'nm' }, k === 'finish' ? t('End of the course') : cut(setName(s, ix[k]), 22)));
        if (s) {
          var sl = s.items.filter(function (i) { return i.type === 'slide'; }).length, q = s.items.filter(function (i) { return i.type === 'quiz'; }).length;
          g.appendChild(el('text', { x: p.x + 10, y: p.y + 35, class: 'sub' }, s._lost ? t('No path leads here') : t('Slides: {a}', { a: sl }) + (q ? ' · ' + t('Quizzes: {b}', { b: q }) : '')));
          g.style.cursor = 'pointer';
          g.addEventListener('click', function () { document.getElementById('set-' + k).scrollIntoView({ behavior: 'smooth', block: 'start' }); });
        }
        svg.appendChild(g);
      });
      map.sets.forEach(function (s) { delete s._lost; });
      flow.append(svg);
    }

    /* ---- content: the slide sets ---- */

    /** Asks for a presentation: a dropped or chosen file, or a Google Slides link. done(result) gets the slides. */
    function deckBox(label, done, french) {
      var box = h('div.bcl-drop'), file = h('input', { type: 'file', accept: '.pptx,.ppsx,.pdf', hidden: true });
      var link = h('input.bcu-field', { type: 'url', placeholder: t('or paste a Google Slides link'), 'aria-label': t('Google Slides link') });
      function run(src) {
        if (!src) return;
        var msg = h('p', { role: 'status' }, t('Reading the presentation…')), bar = h('div.bcl-bar', h('i', { style: 'width:0' }));
        var hold = [].slice.call(box.childNodes);
        box.replaceChildren(msg, bar);
        function stay(e) { e.preventDefault(); e.returnValue = ''; }
        window.addEventListener('beforeunload', stay);
        B.importDeck(c.id, src, function (i, n) { if (n) { msg.textContent = t('Slide {a} of {b}', { a: i, b: n }); bar.firstChild.style.width = Math.round(100 * i / n) + '%'; } }, !french)
          .then(function (r) {
            if (!on()) return;
            if (!r.slides.length) throw new Error(t('No slides were found in this presentation.'));
            if (r.hidden) B.toast(r.hidden === 1 ? t('One hidden slide was left out.') : t('{n} hidden slides were left out.', { n: r.hidden }));
            done(r, typeof src === 'string' ? '' : src.name.replace(/\.\w+$/, ''));
          }).catch(function (e) { box.replaceChildren.apply(box, hold); B.oops(e); })
          .then(function () { window.removeEventListener('beforeunload', stay); });
      }
      file.onchange = function () { run(file.files[0]); file.value = ''; };
      box.append(file, h('b', label), h('div.bcl-row.center', h('button.bcu-btn.bcu-btn-primary', { type: 'button', onclick: function () { file.click(); } }, t('Choose a PowerPoint or PDF')), link, h('button.bcu-btn', { type: 'button', onclick: function () { run(link.value.trim()); } }, t('Import'))),
        h('small', t('You can also drop the file here. For Google Slides, sharing must be set to “Anyone with the link”.')));
      box.ondragover = function (e) { e.preventDefault(); box.classList.add('over'); };
      box.ondragleave = function () { box.classList.remove('over'); };
      box.ondrop = function (e) { e.preventDefault(); box.classList.remove('over'); run(e.dataTransfer.files[0]); };
      return box;
    }

    function dest(value, put) {
      return h('select.bcu-field', { value: value || '', disabled: ro, onchange: function () { put(this.value); changed(); drawFlow(); } },
        h('option', { value: '' }, t('Choose…')), map.sets.map(function (s, i) { return h('option', { value: s.id }, setName(s, i)); }), h('option', { value: 'finish' }, t('End of the course')));
    }

    function nextBox(s) {
      var box = h('div.bcl-next');
      function draw() {
        var n = s.next, inner = null;
        var kind = h('select.bcu-field', { value: n.type, disabled: ro, 'aria-label': t('After this slide set'), onchange: function () {
          var k = this.value, i = map.sets.indexOf(s), nx = map.sets[i + 1] ? map.sets[i + 1].id : '';
          s.next = k === 'set' ? { type: k, to: nx } : k === 'choice' ? { type: k, prompt: '', prompt_fr: '', options: [{ id: B.id(), label: '', label_fr: '', to: nx }, { id: B.id(), label: '', label_fr: '', to: '' }] } : k === 'score' ? { type: k, min: 70, pass: 'finish', fail: '' } : { type: 'finish' };
          changed(); draw(); drawFlow();
        } }, h('option', { value: 'finish' }, t('End the course')), h('option', { value: 'set' }, t('Go to another slide set')), h('option', { value: 'choice' }, t('Let the learner choose a path')), h('option', { value: 'score' }, t('Decide by quiz score')));
        if (n.type === 'set') inner = dest(n.to, function (v) { n.to = v; });
        if (n.type === 'score') inner = h('div.bcl-row', t('With at least'), h('input.bcu-field.num', { type: 'number', min: 1, max: 100, value: n.min, disabled: ro, 'aria-label': t('Score in percent'), oninput: function () { n.min = parseInt(this.value, 10) || 0; changed(); drawFlow(); } }), t('% in this set’s quizzes, go to'), dest(n.pass, function (v) { n.pass = v; }), t('otherwise go to'), dest(n.fail, function (v) { n.fail = v; }));
        if (n.type === 'choice') inner = h('div', pair(t('Question to the learner'), t('In French'), n, 'prompt', { ph: t('Choose your path') }), n.options.map(function (o) {
          return h('div.bcl-row.bcl-opt', field(t('Button'), o, 'label', { then: drawFlow }), field(t('In French'), o, 'label_fr'), h('label.bcl-field', h('span', t('Goes to')), dest(o.to, function (v) { o.to = v; })),
            n.options.length > 2 && !ro ? h('button.bcu-btn.bcu-btn-sm.bcu-btn-quiet', { type: 'button', 'aria-label': t('Remove'), onclick: function () { n.options.splice(n.options.indexOf(o), 1); changed(); draw(); drawFlow(); } }, '✕') : null);
        }), ro ? null : h('button.bcu-btn.bcu-btn-sm', { type: 'button', onclick: function () { n.options.push({ id: B.id(), label: '', label_fr: '', to: '' }); changed(); draw(); } }, t('Add a path')));
        box.replaceChildren(h('div.bcl-row', h('b', t('After this slide set')), kind, n.type === 'choice' ? null : inner), n.type === 'choice' ? inner : '');
      }
      draw();
      return box;
    }

    function insert(s, at, item) { s.items.splice(at, 0, item); open = item.id; changed(); content(); var e = document.getElementById('edit-' + item.id); if (e) e.scrollIntoView({ block: 'center' }); }
    function newQuiz() { return { id: B.id(), type: 'quiz', title: '', title_fr: '', pass: 80, tries: 0, must: false, counts: true, shuffle: false, questions: [question('one')] }; }
    function question(kind) {
      var tf = kind === 'tf';
      return { id: B.id(), kind: tf ? 'one' : kind, text: '', text_fr: '', why: '', why_fr: '', points: 1, answers: [], answers_fr: [], options: kind === 'short' ? [] : [{ id: B.id(), text: tf ? 'True' : '', text_fr: tf ? 'Vrai' : '', ok: false }, { id: B.id(), text: tf ? 'False' : '', text_fr: tf ? 'Faux' : '', ok: false }] };
    }

    /** Slides from a second presentation, matched by order: new pictures, or the French ones. */
    function match(s, r, french) {
      var old = s.items.filter(function (i) { return i.type === 'slide'; }), n = Math.min(old.length, r.slides.length);
      for (var i = 0; i < n; i++) {
        var o = old[i], x = r.slides[i];
        if (french) { o.file_fr = x.file; o.auto = o.same = false; if (x.notes) o.notes_fr = x.notes; continue; }
        var had = {};
        (o.texts || []).forEach(function (w) { had[w.en] = w.fr; });
        x = slide(x);
        x.texts.forEach(function (w) { w.fr = had[w.en] || ''; });
        o.file = x.file; o.deck = x.deck; o.n = x.n; o.texts = x.texts; o.fixed = x.fixed;
        if (o.auto) { o.file_fr = ''; o.auto = false; }   // was drawn from the old slide
        if (x.notes) o.notes = x.notes;
      }
      if (!french) r.slides.slice(n).forEach(function (x) { s.items.push(slide(x)); });
      if (old.length !== r.slides.length) B.toast(t('This presentation has {a} slides and the slide set had {b}. Check that they still match.', { a: r.slides.length, b: old.length }), true);
      changed(); show();
    }
    function slide(x) {
      return { id: B.id(), type: 'slide', file: x.file, file_fr: '', notes: x.notes, notes_fr: '', deck: x.deck || '', n: x.n || 0, texts: (x.texts || []).map(function (w) { return { en: w, fr: '' }; }), fixed: !!x.fixed, same: !!x.blank, auto: false };
    }

    function setCard(s, i) {
      var strip = h('div.bcl-strip.edit'), edit = h('div'), extra = h('div'), num = 0, thumbs = {};
      function plus(at) {
        return ro ? null : h('span.bcl-plus', h('button', { type: 'button', title: t('Add a quiz or video here'), 'aria-label': t('Add a quiz or video here'), onclick: function (e) {
          var m = h('span.bcl-menu', h('button', { type: 'button', onclick: function () { insert(s, at, newQuiz()); } }, t('Quiz')), h('button', { type: 'button', onclick: function () { insert(s, at, { id: B.id(), type: 'video', url: '', url_fr: '', title: '', title_fr: '' }); } }, t('Video')));
          var had = document.querySelector('.bcl-menu'); if (had) had.remove();
          e.currentTarget.parentNode.appendChild(m);
          setTimeout(function () { document.addEventListener('click', function shut() { m.remove(); document.removeEventListener('click', shut); }); });
        } }, '+'));
      }
      strip.append.apply(strip, [plus(0)].filter(Boolean));
      s.items.forEach(function (x, k) {
        if (x.type === 'slide') num++;
        strip.append(thumbs[x.id] = h('button.bcl-thumb' + (x.type !== 'slide' ? '.' + x.type : ''), { type: 'button', onclick: function () { pick(open === x.id ? null : x.id, this); } },
          x.type === 'slide' ? h('img', { onload: function () { shape[B.slideFile(x)] = this.naturalWidth + '/' + this.naturalHeight; }, src: B.slideUrl(c.id, B.slideFile(x)), alt: t('Slide {n}', { n: num }), loading: 'lazy' }) : h('span', x.type === 'quiz' ? t('Quiz') : t('Video')),
          h('small', x.type === 'slide' ? String(num) + (x.file_fr ? ' · FR' : '') : tx(x, 'title'))));
        var pl = plus(k + 1); if (pl) strip.append(pl);
      });
      function fill() {
        var cur = s.items.filter(function (x) { return x.id === open; })[0];
        Object.keys(thumbs).forEach(function (k) { thumbs[k].classList.toggle('is-on', k === open); thumbs[k].setAttribute('aria-expanded', String(k === open)); });
        edit.replaceChildren(cur ? itemEditor(s, cur, pick) : '');
      }
      /** Opens another item (or none) while the page stays exactly where it is. */
      function pick(id, from) {
        var here = !open || thumbs[open], y = window.scrollY, top = from && from.getBoundingClientRect().top;
        open = id;
        if (here) {
          fill(); window.scrollTo(0, y);
          // a shorter item near the bottom of the page: leave room, or the page would jump up
          if (id && window.scrollY < y) { var e = edit.firstChild; e.style.minHeight = e.offsetHeight + Math.ceil(y - window.scrollY) + 'px'; window.scrollTo(0, y); }
          return;
        }
        content();   // what was open belongs to another slide set: closing it moves this one
        window.scrollBy(0, document.getElementById('set-' + s.id).querySelectorAll('.bcl-thumb')[s.items.map(function (i) { return i.id; }).indexOf(id)].getBoundingClientRect().top - top);
      }
      fill();

      function second(label, french) {
        return h('button.bcu-btn.bcu-btn-sm', { type: 'button', onclick: function () { extra.replaceChildren(deckBox(label, function (r) { match(s, r, french); }, french)); } }, label);
      }
      var hasSlides = s.items.some(function (x) { return x.type === 'slide'; });
      return h('section.bcu-card.bcl-setcard', { id: 'set-' + s.id },
        h('div.bcl-row', h('span.bcl-letter', i < 26 ? String.fromCharCode(65 + i) : String(i + 1)), h('div.bcl-grow', pair(t('Name of the slide set'), t('In French'), s, 'name', { ph: t('Slide set {n}', { n: i + 1 }), then: drawFlow })),
          s.id === map.start ? h('span.bcl-pill.go', t('Starts here')) : ro ? null : h('button.bcu-btn.bcu-btn-sm', { type: 'button', onclick: function () { map.start = s.id; changed(); content(); } }, t('Start here')),
          ro ? null : B.btn(t('Delete'), 'bcu-btn-sm.bcu-btn-quiet', function () { return B.ask(t('Delete this slide set, with its quizzes?'), t('Delete')).then(function (y) {
            if (!y) return;
            map.sets.splice(map.sets.indexOf(s), 1);
            if (map.start === s.id) map.start = map.sets[0] ? map.sets[0].id : '';
            changed(); content();
          }); })),
        s.items.length ? strip : null, edit,
        ro ? null : hasSlides ? h('div', h('div.bcl-row', second(t('Replace the slide pictures'), false), second(t('Add the French slides'), true), h('button.bcu-btn.bcu-btn-sm', { type: 'button', onclick: function () { insert(s, s.items.length, newQuiz()); } }, t('Add a quiz at the end'))), extra)
          : deckBox(t('Add slides'), function (r) { s.items = r.slides.map(slide).concat(s.items); changed(); content(); }),
        nextBox(s));
    }

    function big(file) { return h('img.bcl-big', { src: B.slideUrl(c.id, file), alt: '', style: 'aspect-ratio:' + (shape[file] || '16/9'), onload: function () { this.style.aspectRatio = shape[file] = this.naturalWidth + '/' + this.naturalHeight; } }); }
    function itemEditor(s, x, pick) {
      var k = s.items.indexOf(x), body;
      function step(by, cls, label) {
        return h('button.bcu-btn.bcu-btn-sm.' + cls, { type: 'button', disabled: !s.items[k + by], onclick: function () {
          pick(s.items[k + by].id);
          var e = document.getElementById('edit-' + open), b = e.querySelector('.' + cls);
          (b.disabled ? e.querySelector('.bcl-prev:not(:disabled),.bcl-fwd:not(:disabled)') : b).focus({ preventScroll: true });
        } }, label);
      }
      function shift(by) { s.items.splice(k, 1); s.items.splice(k + by, 0, x); changed(); content(); }
      if (x.type === 'slide') body = h('div', h('div.bcl-pair', big(x.file), x.file_fr ? big(x.file_fr) : null), pair(t('Speaker notes'), t('In French'), x, 'notes', { long: 4 }));
      else if (x.type === 'video') body = h('div', h('div.bcl-pair', field(t('YouTube or Vimeo link'), x, 'url', { type: 'url', hint: t('Unlisted videos work.') }), field(t('French video (optional)'), x, 'url_fr', { type: 'url', hint: t('Without it, everyone sees the same video.') })), pair(t('Title'), t('In French'), x, 'title'));
      else body = quizEditor(x);
      return h('div.bcl-edit', { id: 'edit-' + x.id }, h('div.bcl-row.bcl-edithead', step(-1, 'bcl-prev', '‹ ' + t('Previous')), step(1, 'bcl-fwd', t('Next') + ' ›'), h('b', x.type === 'slide' ? t('Slide {n}', { n: s.items.slice(0, k + 1).filter(function (i) { return i.type === 'slide'; }).length }) : x.type === 'quiz' ? t('Quiz') : t('Video')), h('span.bcl-grow'),
        ro ? null : [h('button.bcu-btn.bcu-btn-sm', { type: 'button', disabled: k === 0, onclick: function () { shift(-1); } }, t('Move earlier')), h('button.bcu-btn.bcu-btn-sm', { type: 'button', disabled: k === s.items.length - 1, onclick: function () { shift(1); } }, t('Move later')),
          B.btn(t('Delete'), 'bcu-btn-sm.bcu-btn-danger', function () { return (x.type === 'quiz' ? B.ask(t('Delete this quiz?'), t('Delete')) : Promise.resolve(true)).then(function (y) { if (y) { s.items.splice(s.items.indexOf(x), 1); open = null; changed(); content(); } }); })],
        h('button.bcu-btn.bcu-btn-sm', { type: 'button', onclick: function () { open = null; content(); } }, t('Close'))), body);
    }

    function marked(key, tag, attrs) { var i = h(tag, attrs); if (key) copyMark(i, key); return i; }
    function answers(q, key, two) { return h('div.bcl-pair' + (ro ? '' : '.has-copy'), two[0], french.copyOne(key, function () { return q.answers.join('\n'); }, two[1].querySelector('.bcu-field')), two[1]); }
    function option(key, o, box) { return [french.copyOne(key, function () { return o.text; }, box), box]; }
    function quizEditor(x) {
      var box = h('div');
      function draw() {
        var copy = french.copyButton(x, draw), key = function (q, k) { return x.id + '|' + q.id + '|' + k; };
        box.replaceChildren(copy ? h('div.bcl-row', copy, h('small', t('Fills only the French fields that are empty.'))) : '',
          Object.keys(map.copied).some(function (k) { return k.indexOf(x.id + '|') === 0; }) ? h('p.bcl-hint', t('Yellow fields still hold the English and don’t count as French yet. Translate them here. If a text is the same in French, confirm it on the French version page.')) : '',
          pair(t('Title'), t('In French'), x, 'title', { ph: t('Quiz'), key: x.id + '|title' }),
          h('div.bcl-rules', field(t('Pass mark (%)'), x, 'pass', { type: 'number', min: 0, max: 100, hint: t('0 = no pass mark') }), field(t('Tries allowed'), x, 'tries', { type: 'number', min: 0, max: 50, hint: t('0 = no limit') }),
            h('div', check(t('Must be passed to go on'), x, 'must', t('Without tries left, the learner fails the course.')), check(t('Counts toward the course score'), x, 'counts'), check(t('Show the answers in a random order'), x, 'shuffle', t('A new order for each learner and each try. True/False and “All of the above” keep their place.')))),
          h('div', x.questions.map(function (q, n) {
            return h('div.bcl-qedit', h('div.bcl-row', h('span.bcl-qn', String(n + 1)), h('b', q.kind === 'one' ? t('One correct answer') : q.kind === 'many' ? t('Several correct answers') : t('Short answer')), h('span.bcl-grow'),
              h('label.bcl-inline', t('Points'), h('input.bcu-field.num', { type: 'number', min: 1, max: 100, value: q.points, disabled: ro, oninput: function () { q.points = parseInt(this.value, 10) || 1; changed(); } })),
              ro ? null : [n ? h('button.bcu-btn.bcu-btn-sm.bcu-btn-quiet', { type: 'button', 'aria-label': t('Move earlier'), onclick: function () { x.questions.splice(n, 1); x.questions.splice(n - 1, 0, q); changed(); draw(); } }, '↑') : null,
                h('button.bcu-btn.bcu-btn-sm.bcu-btn-quiet', { type: 'button', 'aria-label': t('Delete'), onclick: function () { x.questions.splice(n, 1); changed(); draw(); } }, '✕')]),
              pair(t('Question'), t('In French'), q, 'text', { long: 2, key: key(q, 'text') }),
              q.kind === 'short' ? answers(q, key(q, 'answers'), ['answers', 'answers_fr'].map(function (k, i) { return h('label.bcl-field', h('span', i ? t('In French') : t('Accepted answers, one per line')), marked(i && key(q, 'answers'), 'textarea.bcu-field', { rows: 3, disabled: ro, value: (q[k] || []).join('\n'), oninput: function () { q[k] = B.lines(this.value); changed(); } }), h('small', i ? t('An answer in either language is accepted.') : t('Capitals, accents and end punctuation don’t matter.'))); }))
                : h('div', q.options.map(function (o, m) {
                  return h('div.bcl-row.bcl-opt', h('input', { type: q.kind === 'one' ? 'radio' : 'checkbox', name: 'ok-' + q.id, checked: o.ok, disabled: ro, 'aria-label': t('Correct answer'), title: t('Correct answer'), onchange: function () { if (q.kind === 'one') q.options.forEach(function (z) { z.ok = false; }); o.ok = this.checked; changed(); } }),
                    h('input.bcu-field', { type: 'text', value: o.text, disabled: ro, placeholder: t('Answer {n}', { n: m + 1 }), 'aria-label': t('Answer {n}', { n: m + 1 }), oninput: function () { o.text = this.value; changed(); } }),
                    option(key(q, o.id), o, marked(key(q, o.id), 'input.bcu-field', { type: 'text', value: o.text_fr, disabled: ro, placeholder: t('In French'), 'aria-label': t('In French'), oninput: function () { o.text_fr = this.value; changed(); } })),
                    q.options.length > 2 && !ro ? h('button.bcu-btn.bcu-btn-sm.bcu-btn-quiet', { type: 'button', 'aria-label': t('Remove'), onclick: function () { q.options.splice(m, 1); changed(); draw(); } }, '✕') : null);
                }), h('p.bcl-hint', q.kind === 'one' ? t('Mark the correct answer.') : t('Mark every correct answer.')), ro ? null : h('button.bcu-btn.bcu-btn-sm', { type: 'button', onclick: function () { q.options.push({ id: B.id(), text: '', text_fr: '', ok: false }); changed(); draw(); } }, t('Add an answer'))),
              pair(t('Explanation shown afterwards (optional)'), t('In French'), q, 'why', { long: 1, key: key(q, 'why') }));
          })),
          ro ? '' : h('div.bcl-row', t('Add a question:'), [['one', t('One answer')], ['many', t('Several answers')], ['tf', t('True or false')], ['short', t('Short answer')]].map(function (a) {
            return h('button.bcu-btn.bcu-btn-sm', { type: 'button', onclick: function () { x.questions.push(question(a[0])); changed(); draw(); } }, a[1]);
          })));
      }
      draw();
      return box;
    }

    function content() {
      var y = window.scrollY;
      pane.replaceChildren(probs, flow, h('div', map.sets.map(setCard)),
        ro ? '' : map.sets.length ? h('div.bcl-row.center', h('button.bcu-btn.bcu-btn-lg', { type: 'button', onclick: function () { add([], ''); } }, t('Add a slide set')))
          : deckBox(t('Start with your slides'), function (r, name) { add(r.slides.map(slide), name); }));
      window.scrollTo(0, y);
      drawFlow();
    }
    function show() { if (tab === 'french') french.show(); else content(); }
    function add(items, name) {
      var s = { id: B.id(), name: name, name_fr: '', items: items, next: { type: 'finish' } };
      map.sets.push(s); if (!map.start) map.start = s.id;
      changed(); content();
      document.getElementById('set-' + s.id).scrollIntoView({ block: 'start' });
    }

    /* ---- files attached to the course ---- */
    function files() {
      /** Where the file is, in one language: an upload or a link. */
      function source(f, l) {
        var box = h('div.bcl-field'), pick = h('input', { type: 'file', hidden: true, onchange: function () { send(this.files[0]); this.value = ''; } });
        function send(file) {
          if (!file) return;
          var bar = h('i', { style: 'width:0' });
          box.replaceChildren(h('span', { role: 'status' }, t('Uploading {x}…', { x: file.name })), h('div.bcl-bar', bar));
          function stay(e) { e.preventDefault(); e.returnValue = ''; }
          window.addEventListener('beforeunload', stay);
          (file.size > 157286400 ? Promise.reject(new Error(t('The website could not keep this file. It can be up to 150 MB.'))) : !file.size ? Promise.reject(new Error(t('This file is empty.'))) : B.sendFile('/manage/courses/' + c.id + '/attach?name=' + encodeURIComponent(file.name), file, function (a, b) { bar.style.width = Math.round(100 * a / b) + '%'; })).then(function (name) {
            if (!on()) return;
            f['file' + l] = name; f['name' + l] = file.name; f['size' + l] = file.size; f['link' + l] = '';
            if (!l && !f.title) { f.title = file.name.replace(/\.\w+$/, '').replace(/_/g, ' '); files(); }
            changed();
          }).catch(B.oops).then(function () { window.removeEventListener('beforeunload', stay); if (on()) draw(); });
        }
        function draw() {
          var up = f['file' + l];
          box.replaceChildren(h('span', l ? t('French file') : t('English file')), up ? h('div.bcl-row', h('a', { href: B.fileUrl(c.id, up), target: '_blank', rel: 'noopener' }, f['name' + l]), h('small', B.fileInfo(f, l)),
            ro ? null : h('button.bcu-btn.bcu-btn-sm.bcu-btn-quiet', { type: 'button', onclick: function () { f['file' + l] = f['name' + l] = ''; f['size' + l] = 0; changed(); draw(); } }, t('Remove')))
            : h('div.bcl-row', ro ? null : h('button.bcu-btn.bcu-btn-sm', { type: 'button', onclick: function () { pick.click(); } }, t('Upload a file')), pick,
              h('input.bcu-field', { type: 'url', value: f['link' + l] || '', disabled: ro, placeholder: t('or paste a link'), 'aria-label': l ? t('Link to the French file') : t('Link to the English file'), oninput: function () { f['link' + l] = this.value.trim(); changed(); }, onchange: function () { if (this.value.trim() && !/^https?:\/\//i.test(this.value.trim())) { f['link' + l] = this.value = 'https://' + this.value.trim(); changed(); } } })));
        }
        draw();
        return box;
      }
      function card(f, k) {
        function shift(by) { map.files.splice(k, 1); map.files.splice(k + by, 0, f); changed(); files(); }
        return h('section.bcu-card', { id: 'file-' + f.id }, h('div.bcl-row', h('b', t('File {n}', { n: k + 1 })), h('span.bcl-grow'), ro ? null : [
          h('button.bcu-btn.bcu-btn-sm', { type: 'button', disabled: !k, onclick: function () { shift(-1); } }, t('Move earlier')),
          h('button.bcu-btn.bcu-btn-sm', { type: 'button', disabled: k === map.files.length - 1, onclick: function () { shift(1); } }, t('Move later')),
          B.btn(t('Delete'), 'bcu-btn-sm.bcu-btn-danger', function () { return B.ask(t('Take this file off the course?'), t('Delete')).then(function (y) { if (y) { map.files.splice(map.files.indexOf(f), 1); changed(); files(); } }); })]),
          pair(t('Title'), t('In French'), f, 'title'), pair(t('Description'), t('In French'), f, 'about', { long: 2 }),
          h('div.bcl-pair', source(f, ''), f.same ? h('div') : source(f, '_fr')),
          check(t('The same file serves both languages'), f, 'same', t('For example a bilingual document.'), files));
      }
      var y = window.scrollY;
      pane.replaceChildren(h('p.bcl-hint', t('Learners find these with the course: on their list of courses, under the slides and in live classes. Changes reach them when you publish.')),
        h('div', map.files.map(card)), ro ? '' : h('div.bcl-row', h('button.bcu-btn.bcu-btn-primary', { type: 'button', onclick: function () {
          var f = { id: B.id(), title: '', title_fr: '', about: '', about_fr: '', file: '', file_fr: '', name: '', name_fr: '', size: 0, size_fr: 0, link: '', link_fr: '', same: false };
          map.files.push(f); changed(); files();
          var e = document.getElementById('file-' + f.id); e.scrollIntoView({ block: 'nearest' }); e.querySelector('input').focus({ preventScroll: true });
        } }, t('Add a file or link'))));
      window.scrollTo(0, y);
    }

    /* ---- settings ---- */
    function settings() {
      var price = { v: set.price_cents / 100 };
      var who = h('select.bcu-field', { value: set.open_to, disabled: ro, onchange: function () { set.open_to = this.value; changed(); } }, h('option', { value: 'all' }, t('Everyone who is signed in')), h('option', { value: 'coach' }, t('Coaches')), h('option', { value: 'official' }, t('Officials')), h('option', { value: 'invite' }, t('Only people I add')));
      pane.replaceChildren(h('div.bcu-card.bcl-form', pair(t('Name of the course'), t('In French'), set, 'title'), pair(t('Description'), t('In French'), set, 'about', { long: 3 }),
        h('div.bcl-rules', field(t('Pass mark for the course (%)'), set, 'pass_mark', { type: 'number', min: 0, max: 100, hint: t('Over all counted quizzes on the learner’s path. 0 = finishing is enough.') }),
          field(t('Times the course may be taken'), set, 'max_tries', { type: 'number', min: 0, max: 100, hint: t('0 = no limit') }),
          h('label.bcl-field', h('span', t('Open to')), who),
          field(t('Price (CAD)'), price, 'v', { type: 'number', min: 0, step: '0.01', hint: t('0 = free. Until online payment is added, you mark people as paid under Learners.'), then: function () { set.price_cents = Math.round(price.v * 100); } })),
        check(t('People can take the course on their own'), set, 'self_paced', t('Turn off for a course only given as a live class.')),
        check(t('Show the speaker notes to learners'), set, 'show_notes'),
        h('label.bcl-field', h('span', t('Instructors: email addresses, one per line')), h('textarea.bcu-field', { rows: 3, value: set.instructors.join('\n'), disabled: ro, oninput: function () { set.instructors = this.value.split(/[\s,;]+/).filter(Boolean); changed(); } }), h('small', t('Instructors can run live classes and see results. They can’t change the course.')))),
        ro ? '' : h('div.bcl-row', B.btn(t('Delete this course'), 'bcu-btn-danger', function () {
          return B.ask(t('Delete this course for good, with its slides?'), t('Delete')).then(function (y) { if (y) return B.api('DELETE', '/manage/courses/' + c.id).then(function () { dirty = false; dead = true; location.hash = '#/manage'; }); });
        })));
    }

    /* ---- learners ---- */
    function learners() {
      return B.api('GET', '/manage/courses/' + c.id + '/learners').then(function draw(list) {
        if (!on()) return;
        function act(body) { return B.api('POST', '/manage/courses/' + c.id + '/learners', body).then(draw); }
        var who = h('input.bcu-field', { type: 'text', placeholder: t('Email address or participant number'), 'aria-label': t('Email address or participant number') });
        pane.replaceChildren(ro ? '' : h('div.bcu-card.bcl-new', who, B.btn(t('Add to the course'), 'bcu-btn-primary', function () { return act({ do: 'add', who: who.value }); })),
          list.length ? h('div.bcu-card.bcl-scroll', h('div.bcl-row.between', h('b', t('People') + ': ' + list.length), B.btn(t('Download as a spreadsheet'), 'bcu-btn-sm', function () {
            B.csv('learners.csv', [[t('Name'), t('Email'), t('Participant'), t('Status'), t('Score (%)'), t('Completed'), t('Tries')]].concat(list.map(function (l) { return [l.name, l.email, l.participant, word(l), l.score, l.completed ? l.completed.slice(0, 10) : '', l.tries]; })));
          })), h('table.bcl-table.bcu-stack', h('thead', h('tr', [t('Name'), t('Status'), t('Score'), t('Completed'), t('Tries'), ''].map(function (x) { return h('th', x); }))), h('tbody', list.map(function (l) {
            return h('tr', h('td', l.name, h('small', l.email)), h('td', h('span.bcl-pill' + (l.result === 'passed' ? '.ok' : l.result === 'failed' ? '.bad' : l.status === 'unpaid' ? '.warn' : ''), word(l))), h('td', l.score === null ? '' : B.pct(l.score)), h('td', B.date(l.completed)), h('td', String(l.tries)),
              h('td.end', ro ? null : [l.status === 'unpaid' ? B.btn(t('Mark as paid'), 'bcu-btn-sm', function () { return act({ do: 'paid', user: l.user }); }) : null,
                l.tries && l.result !== 'passed' ? B.btn(t('Give new tries'), 'bcu-btn-sm', function () { return B.ask(t('Clear this person’s tries, so they start the course fresh?'), t('Give new tries')).then(function (y) { if (y) return act({ do: 'again', user: l.user }); }); }) : null,
                !l.result ? B.btn(t('Remove'), 'bcu-btn-sm.bcu-btn-quiet', function () { return B.ask(t('Take this person off the course?'), t('Remove')).then(function (y) { if (y) return act({ do: 'remove', user: l.user }); }); }) : null]));
          })))) : h('p.bcl-hint', t('Nobody has started this course yet.')));
      });
    }
    function word(l) { return l.result === 'passed' ? t('Passed') : l.result === 'failed' ? t('Not passed') : l.status === 'unpaid' ? t('Payment needed') : l.tries ? t('In progress') : t('Not started'); }

    /* ---- live classes ---- */
    function local(iso) { var d = iso ? new Date(iso) : new Date(Date.now() + 864e5); if (!iso) d.setMinutes(0); return new Date(d - d.getTimezoneOffset() * 6e4).toISOString().slice(0, 16); }
    function live() {
      var list = c.sessions, formBox = h('div'), report = h('div');
      function form(s) {
        var x = Object.assign({ title: '', title_fr: '', minutes: 60, video: 'daily', video_url: '' }, s || {});
        var when = h('input.bcu-field', { type: 'datetime-local', value: local(x.starts) });
        var url = field(t('Meeting link'), x, 'video_url', { free: true, type: 'url', ph: 'https://', hint: t('Whereby opens beside the slides. Zoom, Teams and Google Meet open in their own window.') });
        var kind = h('select.bcu-field', { value: x.video, onchange: function () { x.video = this.value; url.style.display = x.video === 'link' ? '' : 'none'; } }, h('option', { value: 'daily' }, t('Beside the slides (Daily)')), h('option', { value: 'link' }, t('A meeting link')), h('option', { value: 'none' }, t('No video')));
        url.style.display = x.video === 'link' ? '' : 'none';
        formBox.replaceChildren(h('div.bcu-card.bcl-form', pair(t('Title (optional)'), t('In French'), x, 'title', { free: true }), h('div.bcl-rules', h('label.bcl-field', h('span', t('Date and time (your time zone)')), when), field(t('Length in minutes'), x, 'minutes', { free: true, type: 'number', min: 5, max: 1440 }), h('label.bcl-field', h('span', t('Video')), kind)), url,
          h('div.bcl-row', B.btn(t('Save'), 'bcu-btn-primary', function () { var d = new Date(when.value); return B.api('POST', '/courses/' + c.id + '/live', Object.assign({}, x, { starts: isNaN(d) ? '' : d.toISOString() })).then(function (r) { c.sessions = r; live(); }); }), h('button.bcu-btn', { type: 'button', onclick: function () { formBox.replaceChildren(); } }, t('Cancel')))));
        formBox.scrollIntoView({ block: 'nearest' });
      }
      pane.replaceChildren(h('div.bcl-row', B.btn(t('Plan a live class'), 'bcu-btn-primary', function () { form(null); })), formBox,
        list.length ? h('div.bcu-card.bcl-scroll', h('table.bcl-table', h('tbody', list.map(function (s) {
          return h('tr', h('td', h('b', tx(s, 'title') || t('Live class')), h('small', B.date(s.starts, true))), h('td', s.status === 'live' ? h('span.bcl-pill.go', t('Live now')) : s.status === 'ended' ? h('span.bcl-pill', t('Ended')) : null),
            h('td.end', h('a.bcu-btn.bcu-btn-sm.bcu-btn-primary', { href: '#/live/' + s.id }, t('Open')), s.status !== 'scheduled' ? B.btn(t('Attendance'), 'bcu-btn-sm', function () { return B.api('GET', '/live/' + s.id + '/report').then(function (r) { attendance(s, r); }); }) : B.btn(t('Change'), 'bcu-btn-sm', function () { form(s); }),
              B.btn(t('Delete'), 'bcu-btn-sm.bcu-btn-quiet', function () { return B.ask(t('Delete this class and its attendance list?'), t('Delete')).then(function (y) { if (y) return B.api('DELETE', '/live/' + s.id).then(function (r) { c.sessions = r; live(); }); }); })));
        })))) : h('p.bcl-hint', t('No live classes are planned.')), report);
      function attendance(s, r) {
        report.replaceChildren(h('div.bcu-card.bcl-scroll', h('div.bcl-row.between', h('b', t('Attendance') + ': ' + (tx(s, 'title') || B.date(s.starts, true))), B.btn(t('Download as a spreadsheet'), 'bcu-btn-sm', function () {
          B.csv('attendance.csv', [[t('Name'), t('Email'), t('Joined'), t('Minutes'), t('Quiz score (%)')]].concat(r.map(function (a) { return [a.name, a.email, B.date(a.joined, true), a.minutes, a.score]; })));
        })), h('table.bcl-table.bcu-stack', h('thead', h('tr', [t('Name'), t('Joined'), t('Minutes'), t('Quiz score')].map(function (x) { return h('th', x); }))), h('tbody', r.map(function (a) { return h('tr', h('td', a.name, h('small', a.email)), h('td', B.date(a.joined, true)), h('td', String(a.minutes)), h('td', a.score === null ? '' : B.pct(a.score))); })))));
        report.scrollIntoView({ block: 'nearest' });
      }
    }

    /** Both names of the course, right under its title. */
    function rename() {
      var x = { title: set.title, title_fr: set.title_fr };
      nameBox.replaceChildren(h('div.bcu-card.bcl-form', pair(t('Name of the course'), t('In French'), x, 'title', { free: true }), h('div.bcl-row',
        B.btn(t('Save'), 'bcu-btn-primary', function () {
          if (!x.title.trim()) return Promise.reject(new Error(t('Give the course a name.')));
          set.title = x.title.trim(); set.title_fr = x.title_fr.trim(); changed();
          return save().then(B.reload);
        }), h('button.bcu-btn', { type: 'button', onclick: function () { nameBox.replaceChildren(); } }, t('Cancel')))));
      nameBox.querySelector('input').focus();
    }
    var nameBox = h('div');

    var tabs = [['content', t('Slides and quizzes')], ['files', t('Files')], ['french', t('French version')], ['settings', t('Settings')], ['learners', t('Learners')], ['live', t('Live classes')]];
    B.page({ tab: 'manage', crumbs: [[t('Manage courses'), '#/manage'], [tx(set, 'title')]], title: tx(set, 'title'), side: ro ? null : h('button.bcu-btn.bcu-btn-sm', { type: 'button', onclick: rename }, t('Rename')), body: h('div', nameBox, head, frNote, h('nav.bcu-seg', { 'data-bcu': 'choice', 'data-bcu-label': 'Show', 'aria-label': t('Parts of the course') }, tabs.map(function (x) { return h('a', { href: '#/manage/' + c.id + '/' + x[0], 'aria-current': x[0] === tab ? 'true' : null }, x[1]); })), pane) });
    if (!ro) stateEl.textContent = t('All changes saved');
    var r = { files: files, french: french.show, settings: settings, learners: learners, live: live }[tab];
    header();
    if (r) return r();
    content();
  }
})();
