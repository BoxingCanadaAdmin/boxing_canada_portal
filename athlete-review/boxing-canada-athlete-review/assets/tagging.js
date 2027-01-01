/* Boxing Canada Athlete Review: tagging. "Tag punches" on a bout's page opens a panel under the controls. It goes
   through the punches the analysis found, one at a time: each is played (a little before it to a little after it).
   A digit says which punch it was, by the number coaches call it (1 jab, 2 cross, 3 lead hook, 4 rear hook, 5 lead
   uppercut, 6 rear uppercut), and a letter says what came of it and goes to the next. Punches the analysis missed
   are added at the moment the video shows, and the stretches the boxers spend in a clinch are marked by their start
   and their end.

   Every tag is saved as it is made, for the person who made it (class-bcar-tags.php). The analysis learns from them.
   Builds on window.BCARReview (review.js): the page's words, the bar and the one set of controls. */
(function () {
  'use strict';
  var R = window.BCARReview;
  if (!R || !R.cfg || !R.cfg.tags) return;
  var cfg = R.cfg, t = R.t, root = R.root, stage = root.querySelector('.bcar-stage'), box = root.querySelector('.bcar-tagging'), onB = root.querySelector('.bcar-tag-on');
  if (!stage || !box || !onB) return;

  var LEAD = 1.2, TAIL = 0.7;   // seconds played before and after a punch
  var SAME = 0.15;              // a punch added by hand this close to one the analysis found is that punch
  var NUDGE = 0.2;              // seconds the , and . keys move
  /* What came of a punch-like movement. A punch was meant to hit; a feint was not. The keys: Hit, Missed (or blocked),
     can't Tell, Feint, Not a punch. */
  var CHOICES = [
    { key: 'h', verdict: 'punch', landed: 'yes', cls: 'yes' },
    { key: 'm', verdict: 'punch', landed: 'no', cls: 'no' },
    { key: 't', verdict: 'punch', landed: '', cls: 'maybe' },
    { key: 'f', verdict: 'feint', landed: '', cls: 'feint' },
    { key: 'n', verdict: 'none', landed: '', cls: 'none' }
  ];
  function label(c) { return c.cls === 'yes' ? t('Landed') : c.cls === 'no' ? t('Didn’t land') : c.cls === 'maybe' ? t('Punch, can’t tell') : c.cls === 'feint' ? t('Feint') : t('Not a punch'); }
  /* Which punch, by the number coaches call it: the odd ones are the lead hand, the even ones the rear hand. */
  var TYPES = [1, 2, 3, 4, 5, 6];
  function kind(n) { return n === 1 ? t('Jab') : n === 2 ? t('Cross') : n === 3 ? t('Lead hook') : n === 4 ? t('Rear hook') : n === 5 ? t('Lead uppercut') : t('Rear uppercut'); }

  /* The punches: those of the analysis (found), then this person's own. Each may carry this person's tag:
     { verdict, landed, type } with type 0 while nobody has said which punch it was. */
  var events = (cfg.punches || []).map(function (p, n) { return { t: p[0], who: p[1], n: n, found: true, tag: null }; });
  var clinches = [], cur = -1, on = false, built = false, loaded = false, clip = null, open = null, el = {};

  function cs(s) { return Math.round(s * 100); }
  function side(w) { return w === 'b' ? 'blue' : 'red'; }
  function name(w) { return w === 'b' ? cfg.names[1] : cfg.names[0]; }
  function now() { var s = R.sync(); return s ? Math.round(s.time() * 100) / 100 : 0; }
  function num(x, dec) { var s = x.toFixed(dec); return cfg.lang === 'fr' ? s.replace('.', ',') : s; }
  function make(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; }
  function find(w, s) { var k = cs(s), i; for (i = 0; i < events.length; i++) if (events[i].who === w && cs(events[i].t) === k) return events[i]; return null; }
  function sort() { var c = cur >= 0 ? events[cur] : null; events.sort(function (a, b) { return a.t - b.t || (a.who < b.who ? -1 : 1); }); if (c) cur = events.indexOf(c); }
  function choice(tag) { var i; for (i = 0; tag && i < CHOICES.length; i++) if (CHOICES[i].verdict === tag.verdict && CHOICES[i].landed === tag.landed) return CHOICES[i]; return null; }
  function roundAt(s) { var rs = cfg.rounds || [], i; for (i = 0; i < rs.length; i++) if (s >= rs[i].start && s < rs[i].end) return rs[i]; return null; }
  function place(s) { var r = roundAt(s), w = R.where(s).text; return r ? w + ' · ' + t('{c} left', { c: R.fmt(r.end - s) }) : w; }

  /* One call to the server. A page left open overnight gets a new pass and tries once more. */
  function api(method, body, again) {
    return fetch(cfg.tags.rest, {
      method: method, credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.tags.nonce },
      body: body ? JSON.stringify(body) : undefined
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (r.ok) return j;
        if (r.status === 403 && j && j.code === 'rest_cookie_invalid_nonce' && !again) {
          return fetch(cfg.tags.fresh, { credentials: 'same-origin' }).then(function (x) { return x.json(); }).then(function (n) {
            if (!n.nonce) throw new Error(t('You are signed out. Sign in again, then reload this page.'));
            cfg.tags.nonce = n.nonce; return api(method, body, true);
          });
        }
        throw new Error((j && j.message) || t('That didn’t work (error {c}).', { c: r.status }));
      });
    });
  }
  /* Saves in the background. The page already shows the change; when the server refuses, it is taken back and said. */
  function send(body, ok, undo) {
    api('POST', body).then(function (j) { if (ok) { ok(j); render(); } }).catch(function (e) { if (undo) undo(); say(e.message, true); render(); });
  }
  function say(text, bad) {
    if (!built) return;
    el.msg.textContent = text || ''; el.msg.hidden = !text;
    el.msg.className = 'bcar-tag-msg' + (bad ? ' bcar-tag-bad' : '');
  }

  function load() {
    return api('GET').then(function (j) {
      (j.tags || []).forEach(function (g) {
        if (g.kind === 'clinch') { clinches.push({ t: g.t, end: g.end }); return; }
        var w = g.who === 'blue' ? 'b' : 'r', e = find(w, g.t);
        if (!e) { e = { t: g.t, who: w, found: false, tag: null }; events.push(e); }   // added by hand, or from an earlier analysis
        e.tag = { verdict: g.verdict, landed: g.landed, type: g.type || 0 };
      });
      sort(); loaded = true;
    });
  }

  /* ---- going through the punches ---- */
  function select(i, play) {
    if (!events.length) { cur = -1; clip = null; render(); return; }
    cur = Math.max(0, Math.min(events.length - 1, i));
    var e = events[cur], s = R.sync();
    if (s && play !== false) { clip = { from: Math.max(R.lo(), e.t - LEAD), to: e.t + TAIL }; R.go(clip.from); s.play(); }
    render();
  }

  function keep(e, before) {
    send({ kind: 'punch', who: side(e.who), t: e.t, verdict: e.tag.verdict, landed: e.tag.landed, type: e.tag.type }, null, function () { e.tag = before; });
  }
  /* What came of it: said once the punch has been seen, so it goes on to the next. Which punch it was is kept. */
  function choose(c) {
    var e = events[cur];
    if (!e || (c.verdict === 'none' && !e.found)) return;
    var before = e.tag;
    say('');
    e.tag = { verdict: c.verdict, landed: c.landed, type: c.verdict === 'none' || !before ? 0 : before.type };
    keep(e, before);
    if (cur < events.length - 1) select(cur + 1); else { clip = null; say(t('That was the last punch of the bout.')); render(); }
  }
  /* Which punch it was. It stays on the punch: what came of it is still to say. On a punch without a tag yet, naming
     it makes it a punch that can't be told; the same number again takes the name back. */
  function name6(n) {
    var e = events[cur];
    if (!e || (e.tag && e.tag.verdict === 'none')) return;
    var before = e.tag;
    say('');
    e.tag = before ? { verdict: before.verdict, landed: before.landed, type: before.type === n ? 0 : n } : { verdict: 'punch', landed: '', type: n };
    keep(e, before);
    render();
  }

  function untag() {
    var e = events[cur];
    if (!e || !e.tag) return;
    var before = e.tag;
    say('');
    e.tag = null;
    if (!e.found) { events.splice(cur, 1); cur = Math.min(cur, events.length - 1); }   // a punch added by hand goes altogether
    send({ remove: { kind: 'punch', who: side(e.who), t: e.t } }, null, function () { e.tag = before; if (events.indexOf(e) < 0) { events.push(e); sort(); } });
    render();
  }

  /* A punch the analysis missed, at the moment the video shows. It counts as a punch; the digits and H, M and F then say more. */
  function add(w) {
    var s = now(), i, e = null;
    if (!R.sync()) return;
    say('');
    for (i = 0; i < events.length; i++) if (events[i].who === w && Math.abs(events[i].t - s) <= SAME + 1e-9 && (!e || Math.abs(events[i].t - s) < Math.abs(e.t - s))) e = events[i];
    if (e) say(t('This punch is already here: say what it was.'));
    else {
      e = { t: s, who: w, found: false, tag: { verdict: 'punch', landed: '', type: 0 } };
      events.push(e);
      send({ kind: 'punch', who: side(w), t: s, verdict: 'punch', landed: '', type: 0 }, function (j) { if (j.saved && j.saved.t !== e.t) { e.t = j.saved.t; sort(); } },
        function () { var n = events.indexOf(e); if (n >= 0) events.splice(n, 1); cur = Math.min(cur, events.length - 1); });
      sort();
    }
    cur = events.indexOf(e); clip = null;
    render();
  }

  /* A clinch: the first press is where it starts, the second where it ends. */
  function clinch() {
    if (!R.sync()) return;
    var s = now();
    say('');
    if (open === null) { open = s; render(); return; }
    var c = { t: Math.min(open, s), end: Math.max(open, s) };
    open = null;
    if (c.end - c.t < 0.3) { say(t('That clinch was too short to keep. Mark where it starts, then where it ends.'), true); render(); return; }
    clinches.push(c); clinches.sort(function (a, b) { return a.t - b.t; });
    send({ kind: 'clinch', t: c.t, end: c.end }, null, function () { var n = clinches.indexOf(c); if (n >= 0) clinches.splice(n, 1); });
    render();
  }
  function unclinch(c) {
    var n = clinches.indexOf(c);
    if (n < 0) return;
    say('');
    clinches.splice(n, 1);
    send({ remove: { kind: 'clinch', t: c.t } }, null, function () { clinches.push(c); clinches.sort(function (a, b) { return a.t - b.t; }); });
    render();
  }

  /* ---- what the bar shows while tagging: each tag on its tick, the punches added by hand, the clinches, where we are ---- */
  function marks() {
    Array.prototype.forEach.call(root.querySelectorAll('.bcar-tmark'), function (x) { x.remove(); });
    Array.prototype.forEach.call(root.querySelectorAll('.bcar-tick[data-i]'), function (x) { x.className = x.className.replace(/\s*bcar-v-[a-z]+/g, ''); });
    if (!on) return;
    events.forEach(function (e) {
      var x = e.found ? root.querySelector('.bcar-tick[data-i="' + e.n + '"]') : R.mark('bcar-tmark bcar-tick bcar-hand ' + (e.who === 'b' ? 'bcar-b' : 'bcar-r'), e.t);
      if (x && e.tag) x.className += ' bcar-v-' + choice(e.tag).cls;
    });
    clinches.forEach(function (c) { R.mark('bcar-tmark bcar-clinch', c.t, c.end - c.t); });
    if (open !== null) R.mark('bcar-tmark bcar-clinch-open', open);
    if (cur >= 0) R.mark('bcar-tmark bcar-cur', events[cur].t);
  }

  /* ---- this person's tags, counted: what a coach reads off at once ---- */
  function tally() {
    var box2 = el.tally, count = {}, hand = { r: 0, b: 0 }, any = false, by = {}, named = false;
    box2.textContent = '';
    events.forEach(function (e) {
      if (!e.tag) return;
      var c = choice(e.tag); any = true;
      count[c.cls] = count[c.cls] || { r: 0, b: 0 }; count[c.cls][e.who]++;
      if (!e.found) hand[e.who]++;
      if (e.tag.verdict === 'punch') { by[e.tag.type] = by[e.tag.type] || { r: 0, b: 0 }; by[e.tag.type][e.who]++; named = named || e.tag.type > 0; }
    });
    if (any) {
      var tb = make('table', 'bcar-tag-table'), hr = make('tr'), row;
      hr.appendChild(make('th', '', t('Your tags'))); hr.appendChild(make('th', 'bcar-tag-red', cfg.names[0])); hr.appendChild(make('th', 'bcar-tag-blue', cfg.names[1])); tb.appendChild(hr);
      CHOICES.forEach(function (c) {
        var n = count[c.cls] || { r: 0, b: 0 };
        row = make('tr'); row.appendChild(make('th', '', label(c))); row.appendChild(make('td', '', String(n.r))); row.appendChild(make('td', '', String(n.b))); tb.appendChild(row);
      });
      if (hand.r + hand.b) { row = make('tr'); row.appendChild(make('th', '', t('Of these, added by hand'))); row.appendChild(make('td', '', String(hand.r))); row.appendChild(make('td', '', String(hand.b))); tb.appendChild(row); }
      box2.appendChild(tb);
    }
    if (named) {   // the punches (not the feints) by their number, once any has been named
      var tb2 = make('table', 'bcar-tag-table bcar-tag-types'), h2 = make('tr'), r2;
      h2.appendChild(make('th', '', t('Punches by number'))); h2.appendChild(make('th', 'bcar-tag-red', cfg.names[0])); h2.appendChild(make('th', 'bcar-tag-blue', cfg.names[1])); tb2.appendChild(h2);
      TYPES.concat([0]).forEach(function (n) {
        var x = by[n] || { r: 0, b: 0 };
        if (!n && !(x.r + x.b)) return;
        r2 = make('tr'); r2.appendChild(make('th', '', n ? n + ' ' + kind(n) : t('Number not said'))); r2.appendChild(make('td', '', String(x.r))); r2.appendChild(make('td', '', String(x.b))); tb2.appendChild(r2);
      });
      box2.appendChild(tb2);
    }
    var total = 0, rounds = [], list = make('p', 'bcar-tag-clinches');
    clinches.forEach(function (c) { total += c.end - c.t; });
    (cfg.rounds || []).forEach(function (r) {
      var s = 0;
      clinches.forEach(function (c) { s += Math.max(0, Math.min(c.end, r.end) - Math.max(c.t, r.start)); });
      rounds.push(t('R{n}', { n: r.round }) + ' ' + num(s, 1) + ' s');
    });
    box2.appendChild(make('p', 'bcar-tag-sum', clinches.length
      ? t('Clinches: {n} · {s} s in all · {a} s each on average', { n: clinches.length, s: num(total, 1), a: num(total / clinches.length, 1) }) + (rounds.length ? ' · ' + rounds.join(' · ') : '')
      : t('No clinch marked yet.')));
    clinches.forEach(function (c) {
      var chip = make('span', 'bcar-tag-chip'), go = make('button', '', R.fmt(c.t - R.lo()) + ' · ' + num(c.end - c.t, 1) + ' s'), x = make('button', 'bcar-tag-x', '×');
      go.type = 'button'; x.type = 'button'; x.setAttribute('aria-label', t('Remove this clinch'));
      go.addEventListener('click', function () { clip = null; R.go(Math.max(R.lo(), c.t - 1)); var s = R.sync(); if (s) s.play(); });
      x.addEventListener('click', function () { unclinch(c); });
      chip.appendChild(go); chip.appendChild(x); list.appendChild(chip);
    });
    if (clinches.length) box2.appendChild(list);
  }

  function render() {
    if (!built) return;
    var e = cur >= 0 ? events[cur] : null, done = 0;
    events.forEach(function (x) { done += x.tag ? 1 : 0; });
    el.now.textContent = e ? [t('Punch {i} of {n}', { i: cur + 1, n: events.length }), name(e.who), place(e.t)].concat(e.found ? [] : [t('added by hand')]).join(' · ')
      : t('The analysis found no punches in this bout. Add them by hand below.');
    el.now.className = 'bcar-tag-now' + (e ? ' bcar-tag-' + side(e.who) : '');
    el.done.textContent = events.length ? t('{n} of {m} tagged', { n: done, m: events.length }) : '';
    CHOICES.forEach(function (c, n) {
      var b = el.choice[n], hit = !!(e && e.tag && e.tag.verdict === c.verdict && e.tag.landed === c.landed);
      b.setAttribute('aria-pressed', hit ? 'true' : 'false'); b.disabled = !e || (c.verdict === 'none' && !e.found);
    });
    TYPES.forEach(function (n, i) {
      var b = el.type[i];
      b.setAttribute('aria-pressed', e && e.tag && e.tag.type === n ? 'true' : 'false'); b.disabled = !e || !!(e.tag && e.tag.verdict === 'none');
    });
    el.prev.disabled = cur <= 0; el.next.disabled = cur < 0 || cur >= events.length - 1; el.replay.disabled = !e; el.undo.disabled = !e || !e.tag;
    el.clinch.lastChild.textContent = open === null ? t('Clinch starts here') : t('Clinch ends here (it started at {c})', { c: R.fmt(open - R.lo()) });
    el.clinch.setAttribute('aria-pressed', open === null ? 'false' : 'true');
    tally(); marks();
  }

  /* ---- the panel ---- */
  function button(key, text, cls, fn) {
    var b = make('button', 'bcu-btn bcu-btn-sm' + (cls ? ' ' + cls : ''));
    b.type = 'button'; b.appendChild(make('kbd', '', key)); b.appendChild(make('span', '', text));
    b.addEventListener('click', function (ev) { fn(); if (ev.detail) b.blur(); });   // after a press of the mouse, the space bar is the player's again
    return b;
  }
  function build() {
    var head = make('div', 'bcar-tag-head'), nav = make('div', 'bcar-tag-row'), which = make('div', 'bcar-tag-row bcar-tag-which'), what = make('div', 'bcar-tag-row bcar-tag-choices'), more = make('div', 'bcar-tag-row'), addL = make('span', 'bcar-tag-label', t('Add a punch the analysis missed, at this moment:'));
    el.now = make('strong', 'bcar-tag-now'); el.done = make('span', 'bcar-tag-done'); head.appendChild(el.now); head.appendChild(el.done);
    el.prev = button('J', t('Previous'), '', function () { say(''); select(cur - 1); });
    el.replay = button('I', t('Play it again'), '', function () { say(''); select(cur); });
    el.next = button('L', t('Next'), '', function () { say(''); select(cur + 1); });
    nav.appendChild(el.prev); nav.appendChild(el.replay); nav.appendChild(el.next);
    which.setAttribute('role', 'group'); which.setAttribute('aria-label', t('Which punch?'));
    el.type = TYPES.map(function (n) { var b = button(String(n), kind(n), 'bcar-tag-t', function () { name6(n); }); b.setAttribute('aria-pressed', 'false'); which.appendChild(b); return b; });
    what.setAttribute('role', 'group'); what.setAttribute('aria-label', t('What came of it?'));
    el.choice = CHOICES.map(function (c) { var b = button(c.key.toUpperCase(), label(c), 'bcar-tag-c bcar-tag-c-' + c.cls, function () { choose(c); }); b.setAttribute('aria-pressed', 'false'); what.appendChild(b); return b; });
    el.undo = button('U', t('Remove my tag'), 'bcar-tag-undo', untag); what.appendChild(el.undo);
    more.appendChild(addL);
    more.appendChild(button('R', cfg.names[0], 'bcar-tag-add bcar-tag-add-red', function () { add('r'); }));
    more.appendChild(button('B', cfg.names[1], 'bcar-tag-add bcar-tag-add-blue', function () { add('b'); }));
    el.clinch = button('G', '', 'bcar-tag-clinch', clinch); more.appendChild(el.clinch);
    el.msg = make('p', 'bcar-tag-msg'); el.msg.setAttribute('role', 'status'); el.msg.hidden = true;
    el.tally = make('div', 'bcar-tag-tally');
    box.appendChild(head); box.appendChild(nav); box.appendChild(which); box.appendChild(what); box.appendChild(more); box.appendChild(el.msg); box.appendChild(el.tally);
    box.appendChild(make('p', 'bcar-tag-help', t('Keys: 1 to 6 say which punch it was, by its number (odd numbers are the lead hand, even numbers the rear hand). H, M, T, F or N say what came of it and go to the next one. J and L: the punch before and the one after. I: play it again. U: remove your tag. R or B: add a punch the analysis missed, at the moment the video shows (pause there first; , and . move a fifth of a second). G: where a clinch starts, then where it ends.')));
    built = true;
  }

  function turn(v) {
    on = v;
    onB.setAttribute('aria-pressed', on ? 'true' : 'false'); onB.textContent = on ? t('Stop tagging') : t('Tag punches');
    box.hidden = !on; stage.classList.toggle('bcar-tag', on);
    if (!on) { clip = null; open = null; marks(); return; }
    if (!built) build();
    var first = function () { var i, n = 0; for (i = 0; i < events.length; i++) if (!events[i].tag) { n = i; break; } say(''); select(n); };
    if (loaded) { first(); return; }
    say(t('Loading…')); render();
    load().then(first).catch(function (e) { say(e.message, true); render(); });
  }
  onB.addEventListener('click', function () { turn(!on); });

  /* Each punch is played to a little after it, then the video waits for the tag. */
  R.on('paint', function (i) {
    if (!on || !built) return;
    if (clip) {
      if (i.time < clip.from - 2 || i.time > clip.to + 2) clip = null;   // the person went somewhere else
      else if (i.playing && i.time >= clip.to) { clip = null; var s = R.sync(); if (s) s.pause(); }
    }
    var e = cur >= 0 ? events[cur] : null, flash = !!(e && Math.abs(i.time - e.t) <= 0.15);
    if (flash !== el.flash) { el.flash = flash; el.now.classList.toggle('bcar-tag-flash', flash); }
  });
  R.on('draw', marks);

  document.addEventListener('keydown', function (ev) {
    var x = ev.target, tag = x && x.tagName, k, m, i;
    if (!on || !built || ev.altKey || ev.ctrlKey || ev.metaKey || tag === 'INPUT' || tag === 'SELECT' || tag === 'TEXTAREA' || (x && x.isContentEditable)) return;
    m = /^(?:Digit|Numpad)([1-6])$/.exec(ev.code || '');   // the row of digits, whatever the keyboard writes with it
    if (m) { name6(parseInt(m[1], 10)); ev.preventDefault(); return; }
    k = ev.key.length === 1 ? ev.key.toLowerCase() : ev.key;
    for (i = 0; i < CHOICES.length; i++) if (CHOICES[i].key === k) { choose(CHOICES[i]); ev.preventDefault(); return; }
    if (k === 'j') { say(''); select(cur - 1); }
    else if (k === 'l') { say(''); select(cur + 1); }
    else if (k === 'i') { say(''); select(cur); }
    else if (k === 'u') untag();
    else if (k === 'r') add('r');
    else if (k === 'b') add('b');
    else if (k === 'g') clinch();
    else if (k === ',' || k === '.') { clip = null; if (R.sync()) R.go(R.sync().time() + (k === ',' ? -NUDGE : NUDGE)); }
    else if (k === 'Escape' && open !== null) { open = null; say(''); render(); }
    else return;
    ev.preventDefault();
  });
})();
