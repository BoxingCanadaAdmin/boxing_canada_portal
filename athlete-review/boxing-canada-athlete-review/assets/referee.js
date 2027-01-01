/* Boxing Canada Athlete Review: tagging the referee. The same videos, bar and controls as for the punches, and only
   the referee's interventions to tag. It goes through the step-ins the analysis found, one at a time: each is played
   (a little before it to a little after it). A digit says what the referee did, R, B or X which boxer it was for, and
   a letter why. Step-ins the analysis missed are added at the moment the video shows.

   Every tag is saved as it is made, for the person who made it (class-bcar-referee.php). Builds on window.BCARReview
   (review.js). For someone who only tags the referee, the panel is open when the page opens. */
(function () {
  'use strict';
  var R = window.BCARReview;
  if (!R || !R.cfg || !R.cfg.ref) return;
  var cfg = R.cfg, ref = cfg.ref, t = R.t, make = R.make, root = R.root, stage = root.querySelector('.bcar-stage'), box = root.querySelector('.bcar-reftagging'), onB = root.querySelector('.bcar-ref-on');
  if (!stage || !box || !onB) return;
  var api = R.caller(ref);

  var LEAD = 3, TAIL = 1.5, HAND = 3;   // seconds played before a step-in, after it, and after one added by hand
  var SAME = 1;                         // adding one this close to another goes to that one
  var NUDGE = 0.2;                      // seconds the , and . keys move
  var ACTIONS = ['break', 'stop', 'word', 'caution', 'warning', 'count', 'doctor', 'end', 'other'];   // the digits 1 to 9
  var TO = [['r', 'red'], ['b', 'blue'], ['x', 'both']];
  var REASONS = [['h', 'holding'], ['p', 'pushing'], ['w', 'low'], ['e', 'head'], ['c', 'behind'], ['s', 'open'], ['d', 'duck'], ['v', 'passive'], ['a', 'late'], ['f', 'hurt'], ['t', 'injury'], ['g', 'gear'], ['o', 'other']];
  function act(k) { return t(ref.actions[k]); }
  function why(k) { return t(ref.reasons[k]); }
  function who(k) { return k === 'red' ? cfg.names[0] : k === 'blue' ? cfg.names[1] : t('Both boxers'); }

  /* The step-ins: those of the analysis (found), then this person's own. Each may carry this person's tag:
     { verdict, action, to, reason }, where '' is what nobody has said yet. */
  var events = (ref.found || []).map(function (i, n) { return { t: i[0], end: i[1], n: n, found: true, tag: null }; });
  var cur = -1, on = false, built = false, loaded = false, clip = null, el = {};

  function cs(s) { return Math.round(s * 100); }
  function said(e) { return !!(e.tag && (e.tag.verdict === 'none' || e.tag.action)); }   // the tag says what it was
  function sort() { var c = cur >= 0 ? events[cur] : null; events.sort(function (a, b) { return a.t - b.t; }); if (c) cur = events.indexOf(c); }
  function roundAt(s) { var rs = cfg.rounds || [], i; for (i = 0; i < rs.length; i++) if (s >= rs[i].start && s < rs[i].end) return rs[i]; return null; }
  function place(s) { var r = roundAt(s), w = R.where(s).text; return r ? w + ' · ' + t('{c} left', { c: R.fmt(r.end - s) }) : w; }
  function say(text, bad) {
    if (!built) return;
    el.msg.textContent = text || ''; el.msg.hidden = !text;
    el.msg.className = 'bcar-tag-msg' + (bad ? ' bcar-tag-bad' : '');
  }
  /* Saves in the background. The page already shows the change; when the server refuses, it is taken back and said. */
  function send(body, ok, undo) {
    api('POST', body).then(function (j) { if (ok) { ok(j); render(); } }).catch(function (e) { undo(); say(e.message, true); render(); });
  }
  function load() {
    return api('GET').then(function (j) {
      (j.tags || []).forEach(function (g) {
        var e = events.filter(function (x) { return cs(x.t) === cs(g.t); })[0];
        if (!e) { e = { t: g.t, end: g.t, found: false, tag: null }; events.push(e); }   // added by hand, or from an earlier analysis
        e.tag = { verdict: g.verdict, action: g.action, to: g.to, reason: g.reason };
      });
      sort(); loaded = true;
    });
  }

  function select(i, play) {
    if (!events.length) { cur = -1; clip = null; render(); return; }
    cur = Math.max(0, Math.min(events.length - 1, i));
    var e = events[cur], s = R.sync();
    clip = null;
    if (s) {
      var from = Math.max(R.lo(), e.t - LEAD);
      R.go(from);
      if (play !== false) { clip = { from: from, to: e.found ? e.end + TAIL : e.t + HAND }; s.play(); }
    }
    render();
  }

  function keep(e, before) {
    send({ t: e.t, verdict: e.tag.verdict, action: e.tag.action, to: e.tag.to, reason: e.tag.reason }, null, function () { e.tag = before; });
    render();
  }
  /* One thing said of the step-in: what the referee did, for whom, or why. The same again takes it back. */
  function set(part, value) {
    var e = events[cur];
    if (!e) return;
    var before = e.tag, b = before && before.verdict === 'step' ? before : { action: '', to: '', reason: '' };
    var n = { verdict: 'step', action: b.action, to: b.to, reason: b.reason };
    say('');
    n[part] = b[part] === value ? '' : value;
    if (part === 'action' && value === 'break' && n.action && !n.to) n.to = 'both';   // a break is for both, until someone says otherwise
    e.tag = n;
    if (e.found && !n.action && !n.to && !n.reason) { untag(before); return; }
    keep(e, before);
  }
  function none() {
    var e = events[cur];
    if (!e || !e.found) return;
    var before = e.tag;
    say('');
    e.tag = { verdict: 'none', action: '', to: '', reason: '' };
    keep(e, before);
    if (cur < events.length - 1) select(cur + 1); else { clip = null; say(t('That was the last step-in of the bout.')); render(); }
  }
  function untag(was) {
    var e = events[cur], before = was || (e && e.tag);
    if (!e || !before) return;
    say('');
    e.tag = null;
    if (!e.found) { events.splice(cur, 1); cur = Math.min(cur, events.length - 1); }   // one added by hand goes altogether
    send({ remove: { t: e.t } }, null, function () { e.tag = before; if (events.indexOf(e) < 0) { events.push(e); sort(); } });
    render();
  }
  /* A step-in the analysis missed, at the moment the video shows. */
  function add() {
    var s = R.sync(), e = null, at;
    if (!s) return;
    at = Math.round(s.time() * 100) / 100;
    say(''); clip = null;
    events.forEach(function (x) { if (at >= x.t - SAME && at <= x.end + SAME && (!e || Math.abs(x.t - at) < Math.abs(e.t - at))) e = x; });
    if (e) { cur = events.indexOf(e); say(t('This step-in is already here: say what it was.')); render(); return; }
    s.pause();   // there is something to say about this moment
    e = { t: at, end: at, found: false, tag: { verdict: 'step', action: '', to: '', reason: '' } };
    events.push(e); cur = events.length - 1; sort();
    send({ t: e.t, verdict: 'step', action: '', to: '', reason: '' }, null, function () { var n = events.indexOf(e); if (n >= 0) events.splice(n, 1); cur = Math.min(cur, events.length - 1); });
    render();
  }

  function marks() {
    Array.prototype.forEach.call(root.querySelectorAll('.bcar-rmark'), function (x) { x.remove(); });
    Array.prototype.forEach.call(root.querySelectorAll('.bcar-ref[data-i]'), function (x) { x.className = x.className.replace(/\s*bcar-(?:said|notref|for-[a-z]+)/g, ''); });
    if (!on) return;
    events.forEach(function (e) {
      var x = e.found ? root.querySelector('.bcar-ref[data-i="' + e.n + '"]') : R.mark('bcar-rmark bcar-ref bcar-ref-hand', e.t);
      if (x && e.tag) x.className += (said(e) ? ' bcar-said' : '') + (e.tag.verdict === 'none' ? ' bcar-notref' : e.tag.to ? ' bcar-for-' + e.tag.to : '');
    });
    if (cur >= 0) R.mark('bcar-rmark bcar-cur', events[cur].t);
  }

  /* This person's tags, counted for each boxer, and a list to go back to any of them. */
  function table(title, keys, label, part) {
    var n = {}, blank = false;
    events.forEach(function (e) {
      var k = e.tag && e.tag.verdict === 'step' ? e.tag[part] : '';
      if (!k) return;
      n[k] = n[k] || { red: 0, blue: 0, both: 0, '': 0 }; n[k][e.tag.to]++; blank = blank || !e.tag.to;
    });
    if (!keys.some(function (k) { return n[k]; })) return null;
    var tb = make('table', 'bcar-tag-table bcar-ref-' + part), h = make('tr'), cols = ['red', 'blue', 'both'].concat(blank ? [''] : []);
    h.appendChild(make('th', '', title));
    cols.forEach(function (c) { h.appendChild(make('th', c === 'red' || c === 'blue' ? 'bcar-tag-' + c : '', c ? who(c) : t('Not said'))); });
    tb.appendChild(h);
    keys.forEach(function (k) {
      if (!n[k]) return;
      var r = make('tr'); r.appendChild(make('th', '', label(k)));
      cols.forEach(function (c) { r.appendChild(make('td', '', String(n[k][c]))); });
      tb.appendChild(r);
    });
    return tb;
  }
  function tally() {
    var a = table(t('What the referee did'), ACTIONS, act, 'action'), b = table(t('Why'), REASONS.map(function (r) { return r[1]; }), why, 'reason'), steps = events.filter(function (e) { return e.tag && e.tag.verdict === 'step'; });
    el.tally.textContent = '';
    if (a) el.tally.appendChild(a);
    if (b) el.tally.appendChild(b);
    el.tally.appendChild(make('p', 'bcar-tag-sum', steps.length ? [t('Step-ins you tagged: {n}', { n: steps.length })].concat((cfg.rounds || []).map(function (r) {
      return t('R{n}', { n: r.round }) + ' ' + steps.filter(function (e) { return e.t >= r.start && e.t < r.end; }).length;
    })).join(' · ') : t('No step-in tagged yet.')));
    if (!steps.length) return;
    var list = make('p', 'bcar-tag-clinches');
    steps.forEach(function (e) {
      var chip = make('span', 'bcar-tag-chip'), go = make('button', '', [R.fmt(e.t - R.lo()), e.tag.action ? act(e.tag.action) : t('Not said')].concat(e.tag.to ? [who(e.tag.to)] : [], e.tag.reason ? [why(e.tag.reason)] : []).join(' · '));
      go.type = 'button';
      go.addEventListener('click', function (ev) { say(''); select(events.indexOf(e)); if (ev.detail) go.blur(); });
      chip.appendChild(go); list.appendChild(chip);
    });
    el.tally.appendChild(list);
  }

  function render() {
    if (!built) return;
    var e = cur >= 0 ? events[cur] : null, g = e && e.tag, no = !!(g && g.verdict === 'none');
    el.now.textContent = e ? [t('Step-in {i} of {n}', { i: cur + 1, n: events.length }), place(e.t)].concat(e.found ? [] : [t('added by hand')]).join(' · ')
      : t('The analysis found no step-in in this bout. Add them by hand below.');
    el.done.textContent = events.length ? t('{n} of {m} tagged', { n: events.filter(said).length, m: events.length }) : '';
    [['action', ACTIONS], ['to', TO.map(function (x) { return x[1]; })], ['reason', REASONS.map(function (x) { return x[1]; })]].forEach(function (p) {
      p[1].forEach(function (k, i) { var b = el[p[0]][i]; b.setAttribute('aria-pressed', g && !no && g[p[0]] === k ? 'true' : 'false'); b.disabled = !e; });
    });
    el.none.setAttribute('aria-pressed', no ? 'true' : 'false'); el.none.disabled = !e || !e.found;
    el.prev.disabled = cur <= 0; el.next.disabled = cur < 0 || cur >= events.length - 1; el.replay.disabled = !e; el.undo.disabled = !g;
    tally(); marks();
  }

  function group(label, cls, buttons) {
    var g = make('div', 'bcar-tag-row ' + cls);
    g.setAttribute('role', 'group'); g.setAttribute('aria-label', label);
    g.appendChild(make('span', 'bcar-tag-label', label));
    buttons.forEach(function (b) { g.appendChild(b); });
    box.appendChild(g);
  }
  function build() {
    var head = make('div', 'bcar-tag-head'), nav = make('div', 'bcar-tag-row'), button = R.button;
    function pick(key, text, cls, part, value) { var b = button(key.toUpperCase(), text, cls, function () { set(part, value); }); b.setAttribute('aria-pressed', 'false'); return b; }
    el.now = make('strong', 'bcar-tag-now'); el.done = make('span', 'bcar-tag-done'); head.appendChild(el.now); head.appendChild(el.done);
    el.prev = button('J', t('Previous'), '', function () { say(''); select(cur - 1); });
    el.replay = button('I', t('Play it again'), '', function () { say(''); select(cur); });
    el.next = button('L', t('Next'), '', function () { say(''); select(cur + 1); });
    el.none = button('N', t('Not a step-in'), 'bcar-tag-c bcar-ref-none', none); el.none.setAttribute('aria-pressed', 'false');
    el.undo = button('U', t('Remove my tag'), 'bcar-tag-undo', function () { untag(); });
    [el.prev, el.replay, el.next, el.none, button('M', t('Add a step-in at this moment'), 'bcar-ref-add', add), el.undo].forEach(function (b) { nav.appendChild(b); });
    box.appendChild(head); box.appendChild(nav);
    el.action = ACTIONS.map(function (k, i) { return pick(String(i + 1), act(k), 'bcar-tag-t', 'action', k); });
    group(t('What the referee did'), 'bcar-ref-what', el.action);
    el.to = TO.map(function (x) { return pick(x[0], who(x[1]), 'bcar-tag-add bcar-ref-to' + (x[1] === 'both' ? '' : ' bcar-tag-add-' + x[1]), 'to', x[1]); });
    group(t('For whom'), 'bcar-ref-whom', el.to);
    el.reason = REASONS.map(function (x) { return pick(x[0], why(x[1]), 'bcar-tag-t', 'reason', x[1]); });
    group(t('Why'), 'bcar-ref-why', el.reason);
    el.msg = make('p', 'bcar-tag-msg'); el.msg.setAttribute('role', 'status'); el.msg.hidden = true;
    el.tally = make('div', 'bcar-tag-tally');
    box.appendChild(el.msg); box.appendChild(el.tally);
    box.appendChild(make('p', 'bcar-tag-help', t('Keys: 1 to 9 say what the referee did, R, B or X for whom, and a letter why; the same key again takes it back. L goes to the next step-in, J to the one before, I plays it again. N: the referee did not step in here. U: remove your tag. M: add a step-in the analysis missed, at the moment the video shows (, and . move a fifth of a second).')));
    built = true;
  }

  function turn(v, play) {
    if (v) R.mode('referee');   // the punches' panel closes
    on = v;
    onB.setAttribute('aria-pressed', on ? 'true' : 'false'); onB.textContent = on ? t('Stop tagging the referee') : t('Tag the referee');
    box.hidden = !on; stage.classList.toggle('bcar-reftag', on);
    if (!on) { clip = null; marks(); return; }
    if (!built) build();
    var first = function () { var i, n = 0; for (i = 0; i < events.length; i++) if (!said(events[i])) { n = i; break; } say(''); select(n, play); };
    if (loaded) { first(); return; }
    say(t('Loading…')); render();
    load().then(function () { if (on) first(); }).catch(function (e) { say(e.message, true); render(); });
  }
  onB.addEventListener('click', function () { turn(!on); });
  R.on('mode', function (m) { if (on && m !== 'referee') turn(false); });
  R.on('ready', function () { if (ref.open) turn(true, false); });   // the video waits for the person: browsers refuse to start it unasked
  R.on('draw', marks);
  R.on('paint', function (i) {
    if (!on || !built) return;
    if (clip) {
      if (i.time < clip.from - 2 || i.time > clip.to + 2) clip = null;   // the person went somewhere else
      else if (i.playing && i.time >= clip.to) { clip = null; var s = R.sync(); if (s) s.pause(); }
    }
    var e = cur >= 0 ? events[cur] : null, flash = !!(e && i.time >= e.t - 0.15 && i.time <= Math.max(e.end, e.t + 0.3));
    if (flash !== el.flash) { el.flash = flash; el.now.classList.toggle('bcar-tag-flash', flash); }
  });

  document.addEventListener('keydown', function (ev) {
    var k, m, i;
    if (!on || !built || R.typing(ev)) return;
    m = /^(?:Digit|Numpad)([1-9])$/.exec(ev.code || '');   // the row of digits, whatever the keyboard writes with it
    if (m) { set('action', ACTIONS[parseInt(m[1], 10) - 1]); ev.preventDefault(); return; }
    k = ev.key.length === 1 ? ev.key.toLowerCase() : ev.key;
    for (i = 0; i < TO.length; i++) if (TO[i][0] === k) { set('to', TO[i][1]); ev.preventDefault(); return; }
    for (i = 0; i < REASONS.length; i++) if (REASONS[i][0] === k) { set('reason', REASONS[i][1]); ev.preventDefault(); return; }
    if (k === 'j') { say(''); select(cur - 1); }
    else if (k === 'l') { say(''); select(cur + 1); }
    else if (k === 'i') { say(''); select(cur); }
    else if (k === 'n') none();
    else if (k === 'u') untag();
    else if (k === 'm') add();
    else if (k === ',' || k === '.') { clip = null; if (R.sync()) R.go(R.sync().time() + (k === ',' ? -NUDGE : NUDGE)); }
    else return;
    ev.preventDefault();
  });
})();
