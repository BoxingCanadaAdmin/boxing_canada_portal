/* The French version of a form: every English text beside its French, automatic translation as a first draft, and a
   spreadsheet for a translator. The same way of working as in Boxing Canada Learning. */
(function () {
  'use strict';
  var B = window.BCFB, h = B.h, t = B.t;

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

  /** x: { c, map, set, on, pane, changed, setName } from the form's editor. */
  B.frenchPart = function (x) {
    var map = x.map, set = x.set, only = false, working = false, was = {};

    /* ---- every text of the form; the keys are the ones of BCFB_Form::texts() ---- */

    /** [ { key, en, fr, put(french), set, item, label, long } ] in the order of the form. */
    function units() {
      var out = [];
      function unit(key, o, k, label, more) {
        var u = Object.assign({ key: key, label: label, en: o[k] || '', fr: o[k + '_fr'] || '', put: function (v) { u.fr = v; o[k + '_fr'] = v; } }, more);
        if (u.en.trim()) out.push(u);
      }
      unit('f|title', set, 'title', t('Name of the form'));
      unit('f|about', set, 'about', t('Introduction'), { long: true });
      unit('f|thanks', set, 'thanks', t('Thank-you message'), { long: true });
      unit('f|mail_subject', set, 'mail_subject', t('Email subject'));
      unit('f|mail_body', set, 'mail_body', t('Email text'), { long: true });
      map.sections.forEach(function (s) {
        unit(s.id + '|title', s, 'title', t('Name of the section'), { set: s });
        unit(s.id + '|about', s, 'about', t('Text under the name'), { set: s, long: true });
        s.items.forEach(function (i) {
          var at = { set: s, item: i };
          unit(i.id + '|text', i, 'text', i.kind === 'note' ? t('Heading') : i.kind === 'image' || i.kind === 'video' ? t('Words under it') : t('Question'), Object.assign({ long: true }, at));
          unit(i.id + '|help', i, 'help', t('Explanation'), Object.assign({ long: true }, at));
          unit(i.id + '|low', i, 'low', t('Words at the low end'), at);
          unit(i.id + '|high', i, 'high', t('Words at the high end'), at);
          (i.options || []).forEach(function (o, n) { unit(i.id + '|o|' + o.id, o, 'text', (i.rows ? t('Column {n}', { n: n + 1 }) : t('Answer {n}', { n: n + 1 })), at); });
          (i.rows || []).forEach(function (o, n) { unit(i.id + '|r|' + o.id, o, 'text', t('Row {n}', { n: n + 1 }), at); });
          if (i.check) unit(i.id + '|msg', i.check, 'msg', t('Message when the answer doesn’t fit'), at);
        });
      });
      return out;
    }
    /** Only the English copied into the French field, waiting to be translated there. */
    function isCopy(key, fr) { return !!fr && map.copied[key] === fr.trim(); }
    function empty(u) { return !u.fr.trim() || isCopy(u.key, u.fr); }
    function gapsOf(i) { return units().filter(function (u) { return u.item === i && !u.fr.trim(); }); }
    /** Puts a question's English in its empty French fields. What was already translated stays. */
    function copyAll(i) {
      gapsOf(i).forEach(function (u) {
        var en = u.en.trim();
        u.put(en); note(u);
        if (/\p{L}/u.test(en)) map.copied[u.key] = en;   // numbers are the same in French
      });
      x.changed();
    }
    function copyButton(i, then) {
      return h('button.bcu-btn.bcu-btn-sm', { type: 'button', onclick: function () {
        if (!gapsOf(i).length) { B.toast(t('There is no empty French field with English beside it.')); return; }
        copyAll(i); then();
      } }, t('Copy this whole question, EN → FR'));
    }
    /** The button between an English field and its French one. english() gives the text, box is the French field. */
    function copyOne(key, english, box) {
      return h('button.bcu-btn.bcu-btn-sm.bcfb-copy', { type: 'button', title: t('Copy the English into the French field'), 'aria-label': t('Copy the English into the French field'), onclick: function () {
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

    var bar = h('i', { style: 'width:0' }), word = h('p', { role: 'status' }), busyBox = h('div.bcfb-busy', { hidden: true }, word, h('div.bcfb-bar', bar));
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
        return B.api('POST', '/translate', { texts: list.slice(i, i + 40) }).then(function (r) {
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

    /* ---- for a translator ---- */

    function place(u) { return !u.set ? t('Form') : x.setName(u.set) + (u.item ? ' · ' + itemName(u.set, u.item) : ''); }
    function itemName(s, i) { return x.kindName(i.kind) + ' ' + (s.items.indexOf(i) + 1); }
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

    /* ---- the page ---- */

    var status = h('div');
    function count() {
      var all = units(), left = all.filter(empty).length, mt = all.filter(function (u) { return map.mt.indexOf(u.key) >= 0; }).length;
      B.put(status, h('div.bcfb-bar', h('i', { style: 'width:' + (all.length ? Math.round(100 * (all.length - left) / all.length) : 0) + '%' })),
        h('p', h('b', left ? t('The French version is not complete, so the form can’t be published yet.') : t('The French version is complete.')), ' ', t('Texts in French: {a} of {b}.', { a: all.length - left, b: all.length })),
        mt ? h('p', h('span.bcfb-pill.warn', t('To check: {n}', { n: mt })), ' ', t('These were translated automatically, or their English changed afterwards. Someone who knows boxing in French should read them.')) : '');
    }

    function row(u) {
      var tag = h('span'), at = function () { return map.mt.indexOf(u.key); };
      var box = h('textarea.bcu-field', { rows: u.long ? Math.min(6, Math.ceil(u.en.length / 55) + u.en.split('\n').length - 1) : 1, lang: 'fr-CA', value: u.fr, 'aria-label': t('French of: {x}', { x: u.en.slice(0, 80) }), oninput: function () {
        u.put(this.value);
        if (at() >= 0) map.mt.splice(at(), 1);
        note(u); x.changed(); mark(); count();
      } });
      function mark() {
        box.classList.toggle('is-missing', empty(u));
        if (isCopy(u.key, u.fr)) B.put(tag, h('span.bcfb-pill.warn', t('Still in English')), h('button.bcu-btn.bcu-btn-sm.bcu-btn-quiet', { type: 'button', onclick: function () { delete map.copied[u.key]; x.changed(); mark(); count(); } }, t('It’s the same in French')));
        else B.put(tag, at() >= 0 ? h('span.bcfb-pill.warn', t('To check')) : '', at() >= 0 ? h('button.bcu-btn.bcu-btn-sm.bcu-btn-quiet', { type: 'button', onclick: function () { map.mt.splice(at(), 1); x.changed(); mark(); count(); } }, t('It’s right')) : '');
      }
      mark();
      return h('div.bcfb-fr.has-copy', h('div', h('small', u.label), h('p', { lang: 'en' }, u.en)), copyOne(u.key, function () { return u.en; }, box), h('div', box, tag));
    }

    function show() {
      var y = window.scrollY, all = units(), auto = x.c.translator === 'on', gaps = all.filter(empty).length;
      var pick = h('input', { type: 'file', accept: '.csv,text/csv', hidden: true, onchange: function () { var f = this.files[0]; this.value = ''; if (f) load(f).catch(B.oops); } });
      function wanted(u) { return !only || empty(u) || map.mt.indexOf(u.key) >= 0; }
      count();
      function setBox(s) {
        var mine = all.filter(function (u) { return u.set === s && wanted(u); });
        if (!mine.length) return null;
        return h('section.bcu-card', h('h2', x.setName(s)), mine.filter(function (u) { return !u.item; }).map(row), s.items.map(function (i) {
          var us = mine.filter(function (u) { return u.item === i; });
          return us.length ? h('div.bcfb-fritem', h('div.bcfb-row.between', h('h3', itemName(s, i)), copyButton(i, show)), us.map(row)) : null;
        }));
      }
      var own = all.filter(function (u) { return !u.set && wanted(u); });
      B.put(x.pane, h('div.bcu-card', status, busyBox, h('div.bcfb-row',
        auto && gaps ? B.btn(t('Translate what is missing'), 'bcu-btn-primary', function () { return work(translate); }) : null,
        B.btn(t('Download for a translator'), '', download), h('button.bcu-btn', { type: 'button', onclick: function () { pick.click(); } }, t('Load the translated spreadsheet')), pick,
        h('label.bcfb-inline', h('input', { type: 'checkbox', checked: only, onchange: function () { only = this.checked; show(); } }), t('Only what is missing or to check'))),
      auto ? '' : h('p.bcfb-hint', t('Automatic translation is off. It uses the translation service chosen in Governance, under Translation. Once that is set up, a button for it appears here.'))),
      own.length ? h('section.bcu-card', h('h2', t('Form')), own.map(row)) : '', h('div', map.sections.map(setBox)));
      window.scrollTo(0, y);
    }

    return { show: show, track: track, copyButton: copyButton, copyOne: copyOne, isCopy: isCopy };
  };
})();
