/* Filling in a form: one section at a time, with branching. The rules (path, checks) are the ones of class-bcfb-form.php,
   which decides in the end; here they only help the person before sending. Also used for the preview in the editor. */
(function () {
  'use strict';
  var B = window.BCFB, h = B.h, t = B.t, tx = B.tx, C = B.cfg;
  var SILENT = { note: 1, image: 1, video: 1 }, ICON = { star: '★', heart: '♥', thumb: '👍' };

  function store(kind) { try { return window[kind]; } catch (e) { return null; } }   // a browser may refuse
  function read(where, k) { try { return JSON.parse(store(where).getItem(k)); } catch (e) { return null; } }
  function write(where, k, v) { try { if (v === null) store(where).removeItem(k); else store(where).setItem(k, JSON.stringify(v)); } catch (e) { /* private window */ } }
  function filled(v) { return !(v === undefined || v === null || v === '' || (typeof v === 'object' && !Object.keys(v).length)); }
  function shuffled(list) { list = list.slice(); for (var i = list.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)), x = list[i]; list[i] = list[j]; list[j] = x; } return list; }

  /** The sections a person with these answers goes through, as positions. */
  B.path = function (map, answers) {
    var s = map.sections, at = {}, out = [], n = 0;
    s.forEach(function (x, i) { at[x.id] = i; });
    while (s[n]) {
      out.push(n);
      var to = s[n].next;
      s[n].items.forEach(function (q) {
        if (q.kind === 'one' || q.kind === 'drop') q.options.forEach(function (o) { if (o.id === answers[q.id] && o.to) to = o.to; });
      });
      if (to === 'submit') break;
      n = to && at[to] > n ? at[to] : n + 1;
    }
    return out;
  };

  /** What is wrong with one answer ('' when it is fine). */
  function wrong(q, a) {
    var v = a[q.id];
    if (SILENT[q.kind]) return '';
    if (typeof v === 'string') v = v.trim();
    if (!filled(v)) return q.required ? (q.rows ? 'Every row needs an answer.' : 'This question needs an answer.') : '';
    var list = [].concat(v);
    if (q.other && list.indexOf('_other') >= 0 && !(a[q.id + '~other'] || '').trim()) return 'Write your own answer beside “Other”.';
    if (q.kind === 'many') {
      if (list.length < q.pick_min) return 'Choose more answers.';
      if (q.pick_max && list.length > q.pick_max) return 'Choose fewer answers.';
    }
    if (q.rows) {
      var used = [];
      q.rows.forEach(function (r) { used = used.concat(v[r.id] || []); });
      if (q.required && q.rows.some(function (r) { return !filled(v[r.id]); })) return 'Every row needs an answer.';
      if (q.one_each && used.some(function (x, i) { return used.indexOf(x) !== i; })) return 'Use each column only once.';
    }
    if (q.kind === 'date' && v === '?') return 'Fill in the whole date.';
    if (q.kind === 'time' && v === '?') return 'Fill in the whole time.';
    if (q.check) {
      var c = q.check, num = v.replace(/ /g, '').replace(',', '.'), out = function (n) { return (c.a !== '' && n < parseFloat(c.a)) || (c.b !== '' && n > parseFloat(c.b)); };
      switch (c.type) {
        case 'number': return num === '' || isNaN(num) ? 'Write a number.' : out(+num) ? 'This number is too high or too low.' : '';
        case 'whole': return !/^-?\d{1,15}$/.test(num) ? 'Write a whole number.' : out(+num) ? 'This number is too high or too low.' : '';
        case 'email': return /^[^@\s]+@[^@\s]+\.[^@\s]{2,}$/.test(v) ? '' : 'Write a complete email address.';
        case 'url': return /^https?:\/\/[^\s/]+\.[^\s]{2,}$/i.test(v) ? '' : 'Write a complete web address, starting with https://.';
        case 'length': return out(Array.from(v).length) ? 'This answer is too short or too long.' : '';
        case 'contains': return v.toLowerCase().indexOf(c.a.toLowerCase()) >= 0 ? '' : 'This answer doesn’t have the expected form.';
        case 'lacks': return !c.a || v.toLowerCase().indexOf(c.a.toLowerCase()) < 0 ? '' : 'This answer doesn’t have the expected form.';
        case 'pattern': try { return new RegExp(c.a, 'u').test(v) ? '' : 'This answer doesn’t have the expected form.'; } catch (e) { return ''; }
      }
    }
    return '';
  }

  /** One question with its input. a: all answers; saved(): call after a change. */
  function question(q, a, saved, o) {
    var name = 'q' + B.id(), label = tx(q, 'text'), box, clear = null;
    function set(v) { if (filled(v)) a[q.id] = v; else delete a[q.id]; saved(); }
    function radios(opts, cls) {
      return opts.map(function (x) {
        return h('label.' + cls, h('input', { type: 'radio', name: name, checked: a[q.id] === x[0], onchange: function () { set(x[0]); draw(); } }), x[1]);
      });
    }
    function other(many) {
      if (!q.other) return null;
      var on = [].concat(a[q.id] || []).indexOf('_other') >= 0;
      var pick = h('input', { type: many ? 'checkbox' : 'radio', name: name, checked: on, 'aria-label': t('Other'), onchange: function () { if (many) toggle('_other', this.checked); else set('_other'); draw(); if (this.checked) text.focus(); } });
      var text = h('input.bcu-field', { type: 'text', maxlength: 500, value: a[q.id + '~other'] || '', 'aria-label': t('Your own answer'), oninput: function () {
        a[q.id + '~other'] = this.value;
        if (this.value && !pick.checked) { pick.checked = true; if (many) toggle('_other', true); else set('_other'); }
        saved();
      } });
      return h('div.bcfb-option.is-other', h('label', pick, h('span', t('Other:'))), text);
    }
    function toggle(id, on) { var v = (a[q.id] || []).filter(function (x) { return x !== id; }); if (on) v.push(id); set(v); }
    function draw() { if (clear) clear.hidden = !filled(a[q.id]); }
    var opts = q.options && (q.shuffle ? shuffled(q.options) : q.options);

    if (q.kind === 'note') return h('div.bcu-card.bcfb-q', { id: 'q-' + q.id }, h('h3', label), tx(q, 'help') ? h('p.bcfb-lines', tx(q, 'help')) : null);
    if (q.kind === 'image') return h('figure.bcu-card.bcfb-q', { id: 'q-' + q.id }, q.file ? h('img', { src: C.page + (C.page.indexOf('?') < 0 ? '?' : '&') + 'pic=' + q.file, alt: label }) : null, label ? h('figcaption', label) : null);
    if (q.kind === 'video') return h('div.bcu-card.bcfb-q', { id: 'q-' + q.id }, label ? h('h3', label) : null, q.embed ? h('div.bcfb-video', h('iframe', { src: B.fr && q.embed_fr || q.embed, title: label || t('Video'), allow: 'encrypted-media; picture-in-picture; fullscreen', allowfullscreen: true, referrerpolicy: 'strict-origin-when-cross-origin' })) : null);

    if (q.kind === 'short') box = h('input.bcu-field', { type: q.check.type === 'email' ? 'email' : q.check.type === 'url' ? 'url' : 'text', inputmode: q.check.type === 'number' ? 'decimal' : q.check.type === 'whole' ? 'numeric' : null, maxlength: 1000, value: a[q.id] || '', 'aria-label': label, oninput: function () { set(this.value); } });
    if (q.kind === 'para') box = h('textarea.bcu-field', { rows: 4, maxlength: 20000, value: a[q.id] || '', 'aria-label': label, oninput: function () { set(this.value); } });
    if (q.kind === 'one') box = h('div.bcfb-options', radios(opts.map(function (x) { return [x.id, h('span', tx(x, 'text'))]; }), 'bcfb-option'), other(false));
    if (q.kind === 'many') box = h('div.bcfb-options', q.pick_min > 1 || q.pick_max ? h('p.bcfb-hint', q.pick_max && q.pick_min === q.pick_max ? t('Choose {a}.', { a: q.pick_max }) : q.pick_max && q.pick_min ? t('Choose {a} to {b}.', { a: q.pick_min, b: q.pick_max }) : q.pick_max ? t('Choose up to {b}.', { b: q.pick_max }) : t('Choose at least {a}.', { a: q.pick_min })) : h('p.bcfb-hint', t('Choose all that apply.')),
      opts.map(function (x) { return h('label.bcfb-option', h('input', { type: 'checkbox', checked: (a[q.id] || []).indexOf(x.id) >= 0, onchange: function () { toggle(x.id, this.checked); } }), h('span', tx(x, 'text'))); }), other(true));
    if (q.kind === 'drop') box = h('select.bcu-field.bcfb-auto', { value: a[q.id] || '', 'aria-label': label, onchange: function () { set(this.value); } }, h('option', { value: '' }, t('Choose…')), opts.map(function (x) { return h('option', { value: x.id }, tx(x, 'text')); }));
    if (q.kind === 'scale' || q.kind === 'rating') {
      var nums = []; for (var n = q.min; n <= q.max; n++) nums.push(n);
      if (q.kind === 'scale') box = h('div.bcfb-scale', tx(q, 'low') ? h('span.bcfb-end', tx(q, 'low')) : null, h('div', radios(nums.map(function (x) { return [x, h('span', String(x))]; }), 'bcfb-dot')), tx(q, 'high') ? h('span.bcfb-end', tx(q, 'high')) : null);
      else {
        box = h('div.bcfb-rating');
        var fill = function () { box.replaceChildren.apply(box, nums.map(function (x) {
          return h('label' + (x <= (a[q.id] || 0) ? '.is-on' : ''), h('input', { type: 'radio', name: name, checked: a[q.id] === x, 'aria-label': t('{a} of {b}', { a: x, b: q.max }), onchange: function () { set(x); draw(); [].forEach.call(box.children, function (l, k) { l.classList.toggle('is-on', k < x); }); } }), h('span', { 'aria-hidden': 'true' }, ICON[q.icon]), h('small', String(x)));
        })); };
        fill();
      }
    }
    if (q.rows) {
      var many = q.kind === 'gridmany';
      box = h('div.bcfb-gridbox', q.one_each ? h('p.bcfb-hint', t('Use each column only once.')) : many ? h('p.bcfb-hint', t('Choose all that apply in each row.')) : null, h('table.bcfb-grid', h('thead', h('tr', h('td'), q.options.map(function (c) { return h('th', { scope: 'col' }, tx(c, 'text')); }))), h('tbody', q.rows.map(function (r) {
        var rn = name + r.id;
        return h('tr', h('th', { scope: 'row' }, tx(r, 'text')), q.options.map(function (c) {
          return h('td', h('label', h('input', { type: many ? 'checkbox' : 'radio', name: rn, 'aria-label': tx(r, 'text') + ': ' + tx(c, 'text'), checked: [].concat((a[q.id] || {})[r.id] || []).indexOf(c.id) >= 0, onchange: function () {
            var v = Object.assign({}, a[q.id]);
            if (!many) v[r.id] = c.id;
            else { v[r.id] = (v[r.id] || []).filter(function (x) { return x !== c.id; }); if (this.checked) v[r.id].push(c.id); if (!v[r.id].length) delete v[r.id]; }
            set(v); draw();
          } }), h('span', tx(c, 'text'))));
        }));
      }))));
    }
    if (q.kind === 'date') {
      if (q.with_year) box = h('input.bcu-field.bcfb-auto', { type: q.with_time ? 'datetime-local' : 'date', value: a[q.id] || '', 'aria-label': label, oninput: function () { set(this.value ? this.value.slice(0, 16) : this.validity && this.validity.badInput ? '?' : ''); } });
      else {
        var was = /^(\d\d)-(\d\d)(?:T(.*))?$/.exec(a[q.id] || '') || [], months = []; for (var m = 1; m <= 12; m++) months.push(m);
        var two = function (x) { return (x < 10 ? '0' : '') + x; };
        var mo = h('select.bcu-field', { value: was[1] || '', 'aria-label': t('Month'), onchange: part }, h('option', { value: '' }, t('Month')), months.map(function (x) { return h('option', { value: two(x) }, new Date(2024, x - 1, 1).toLocaleString(B.fr ? 'fr-CA' : 'en-CA', { month: 'long' })); }));
        var da = h('input.bcu-field.num', { type: 'number', min: 1, max: 31, value: was[2] ? +was[2] : '', placeholder: t('Day'), 'aria-label': t('Day'), oninput: part });
        var ti = q.with_time ? h('input.bcu-field.bcfb-auto', { type: 'time', value: was[3] || '', 'aria-label': t('Time'), oninput: part }) : null;
        box = h('div.bcfb-row', mo, da, ti);
      }
    }
    function part() {
      var none = !mo.value && !da.value && !(ti && ti.value), ok = mo.value && da.value >= 1 && da.value <= new Date(2024, +mo.value, 0).getDate() && (!ti || ti.value);
      set(none ? '' : ok ? mo.value + '-' + (da.value < 10 ? '0' : '') + (+da.value) + (ti ? 'T' + ti.value.slice(0, 5) : '') : '?');
    }
    if (q.kind === 'time') {
      if (!q.duration) box = h('input.bcu-field.bcfb-auto', { type: 'time', value: a[q.id] || '', 'aria-label': label, oninput: function () { set(this.value ? this.value.slice(0, 5) : this.validity && this.validity.badInput ? '?' : ''); } });
      else {
        var p = (a[q.id] || '').split(':'), parts = [t('Hours'), t('Minutes'), t('Seconds')].map(function (l, k) { return h('input.bcu-field.num', { type: 'number', min: 0, max: k ? 59 : 999, value: p.length === 3 ? +p[k] : '', 'aria-label': l, placeholder: l, oninput: function () {
          var v = parts.map(function (i) { return i.value; });
          if (v.every(function (x) { return x === ''; })) return set('');
          v = v.map(Number);
          set(v[0] > 999 || v[1] > 59 || v[2] > 59 || v.some(function (x) { return x < 0 || x % 1; }) ? '?' : v[0] + ':' + (v[1] < 10 ? '0' : '') + v[1] + ':' + (v[2] < 10 ? '0' : '') + v[2]);
        } }); });
        box = h('div.bcfb-row.bcfb-hms', parts);
      }
    }
    if (q.kind === 'file') {
      box = h('div');
      var list = function () {
        var v = a[q.id] || [], msg = h('span.bcfb-hint', { role: 'status' });
        var pick = h('input', { type: 'file', hidden: true, onchange: function () {
          var f = this.files[0]; if (!f) return;
          msg.textContent = t('Sending the file…');
          var fd = new FormData(); fd.append('file', f); fd.append('item', q.id); fd.append('i', C.invite || ''); fd.append('about', C.about ? C.about.key : '');
          B.api('POST', '/fill/' + o.slug + '/file', fd).then(function (r) { set((a[q.id] || []).concat({ file: r.file, name: r.name })); list(); }, function (e) { msg.textContent = ''; B.oops(e); });
        } });
        B.put(box, h('ul.bcfb-files', v.map(function (f, k) { return h('li', f.name, ' ', h('button.bcu-btn.bcu-btn-sm.bcu-btn-quiet', { type: 'button', onclick: function () { set(v.filter(function (x, i) { return i !== k; })); list(); } }, t('Remove'))); })),
          v.length < q.max_files ? h('div.bcfb-row', h('button.bcu-btn', { type: 'button', disabled: o.preview, onclick: function () { pick.click(); } }, t('Add a file')), pick, msg) : '');
      };
      list();
    }
    if (!q.required && ['one', 'scale', 'rating', 'grid'].indexOf(q.kind) >= 0) clear = h('button.bcu-btn.bcu-btn-sm.bcu-btn-quiet.bcfb-clear', { type: 'button', onclick: function () { delete a[q.id]; delete a[q.id + '~other']; saved(); el.replaceWith(question(q, a, saved, o)); } }, t('Clear my answer'));
    draw();
    var single = ['short', 'para', 'drop'].indexOf(q.kind) >= 0 || (q.kind === 'date' && q.with_year) || (q.kind === 'time' && !q.duration);
    var top = [h('span.bcfb-ask-text', label), q.required ? h('abbr.bcfb-must', { title: t('Needs an answer') }, ' *') : null];
    var el = h((single ? 'div' : 'fieldset') + '.bcu-card.bcfb-q', { id: 'q-' + q.id }, single ? h('div.bcfb-legend', top) : h('legend', top), tx(q, 'help') ? h('p.bcfb-hint.bcfb-lines', tx(q, 'help')) : null, box, clear, h('p.bcfb-error', { role: 'alert' }));
    return el;
  }

  /**
   * o: { form, map, preview, slug, send(answers) => promise, key: where unfinished answers are kept }. Gives the element.
   */
  B.fillForm = function (o) {
    var a = o.key && read('sessionStorage', o.key) || {}, root = h('div.bcfb-form'), done = [], bad = {};
    var trap = h('input', { type: 'text', name: 'website', tabindex: -1, autocomplete: 'off', 'aria-hidden': 'true' });
    function saved() { if (o.key) write('sessionStorage', o.key, a); }
    function mark(id, why) {
      var el = root.querySelector('[id="q-' + id + '"]'); if (!el) return;
      var q = o.map.sections.reduce(function (x, s) { return x || s.items.filter(function (i) { return i.id === id; })[0]; }, null);
      el.classList.toggle('is-bad', !!why);
      var p = el.querySelector('.bcfb-error');
      if (p) p.textContent = why ? (q.check && tx(q.check, 'msg') && filled(a[id]) ? tx(q.check, 'msg') : t(why)) : '';
      return el;
    }
    // what was marked as wrong is looked at again as soon as it is changed
    ['input', 'change'].forEach(function (ev) {
      root.addEventListener(ev, function (e) {
        var el = e.target.closest('.bcfb-q.is-bad'); if (!el) return;
        o.map.sections.forEach(function (s) { s.items.forEach(function (q) { if ('q-' + q.id === el.id) mark(q.id, wrong(q, a)); }); });
      });
    });
    /** Marks what is wrong in a section and goes to the first. True when all is fine. */
    function check(n) {
      var first = null;
      o.map.sections[n].items.forEach(function (q) { var el = mark(q.id, wrong(q, a)); if (!first && el && el.classList.contains('is-bad')) first = el; });
      if (first) { first.scrollIntoView({ block: 'center' }); var i = first.querySelector('input,select,textarea,button'); if (i) i.focus({ preventScroll: true }); }
      return !first;
    }
    function show(n, still) {
      var s = o.map.sections[n], foot = h('div.bcfb-foot'), nums = B.path(o.map, a), count = o.map.sections.length;
      function changed() { saved(); buttons(); }
      function buttons() {
        var last = B.path(o.map, a).slice(-1)[0] === n;
        B.put(foot, done.length ? h('button.bcu-btn.bcu-btn-lg', { type: 'button', onclick: function () { show(done.pop()); } }, t('Back')) : h('span'),
          count > 1 ? h('span.bcfb-count', t('Part {a} of {b}', { a: n + 1, b: count })) : null,
          last ? B.btn(t('Send my answers'), 'bcu-btn-primary.bcu-btn-lg', function () { return check(n) ? send(n) : null; })
            : h('button.bcu-btn.bcu-btn-primary.bcu-btn-lg', { type: 'button', onclick: function () { if (!check(n)) return; done.push(n); var p = B.path(o.map, a); show(p[p.indexOf(n) + 1]); } }, t('Next')));
      }
      buttons();
      var first = nums[0] === n;
      B.put(root, 
        h('div.bcu-card.bcfb-top', h('h1', tx(o.form, 'title')), o.about ? h('p.bcfb-about-what', B.fr ? o.about.fr : o.about.en) : null, first && tx(o.form, 'about') ? h('p.bcfb-lines', tx(o.form, 'about')) : null,
          first ? h('p.bcfb-privacy', o.form.anonymous ? t('Your answers are anonymous: your name is not kept with them.') : o.form.who ? t('Your answers are sent with your name: {x}.', { x: o.form.who }) : t('Your answers go to Boxing Canada.')) : null,
          s.items.some(function (q) { return q.required; }) ? h('p.bcfb-hint', h('span.bcfb-must', '*'), ' ', t('Needs an answer')) : null),
        count > 1 ? h('div.bcfb-bar', { role: 'progressbar', 'aria-valuemin': 0, 'aria-valuemax': count, 'aria-valuenow': n + 1, 'aria-label': t('Progress') }, h('i', { style: 'width:' + Math.round(100 * (n + 1) / count) + '%' })) : '',
        tx(s, 'title') || tx(s, 'about') ? h('div.bcfb-sec', tx(s, 'title') ? h('h2', tx(s, 'title')) : null, tx(s, 'about') ? h('p.bcfb-lines', tx(s, 'about')) : null) : '',
        h('div', s.items.map(function (q) { return question(q, a, changed, o); })), h('label.bcfb-trap', { 'aria-hidden': 'true' }, 'Website', trap), foot);
      if (!still) { root.scrollIntoView({ block: 'start' }); if (window.parent !== window) window.parent.postMessage({ bcfb: 'top' }, '*'); }
    }
    function send(n) {
      return o.send(a, trap.value).then(function () {
        if (o.key) write('sessionStorage', o.key, null);
        B.put(root, h('div.bcu-card.bcfb-top.bcfb-thanks', h('h1', t('Thank you!')), h('p.bcfb-lines', tx(o.form, 'thanks') || t('Your answers were sent. They help us make Boxing Canada’s programs better.')), o.after ? o.after() : null));
        root.scrollIntoView({ block: 'start' });
      }, function (e) {
        bad = e.data && e.data.items || {};
        var ids = Object.keys(bad), at = -1;
        o.map.sections.forEach(function (s, k) { if (at < 0 && s.items.some(function (q) { return ids.indexOf(q.id) >= 0; })) at = k; });
        if (at >= 0) {
          if (at !== n) { done = B.path(o.map, a).filter(function (x) { return x < at; }); show(at); }
          ids.forEach(function (id) { var el = mark(id, bad[id]); if (el && id === ids[0]) el.scrollIntoView({ block: 'center' }); });
        }
        throw e;
      });
    }
    if (!o.map.sections.length) return root;
    show(0, true);
    return root;
  };

  /* ---- the page of one form ---- */

  function shell(kids) {
    var box = document.getElementById('bcfb');
    B.put(box, h('main.bcfb-in.bcfb-narrow', C.embed ? h('div.bcfb-lang', ['en', 'fr'].map(function (l) {
      return h('a', { href: C.here + (C.here.indexOf('?') < 0 ? '?' : '&') + 'lang=' + l, lang: l, 'aria-current': l === C.lang ? 'true' : null }, l === 'en' ? 'English' : 'Français');
    })) : null, kids));
    // in a page of another website: tell it how tall this is
    if (window.parent !== window && window.ResizeObserver) {
      var tell = function () { window.parent.postMessage({ bcfb: 'height', height: Math.ceil(box.getBoundingClientRect().height) + 4 }, '*'); };
      new ResizeObserver(tell).observe(box); tell();
    }
  }
  function message(text, more) { return h('div.bcu-card.bcfb-top', C.form ? h('h1', tx(C.form, 'title')) : null, h('p', t(text)), more); }

  B.fillPage = function () {
    if (C.closed) return shell(message(C.closed, C.signin ? h('p', h('a.bcu-btn.bcu-btn-primary', { href: C.signin, target: C.embed ? '_top' : null }, t('Sign in'))) : null));
    var id = C.form.slug + ':' + (C.invite || (C.about ? C.about.key : '')), was = !C.preview && !C.invite && read('localStorage', 'bcfb-done:' + id);
    function form() {
      shell([C.preview ? h('div.bcu-note.bcu-note-info', t('Preview of the draft. Nothing you fill in here is kept.')) : null, B.fillForm({
        form: C.form, map: C.map, about: C.about, slug: C.form.slug, preview: C.preview, key: C.preview ? '' : 'bcfb:' + id,
        send: function (a, trap) {
          if (C.preview) return Promise.resolve();
          return B.api('POST', '/fill/' + C.form.slug, { answers: a, i: C.invite, about: C.about ? C.about.key : '', lang: C.lang, version: C.version, website: trap }).then(function () { write('localStorage', 'bcfb-done:' + id, 1); });
        },
        after: function () { return C.form.again && !C.invite || C.preview ? h('p', h('a', { href: C.here }, t('Fill in the form again'))) : null; }
      })]);
    }
    if (!was) return form();
    if (!C.form.again) return shell(message('You have already answered. Thank you!'));
    shell(message('You have already answered on this device. Thank you!', h('p', h('button.bcu-btn', { type: 'button', onclick: form }, t('Fill in the form again')))));
  };

  /* ---- what still waits for the signed-in person ---- */
  B.waitingPage = function () {
    shell([h('h1.bcu-title', t('Your feedback')), C.signin ? h('div.bcu-card', h('p', t('Sign in to see the forms that wait for you.')), h('a.bcu-btn.bcu-btn-primary', { href: C.signin }, t('Sign in')))
      : C.waiting.length ? C.waiting.map(function (w) { return h('div.bcu-card.bcfb-row.between', h('div', h('b', tx(w, 'title')), w.about ? h('small.bcfb-block', B.fr ? w.about.fr : w.about.en) : null), h('a.bcu-btn.bcu-btn-primary', { href: w.url }, t('Give feedback'))); })
        : h('div.bcu-card', h('p', t('No forms wait for you right now. Thank you!')))]);
  };
})();
