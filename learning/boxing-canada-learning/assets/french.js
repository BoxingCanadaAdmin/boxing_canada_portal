/* The French version of a course: every English text beside its French, automatic translation as a first draft,
   a spreadsheet for a translator, and French slides drawn from the English PowerPoint. */
(function () {
  'use strict';
  var B = window.BCL, h = B.h, t = B.t;

  B.lines = function (s) { return s.split('\n').map(function (a) { return a.trim(); }).filter(Boolean); };

  function hash(s) { for (var n = 5381, i = 0; i < s.length; i++) n = (n * 33 ^ s.charCodeAt(i)) >>> 0; return n.toString(36); }

  /** Reads a spreadsheet saved as CSV: commas, semicolons (French Excel) or tabs. */
  function parseCsv(s) {
    var rows = [[]], cell = '', quoted = false, d = null, first = s.split('\n')[0];
    d = [',', ';', '\t'].sort(function (a, b) { return first.split(b).length - first.split(a).length; })[0];
    s = s.replace(/^\ufeff/, '').replace(/\r\n?/g, '\n');
    for (var i = 0; i < s.length; i++) {
      var ch = s[i];
      if (quoted) { if (ch !== '"') cell += ch; else if (s[i + 1] === '"') { cell += '"'; i++; } else quoted = false; }
      else if (ch === '"' && !cell) quoted = true;
      else if (ch === d || ch === '\n') { rows[rows.length - 1].push(cell); cell = ''; if (ch === '\n') rows.push([]); }
      else cell += ch;
    }
    rows[rows.length - 1].push(cell);
    return rows;
  }

  /** x: { c, map, set, ro, on, pane, changed, setName, deckBox, match } from the course editor. */
  B.frenchPart = function (x) {
    var map = x.map, set = x.set, ro = x.ro, only = false, working = false, was = {};

    /* ---- every text of the course ---- */

    /** The French slide was made by hand, or none is needed: the words on it don't have to be translated here. */
    function own(i) { return i.same || (i.file_fr && !i.auto); }

    /** [ { key, en, fr, put(french), set, item, label, long, must } ] in the order of the course. */
    function units() {
      var out = [];
      function unit(key, o, k, label, more) {
        var list = Array.isArray(o[k]) || k === 'answers';
        var u = Object.assign({ key: key, label: label, must: true, en: list ? (o[k] || []).join('\n') : o[k] || '', fr: list ? (o[k + '_fr'] || []).join('\n') : o[k + '_fr'] || '', put: function (v) { u.fr = v; o[k + '_fr'] = list ? B.lines(v) : v; } }, more);
        if (u.en) out.push(u);
      }
      unit('c|title', set, 'title', t('Name of the course'));
      unit('c|about', set, 'about', t('Description'), { long: true });
      map.files.forEach(function (f, n) {
        unit(f.id + '|title', f, 'title', t('File {n}', { n: n + 1 }) + ' · ' + t('Title'));
        unit(f.id + '|about', f, 'about', t('File {n}', { n: n + 1 }) + ' · ' + t('Description'), { long: true });
      });
      map.sets.forEach(function (s) {
        s.items.forEach(function (i) {
          var at = { set: s, item: i };
          if (i.type === 'slide') {
            if (!own(i) && i.deck) (i.texts || []).forEach(function (w) {
              var u = Object.assign({ key: i.id + '|t|' + hash(w.en), label: t('On the slide'), must: true, long: w.en.length > 70 || w.en.indexOf('\n') >= 0, en: w.en, fr: w.fr, put: function (v) {
                if (v === w.fr) return;
                u.fr = w.fr = v;
                if (i.auto) { i.file_fr = ''; i.auto = false; }   // the picture no longer matches its words
              } }, at);
              out.push(u);
            });
            unit(i.id + '|notes', i, 'notes', t('Speaker notes'), Object.assign({ long: true, must: !!set.show_notes }, at));
            return;
          }
          unit(i.id + '|title', i, 'title', t('Title'), at);
          (i.questions || []).forEach(function (q, n) {
            var k = i.id + '|' + q.id + '|', name = t('Question {n}', { n: n + 1 });
            unit(k + 'text', q, 'text', name, Object.assign({ long: true }, at));
            (q.options || []).forEach(function (o, m) { unit(k + o.id, o, 'text', name + ' · ' + t('Answer {n}', { n: m + 1 }), at); });
            if (q.kind === 'short') unit(k + 'answers', q, 'answers', name + ' · ' + t('Accepted answers, one per line'), Object.assign({}, at, { long: true, must: /\p{L}/u.test((q.answers || []).join('')) }));
            unit(k + 'why', q, 'why', name + ' · ' + t('Explanation'), Object.assign({ long: true }, at));
          });
        });
        if (s.next.type === 'choice') {
          unit(s.id + '|next', s.next, 'prompt', t('Question to the learner'), { set: s });
          s.next.options.forEach(function (o) { unit(s.id + '|' + o.id, o, 'label', t('Button'), { set: s }); });
        }
      });
      return out;
    }
    /** Only the English copied into the French field, waiting to be translated there. */
    function isCopy(key, fr) { return !!fr && map.copied[key] === fr.trim(); }
    function empty(u) { return !u.fr.trim() || isCopy(u.key, u.fr); }
    function lacks(u) { return u.must && empty(u); }
    function gapsOf(i) { return units().filter(function (u) { return u.item === i && !u.fr.trim(); }); }
    /** Puts a quiz's English in its empty French fields. What was already translated stays. */
    function copyQuiz(i) {
      gapsOf(i).forEach(function (u) {
        var en = u.en.trim();
        u.put(en); note(u);
        if (/\p{L}/u.test(en)) map.copied[u.key] = en;   // numbers are the same in French
      });
      x.changed();
    }
    function copyButton(i, then) {
      return ro ? null : h('button.bcu-btn.bcu-btn-sm', { type: 'button', onclick: function () {
        if (!gapsOf(i).length) { B.toast(t('There is no empty French field with English beside it.')); return; }
        copyQuiz(i); then();
      } }, t('Copy this whole quiz, EN → FR'));
    }
    /** The button between an English field and its French one. english() gives the text, box is the French field. */
    function copyOne(key, english, box) {
      return ro ? null : h('button.bcu-btn.bcu-btn-sm.bcl-copy', { type: 'button', title: t('Copy the English into the French field'), 'aria-label': t('Copy the English into the French field'), onclick: function () {
        var en = english().trim(), had = box.value.trim();
        if (!en) { B.toast(t('Write the English first.')); return; }
        (had && had !== en && !isCopy(key, had) ? B.ask(t('Replace the French that is already there?'), t('Replace')) : Promise.resolve(true)).then(function (y) {
          if (!y) return;
          if (/\p{L}/u.test(en)) map.copied[key] = en;
          box.value = en;
          box.dispatchEvent(new Event('input'));   // saves it and marks it, as if typed
          box.focus();
        });
      } }, 'EN → FR');
    }
    function slides() {
      var out = [];
      map.sets.forEach(function (s) { s.items.forEach(function (i) { if (i.type === 'slide') out.push(i); }); });
      return out;
    }
    /** Attached files that only exist in English. */
    function noFile() { return map.files.filter(function (f) { return !f.same && !f.file_fr && !f.link_fr; }).length; }
    function undrawn(i) { return !i.file_fr && !i.same; }
    function ready(i) { return undrawn(i) && i.deck && (i.texts || []).length && i.texts.every(function (w) { return w.fr.trim(); }); }

    /* ---- what still has to be checked by a person: machine translations, and French whose English changed afterwards ---- */

    function note(u) { was[u.key] = [u.en, u.fr]; }
    function track() {
      var here = {};
      units().forEach(function (u) {
        var w = was[u.key], at = map.mt.indexOf(u.key);
        here[u.key] = true;
        if (map.copied[u.key] && !isCopy(u.key, u.fr)) delete map.copied[u.key];
        if (w && w[1] !== u.fr && at >= 0) map.mt.splice(at, 1);
        else if (w && w[0] !== u.en && u.fr && !isCopy(u.key, u.fr) && w[1] === u.fr && at < 0) map.mt.push(u.key);
        note(u);
      });
      map.mt = map.mt.filter(function (k) { return here[k]; });
      Object.keys(map.copied).forEach(function (k) { if (!here[k]) delete map.copied[k]; });
    }
    units().forEach(note);

    /* ---- work that takes a while ---- */

    var bar = h('i', { style: 'width:0' }), word = h('p', { role: 'status' }), busyBox = h('div.bcl-busy', { hidden: true }, word, h('div.bcl-bar', bar));
    function step(text, done, of) { word.textContent = text; bar.style.width = (of ? Math.round(100 * done / of) : 0) + '%'; }
    /** One job at a time; the page shows its progress and is drawn again afterwards. */
    function work(fn) {
      if (working) return Promise.resolve();
      working = true; busyBox.hidden = false;
      x.pane.classList.add('is-busy');
      function stay(e) { e.preventDefault(); e.returnValue = ''; }
      window.addEventListener('beforeunload', stay);
      return Promise.resolve().then(fn).catch(function (e) { if (x.on()) B.oops(e); }).then(function () {
        window.removeEventListener('beforeunload', stay);
        working = false; busyBox.hidden = true;
        x.pane.classList.remove('is-busy');
        if (x.on()) { x.changed(); show(); }
      });
    }

    function translate() {
      var todo = {}, list;
      units().forEach(function (u) { if (empty(u)) (todo[u.en] = todo[u.en] || []).push(u); });
      list = Object.keys(todo);
      var i = 0;
      function next() {
        if (i >= list.length || !x.on()) return;
        step(t('Translating: {a} of {b}', { a: i, b: list.length }), i, list.length);
        return B.api('POST', '/manage/translate', { texts: list.slice(i, i + 40) }).then(function (r) {
          r.done.forEach(function (fr, k) {
            todo[list[i + k]].forEach(function (u) {
              if (!fr.trim()) return;
              u.put(fr.trim()); delete map.copied[u.key];
              if (map.mt.indexOf(u.key) < 0) map.mt.push(u.key);
              note(u);
            });
          });
          if (!r.done.length) throw new Error(t('Something went wrong on the website. Try again.'));
          i += r.done.length;
          x.changed();
          return next();
        });
      }
      return Promise.resolve(next());
    }

    function draw(list) {
      var decks = {}, done = 0;
      list.forEach(function (i) { (decks[i.deck] = decks[i.deck] || []).push(i); });
      step(t('Drawing the French slides…'), 0, 1);
      return Object.keys(decks).reduce(function (p, d) {
        return p.then(function () {
          if (!x.on()) return;
          // copies: someone may go on typing meanwhile
          var from = decks[d].map(function (i) { return { n: i.n, texts: i.texts.map(function (w) { return { en: w.en, fr: w.fr }; }), of: i }; });
          return B.drawFrench(x.c.id, d, from, function (s, file) {
            if (JSON.stringify(s.texts) === JSON.stringify(s.of.texts.map(function (w) { return { en: w.en, fr: w.fr }; }))) { s.of.file_fr = file; s.of.auto = true; }
            step(t('French slide {a} of {b}', { a: ++done, b: list.length }), done, list.length);
            if (x.on()) x.changed();
          });
        });
      }, Promise.resolve());
    }

    /* ---- for a translator ---- */

    function place(u) { return !u.set ? t('Course') : x.setName(u.set, map.sets.indexOf(u.set)) + (u.item ? ' · ' + itemName(u.set, u.item) : ''); }
    function itemName(s, i) {
      var n = s.items.filter(function (k) { return k.type === i.type; }).indexOf(i) + 1;
      return i.type === 'slide' ? t('Slide {n}', { n: n }) : (i.type === 'quiz' ? t('Quiz') : t('Video')) + ' ' + n;
    }
    function download() {
      B.csv('french-version.csv', [['Key (do not change)', 'Place', 'English', 'French']].concat(units().map(function (u) { return [u.key, place(u) + ' · ' + u.label, u.en, isCopy(u.key, u.fr) ? '' : u.fr]; })));
    }
    function load(file) {
      return file.arrayBuffer().then(function (b) {
        var s;
        try { s = new TextDecoder('utf-8', { fatal: true }).decode(b); } catch (e) { s = new TextDecoder('windows-1252').decode(b); }   // Excel's older CSV
        var by = {}, n = 0, old = 0;
        units().forEach(function (u) { by[u.key] = u; });
        function plain(v) { return (v || '').replace(/^'(?=[=+\-@\t])/, ''); }
        function same(a, c) { return a.replace(/\s+/g, ' ').trim() === c.replace(/\s+/g, ' ').trim(); }
        parseCsv(s).forEach(function (r) {
          var u = by[(r[0] || '').trim()], fr = plain(r[3]).trim();
          if (!u || !fr) return;
          if (!same(plain(r[2]), u.en)) { old++; return; }
          var at = map.mt.indexOf(u.key);
          if (at >= 0) map.mt.splice(at, 1);
          delete map.copied[u.key];
          if (fr !== u.fr) { u.put(fr); note(u); n++; }
        });
        if (!Object.keys(by).length || !/\|/.test(s)) throw new Error(t('This is not the spreadsheet downloaded from this page, saved as CSV.'));
        x.changed(); show();
        B.toast(t('French texts added or changed: {n}', { n: n }));
        if (old) B.toast(t('Left out, because their English has changed since: {n}', { n: old }), true);
      });
    }

    function frenchPptx(s) {
      var list = s.items.filter(function (i) { return i.type === 'slide' && i.deck; });
      return B.deckBytes(x.c.id, list[0].deck).then(function (b) {
        return B.frenchDeck(b, list.filter(function (i) { return i.deck === list[0].deck; }));
      }).then(function (b) {
        var a = h('a', { href: URL.createObjectURL(new Blob([b], { type: 'application/vnd.openxmlformats-officedocument.presentationml.presentation' })), download: (s.name || 'slides') + ' FR.pptx' });
        document.body.appendChild(a); a.click(); a.remove();
      });
    }

    /* ---- the page ---- */

    var status = h('div'), drawAll = h('span');
    function count() {
      var all = units(), must = all.filter(function (u) { return u.must; }), left = must.filter(lacks).length, sl = slides(), no = sl.filter(undrawn).length, nf = noFile(), mt = all.filter(function (u) { return map.mt.indexOf(u.key) >= 0; }).length;
      var total = must.length + sl.length + map.files.length, done = total - left - no - nf;
      status.replaceChildren(h('div.bcl-bar', h('i', { style: 'width:' + (total ? Math.round(100 * done / total) : 0) + '%' })),
        h('p', left || no || nf ? h('b', t('The French version is not complete, so the course can’t be offered yet.')) : h('b', t('The French version is complete.')), ' ',
          t('Texts in French: {a} of {b}.', { a: must.length - left, b: must.length }), ' ', sl.length ? t('French slides: {a} of {b}.', { a: sl.length - no, b: sl.length }) : '', ' ', map.files.length ? t('French files: {a} of {b}.', { a: map.files.length - nf, b: map.files.length }) : '', ' ', nf ? h('a', { href: '#/manage/' + x.c.id + '/files' }, t('Add the French files')) : ''),
        mt ? h('p', h('span.bcl-pill.warn', t('To check: {n}', { n: mt })), ' ', t('These were translated automatically, or their English changed afterwards. Someone who knows boxing in French should read them.')) : '');
      var can = sl.filter(ready);
      drawAll.replaceChildren(can.length && !ro ? B.btn(t('Draw the French slides ({n})', { n: can.length }), 'bcu-btn-primary', function () { return work(function () { return draw(slides().filter(ready)); }); }) : '');
    }

    function row(u, then) {
      var tag = h('span'), at = function () { return map.mt.indexOf(u.key); };
      var box = h('textarea.bcu-field', { rows: u.long ? Math.min(6, Math.ceil(u.en.length / 55) + u.en.split('\n').length - 1) : 1, lang: 'fr-CA', value: u.fr, disabled: ro, 'aria-label': t('French of: {x}', { x: u.en.slice(0, 80) }), oninput: function () {
        u.put(this.value);
        if (at() >= 0) map.mt.splice(at(), 1);
        note(u); x.changed(); mark(); count(); if (then) then();
      } });
      function mark() {
        box.classList.toggle('is-missing', lacks(u));
        if (isCopy(u.key, u.fr)) tag.replaceChildren(h('span.bcl-pill.warn', t('Still in English')), ro ? '' : h('button.bcu-btn.bcu-btn-sm.bcu-btn-quiet', { type: 'button', onclick: function () { delete map.copied[u.key]; x.changed(); mark(); count(); } }, t('It’s the same in French')));
        else tag.replaceChildren(at() >= 0 ? h('span.bcl-pill.warn', t('To check')) : '', at() >= 0 && !ro ? h('button.bcu-btn.bcu-btn-sm.bcu-btn-quiet', { type: 'button', onclick: function () { map.mt.splice(at(), 1); x.changed(); mark(); count(); } }, t('It’s right')) : '');
      }
      mark();
      var copy = u.item && u.item.type === 'quiz' ? copyOne(u.key, function () { return u.en; }, box) : null;
      return h('div.bcl-fr' + (copy ? '.has-copy' : ''), h('div', h('small', u.label + (u.must ? '' : ' (' + t('optional') + ')')), h('p', { lang: 'en' }, u.en)), copy, h('div', box, tag));
    }

    function slideBox(i, us) {
      var top = h('div'), tools = h('div');
      function fill() {
        var by = i.file_fr && !i.auto;
        top.replaceChildren(h('div.bcl-pair', h('img.bcl-big', { src: B.slideUrl(x.c.id, i.file), alt: t('English slide'), loading: 'lazy' }),
          i.file_fr ? h('img.bcl-big', { src: B.slideUrl(x.c.id, i.file_fr), alt: t('French slide'), loading: 'lazy' }) : i.same ? h('img.bcl-big', { src: B.slideUrl(x.c.id, i.file), alt: t('French slide'), loading: 'lazy' })
            : h('div.bcl-noslide', i.deck && i.texts.length ? t('Fill in the French below, then draw the slide.') : t('No French slide yet.'))));
        tools.replaceChildren(ro ? '' : h('div.bcl-row', ready(i) ? B.btn(t('Draw this slide in French'), 'bcu-btn-sm', function () { return work(function () { return draw([i]); }); }) : null,
            by ? h('span.bcl-hint', t('This French slide was added by hand.')) : null,
            by ? h('button.bcu-btn.bcu-btn-sm.bcu-btn-quiet', { type: 'button', onclick: function () { i.file_fr = ''; x.changed(); show(); } }, t('Remove the French slide')) : null,
            by || i.auto ? null : h('label.bcl-check', h('input', { type: 'checkbox', checked: i.same, onchange: function () { i.same = this.checked; x.changed(); show(); } }), h('span', t('Use the same picture in French')))));
      }
      fill();
      return h('div', top, i.fixed && !own(i) ? h('p.bcl-hint', t('This slide has a chart or diagram. Its words stay in English unless you change them in the French PowerPoint.')) : null, us.map(function (u) { return row(u, fill); }), tools);
    }

    function show() {
      var y = window.scrollY, all = units(), list = slides(), auto = x.c.translator === 'on', gaps = all.filter(empty).length;
      var pick = h('input', { type: 'file', accept: '.csv,text/csv', hidden: true, onchange: function () { var f = this.files[0]; this.value = ''; if (f) load(f).catch(B.oops); } });
      function wanted(u) { return !only || lacks(u) || map.mt.indexOf(u.key) >= 0; }
      count();
      function setBox(s, n) {
        var mine = all.filter(function (u) { return u.set === s; }), extra = h('div'), num = 0;
        var has = s.items.filter(function (i) { return i.type === 'slide'; });
        var parts = s.items.map(function (i) {
          var us = mine.filter(function (u) { return u.item === i; }), rows = us.filter(wanted);
          if (only && !rows.length && !(i.type === 'slide' && undrawn(i))) return null;
          if (i.type !== 'slide' && !rows.length) return null;
          return h('div.bcl-fritem', h('h3', itemName(s, i)), i.type === 'quiz' ? copyButton(i, show) : null, i.type === 'slide' ? slideBox(i, rows) : rows.map(function (u) { return row(u); }));
        }).concat(mine.filter(function (u) { return !u.item && wanted(u); }).map(function (u) { return row(u); })).filter(Boolean);
        if (only && !parts.length) return null;
        return h('section.bcu-card', h('h2', x.setName(s, n)),
          has.length && has.some(function (i) { return !i.deck && undrawn(i); }) ? h('p.bcu-note', t('Some slides here came from a PDF, or were added before version 0.2, so their words can’t be read. Add your own French slides, or use “Replace the slide pictures” with the English PowerPoint first.')) : null,
          ro || !has.length ? null : h('div.bcl-row', h('button.bcu-btn.bcu-btn-sm', { type: 'button', onclick: function () { extra.replaceChildren(x.deckBox(t('Add the French slides'), function (r) { x.match(s, r, true); }, true)); } }, t('Add the French slides')),
            has.some(function (i) { return i.deck; }) ? B.btn(t('Download the French PowerPoint'), 'bcu-btn-sm', function () { return frenchPptx(s); }) : null), extra, parts);
      }
      x.pane.replaceChildren(h('div.bcu-card', status, busyBox, ro ? '' : h('div.bcl-row',
        auto && gaps ? B.btn(t('Translate what is missing'), 'bcu-btn-primary', function () { return work(function () { return translate().then(function () { var d = slides().filter(ready); return d.length && x.on() ? draw(d) : null; }); }); }) : null,
        drawAll,
        B.btn(t('Download for a translator'), '', download), h('button.bcu-btn', { type: 'button', onclick: function () { pick.click(); } }, t('Load the translated spreadsheet')), pick,
        h('label.bcl-inline', h('input', { type: 'checkbox', checked: only, onchange: function () { only = this.checked; show(); } }), t('Only what is missing or to check'))),
      ro || auto ? '' : h('p.bcl-hint', t('Automatic translation is off. It uses the translation service chosen in Governance, under Translation. Once that is set up, a button for it appears here.')),
      list.some(function (i) { return i.deck; }) ? h('p.bcl-hint', t('Words inside pictures, charts and the slide background can’t be translated here. For those, download the French PowerPoint, finish it, and add it with “Add the French slides”.')) : ''),
      h('section.bcu-card', h('h2', t('Course')), all.filter(function (u) { return !u.set && wanted(u); }).map(function (u) { return row(u); })), h('div', map.sets.map(setBox)));
      window.scrollTo(0, y);
    }

    return { show: show, track: track, copyButton: copyButton, copyOne: copyOne, isCopy: isCopy };
  };
})();
