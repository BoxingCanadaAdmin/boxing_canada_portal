/* Boxing Canada Feedback: what people answered (all together, one by one, as a spreadsheet), and the graphs made from it. */
(function () {
  'use strict';
  var B = window.BCFB, h = B.h, t = B.t, tx = B.tx, G = window.BCFeedbackGraph;

  function q(o) { return Object.keys(o).filter(function (k) { return o[k] !== '' && o[k] !== undefined; }).map(function (k) { return k + '=' + encodeURIComponent(o[k]); }).join('&'); }
  function both(o) { return { en: o.text, fr: o.text_fr || o.text }; }
  function same(x) { return { en: String(x), fr: String(x) }; }
  function draw(d) { var box = h('div'); G.draw(box, d, B.cfg.lang); return box; }
  /** The choices of a question in order: [ key, { en, fr } ]. */
  function choices(i) {
    var out = [];
    if (i.max !== undefined) for (var n = i.min; n <= i.max; n++) out.push([n, same(n)]);
    (i.options || []).forEach(function (o) { out.push([o.id, both(o)]); });
    if (i.other) out.push(['_other', { en: 'Other', fr: 'Autre' }]);
    return out;
  }
  /** The numbers of one question in the form a graph needs. The server does the same for saved graphs (BCFB_Stats). */
  function numbers(i, s) {
    var ch = choices(i), d = { type: 'bars', unit: 'percent', n: s.n, few: false, left_out: 0, cols: [], rows: [], title: { en: '', fr: '' }, several: i.kind === 'many' || i.kind === 'gridmany', ordered: !!i.rows, by_row: !!i.rows };
    if (i.max !== undefined) { d.low = { en: i.low || '', fr: i.low_fr || '' }; d.high = { en: i.high || '', fr: i.high_fr || '' }; }
    if (i.rows) {
      d.type = 'stack'; d.cols = ch.map(function (c) { return c[1]; });
      d.rows = i.rows.map(function (r) { var x = s.rows[r.id] || {}, parts = ch.map(function (c) { return x[c[0]] || 0; }); return { label: both(r), n: i.kind === 'grid' ? parts.reduce(function (a, b) { return a + b; }, 0) : s.n, parts: parts }; });
    } else d.rows = ch.map(function (c) { var n = s.counts[c[0]] || 0; return { label: c[1], n: n, value: s.n ? 100 * n / s.n : 0 }; });
    return d;
  }
  /** An answer in words. */
  function words(i, a) {
    var v = a[i.id], ch = {};
    if (v === undefined) return '';
    choices(i).forEach(function (c) { ch[c[0]] = c[1][B.cfg.lang]; });
    function one(x) { return x === '_other' ? t('Other') + ': ' + (a[i.id + '~other'] || '') : ch[x] || x; }
    if (i.rows) return i.rows.filter(function (r) { return v[r.id]; }).map(function (r) { return tx(r, 'text') + ': ' + [].concat(v[r.id]).map(one).join(', '); }).join('\n');
    if (i.options) return [].concat(v).map(one).join(', ');
    if (i.max !== undefined) return v + ' / ' + i.max;
    return i.kind === 'file' ? v.map(function (f) { return f.name; }).join(', ') : String(v);
  }
  function fileLinks(form, list) { return h('ul.bcfb-said', list.map(function (f) { return h('li', h('a', { href: B.cfg.page + (B.cfg.page.indexOf('?') < 0 ? '?' : '&') + 'sent=' + form + '/' + f.file, download: f.name }, f.name)); })); }

  /* ------------------------------------------------ results of one form */

  B.resultsPage = function (id, on, f, one) {
    f = f || { about: '', from: '', to: '', lang: '' };
    return B.api('GET', '/forms/' + id + '/results?' + q(f)).then(function (r) {
      if (!on()) return;
      if (Array.isArray(r.stats)) r.stats = {};
      var subs = Object.keys(r.subjects), body = h('div');
      function again(x) { return function () { f[x] = this.value; B.resultsPage(id, on, f, one).catch(B.oops); }; }
      function day(k, label) { return h('label.bcfb-inline', label, h('input.bcu-field', { type: 'date', value: f[k], onchange: again(k) })); }
      var filters = h('div.bcu-card.bcfb-row', subs.length ? h('select.bcu-field', { 'aria-label': t('About'), value: f.about, onchange: again('about') }, h('option', { value: '' }, t('About everything')), subs.map(function (k) { return h('option', { value: k }, r.subjects[k][B.cfg.lang]); })) : null, day('from', t('From')), day('to', t('To')),
        h('select.bcu-field', { 'aria-label': t('Language of the answers'), value: f.lang, onchange: again('lang') }, h('option', { value: '' }, t('English and French answers')), h('option', { value: 'en' }, t('English answers')), h('option', { value: 'fr' }, t('French answers'))), h('span.bcfb-grow'),
        r.n ? B.btn(t('Download (CSV)'), '', csv) : null);
      function all(at, got) { return B.api('GET', '/forms/' + id + '/responses?' + q(Object.assign({ limit: 500, offset: at }, f))).then(function (x) { got = got.concat(x); return x.length === 500 ? all(at + 500, got) : got; }); }
      function about(k) { return r.subjects[k] ? r.subjects[k][B.cfg.lang] : ''; }
      function csv() {
        return all(0, []).then(function (list) {
          var head = [t('Date'), t('About'), t('Language')].concat(r.form.anonymous ? [] : [t('Name'), t('Email')]);
          r.items.forEach(function (i) { if (i.rows) i.rows.forEach(function (w) { head.push(tx(i, 'text') + ' [' + tx(w, 'text') + ']'); }); else head.push(tx(i, 'text')); });
          B.csv(r.form.slug + '.csv', [head].concat(list.map(function (x) {
            var out = [r.form.anonymous ? x.at.slice(0, 10) : x.at + ' UTC', about(x.about), x.lang].concat(r.form.anonymous ? [] : [x.name, x.email]);
            r.items.forEach(function (i) {
              if (i.rows) i.rows.forEach(function (w) { var v = {}; if ((x.answers[i.id] || {})[w.id]) v[w.id] = x.answers[i.id][w.id]; out.push(words(i, Object.assign({}, x.answers, Object.keys(v).length ? { [i.id]: v } : { [i.id]: undefined })).slice(Object.keys(v).length ? tx(w, 'text').length + 2 : 0)); });
              else out.push(i.max !== undefined ? x.answers[i.id] : words(i, x.answers));
            });
            return out;
          })));
        });
      }
      function card(i) {
        var s = r.stats[i.id]; if (!s || !s.n) return i.gone ? null : h('section.bcu-card.bcfb-res', h('h3', tx(i, 'text')), h('p.bcfb-hint', t('No answers yet.')));
        if (Array.isArray(s.counts)) s.counts = {}; if (Array.isArray(s.rows)) s.rows = {};
        var graph = i.options || i.max !== undefined;
        return h('section.bcu-card.bcfb-res', h('div.bcfb-row.between', { style: 'margin-top:0' }, h('h3', tx(i, 'text')), graph && B.cfg.manages ? h('a.bcu-btn.bcu-btn-sm', { href: '#/graph/new/' + id + '/' + i.id }, t('Make a graph')) : null),
          i.gone ? h('p.bcfb-hint', t('No longer asked.')) : null, s.avg !== null ? h('p', h('b', t('Average: {a} of {b}', { a: B.fr ? String(s.avg).replace('.', ',') : s.avg, b: i.max }))) : null, graph ? draw(numbers(i, s)) : null,
          s.texts.length ? h('details', { open: !graph || null }, h('summary', graph ? t('Other answers ({n})', { n: s.texts.length }) : t('Answers: {n}', { n: s.n })), h('ul.bcfb-said', { tabindex: 0 }, s.texts.map(function (x) { return h('li', x); }))) : null, s.files.length ? fileLinks(id, s.files) : null);
      }
      function together() {
        B.put(body, h('div.bcu-card.bcfb-nums', h('div.bcfb-num', h('b', String(r.n)), t('answers')), r.n !== r.all ? h('div.bcfb-num', h('b', String(r.all)), t('without the filters')) : null, Object.keys(r.days).length ? h('div.bcfb-num', h('b', B.date(Object.keys(r.days).slice(-1)[0] + 'T12:00:00')), t('last answer')) : null), h('div.bcfb-two', r.items.map(card)));
      }
      function single(at) {
        return B.api('GET', '/forms/' + id + '/responses?' + q(Object.assign({ limit: 1, offset: at }, f))).then(function (x) {
          if (!on()) return;
          x = x[0]; if (!x) return together();
          B.put(body, h('div.bcu-card.bcfb-one', h('div.bcfb-row.between', h('button.bcu-btn', { type: 'button', disabled: !at, onclick: function () { single(at - 1).catch(B.oops); } }, t('Previous')), h('b', t('{a} of {b}', { a: at + 1, b: r.n })), h('button.bcu-btn', { type: 'button', disabled: at + 1 >= r.n, onclick: function () { single(at + 1).catch(B.oops); } }, t('Next'))),
            h('p.bcfb-hint', [r.form.anonymous ? B.date(x.at.slice(0, 10) + 'T12:00:00') : B.date(x.at.replace(' ', 'T') + 'Z', true), about(x.about), x.lang === 'fr' ? t('Answered in French') : x.lang ? t('Answered in English') : '', x.name || x.email ? x.name + (x.email ? ' <' + x.email + '>' : '') : ''].filter(Boolean).join(' · ')),
            h('dl', r.items.filter(function (i) { return x.answers[i.id] !== undefined; }).map(function (i) { return [h('dt', tx(i, 'text')), h('dd', i.kind === 'file' ? fileLinks(id, x.answers[i.id]) : words(i, x.answers))]; })),
            B.cfg.manages ? h('div.bcfb-row.bcfb-tools', B.btn(t('Delete this answer'), 'bcu-btn-sm.bcu-btn-danger', function () { return B.ask(t('Delete everything this person answered? This can’t be undone.'), t('Delete')).then(function (y) { return y && B.api('DELETE', '/forms/' + id + '/responses/' + x.id).then(function () { return B.resultsPage(id, on, f, true); }); }); })) : null));
        });
      }
      function tab(label, is) { return h('button', { type: 'button', 'aria-selected': is === !!one ? 'true' : 'false', onclick: function () { one = is; show(); } }, label); }
      var tabs = h('div.bcu-seg', { 'data-bcu': 'choice', 'data-bcu-label': 'Show' });
      function show() { B.put(tabs, tab(t('All together'), false), tab(t('One by one'), true)); if (one && r.n) return single(0).catch(B.oops); together(); }
      show();
      B.formPage(r.form, 'results', h('div', r.all ? [filters, tabs, body] : h('p.bcfb-hint', t('Nobody has answered yet.'))));
    });
  };

  /* ------------------------------------------------ graphs */

  B.screens.graphs = function (p, on) {
    return Promise.all([B.api('GET', '/graphs'), B.api('GET', '/forms')]).then(function (r) {
      if (!on()) return;
      var forms = {}; r[1].forEach(function (f) { forms[f.id] = f; });
      B.page({ tab: 'graphs', title: t('Graphs'), side: B.cfg.manages ? h('a.bcu-btn.bcu-btn-primary', { href: '#/graph/new' }, t('New graph')) : null, body: h('div', h('p', t('Graphs can be shown on the website, in the other Boxing Canada plugins and on other websites. They follow the answers as they come in.')),
        r[0].length ? h('div.bcfb-two', r[0].map(function (g) {
          return h('div.bcu-card', h('div.bcfb-row.between', { style: 'margin-top:0' }, h('small', forms[g.form] ? tx(forms[g.form], 'title') : t('Several forms')), g['public'] ? h('span.bcfb-pill.ok', t('Public')) : h('span.bcfb-pill', t('Only here'))), g.data ? draw(g.data) : h('p.bcfb-hint', t('There is nothing to show.')), B.cfg.manages ? h('div.bcfb-row', h('a.bcu-btn.bcu-btn-sm', { href: '#/graph/' + g.token }, t('Change or share'))) : null);
        })) : h('p.bcfb-hint', t('There are no graphs yet.'))) });
    });
  };

  B.screens.graph = function (p, on) {
    if (!B.cfg.manages) return B.screens.graphs(p, on);
    return Promise.all([B.api('GET', '/graphs'), B.api('GET', '/forms')]).then(function (r) {
      if (!on()) return;
      var saved = r[0].filter(function (x) { return x.token === p[0]; })[0], forms = r[1].filter(function (f) { return f.version || f.answers; });
      if (p[0] !== 'new' && !saved) throw new Error(t('This graph no longer exists.'));
      if (!forms.length) { B.page({ tab: 'graphs', title: t('New graph'), body: h('div.bcu-note', t('Publish a form first. Then you can make graphs of its answers.')) }); return; }
      var g = { title: '', title_fr: '', note: '', note_fr: '', type: 'bars', item: p[2] || '', more: [], by: '', swap: false, about: '', from: '', to: '', measure: 'overall', program: '', 'public': false, form: +p[1] || forms[0].id };
      if (saved) Object.keys(g).forEach(function (k) { g[k] = saved[k]; });
      g.more = [].concat(g.more || []);
      if (g.type === 'compare' && !g.form) g.form = forms[0].id;
      var info = null, box = h('div'), view = h('div'), share = h('div'), turn = 0;
      function load() { return B.api('GET', '/forms/' + g.form + '/results').then(function (x) { info = x; }); }
      function items() { return info.items.filter(function (i) { return i.options || i.max !== undefined; }); }
      function item() { return info.items.filter(function (i) { return i.id === g.item; })[0]; }
      function kinds() {
        var i = item(), out = [];
        if (i && i.max !== undefined) out = [['score', t('Average score')], ['line', t('Average score over time, as a line')], ['bars', t('How many chose each number')], ['stack', t('Shares side by side')]];
        else if (i) out = i.rows ? [['stack', t('Shares side by side')]] : [['bars', t('Bars')], ['stack', t('Shares side by side')]];
        return out;
      }
      /** The questions that can be in one graph with the first: any scale for averages, the same choices for shares. The server checks it too. */
      function mates() {
        var i = item(), avg = g.type === 'score' || g.type === 'line';
        function like(x) { return [x.max !== undefined, x.kind === 'many'].concat(choices(x).map(function (c) { return c[1].en.toLowerCase(); })).join('|'); }
        return !i || i.rows ? [] : items().filter(function (x) { return x.id !== i.id && !x.rows && (avg ? x.max !== undefined : like(x) === like(i)); });
      }
      function groups() {
        var i = item(), several = g.more.length > 0, out = g.type === 'line' ? [] : [['', t('No groups')]];
        out.push(['year', t('Year')]);
        if (g.type === 'line') return out.concat([['month', t('Month')]]);
        if (i && g.type === 'bars' && several) return [out[0]];
        if (Object.keys(info.subjects).length) out.push(['about', t('What it was about')]);
        if (what() === 'count' || i && !i.rows && g.type !== 'bars') out.push(['month', t('Month')]);
        info.items.forEach(function (x) { if (x.id !== g.item && g.more.indexOf(x.id) < 0 && x.options && !x.rows) out.push([x.id, t('Answers to: {x}', { x: tx(x, 'text').slice(0, 70) })]); });
        return out;
      }
      function sel(label, k, list, then) { return h('label.bcfb-field', h('span', label), h('select.bcu-field', { value: g[k], onchange: function () { g[k] = this.value; (then || fill)(); } }, list.map(function (x) { return h('option', { value: x[0] }, x[1]); }))); }
      function inp(label, k, type) { return h('label.bcfb-field', h('span', label), h(type === 'long' ? 'textarea.bcu-field' : 'input.bcu-field', { type: type === 'long' ? null : type || 'text', rows: type === 'long' ? 2 : null, value: g[k], oninput: function () { g[k] = this.value; wait(); } })); }
      var timer = null;
      function wait() { clearTimeout(timer); timer = setTimeout(show, 400); }
      function what() { return g.type === 'compare' ? 'compare' : g.type === 'count' ? 'count' : 'item'; }
      function fill() {
        if (what() === 'item') {
          if (!item()) g.item = items().length ? items()[0].id : '';
          if (!kinds().some(function (x) { return x[0] === g.type; })) g.type = kinds().length ? kinds()[0][0] : 'count';
          var ok = mates().map(function (x) { return x.id; });
          g.more = g.more.filter(function (x, n, a) { return ok.indexOf(x) >= 0 && a.indexOf(x) === n; });
        } else g.more = [];
        if (g.about && !info.subjects[g.about]) g.about = '';
        if (what() === 'compare') g.by = g.by === 'year' ? 'year' : ''; else if (!groups().some(function (x) { return x[0] === g.by; })) g.by = groups()[0][0];
        var w = what();
        B.put(box, 
          h('label.bcfb-field', h('span', t('What to show')), h('select.bcu-field', { value: w, onchange: function () { g.type = this.value === 'item' ? 'score' : this.value; g.by = ''; fill(); } }, h('option', { value: 'item' }, t('The answers to one or more questions')), h('option', { value: 'count' }, t('How many people answered')), h('option', { value: 'compare' }, t('One theme across all forms')))),
          w === 'compare' ? h('div', sel(t('Theme'), 'measure', Object.keys(B.MEASURES).map(function (k) { return [k, t(B.MEASURES[k])]; })), sel(t('Forms'), 'program', [['', t('All programs')]].concat(Object.keys(B.PROGRAMS).map(function (k) { return [k, t(B.PROGRAMS[k])]; }))), sel(t('Groups'), 'by', [['', t('No groups')], ['year', t('Year')]]), h('p.bcfb-hint', t('Every scale and rating with this theme counts, as a percentage of its best score.')))
            : h('div', h('label.bcfb-field', h('span', t('Form')), h('select.bcu-field', { value: g.form, onchange: function () { g.form = +this.value; g.item = g.by = g.about = ''; g.more = []; load().then(fill).catch(B.oops); } }, forms.map(function (f) { return h('option', { value: f.id }, tx(f, 'title')); }))),
              w === 'item' ? sel(t('Question'), 'item', items().map(function (i) { return [i.id, tx(i, 'text')]; })) : null, w === 'item' ? others() : null, w === 'item' ? sel(t('Kind of graph'), 'type', kinds()) : null, groups().length > 1 ? sel(g.type === 'line' ? t('A point for each') : t('Groups'), 'by', groups()) : null,
              g.by === 'year' ? h('p.bcfb-hint', t('The year is when people answered.')) : null,
              g.type === 'score' && g.more.length && g.by && g.by !== 'month' ? h('label.bcfb-check', h('input', { type: 'checkbox', checked: g.swap, onchange: function () { g.swap = this.checked; show(); } }), h('span', t('A colour for each question'), h('small', t('Otherwise each group has its colour, for example each year.')))) : null,
              Object.keys(info.subjects).length ? sel(t('Only answers about'), 'about', [['', t('Everything')]].concat(Object.keys(info.subjects).map(function (k) { return [k, info.subjects[k][B.cfg.lang]]; }))) : null),
          h('div.bcfb-pair', inp(t('From (optional)'), 'from', 'date'), inp(t('To (optional)'), 'to', 'date')),
          h('div.bcfb-pair', inp(t('Title (English)'), 'title'), inp(t('Title (French)'), 'title_fr'), inp(t('Note under the title (English)'), 'note', 'long'), inp(t('Note under the title (French)'), 'note_fr', 'long')),
          h('p.bcfb-hint', t('Without a title, the graph shows the question itself, or the name of the form when there are several questions.')),
          h('label.bcfb-check', h('input', { type: 'checkbox', checked: g['public'], onchange: function () { g['public'] = this.checked; show(); } }), h('span', t('Public'), h('small', t('Anyone may see this graph, and it can be placed on websites. It never has names or written answers, and small groups are left out.')))),
          h('div.bcfb-row', B.btn(saved ? t('Save') : t('Save the graph'), 'bcu-btn-primary', function () {
            return B.api('POST', '/graphs', Object.assign({ token: saved ? saved.token : '' }, g)).then(function (x) { B.toast(t('Saved')); if (saved) { saved = x; sharing(); } else location.hash = '#/graph/' + x.token; });
          }), saved ? B.btn(t('Delete'), 'bcu-btn-danger', function () { return B.ask(t('Delete this graph? It disappears from every page that shows it.'), t('Delete')).then(function (y) { return y && B.api('DELETE', '/graphs/' + saved.token).then(function () { location.hash = '#/graphs'; }); }); }) : null));
        show();
      }
      /** The other questions in the graph, each with its own list, and one more to add. */
      function others() {
        var can = mates();
        if (!can.length) return null;
        function free(own) { return can.filter(function (x) { return x.id === own || g.more.indexOf(x.id) < 0; }).map(function (x) { return h('option', { value: x.id }, tx(x, 'text')); }); }
        return h('div.bcfb-field', g.more.map(function (id, n) {
          return h('div.bcfb-row.bcfb-more', h('select.bcu-field', { 'aria-label': t('Question {n}', { n: n + 2 }), value: id, onchange: function () { g.more[n] = this.value; fill(); } }, free(id)), h('button.bcu-btn', { type: 'button', 'aria-label': t('Take question {n} out of the graph', { n: n + 2 }), onclick: function () { g.more.splice(n, 1); fill(); } }, '×'));
        }), g.more.length < Math.min(7, can.length) ? h('select.bcu-field', { 'aria-label': t('Add a question to this graph'), value: '', onchange: function () { if (this.value) { g.more.push(this.value); fill(); } } }, h('option', { value: '' }, '+ ' + t('Add a question to this graph')), free('')) : null,
          h('small', g.type === 'score' || g.type === 'line' ? t('Any scale or rating can be added. If the scales differ, the graph shows percentages of the best score.') : t('Questions with the same choices can be added.')));
      }
      function show() {
        var n = ++turn;
        return B.api('POST', '/graphs/try', Object.assign({ as_public: g['public'] }, g)).then(function (d) { if (n === turn && on()) B.put(view, draw(d)); }).catch(function (e) { if (n === turn) B.oops(e); });
      }
      function sharing() {
        if (!saved) return;
        if (!saved['public']) { B.put(share, h('section.bcu-card', h('h2', t('Share')), h('p', t('Tick “Public” and save to show this graph on a website.')))); return; }
        var id = saved.token, frame = saved.page + (saved.page.indexOf('?') < 0 ? '?' : '&') + 'lang=' + B.cfg.lang, js = B.cfg.graph_js;
        B.put(share, h('section.bcu-card', h('h2', t('Share')), h('h3', t('On this website')), h('p.bcfb-hint', t('Paste this in any page or post. It follows the language of the page.')), B.copyBox('[boxing_canada_feedback_graph id="' + id + '"]', t('Shortcode')),
          h('h3', t('On another website')), B.copyBox('<div data-bc-feedback-graph="' + saved.json + '" data-lang="' + B.cfg.lang + '"></div>\n<script async src="' + js + '"></script>', t('Code for another website')),
          h('p.bcfb-hint', t('Does that website not accept scripts? Use a frame:')), B.copyBox('<iframe src="' + frame + '" title="Boxing Canada" style="width:100%;height:420px;border:0"></iframe>', t('Frame')),
          h('h3', t('Link')), B.copyBox(frame, t('Link')),
          h('details.bcfb-set', h('summary', t('For developers')), h('p.bcfb-hint', t('In another WordPress plugin on this website:')), B.copyBox("if ( function_exists( 'bcfb_graph' ) ) {\n\techo bcfb_graph( '" + id + "' );\n}", 'PHP'), h('p.bcfb-hint', t('Only the numbers, as JSON or as a spreadsheet:')), B.copyBox(saved.json, 'JSON'), B.copyBox(saved.json + (saved.json.indexOf('?') < 0 ? '?' : '&') + 'format=csv&lang=' + B.cfg.lang, 'CSV'))));
      }
      return load().then(function () {
        if (!on()) return;
        var title = saved ? tx(saved, 'title') || t('Graph') : t('New graph');
        B.page({ tab: 'graphs', crumbs: [[t('Graphs'), '#/graphs'], [title, '#']], title: title, body: h('div', h('div.bcfb-two', h('section.bcu-card', box), h('div', view)), h('div', { style: 'margin-top:14px' }, share)) });
        fill(); sharing();
      });
    });
  };
})();
