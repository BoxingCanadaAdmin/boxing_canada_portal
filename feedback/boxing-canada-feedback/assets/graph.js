/*!
 * Boxing Canada Feedback graphs. Works on any website, on its own:
 *   <div data-bc-feedback-graph="https://…/wp-json/bcfb/v1/graph/KEY" data-lang="en"></div>
 *   <script async src="https://…/boxing-canada-feedback/assets/graph.js"></script>
 * data-numbers (JSON) saves the request. From a script: BCFeedbackGraph.draw(element, numbers, 'en').
 */
(function () {
  'use strict';
  if (window.BCFeedbackGraph) { window.BCFeedbackGraph.all(); return; }

  // a fixed order that people with colour-blindness can tell apart; one blue, light to dark, for steps on a scale
  var HUES = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'], GREY = '#8a93a1', MAIN = '#257de0';
  var ASIDE = /^(n\/?a|not applicable|does not apply|(i )?don.t know|(i.m )?(unsure|not sure)|no opinion|no answer)\b/i;
  var FR = {
    'Answers: {n}': 'Réponses : {n}', 'Average': 'Moyenne', 'Answers': 'Réponses', 'Share': 'Proportion', 'All answers': 'Toutes les réponses', 'Group': 'Groupe', 'Answer': 'Réponse', 'Month': 'Mois',
    'Show as a table': 'Afficher en tableau', 'Show as a graph': 'Afficher en graphique', 'Download (CSV)': 'Télécharger (CSV)', '{a} out of {b}': '{a} sur {b}', '{a} of {b} answers': '{a} réponses sur {b}', 'Other answers': 'Autres réponses',
    'There are not enough answers yet to show this graph.': 'Il n’y a pas encore assez de réponses pour afficher ce graphique.', 'Groups with too few answers are not shown.': 'Les groupes qui comptent trop peu de réponses ne sont pas affichés.',
    'People could choose more than one answer.': 'Il était possible de choisir plusieurs réponses.', 'This graph can’t be shown right now.': 'Ce graphique ne peut pas être affiché pour le moment.', 'Scale: {a} to {b}': 'Échelle : {a} à {b}', '100% is the best possible score.': '100 % est la meilleure note possible.', 'Not enough answers': 'Pas assez de réponses', 'Year': 'Année', 'Question': 'Question'
  };
  var CSS = '.bcfg{position:relative;box-sizing:border-box;padding:18px 20px 14px;border:1px solid #d3dae3;border-radius:8px;background:#fff;color:#172031;font:400 15px/1.4 Barlow,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;text-align:left}.bcfg *{box-sizing:border-box}' +
    '.bcfg h3{margin:0 0 4px;font:700 18px/1.25 Barlow,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:inherit;text-transform:none;letter-spacing:0}.bcfg p{margin:0 0 10px}.bcfg-sub,.bcfg-foot{color:#576274;font-size:13px}.bcfg-note{white-space:pre-line}' +
    '.bcfg-row{display:grid;grid-template-columns:minmax(90px,34%) minmax(0,1fr);gap:2px 12px;align-items:center;padding:5px 4px;border-radius:4px;outline-offset:1px}.bcfg-row:hover,.bcfg-row:focus-visible{background:#f4f6f9}.bcfg-row > span:first-child{overflow-wrap:anywhere}' +
    '.bcfg-line{display:flex;align-items:center;gap:8px;min-width:0}.bcfg-track{flex:1;height:18px;min-width:0;border-left:1px solid #b9c2ce;background:linear-gradient(#e6eaf0,#e6eaf0) 25% 0/1px 100% no-repeat,linear-gradient(#e6eaf0,#e6eaf0) 50% 0/1px 100% no-repeat,linear-gradient(#e6eaf0,#e6eaf0) 75% 0/1px 100% no-repeat,linear-gradient(#e6eaf0,#e6eaf0) 100% 0/1px 100% no-repeat}.bcfg-track i{display:block;height:100%;border-radius:0 4px 4px 0}' +
    '.bcfg-val{flex:none;min-width:46px;font-weight:600;font-variant-numeric:tabular-nums}' +
    '.bcfg-stack{display:flex;gap:2px;height:22px;width:100%}.bcfg-stack i{display:block;height:100%;min-width:2px;font:600 12px/22px Barlow,system-ui,sans-serif;text-align:center;overflow:hidden}.bcfg-stack i:last-child{border-radius:0 4px 4px 0}.bcfg-row small{color:#576274}' +
    '.bcfg-set{display:grid;gap:2px}.bcfg-set .bcfg-line{border-radius:3px;outline-offset:1px}.bcfg-set .bcfg-track{height:14px}.bcfg-set .bcfg-val{font-size:13px}.bcfg-none{color:#576274;font-size:13px}.bcfg-group{margin:12px 4px 2px;font-weight:600}.bcfg-group:first-child{margin-top:0}' +
    '.bcfg-key{display:flex;flex-wrap:wrap;gap:4px 14px;margin:0 0 10px;padding:0;list-style:none;font-size:13px}.bcfg-key li{display:flex;align-items:center;gap:6px;margin:0}.bcfg-key i{flex:none;width:12px;height:12px;border-radius:3px}' +
    '.bcfg-big{display:flex;align-items:baseline;gap:8px;margin:6px 0 8px}.bcfg-big b{font-size:52px;line-height:1;font-weight:700}.bcfg-big span{color:#576274;font-size:18px}.bcfg-ends{display:flex;justify-content:space-between;gap:20px;margin-top:4px;color:#576274;font-size:13px}' +
    '.bcfg-scroll{overflow-x:auto}.bcfg table{width:100%;border-collapse:collapse;margin:0 0 10px;border:0;font-size:14px}.bcfg th,.bcfg td{padding:6px 8px;border:0;border-top:1px solid #d3dae3;text-align:right;font-variant-numeric:tabular-nums;background:none}.bcfg th:first-child,.bcfg td:first-child{text-align:left}.bcfg thead th{border-top:0;color:#576274;font-weight:600;font-size:13px}.bcfg .bcfg-heat td:not(:first-child){text-align:center}' +
    '.bcfg-foot{display:flex;flex-wrap:wrap;gap:4px 16px;align-items:baseline;margin-top:10px}.bcfg-foot button,.bcfg-foot a{padding:0;border:0;background:none;color:#1d4e89;font:600 13px/1.4 inherit;font-family:inherit;text-decoration:underline;text-transform:none;letter-spacing:0;cursor:pointer;box-shadow:none}' +
    '.bcfg-tip{position:absolute;z-index:3;max-width:260px;padding:7px 10px;border-radius:6px;background:#172031;color:#fff;font-size:13px;line-height:1.35;pointer-events:none}.bcfg-tip b{display:block}.bcfg svg{display:block;width:100%;height:auto;overflow:visible}.bcfg svg text{font:500 12px Barlow,system-ui,sans-serif;fill:#576274}.bcfg svg .v{font-weight:700;fill:#172031}.bcfg svg g[tabindex]{outline:none}.bcfg svg g[tabindex]:focus-visible .hit{stroke:#1d4e89;stroke-width:1.5}' +
    '@media (max-width:480px){.bcfg{padding:14px 12px}.bcfg-row{grid-template-columns:minmax(0,1fr)}}@media print{.bcfg-foot button,.bcfg-foot a{display:none}.bcfg i{print-color-adjust:exact;-webkit-print-color-adjust:exact}}';

  function el(tag, attrs, kids) {
    var svg = /^(svg|g|path|circle|line|text|rect)$/.test(tag), e = svg ? document.createElementNS('http://www.w3.org/2000/svg', tag) : document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { if (attrs[k] === null || attrs[k] === undefined) return; if (k === 'css') e.style.cssText = attrs[k]; else if (k.slice(0, 2) === 'on') e.addEventListener(k.slice(2), attrs[k]); else e.setAttribute(k === 'cls' ? 'class' : k, attrs[k]); });
    [].concat(kids === undefined || kids === null ? [] : kids).forEach(function (c) { if (c !== null && c !== undefined && c !== '') e.appendChild(c.nodeType ? c : document.createTextNode(c)); });
    return e;
  }
  /** Steps from light to dark blue. */
  function ramp(n) {
    var a = [132, 185, 243], b = [37, 125, 224], c = [14, 61, 126];
    return Array.apply(null, Array(n)).map(function (x, i) {
      var p = n < 2 ? 1 : i / (n - 1) * 2, f = p <= 1 ? a : b, g = p <= 1 ? b : c, q = p <= 1 ? p : p - 1;
      return 'rgb(' + f.map(function (v, k) { return Math.round(v + (g[k] - v) * q); }).join(',') + ')';
    });
  }
  /** Black or white, whichever reads better on the colour. */
  function ink(c) {
    var v = c[0] === '#' ? [1, 3, 5].map(function (i) { return parseInt(c.slice(i, i + 2), 16); }) : c.match(/\d+/g).map(Number);
    v = v.map(function (x) { x /= 255; return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4); });
    return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2] > 0.18 ? '#172031' : '#fff';
  }

  function draw(box, d, lang, more) {
    var fr = lang === 'fr', L = fr ? 'fr' : 'en', table = false;
    if (!document.getElementById('bcfg-css')) document.head.appendChild(el('style', { id: 'bcfg-css' }, CSS));
    function t(s, v) { s = fr && FR[s] || s; return v ? s.replace(/\{(\w)\}/g, function (m, k) { return v[k]; }) : s; }
    function num(n, dec) { return Number(n).toLocaleString(fr ? 'fr-CA' : 'en-CA', { minimumFractionDigits: dec || 0, maximumFractionDigits: dec || 0 }); }
    function key(list) { return el('ul', { cls: 'bcfg-key' }, list.map(function (c) { return el('li', {}, [el('i', { css: 'background:' + c.hue }), c.name]); })); }
    /** The series of a graph with several: years go from light to dark, anything else has a colour of its own. */
    function series() { var sh = d.ordered ? ramp(d.series.length) : HUES; return d.series.map(function (s, k) { return { name: s[L], hue: sh[k % sh.length] }; }); }
    function pct(n) { return num(n) + (fr ? '\u00a0%' : '%'); }
    function name(r) {
      if (!r.label) return t('All answers');
      return (d.time || d.view === 'line') && /^\d{4}-\d\d$/.test(r.label.en) ? new Date(r.label.en + '-15T12:00:00').toLocaleDateString(fr ? 'fr-CA' : 'en-CA', { year: 'numeric', month: 'short' }) : r.label[L];
    }
    function value(v) { return d.unit === 'percent' ? pct(v) : d.unit === 'score' ? num(v, 1) : num(v); }
    function share(k, r) { return r.n ? 100 * r.parts[k] / r.n : 0; }

    var root = el('div', { cls: 'bcfg', lang: L }), tip = el('div', { cls: 'bcfg-tip', hidden: '' }), body = el('div');
    /** Shows a few words beside the mark under the pointer, or the one reached with the keyboard. */
    function tell(e, head, lines) {
      function show(ev) {
        tip.replaceChildren(el('b', {}, head), el('span', {}, lines)); tip.hidden = false;
        var r = root.getBoundingClientRect(), m = e.getBoundingClientRect(), px = ev.clientX, x = (px ? px : m.left + m.width / 2) - r.left, y = m.top - r.top;
        tip.style.left = Math.max(4, Math.min(x - tip.offsetWidth / 2, r.width - tip.offsetWidth - 4)) + 'px';
        tip.style.top = (y - tip.offsetHeight - 6 < 0 ? m.bottom - r.top + 6 : y - tip.offsetHeight - 6) + 'px';
      }
      function hide() { tip.hidden = true; }
      e.addEventListener('pointerenter', show); e.addEventListener('pointermove', show); e.addEventListener('pointerleave', hide); e.addEventListener('focus', show); e.addEventListener('blur', hide);
      return e;
    }
    function of(n, all) { return t('{a} of {b} answers', { a: num(n), b: num(all) }); }

    function bars() {
      var lo = d.unit === 'score' ? d.min : 0, hi = d.unit === 'count' ? Math.max.apply(null, d.rows.map(function (r) { return r.value; })) || 1 : d.unit === 'percent' ? 100 : d.max, scale = d.type === 'bars' && d.low;
      return d.rows.map(function (r, i) {
        var end = scale ? (i === 0 ? d.low[L] : i === d.rows.length - 1 ? d.high[L] : '') : '', n = name(r) + (end ? ' (' + end + ')' : '');
        return tell(el('div', { cls: 'bcfg-row', tabindex: 0, 'aria-label': n + ': ' + value(r.value) }, [el('span', {}, n),
          el('div', { cls: 'bcfg-line' }, [el('div', { cls: 'bcfg-track' }, el('i', { css: 'width:' + Math.max(0, Math.min(100, 100 * (r.value - lo) / (hi - lo))) + '%;background:' + MAIN })), el('span', { cls: 'bcfg-val' }, value(r.value))])]), n, d.type === 'bars' ? of(r.n, d.n) : t('Answers: {n}', { n: num(r.n) }));
      });
    }
    function big() {
      var r = d.rows[0];
      if (d.type === 'count') return el('div', { cls: 'bcfg-big' }, [el('b', {}, num(r.value)), el('span', {}, t('Answers').toLowerCase())]);
      return el('div', {}, [el('div', { cls: 'bcfg-big' }, [el('b', {}, num(r.value, 1)), el('span', {}, t('{a} out of {b}', { a: '', b: d.max }).trim())]),
        el('div', { cls: 'bcfg-track' }, el('i', { css: 'width:' + 100 * (r.value - d.min) / (d.max - d.min) + '%;background:' + MAIN })),
        el('div', { cls: 'bcfg-ends' }, [el('span', {}, d.min + (d.low && d.low[L] ? ' · ' + d.low[L] : '')), el('span', {}, d.max + (d.high && d.high[L] ? ' · ' + d.high[L] : ''))])]);
    }
    /** Bars side by side: one for each question or group, in its colour. */
    function sets() {
      var ss = series(), lo = d.unit === 'score' ? d.min : 0, hi = d.unit === 'score' ? d.max : 100;
      return [key(ss), el('div', {}, d.rows.map(function (r, i) {
        var end = d.steps && d.low ? (i === 0 ? d.low[L] : i === d.rows.length - 1 ? d.high[L] : '') : '', n = name(r) + (end ? ' (' + end + ')' : '');
        return el('div', { cls: 'bcfg-row' }, [el('span', {}, n), el('div', { cls: 'bcfg-set' }, ss.map(function (s, k) {
          var c = r.cells[k];
          if (!c) return el('div', { cls: 'bcfg-line', role: 'img', 'aria-label': n + ', ' + s.name + ': ' + t('Not enough answers') }, el('span', { cls: 'bcfg-none' }, '–'));
          return tell(el('div', { cls: 'bcfg-line', tabindex: 0, role: 'img', 'aria-label': n + ', ' + s.name + ': ' + value(c.value) }, [el('div', { cls: 'bcfg-track' }, el('i', { css: 'width:' + Math.max(0, Math.min(100, 100 * (c.value - lo) / (hi - lo))) + '%;background:' + s.hue })), el('span', { cls: 'bcfg-val' }, value(c.value))]), s.name, [value(c.value), el('br'), c.of ? of(c.n, c.of) : t('Answers: {n}', { n: num(c.n) })]);
        }))]);
      }))];
    }
    /** Over time: a line, or one for each question. */
    function line() {
      var many = !!d.series, ss = many ? series() : [{ hue: MAIN }], rows = d.rows.map(function (r) { return many ? r : { label: r.label, cells: [r] }; });
      var W = 480, H = 220, l = 40, b = 28, top = 22, right = 24, n = d.rows.length, vals = [].concat.apply([], rows.map(function (r) { return r.cells.map(function (c) { return c ? c.value : 0; }); })), lo = d.unit === 'score' ? d.min : 0, hi = d.unit === 'score' ? d.max : d.unit === 'percent' ? 100 : Math.max(4, Math.ceil(Math.max.apply(null, vals) / 4) * 4);
      function X(i) { return n < 2 ? (l + W - right) / 2 : l + 14 + (W - l - right - 28) * i / (n - 1); }
      function Y(v) { return top + (H - top - b) * (1 - (v - lo) / (hi - lo)); }
      var s = el('svg', { viewBox: '0 0 ' + W + ' ' + H, role: 'group', 'aria-label': d.title[L] }), steps = d.unit === 'score' && hi - lo <= 5 ? hi - lo : 4, i;
      for (i = 0; i <= steps; i++) { var v = lo + (hi - lo) * i / steps; s.appendChild(el('line', { x1: l, x2: W - right, y1: Y(v), y2: Y(v), stroke: i ? '#e6eaf0' : '#b9c2ce' })); s.appendChild(el('text', { x: l - 8, y: Y(v) + 4, 'text-anchor': 'end' }, num(v, v % 1 ? 1 : 0))); }
      ss.forEach(function (q, j) {
        var gap = true;   // no line across a time without enough answers
        s.appendChild(el('path', { d: rows.map(function (r, k) { var c = r.cells[j], p = c ? (gap ? 'M' : 'L') + X(k) + ' ' + Y(c.value) : ''; gap = !c; return p; }).join(''), fill: 'none', stroke: q.hue, 'stroke-width': 2, 'stroke-linejoin': 'round' }));
      });
      var every = Math.ceil(n / 6), wide = n < 2 ? 60 : (X(1) - X(0));
      rows.forEach(function (r, k) {
        if ((n - 1 - k) % every === 0) s.appendChild(el('text', { x: X(k), y: H - 6, 'text-anchor': 'middle' }, name(r)));
        if (!many && k === n - 1) s.appendChild(el('text', { cls: 'v', x: X(k), y: Y(r.cells[0].value) - 11, 'text-anchor': 'middle' }, value(r.cells[0].value)));
        s.appendChild(tell(el('g', { tabindex: 0, role: 'img', 'aria-label': name(r) + ': ' + ss.map(function (q, j) { return (many ? q.name + ' ' : '') + (r.cells[j] ? value(r.cells[j].value) : t('Not enough answers')); }).join(', ') }, [el('rect', { cls: 'hit', x: Math.max(l, X(k) - wide / 2), y: top, width: Math.min(W, X(k) + wide / 2) - Math.max(l, X(k) - wide / 2), height: H - top - b, fill: 'transparent' })].concat(ss.map(function (q, j) { return r.cells[j] ? el('circle', { cx: X(k), cy: Y(r.cells[j].value), r: 4.5, fill: q.hue, stroke: '#fff', 'stroke-width': 2 }) : null; }))), name(r),
          many ? ss.map(function (q, j) { return el('span', { css: 'display:block' }, [el('i', { css: 'display:inline-block;width:9px;height:9px;margin-right:6px;border-radius:2px;background:' + q.hue }), q.name + ': ' + (r.cells[j] ? value(r.cells[j].value) + ' (' + num(r.cells[j].n) + ')' : t('Not enough answers'))]); })
            : d.type === 'count' ? t('Answers: {n}', { n: num(r.cells[0].n) }) : [value(r.cells[0].value), el('br'), t('Answers: {n}', { n: num(r.cells[0].n) })]));
      });
      return many ? [key(ss), s] : s;
    }
    function stack() {
      var cols = d.cols.map(function (c, k) { return { k: [k], name: c[L] + (d.low && k === 0 && d.low[L] ? ' (' + d.low[L] + ')' : d.high && k === d.cols.length - 1 && d.high[L] ? ' (' + d.high[L] + ')' : ''), aside: ASIDE.test(c.en) }; });
      if (d.ordered) {
        var on = cols.filter(function (c) { return !c.aside; }), sh = ramp(on.length);
        on.forEach(function (c, i) { c.hue = sh[i]; });
        cols.forEach(function (c) { c.hue = c.hue || GREY; });
      } else {
        // more answers than colours that can be told apart: the last ones go together
        if (cols.length > 8) cols = cols.slice(0, 7).concat({ k: cols.slice(7).map(function (c) { return c.k[0]; }), name: t('Other answers'), hue: GREY });
        cols.forEach(function (c, i) { c.hue = c.hue || HUES[i]; });
      }
      return [key(cols),
        el('div', {}, [].concat.apply([], d.rows.map(function (r, at) {
          var bar = el('div', { cls: 'bcfg-stack' }, cols.map(function (c) {
            var n = c.k.reduce(function (s, k) { return s + r.parts[k]; }, 0), p = r.n ? 100 * n / r.n : 0;
            if (!n) return null;
            return tell(el('i', { css: 'flex:' + n + ' 1 0;background:' + c.hue + ';color:' + ink(c.hue), tabindex: 0, role: 'img', 'aria-label': name(r) + ', ' + c.name + ': ' + pct(p) }, p >= 9 ? pct(p) : ''), c.name, [pct(p), el('br'), of(n, r.n)]);
          }));
          return head(r, at, function (g) { return el('div', { cls: 'bcfg-group' }, g); }).concat(r.label ? el('div', { cls: 'bcfg-row' }, [el('span', {}, [name(r), ' ', d.by_row ? null : el('small', {}, '(' + num(r.n) + ')')]), bar]) : bar);
        })))];
    }
    /** The name of a group of rows, above its first row. */
    function head(r, at, make) { return r.group && (!at || d.rows[at - 1].group[L] !== r.group[L]) ? [make(r.group[L])] : []; }
    /** Several answers at once don't add up to 100%, so they are shown side by side. */
    function heat() {
      var sh = [132, 185, 243];
      return el('div', { cls: 'bcfg-scroll' }, el('table', { cls: 'bcfg-heat' }, [el('thead', {}, el('tr', {}, [el('th')].concat(d.cols.map(function (c) { return el('th', { scope: 'col', css: 'text-align:center' }, c[L]); })))),
        el('tbody', {}, [].concat.apply([], d.rows.map(function (r, at) { return head(r, at, function (g) { return el('tr', {}, el('th', { colspan: d.cols.length + 1, scope: 'rowgroup' }, g)); }).concat(el('tr', {}, [el('td', {}, name(r))].concat(r.parts.map(function (n, k) { var p = share(k, r) / 100; return tell(el('td', { tabindex: 0, css: 'background:rgba(' + sh.join(',') + ',' + (p * 0.95).toFixed(2) + ')' }, pct(p * 100)), name(r) + ' · ' + d.cols[k][L], of(n, r.n)); })))); })))]));
    }
    function numbers() {
      var parts = d.cols.length > 0, first = d.time || d.view === 'line' ? (/-/.test(d.rows[0].label.en) ? t('Month') : t('Year')) : d.type === 'bars' || d.unit === 'percent' && !d.scored && d.series ? t('Answer') : t('Group');
      if (d.series) return el('div', { cls: 'bcfg-scroll' }, el('table', {}, [el('thead', {}, el('tr', {}, [el('th', { scope: 'col' }, d.view !== 'line' && d.scored && !d.ordered ? '' : first)].concat(d.series.map(function (s) { return el('th', { scope: 'col' }, s[L]); })))),
        el('tbody', {}, d.rows.map(function (r) { return el('tr', {}, [el('td', {}, name(r))].concat(r.cells.map(function (c) { return el('td', {}, c ? value(c.value) + ' (' + num(c.n) + ')' : '–'); }))); }))]));
      return el('div', { cls: 'bcfg-scroll' }, el('table', {}, [el('thead', {}, el('tr', {}, [el('th', { scope: 'col' }, first), el('th', { scope: 'col' }, t('Answers'))].concat(parts ? d.cols.map(function (c) { return el('th', { scope: 'col' }, c[L]); }) : d.unit === 'count' ? [] : el('th', { scope: 'col' }, d.type === 'score' ? t('Average') : t('Share'))))),
        el('tbody', {}, d.rows.map(function (r) { return el('tr', {}, [el('td', {}, (r.group ? r.group[L] + ' · ' : '') + name(r)), el('td', {}, num(r.n))].concat(parts ? r.parts.map(function (n, k) { return el('td', {}, num(n) + ' (' + pct(share(k, r)) + ')'); }) : d.unit === 'count' ? [] : el('td', {}, value(r.value)))); }))]));
    }
    function fill() {
      tip.hidden = true;
      body.replaceChildren.apply(body, [].concat(table ? numbers() : d.type === 'multi' ? (d.view === 'line' ? line() : sets()) : d.time && d.type !== 'stack' ? line() : d.type === 'stack' ? (d.several ? heat() : stack()) : d.rows.length === 1 && !d.rows[0].label ? big() : bars()));
    }
    var title = d.title && d.title[L] ? el('h3', {}, d.title[L]) : null, note = d.note && d.note[L] ? el('p', { cls: 'bcfg-sub bcfg-note' }, d.note[L]) : null;
    if (d.few || !d.rows.length) root.append.apply(root, [title, note, el('p', { cls: 'bcfg-sub' }, t('There are not enough answers yet to show this graph.'))].filter(Boolean));
    else {
      fill();
      var sw = el('button', { type: 'button', onclick: function () { table = !table; sw.textContent = table ? t('Show as a graph') : t('Show as a table'); fill(); } }, t('Show as a table'));
      root.append.apply(root, [title, note, body, el('div', { cls: 'bcfg-foot' }, [d.n === null ? null : el('span', {}, t('Answers: {n}', { n: num(d.n) })), d.several ? el('span', {}, t('People could choose more than one answer.')) : null, (d.type === 'score' || d.scored) && d.unit === 'percent' ? el('span', {}, t('100% is the best possible score.')) : null, d.unit === 'score' && (d.series || d.rows.length > 1 || d.time || d.rows[0].label) ? el('span', {}, t('Scale: {a} to {b}', { a: d.min + (d.low && d.low[L] ? ' (' + d.low[L] + ')' : ''), b: d.max + (d.high && d.high[L] ? ' (' + d.high[L] + ')' : '') })) : null, d.left_out ? el('span', {}, t('Groups with too few answers are not shown.')) : null, sw,
        more && more.csv ? el('a', { href: more.csv }, t('Download (CSV)')) : null]), tip].filter(Boolean));
    }
    box.replaceChildren(root);
    return root;
  }

  function one(box) {
    if (box.bcfg) return;
    box.bcfg = true;
    var url = box.getAttribute('data-bc-feedback-graph'), lang = box.getAttribute('data-lang') || (document.documentElement.lang || 'en').slice(0, 2), d = null;
    lang = lang === 'fr' ? 'fr' : 'en';
    var more = { csv: /^https?:/.test(url) ? url + (url.indexOf('?') < 0 ? '?' : '&') + 'format=csv&lang=' + lang : '' };
    try { d = JSON.parse(box.getAttribute('data-numbers')); } catch (e) { /* asked for below */ }
    if (d) return draw(box, d, lang, more);
    fetch(url).then(function (r) { if (!r.ok) throw 0; return r.json(); }).then(function (x) { draw(box, x, lang, more); }).catch(function () { box.textContent = lang === 'fr' ? FR['This graph can’t be shown right now.'] : 'This graph can’t be shown right now.'; });
  }
  function all(within) { (within || document).querySelectorAll('[data-bc-feedback-graph]').forEach(one); }
  window.BCFeedbackGraph = { draw: draw, all: all };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { all(); }); else all();
})();
