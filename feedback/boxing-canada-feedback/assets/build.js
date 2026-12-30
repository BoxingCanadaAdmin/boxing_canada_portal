/* Boxing Canada Feedback: the list of forms, and making one form. Changes are saved by themselves to the draft; people see
   changed questions after Publish. Settings and texts around the questions work at once. */
(function () {
  'use strict';
  var B = window.BCFB, h = B.h, t = B.t, tx = B.tx;

  B.PROGRAMS = { events: 'Competitions and events', coaching: 'Coaching courses and evaluations', officials: 'Officials courses', learning: 'Online courses', camps: 'Training camps', tours: 'Tours and team trips', portal: 'Member Portal', governance: 'Governance', other: 'Other programs' };
  B.MEASURES = { overall: 'Overall satisfaction', value: 'Value', content: 'Content', communication: 'Communication', people: 'Staff, coaches and instructors', organization: 'Organization', venue: 'Place and facilities', safety: 'Safety and respect', ease: 'Ease of use', support: 'Support from Boxing Canada', recommend: 'Would recommend it' };
  var KINDS = {
    one: ['Multiple choice', 'One answer from a list'], many: ['Checkboxes', 'Several answers from a list'], drop: ['Drop-down', 'One answer from a long list'],
    scale: ['Linear scale', 'A number between two ends, such as 1 to 5'], rating: ['Rating', 'Stars, hearts or thumbs'],
    grid: ['Multiple choice grid', 'Several rows, one answer in each'], gridmany: ['Checkbox grid', 'Several rows, several answers in each'],
    short: ['Short answer', 'A few words, a number or an email'], para: ['Paragraph', 'A longer written answer'],
    date: ['Date', 'A day, with a time if you like'], time: ['Time', 'A time of day or a duration'], file: ['File upload', 'A picture, document or video'],
    note: ['Title and text', 'Words between the questions'], image: ['Picture', ''], video: ['Video', 'From YouTube or Vimeo']
  };
  // [English, French]
  var SETS = {
    'Yes or no': [['Yes', 'Oui'], ['No', 'Non']],
    'Agreement': [['Strongly disagree', 'Tout à fait en désaccord'], ['Disagree', 'En désaccord'], ['Neutral', 'Neutre'], ['Agree', 'D’accord'], ['Strongly agree', 'Tout à fait d’accord']],
    'Satisfaction': [['Very dissatisfied', 'Très insatisfait'], ['Dissatisfied', 'Insatisfait'], ['Neutral', 'Neutre'], ['Satisfied', 'Satisfait'], ['Very satisfied', 'Très satisfait']],
    'Quality': [['Poor', 'Mauvais'], ['Fair', 'Passable'], ['Good', 'Bon'], ['Very good', 'Très bon'], ['Excellent', 'Excellent']],
    'Frequency': [['Never', 'Jamais'], ['Rarely', 'Rarement'], ['Sometimes', 'Parfois'], ['Often', 'Souvent'], ['Always', 'Toujours']],
    'Roles in boxing': [['Athlete', 'Athlète'], ['Coach', 'Entraîneur ou entraîneuse'], ['Official', 'Officiel ou officielle'], ['Spectator', 'Spectateur ou spectatrice'], ['Parent or guardian', 'Parent ou tuteur'], ['Staff or volunteer', 'Personnel ou bénévole']],
    'Age groups': [['10 or under', '10 ans ou moins'], ['11 to 14', '11 à 14 ans'], ['15 to 16', '15 à 16 ans'], ['17 to 18', '17 à 18 ans'], ['19 to 22', '19 à 22 ans'], ['23 to 40', '23 à 40 ans'], ['41 to 60', '41 à 60 ans'], ['61 or over', '61 ans ou plus']],
    'Provinces and territories': [['Alberta', 'Alberta'], ['British Columbia', 'Colombie-Britannique'], ['Manitoba', 'Manitoba'], ['New Brunswick', 'Nouveau-Brunswick'], ['Newfoundland and Labrador', 'Terre-Neuve-et-Labrador'], ['Northwest Territories', 'Territoires du Nord-Ouest'], ['Nova Scotia', 'Nouvelle-Écosse'], ['Nunavut', 'Nunavut'], ['Ontario', 'Ontario'], ['Prince Edward Island', 'Île-du-Prince-Édouard'], ['Quebec', 'Québec'], ['Saskatchewan', 'Saskatchewan'], ['Yukon', 'Yukon']]
  };
  function options(list, blank) { return Object.keys(list).map(function (k) { return h('option', { value: k }, t(Array.isArray(list[k]) ? list[k][0] : list[k])); }); }
  B.kindName = function (k) { return t(KINDS[k][0]); };
  B.pill = function (f) { return f.status === 'published' ? (f.closed ? h('span.bcfb-pill.warn', t('Not open now')) : h('span.bcfb-pill.ok', t('Published'))) : f.status === 'closed' ? h('span.bcfb-pill', t('Closed')) : h('span.bcfb-pill', t('Draft')); };

  /* ------------------------------------------------ all forms */

  B.screens.home = function (p, on) {
    return B.api('GET', '/forms').then(function (list) {
      if (!on()) return;
      var C = B.cfg, groups = Object.keys(B.PROGRAMS).filter(function (g) { return list.some(function (f) { return f.program === g; }); });
      B.page({ tab: 'forms', title: t('Feedback forms'), body: h('div', C.manages ? maker(list) : null, C.manages ? h('p.bcfb-hint', mailNote()) : null,
        list.length ? h('div.bcu-card.bcfb-scroll', h('table.bcfb-table.bcu-stack', h('thead', h('tr', [t('Form'), t('Status'), t('Answers'), t('Last answer'), ''].map(function (x) { return h('th', x); }))),
          groups.map(function (g) {
            return h('tbody', h('tr', h('th', { colspan: 5, scope: 'rowgroup' }, t(B.PROGRAMS[g]))), list.filter(function (f) { return f.program === g; }).map(function (f) {
              var auto = C.triggers.filter(function (x) { return f.auto.indexOf(x.key) >= 0; });
              return h('tr', h('td', h('a', { href: '#/form/' + f.id + (C.manages ? '' : '/results') }, h('b', tx(f, 'title'))), auto.length ? h('small', t('Sent when: {x}', { x: auto.map(function (x) { return tx(x, 'text'); }).join('; ') })) : null), h('td', B.pill(f)), h('td', String(f.answers)), h('td', B.date(f.last)),
                h('td.end', f.answers ? h('a.bcu-btn.bcu-btn-sm', { href: '#/form/' + f.id + '/results' }, t('Results')) : null, C.manages && f.status === 'published' ? h('a.bcu-btn.bcu-btn-sm', { href: '#/form/' + f.id + '/send' }, t('Send')) : null));
            }));
          }))) : h('p.bcfb-hint', t('There are no forms yet.')), C.manages ? earlier() : null) });
    });
  };
  function maker(list) {
    var en = h('input.bcu-field', { type: 'text', maxlength: 190, placeholder: t('Name of the new form'), 'aria-label': t('Name of the new form') }), fr = h('input.bcu-field', { type: 'text', maxlength: 190, placeholder: t('Name in French'), 'aria-label': t('Name in French') });
    var from = h('select.bcu-field', { 'aria-label': t('Start from') }, h('option', { value: '' }, t('An empty form')),
      h('optgroup', { label: t('Ready-made questions') }, B.cfg.templates.map(function (x) { return h('option', { value: 't' + x.key }, tx(x, 'title')); })),
      h('optgroup', { label: t('A copy of') }, list.map(function (f) { return h('option', { value: 'c' + f.id }, tx(f, 'title')); })));
    var go = B.btn(t('Create form'), 'bcu-btn-primary', function () {
      var v = from.value;
      return B.api('POST', '/forms', { title: en.value, title_fr: fr.value, template: v[0] === 't' ? v.slice(1) : '', copy: v[0] === 'c' ? +v.slice(1) : 0 }).then(function (f) { location.hash = '#/form/' + f.id; });
    });
    return h('div.bcu-card.bcfb-new', en, fr, from, go);
  }
  /** Answers collected before, for example with Google Forms, from a file made for it (docs/feedback.md). */
  function earlier() {
    var file = h('input', { type: 'file', accept: '.json,application/json', 'aria-label': t('File with earlier answers') }), said = h('div', { role: 'status' });
    var go = B.btn(t('Bring in the answers'), '', function () {
      if (!file.files[0]) return B.toast(t('Choose the file first.'), true);
      return file.files[0].text().then(function (x) {
        try { return JSON.parse(x); } catch (e) { throw new Error(t('This is not a file with earlier answers.')); }
      }).then(function (d) { return B.api('POST', '/import', d); }).then(function (r) {
        B.put(said, h('div.bcu-note', h('b', t('Done.')), h('ul', r.forms.map(function (f) {
          return h('li', h('a', { href: '#/form/' + f.id + '/results' }, tx(f, 'title')), ': ', [t('{n} added', { n: f.added }), f.before ? t('{n} were there already', { n: f.before }) : '', f.bad ? t('{n} could not be read', { n: f.bad }) : ''].filter(Boolean).join(', '));
        }))));
      });
    });
    return h('details.bcu-card', h('summary', t('Bring in earlier answers')), h('p.bcfb-hint', t('Answers from forms you used before, in a file prepared for this. They are added to the results and graphs of the matching forms. Bringing in the same file again counts nobody twice.')), h('div.bcfb-row', file, go), said);
  }
  function mailNote() {
    var m = B.cfg.mail;
    return m === 'hold' ? t('The Portal holds all its emails right now, so emails with a form are held too. Messages in the Member Portal are delivered.') : m === 'redirect' ? t('The Portal sends all its emails to the test addresses right now, and emails with a form go there too.') : '';
  }

  /* ------------------------------------------------ one form */

  /** The top of every page about one form. */
  B.formPage = function (f, tab, body, side, top) {
    var tabs = B.cfg.manages ? [['', t('Questions')], ['french', t('French version')], ['settings', t('Settings')], ['send', t('Send')], ['results', t('Results')]] : [['results', t('Results')]];
    B.page({ tab: 'forms', crumbs: [[t('Forms'), '#/'], [tx(f, 'title'), '#']], title: tx(f, 'title'), side: side, body: h('div', top, tabs.length > 1 ? h('nav.bcu-seg', { 'data-bcu': 'choice', 'data-bcu-label': 'Show', 'aria-label': t('Parts of the form') }, tabs.map(function (x) { return h('a', { href: '#/form/' + f.id + (x[0] ? '/' + x[0] : ''), 'aria-current': x[0] === tab ? 'page' : null }, x[1]); })) : null, body) });
  };

  B.screens.form = function (p, on) {
    var tab = p[1] || '';
    if (tab === 'results' || !B.cfg.manages) return B.resultsPage(p[0], on);
    if (tab === 'send') return B.api('GET', '/forms/' + p[0] + '/send').then(function (s) { if (on()) sendPage(s, on); });
    return B.api('GET', '/forms/' + p[0]).then(function (c) { if (on()) editor(c, ['french', 'settings'].indexOf(tab) >= 0 ? tab : '', on); });
  };

  function editor(c, tab, on) {
    var map = c.map, set = c.settings, timer = null, saving = null, dirty = false, dead = false, open = null;
    var stateEl = h('span.bcfb-hint', { role: 'status' }), head = h('div.bcfb-row'), notes = h('div'), pane = h('div');
    if (Array.isArray(map.copied)) map.copied = {};   // an empty list and an empty object look the same in PHP
    var french = B.frenchPart({ c: c, map: map, set: set, on: on, pane: pane, changed: changed, setName: secName, kindName: B.kindName });

    /* ---- saving ---- */
    function changed() {
      if (dead) return;
      dirty = true; stateEl.textContent = t('Saving…');
      clearTimeout(timer); timer = setTimeout(function () { save().catch(function () {}); }, 700);
    }
    function save() {
      clearTimeout(timer);
      if (saving) return saving.then(function () { return dirty ? save() : null; });
      if (!dirty || dead) return Promise.resolve();
      dirty = false;
      french.track();
      saving = B.api('POST', '/forms/' + c.id, { rev: c.rev, map: map, settings: set }).then(function (r) {
        saving = null; take(r);
        if (!dirty) stateEl.textContent = t('All changes saved');
        header();
      }, function (e) {
        saving = null; dirty = true; stateEl.textContent = t('Not saved');
        if (e.status === 409 && /another window/.test(e.key || '')) dead = true;
        B.oops(e); throw e;
      });
      return saving;
    }
    function take(r) { ['rev', 'changed', 'problems', 'french', 'version', 'status', 'answers', 'told'].forEach(function (k) { c[k] = r[k]; }); }
    function warn(e) { if (dirty || saving) { e.preventDefault(); e.returnValue = ''; } }
    window.addEventListener('beforeunload', warn);
    B.onLeave(function () { window.removeEventListener('beforeunload', warn); return save().catch(function () {}); });

    /* ---- top of the page ---- */
    function header() {
      var live = c.status === 'published', ready = !c.problems.length && !c.french.length;
      B.put(head, B.pill(c), stateEl, h('span.bcfb-grow'),
        B.btn(t('Preview'), '', function () { var w = window.open('', '_blank'); return save().then(function () { if (w) w.location = c.url + (c.url.indexOf('?') < 0 ? '?' : '&') + 'preview=1'; }, function (e) { if (w) w.close(); throw e; }); }),
        live ? B.btn(t('Close the form'), '', function () { return save().then(function () { return B.api('POST', '/forms/' + c.id + '/publish', { off: true }); }).then(function (r) { take(r); header(); B.toast(t('Closed. Nobody can answer until you publish it again.')); }); }) : '',
        B.btn(live ? (c.changed ? t('Publish changes') : t('Up to date')) : c.status === 'closed' ? t('Open again') : t('Publish'), 'bcu-btn-primary', function () {
          return save().then(function () { return B.api('POST', '/forms/' + c.id + '/publish', {}); }).then(function (r) {
            take(r); map.sections = r.map.sections; map.mt = r.map.mt;   // a question that changed its kind got a new id
            header(); if (!tab) questions();
            B.toast(live ? t('Published. New answers use the changed questions.') : t('Published. Go to Send to share it.'));
          });
        }));
      if (live && !c.changed) head.lastChild.disabled = true;
      B.put(notes, c.problems.length ? h('div.bcu-note.bcu-note-warn', h('b', t('Before you can publish:')), h('ul', c.problems.slice(0, 6).map(function (p) {
        var i = p.item && find(p.item);
        return h('li', i ? h('a', { href: '#/form/' + c.id, onclick: function (e) { if (tab) return; e.preventDefault(); open = p.item; questions(); go('edit-' + p.item); } }, (tx(i, 'text') ? tx(i, 'text').slice(0, 60) + ': ' : '') + t(p.text)) : t(p.text));
      }))) : '', c.french.length && tab !== 'french' ? h('div.bcu-note.bcu-note-warn', t('The French version has to be complete before the form can be published.'), ' ', h('a', { href: '#/form/' + c.id + '/french' }, t('Go to the French version'))) : '',
        !ready || live || c.status === 'closed' ? '' : h('div.bcu-note.bcu-note-ok', t('This form is ready to publish. Look it over with Preview first.')));
    }
    function find(id) { var out = null; map.sections.forEach(function (s) { s.items.forEach(function (i) { if (i.id === id) out = i; }); }); return out; }
    function go(id) { var x = document.getElementById(id); if (x) x.scrollIntoView({ block: 'center' }); }

    /* ---- fields: English with French beside it ---- */
    function field(label, o, k, opt) {
      opt = opt || {};
      var i = h(opt.long ? 'textarea.bcu-field' : 'input.bcu-field', { value: o[k] === undefined ? '' : o[k], rows: opt.long || null, type: opt.long ? null : opt.type || 'text', min: opt.min, max: opt.max, placeholder: opt.ph, lang: /_fr$/.test(k) ? 'fr-CA' : null, 'aria-label': opt.bare ? label : null, oninput: function () {
        o[k] = opt.type === 'number' ? parseInt(this.value, 10) || 0 : this.value; changed(); if (opt.then) opt.then();
      } });
      if (opt.key && /_fr$/.test(k)) { var mark = function () { i.classList.toggle('is-missing', french.isCopy(opt.key, i.value)); }; i.addEventListener('input', mark); mark(); }
      return opt.bare ? i : h('label.bcfb-field', h('span', label), i, opt.hint ? h('small', opt.hint) : null);
    }
    function pair(label, o, k, key, opt) {
      opt = Object.assign({ key: key }, opt);
      var a = field(label + ' (' + t('English') + ')', o, k, opt), b = field(label + ' (' + t('French') + ')', o, k + '_fr', Object.assign({}, opt, { hint: '' }));
      return h('div.bcfb-pair.has-copy', a, french.copyOne(key, function () { return o[k] || ''; }, b.querySelector('.bcu-field')), b);
    }
    function check(label, o, k, hint, then) {
      return h('label.bcfb-check', h('input', { type: 'checkbox', checked: !!o[k], onchange: function () { o[k] = this.checked; changed(); if (then) then(); } }), h('span', label, hint ? h('small', hint) : null));
    }
    function pick(label, o, k, list, then) {
      return h('label.bcfb-field', h('span', label), h('select.bcu-field', { value: o[k] || '', onchange: function () { o[k] = this.value; changed(); if (then) then(); } }, list));
    }
    function secName(s) { return tx(s, 'title') || t('Section {n}', { n: map.sections.indexOf(s) + 1 }); }
    function move(list, n, by) { var x = list.splice(n, 1)[0]; list.splice(n + by, 0, x); changed(); }
    function arrows(list, n, then) {
      return [h('button.bcu-btn.bcu-btn-sm', { type: 'button', disabled: !n, 'aria-label': t('Move up'), title: t('Move up'), onclick: function () { move(list, n, -1); then(-1); } }, '↑'), h('button.bcu-btn.bcu-btn-sm', { type: 'button', disabled: n === list.length - 1, 'aria-label': t('Move down'), title: t('Move down'), onclick: function () { move(list, n, 1); then(1); } }, '↓')];
    }
    /** Where a section or an answer can lead: only forward. */
    function targets(n, none) {
      return [h('option', { value: '' }, none)].concat(map.sections.slice(n + 1).map(function (s) { return h('option', { value: s.id }, t('Go to: {x}', { x: secName(s) })); }), h('option', { value: 'submit' }, t('End the form')));
    }
    /** Paths that no longer lead forward go back to "the next section". */
    function tidy() {
      map.sections.forEach(function (s, n) {
        function ok(to) { return to === 'submit' || map.sections.some(function (x, k) { return x.id === to && k > n; }) ? to : ''; }
        s.next = ok(s.next);
        s.items.forEach(function (i) { if (i.kind === 'one' || i.kind === 'drop') i.options.forEach(function (o) { o.to = ok(o.to); }); });
      });
    }

    /* ---- the questions ---- */
    function blank(kind) {
      var i = { id: B.id(), kind: kind, text: '', text_fr: '', help: '', help_fr: '' };
      if (kind === 'image') i.file = ''; else if (kind === 'video') { i.url = ''; i.url_fr = ''; } else if (kind !== 'note') { i.required = false; i.measure = ''; }
      return shape(i);
    }
    /** Gives an item everything its kind needs, keeping what it has. */
    function shape(i) {
      var k = i.kind;
      function d(key, v) { if (i[key] === undefined || i[key] === null) i[key] = v; }
      if (k === 'short' || k === 'para') d('check', { type: '', a: '', b: '', msg: '', msg_fr: '' }); else delete i.check;
      if (['one', 'many', 'drop', 'grid', 'gridmany'].indexOf(k) >= 0) { d('options', [label(), label()]); i.options.forEach(function (o) { if (o.to === undefined) o.to = ''; }); } else delete i.options;
      if (k === 'grid' || k === 'gridmany') { d('rows', [label(), label()]); d('one_each', false); } else delete i.rows;
      if (k === 'one' || k === 'many') d('other', false);
      if (k === 'many') { d('pick_min', 0); d('pick_max', 0); }
      if (k === 'scale') { d('min', 1); d('max', 5); ['low', 'low_fr', 'high', 'high_fr'].forEach(function (x) { d(x, ''); }); }
      else if (k === 'rating') { i.min = 1; d('max', 5); i.max = Math.max(3, i.max); d('icon', 'star'); }
      else { delete i.min; delete i.max; }
      if (k === 'date') { d('with_time', false); d('with_year', true); }
      if (k === 'time') d('duration', false);
      if (k === 'file') { d('max_files', 1); d('types', ['picture', 'document']); }
      return i;
    }
    function label(en, fr) { return { id: B.id(), text: en || '', text_fr: fr || '', to: '' }; }
    /** A copy with ids of its own; its French stays marked as before. */
    function copyItem(i) {
      var x = JSON.parse(JSON.stringify(i)), was = i.id;
      x.id = B.id();
      map.mt.slice().forEach(function (k) { if (k.indexOf(was + '|') === 0) map.mt.push(x.id + k.slice(was.length)); });
      Object.keys(map.copied).forEach(function (k) { if (k.indexOf(was + '|') === 0) map.copied[x.id + k.slice(was.length)] = map.copied[k]; });
      return x;
    }

    function kindsBox(s, done) {
      return h('div.bcu-card', h('div.bcfb-kinds', Object.keys(KINDS).map(function (k) {
        return h('button', { type: 'button', onclick: function () { var i = blank(k); s.items.push(i); open = i.id; changed(); questions(); go('edit-' + i.id); var f = document.querySelector('[id="edit-' + i.id + '"] textarea'); if (f) f.focus({ preventScroll: true }); } }, B.kindName(k), KINDS[k][1] ? h('small', t(KINDS[k][1])) : null);
      })), h('div.bcfb-row', h('button.bcu-btn.bcu-btn-sm', { type: 'button', onclick: done }, t('Cancel'))));
    }

    function questions() {
      tidy();
      var many = map.sections.length > 1;
      B.put(pane, h('div.bcu-card', h('h2', t('Start of the form')), pair(t('Name of the form'), set, 'title', 'f|title'), pair(t('Introduction'), set, 'about', 'f|about', { long: 4 })),
        h('div', map.sections.map(function (s, n) {
          var add = h('div.bcfb-addbar');
          function bar() { B.put(add, h('button.bcu-btn', { type: 'button', onclick: function () { B.put(add, kindsBox(s, bar)); } }, t('Add a question')), h('button.bcu-btn', { type: 'button', onclick: function () { var x = { id: B.id(), title: '', title_fr: '', about: '', about_fr: '', next: '', items: [] }; map.sections.splice(n + 1, 0, x); changed(); questions(); go('sec-' + x.id); } }, t('Add a section'))); }
          bar();
          return h('section.bcfb-section', { id: 'sec-' + s.id }, h('div.bcu-card', h('div.bcfb-tagline', h('span', t('Section {a} of {b}', { a: n + 1, b: map.sections.length })), many ? h('span', arrows(map.sections, n, function () { questions(); go('sec-' + s.id); }), ' ', B.btn(t('Delete section'), 'bcu-btn-sm.bcu-btn-quiet', function () {
            return (s.items.length ? B.ask(t('Delete this section with all its questions?'), t('Delete')) : Promise.resolve(true)).then(function (y) { if (!y) return; map.sections.splice(n, 1); changed(); questions(); });
          })) : null), pair(t('Name of the section'), s, 'title', s.id + '|title'), pair(t('Text under the name'), s, 'about', s.id + '|about', { long: 2 }),
          many && n < map.sections.length - 1 ? pick(t('After this section'), s, 'next', targets(n, t('Continue to the next section'))) : null),
          s.items.map(function (i, k) { return card(s, n, i, k); }), add);
        })), h('div.bcu-card', h('h2', t('End of the form')), pair(t('Thank-you message'), set, 'thanks', 'f|thanks', { long: 2 })));
    }

    function card(s, n, i, k) {
      var on = open === i.id;
      var el = h('div.bcu-card.bcfb-qcard' + (on ? '.is-open' : ''), { id: 'edit-' + i.id }), top = h('button.bcfb-qline', { type: 'button', 'aria-expanded': on ? 'true' : 'false', onclick: function () { open = on ? null : i.id; questions(); if (!on) go('edit-' + i.id); } }, h('span', h('b', tx(i, 'text') || (i.kind === 'image' ? t('Picture') : i.kind === 'video' ? t('Video') : t('(no question yet)'))), summary(i)), h('span.bcfb-pill', B.kindName(i.kind)), i.required ? h('span.bcfb-pill.go', t('Required')) : null);
      if (!on) { el.append(top); return el; }
      el.append(top, edit(s, n, i, k));
      return el;
    }
    function summary(i) {
      var list = (i.options || []).map(function (o) { return tx(o, 'text'); }).filter(Boolean);
      var x = i.rows ? i.rows.length + ' × ' + i.options.length : list.length ? list.slice(0, 5).join(' · ') + (list.length > 5 ? ' …' : '') : i.kind === 'scale' ? i.min + (tx(i, 'low') ? ' (' + tx(i, 'low') + ')' : '') + ' – ' + i.max + (tx(i, 'high') ? ' (' + tx(i, 'high') + ')' : '') : '';
      return x ? h('small', x) : null;
    }

    function edit(s, n, i, k) {
      var box = h('div'), silent = ['note', 'image', 'video'].indexOf(i.kind) >= 0, scored = i.kind === 'scale' || i.kind === 'rating';
      function again() { changed(); questions(); }
      function nums(a, b) { var out = []; for (; a <= b; a++) out.push(h('option', { value: a }, String(a))); return out; }
      function number(label, key, a, b, then) { return h('label.bcfb-field', h('span', label), h('select.bcu-field', { value: i[key], onchange: function () { i[key] = +this.value; changed(); if (then) then(); } }, nums(a, b))); }
      if (!silent) box.append(h('div.bcfb-row', h('label.bcfb-field', h('span', t('Kind of question')), h('select.bcu-field', { value: i.kind, onchange: function () { i.kind = this.value; shape(i); again(); } }, Object.keys(KINDS).filter(function (x) { return ['note', 'image', 'video'].indexOf(x) < 0; }).map(function (x) { return h('option', { value: x }, B.kindName(x)); }))), french.copyButton(i, questions)));
      box.append(pair(i.kind === 'note' ? t('Heading') : i.kind === 'image' ? t('Words under it') : i.kind === 'video' ? t('Title') : t('Question'), i, 'text', i.id + '|text', { long: 2 }));
      if (i.kind !== 'image' && i.kind !== 'video') box.append(pair(i.kind === 'note' ? t('Text') : t('Explanation (optional)'), i, 'help', i.id + '|help', { long: i.kind === 'note' ? 4 : 1 }));
      if (i.kind === 'image') box.append(picture(i));
      if (i.kind === 'video') box.append(h('div.bcfb-pair', field(t('YouTube or Vimeo link'), i, 'url', { type: 'url' }), field(t('Another video for French (optional)'), i, 'url_fr', { type: 'url' })));
      if (i.rows) box.append(labels(i, 'rows', 'r', t('Rows'), t('Row {n}'), t('Add a row'), n));
      if (i.options) box.append(labels(i, 'options', 'o', i.rows ? t('Columns') : t('Answers'), i.rows ? t('Column {n}') : t('Answer {n}'), i.rows ? t('Add a column') : t('Add an answer'), n));
      if (i.rows) box.append(check(t('Each column only once'), i, 'one_each', t('For ranking: people can’t choose the same column in two rows.')));
      if (i.kind === 'one' || i.kind === 'many') box.append(check(t('Add “Other”, where people write their own answer'), i, 'other'));
      if (i.options && !i.rows) box.append(check(t('Show the answers in a different order to each person'), i, 'shuffle'));
      if (i.kind === 'many') box.append(h('div.bcfb-row', number(t('At least (0: no minimum)'), 'pick_min', 0, i.options.length + 1), number(t('At most (0: no maximum)'), 'pick_max', 0, i.options.length + 1)));
      if (i.kind === 'scale') box.append(h('div.bcfb-row', number(t('From'), 'min', 0, 1), number(t('To'), 'max', 2, 10)), pair(t('Words at the low end'), i, 'low', i.id + '|low'), pair(t('Words at the high end'), i, 'high', i.id + '|high'));
      if (i.kind === 'rating') box.append(h('div.bcfb-row', number(t('How many'), 'max', 3, 10), pick(t('Symbol'), i, 'icon', [['star', '★ ' + t('Stars')], ['heart', '♥ ' + t('Hearts')], ['thumb', '👍 ' + t('Thumbs')]].map(function (x) { return h('option', { value: x[0] }, x[1]); }))));
      if (scored) box.append(h('div', pick(t('What it measures'), i, 'measure', [h('option', { value: '' }, t('Nothing in particular'))].concat(options(B.MEASURES)))), h('p.bcfb-hint', t('Questions in different forms that measure the same thing can be compared in one graph.')));
      if (i.kind === 'date') box.append(check(t('Ask for the year too'), i, 'with_year'), check(t('Ask for a time too'), i, 'with_time'));
      if (i.kind === 'time') box.append(check(t('A duration (hours, minutes, seconds) instead of a time of day'), i, 'duration'));
      if (i.kind === 'file') box.append(h('div', number(t('Files per person, at most'), 'max_files', 1, 10)), h('fieldset.bcfb-row', { style: 'border:0;padding:0' }, h('legend.bcfb-ohead', t('Kinds of files')), [['picture', t('Pictures')], ['document', t('Documents')], ['video', t('Videos')]].map(function (x) {
        return h('label.bcfb-inline', h('input', { type: 'checkbox', checked: i.types.indexOf(x[0]) >= 0, onchange: function () { i.types = i.types.filter(function (y) { return y !== x[0]; }); if (this.checked) i.types.push(x[0]); changed(); } }), x[1]);
      })));
      if (i.check) box.append(checks(i));
      if (!silent) box.append(check(t('Required'), i, 'required', t('People can’t go on without answering.')));
      if (c.version && !silent) box.append(h('p.bcfb-hint', t('Once people have answered, changing the kind or the scale starts a new question. The earlier answers stay in the results.')));
      box.append(h('div.bcfb-row.bcfb-tools', arrows(s.items, k, function () { questions(); go('edit-' + i.id); }),
        map.sections.length > 1 ? h('select.bcu-field', { 'aria-label': t('Move to another section'), value: s.id, onchange: function () { var to = this.value; s.items.splice(k, 1); map.sections.filter(function (x) { return x.id === to; })[0].items.push(i); again(); go('edit-' + i.id); } }, map.sections.map(function (x) { return h('option', { value: x.id }, x === s ? t('In: {x}', { x: secName(x) }) : t('Move to: {x}', { x: secName(x) })); })) : null, h('span.bcfb-grow'),
        h('button.bcu-btn.bcu-btn-sm', { type: 'button', onclick: function () { var x = copyItem(i); s.items.splice(k + 1, 0, x); open = x.id; again(); go('edit-' + x.id); } }, t('Duplicate')),
        h('button.bcu-btn.bcu-btn-sm.bcu-btn-danger', { type: 'button', onclick: function () { B.ask(t('Delete this question?'), t('Delete')).then(function (y) { if (!y) return; s.items.splice(k, 1); open = null; again(); }); } }, t('Delete')),
        h('button.bcu-btn.bcu-btn-sm.bcu-btn-primary', { type: 'button', onclick: function () { open = null; questions(); go('edit-' + i.id); } }, t('Done'))));
      return box;
    }

    /** The answers, rows or columns of a question: English, French, and where an answer leads. */
    function labels(i, key, short, title, each, addText, n) {
      var box = h('div.bcfb-olist'), branch = key === 'options' && (i.kind === 'one' || i.kind === 'drop') && n < map.sections.length - 1, paths = branch && i.options.some(function (o) { return o.to; });
      function fill(focus) {
        var list = i[key];
        B.put(box, h('div.bcfb-row.between', h('span.bcfb-ohead', title), h('select.bcu-field', { 'aria-label': t('Use a ready-made list'), value: '', onchange: function () {
          var got = SETS[this.value]; if (!got) return;
          var empty = list.every(function (o) { return !o.text && !o.text_fr; });
          i[key] = (empty ? [] : list).concat(got.map(function (x) { return label(x[0], x[1]); }));
          changed(); fill();
        } }, h('option', { value: '' }, t('Use a ready-made list…')), Object.keys(SETS).map(function (x) { return h('option', { value: x }, t(x)); }))), list.map(function (o, m) {
          var k = i.id + '|' + short + '|' + o.id, ph = each.replace('{n}', m + 1), fr = field(ph + ' (' + t('French') + ')', o, 'text_fr', { bare: true, key: k, ph: t('French') }), en = field(ph + ' (' + t('English') + ')', o, 'text', { bare: true, ph: ph });
          en.onkeydown = function (e) { if (e.key === 'Enter') { e.preventDefault(); list.splice(m + 1, 0, label()); changed(); fill(m + 1); } };
          en.onpaste = function (e) {   // a list copied from a document: one answer per line
            var rows = (e.clipboardData.getData('text') || '').split(/\r?\n/).map(function (x) { return x.trim(); }).filter(Boolean);
            if (rows.length < 2) return;
            e.preventDefault();
            o.text = o.text || rows.shift();
            list.splice.apply(list, [m + 1, 0].concat(rows.map(function (x) { return label(x); }))); changed(); fill();
          };
          return h('div.bcfb-o', en, french.copyOne(k, function () { return o.text; }, fr), fr, h('span', arrows(list, m, function () { fill(); }), ' ', h('button.bcu-btn.bcu-btn-sm.bcu-btn-quiet', { type: 'button', 'aria-label': t('Remove'), title: t('Remove'), disabled: list.length < 2 && !i.other, onclick: function () { list.splice(m, 1); changed(); fill(); } }, '✕')),
            paths ? h('div.bcfb-goto', h('select.bcu-field', { 'aria-label': t('After this answer'), value: o.to || '', onchange: function () { o.to = this.value; changed(); } }, targets(n, t('Then follow the section')))) : null);
        }), h('div.bcfb-row', h('button.bcu-btn.bcu-btn-sm', { type: 'button', onclick: function () { list.push(label()); changed(); fill(list.length - 1); } }, addText),
          branch && !paths ? h('button.bcu-btn.bcu-btn-sm.bcu-btn-quiet', { type: 'button', onclick: function () { paths = true; fill(); } }, t('Send people to a section based on their answer')) : null));
        if (focus !== undefined) box.querySelectorAll('.bcfb-o')[focus].querySelector('input').focus();
      }
      fill();
      return box;
    }

    /** A rule for a written answer. */
    function checks(i) {
      var box = h('div'), k = i.check;
      function fill() {
        var num = k.type === 'number' || k.type === 'whole', len = k.type === 'length', word = k.type === 'contains' || k.type === 'lacks';
        B.put(box, pick(t('The answer has to be'), k, 'type', [['', t('Anything')]].concat(i.kind === 'short' ? [['number', t('A number')], ['whole', t('A whole number')], ['email', t('An email address')], ['url', t('A web address')]] : [], [['length', t('Between two lengths')], ['contains', t('Text that contains…')], ['lacks', t('Text that does not contain…')], ['pattern', t('Text that matches a pattern (regular expression)')]]).map(function (x) { return h('option', { value: x[0] }, x[1]); }), fill),
          num || len ? h('div.bcfb-row', field(len ? t('At least this many characters') : t('Lowest (optional)'), k, 'a', {}), field(len ? t('At most this many characters') : t('Highest (optional)'), k, 'b', {})) : '', word ? field(t('This text'), k, 'a') : '', k.type === 'pattern' ? field(t('Pattern'), k, 'a', { hint: t('For example [A-Z]{2}[0-9]+') }) : '',
          k.type ? pair(t('Message when the answer doesn’t fit (optional)'), k, 'msg', i.id + '|msg') : '');
      }
      fill();
      return box;
    }

    function picture(i) {
      var file = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp,image/gif', hidden: true, onchange: function () {
        var f = this.files[0]; if (!f) return;
        var fd = new FormData(); fd.append('file', f);
        add.disabled = true;
        B.api('POST', '/pictures', fd).then(function (r) { i.file = r.file; changed(); questions(); }).catch(function (e) { add.disabled = false; B.oops(e); });
      } });
      var add = h('button.bcu-btn', { type: 'button', onclick: function () { file.click(); } }, i.file ? t('Replace the picture') : t('Add a picture'));
      return h('div', i.file ? h('img.bcfb-pic', { src: B.cfg.page + (B.cfg.page.indexOf('?') < 0 ? '?' : '&') + 'pic=' + i.file, alt: '' }) : null, h('div.bcfb-row', add, file), h('p.bcfb-hint', t('Describe the picture in “Words under it”: people who can’t see it hear those words.')));
    }

    /* ---- settings ---- */
    function settings() {
      var C = B.cfg, locked = c.told;
      function radio(k, v, label, hint, off) { return h('label.bcfb-check', h('input', { type: 'radio', name: 's-' + k, checked: set[k] === v, disabled: off, onchange: function () { set[k] = v; changed(); settings(); } }), h('span', label, hint ? h('small', hint) : null)); }
      B.put(pane, 
        h('section.bcu-card', h('h2', t('Who can answer')), radio('who', 'anyone', t('Anyone with the link'), t('For events and the website. Nobody has to sign in.')), radio('who', 'signed', t('People who are signed in'), t('Everyone with a Member Portal account.')), radio('who', 'invited', t('Only people who were invited'), t('Each person gets a link of their own.')),
          check(t('One answer per person'), set, 'once', t('For people who are signed in or have their own link. Other people are only asked not to answer twice on the same device.')),
          h('div.bcfb-row', field(t('Open from (optional)'), set, 'from', { type: 'date' }), field(t('Open until (optional)'), set, 'until', { type: 'date' }))),
        h('section.bcu-card', h('h2', t('Names')), radio('anonymous', true, t('Anonymous'), t('No name, email or time is kept with the answers, only the day. You still see how many of the invited people answered.'), locked), radio('anonymous', false, t('With names'), t('People see before they start that their answers are sent with their name.'), locked), locked ? h('p.bcfb-hint', t('People already answered, so this can’t change any more. Make a copy of the form for that.')) : null),
        h('section.bcu-card', h('h2', t('Send it automatically')), h('p', t('Choose when people are asked for feedback. It works once the form is published.')), C.triggers.map(function (x) {
          return h('label.bcfb-check', h('input', { type: 'checkbox', checked: set.auto.indexOf(x.key) >= 0, disabled: !x.here && set.auto.indexOf(x.key) < 0, onchange: function () { set.auto = set.auto.filter(function (y) { return y !== x.key; }); if (this.checked) set.auto.push(x.key); changed(); } }), h('span', tx(x, 'text'), x.here ? null : h('small', t('Needs a newer version of the other Boxing Canada plugin.'))));
        }), field(t('Days to wait before sending'), set, 'wait', { type: 'number', min: 0, max: 365, hint: t('0: at once. An evaluation’s congratulations email then has the link in it.') })),
        h('section.bcu-card', h('h2', t('How people are asked')), check(t('A message in the Member Portal'), set, 'by_portal', t('It rings the bell, and “Feedback” appears in their menu until they answer.')), check(t('An email'), set, 'by_email', mailNote()),
          h('p.bcfb-hint', t('Leave the email fields empty to use the standard text. You can use {name}, {form}, {about} and {link}.', { name: '{name}', form: '{form}', about: '{about}', link: '{link}' })), pair(t('Email subject'), set, 'mail_subject', 'f|mail_subject'), pair(t('Email text'), set, 'mail_body', 'f|mail_body', { long: 6 })),
        h('section.bcu-card', h('h2', t('Results')), pick(t('Program'), set, 'program', options(B.PROGRAMS)), field(t('Public graphs need at least this many answers'), set, 'min_public', { type: 'number', min: 3, max: 100, hint: t('With fewer, or for a small group, a public graph shows nothing, so nobody can tell who answered what.') }),
          h('label.bcfb-field', h('span', t('People who may see the results (email addresses, one per line)')), h('textarea.bcu-field', { rows: 3, value: set.viewers.join('\n'), oninput: function () { set.viewers = this.value.split(/[\s,;]+/).filter(Boolean); changed(); } }), h('small', t('For example the event organizer or a committee chair. They sign in with that address.')))),
        c.answers ? '' : h('section.bcu-card', h('h2', t('Delete')), B.btn(t('Delete this form'), 'bcu-btn-danger', function () { return B.ask(t('Delete this form? This can’t be undone.'), t('Delete')).then(function (y) { if (y) return save().then(function () { return B.api('DELETE', '/forms/' + c.id); }).then(function () { dead = true; dirty = false; location.hash = '#/'; }); }); })));
    }

    header();
    B.formPage(c, tab, pane, null, h('div', h('div.bcfb-head', head), notes));
    if (tab === 'french') french.show(); else if (tab === 'settings') settings(); else questions();
  }

  /* ------------------------------------------------ sending */

  B.copyBox = function (text, label) {
    return h('div', h('code.bcfb-code', { tabindex: 0, 'aria-label': label }, text), h('div.bcfb-row', B.btn(t('Copy'), 'bcu-btn-sm', function () { return navigator.clipboard.writeText(text).then(function () { B.toast(t('Copied')); }); })));
  };

  function sendPage(s, on) {
    var f = s.form, about = '', linkBox = h('div'), peopleBox = h('div');
    function lang(u, l) { return u + (u.indexOf('?') < 0 ? '?' : '&') + 'lang=' + l; }
    function sub() { return s.subjects.filter(function (x) { return x.key === about; })[0]; }
    function chooser() {
      return s.subjects.length ? h('label.bcfb-field', h('span', t('About')), h('select.bcu-field', { value: about, onchange: function () { about = this.value; links(); people(); } }, h('option', { value: '' }, t('Nothing in particular')), s.subjects.map(function (x) { return h('option', { value: x.key }, tx(x, 'label')); }))) : null;
    }
    function links() {
      var u = sub() ? sub().url : f.url, qr = h('div.bcfb-qr');
      var code = window.qrcode(0, 'M'); code.addData(u); code.make();
      qr.innerHTML = code.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
      qr.firstChild.setAttribute('role', 'img'); qr.firstChild.setAttribute('aria-label', t('QR code of the link'));
      B.put(linkBox, h('h2', t('Link')), h('p', s.who === 'invited' ? t('This form is only for people you invite below. The link alone doesn’t let anyone in.') : t('Put this link in an email, on a poster or on the website. People can switch between English and French on the page.')), chooser(),
        B.copyBox(u, t('Link')), h('p.bcfb-hint', t('Straight to one language:'), ' ', h('a', { href: lang(u, 'en'), target: '_blank' }, 'English'), ' · ', h('a', { href: lang(u, 'fr'), target: '_blank' }, 'Français')),
        h('div.bcfb-row', qr, B.btn(t('Download the QR code'), '', function () {
          var n = code.getModuleCount(), cell = Math.ceil(1000 / (n + 8)), cv = h('canvas', { width: cell * (n + 8), height: cell * (n + 8) }), g = cv.getContext('2d');
          g.fillStyle = '#fff'; g.fillRect(0, 0, cv.width, cv.height); g.fillStyle = '#000';
          for (var r = 0; r < n; r++) for (var q = 0; q < n; q++) if (code.isDark(r, q)) g.fillRect((q + 4) * cell, (r + 4) * cell, cell, cell);
          var a = h('a', { href: cv.toDataURL('image/png'), download: f.slug + (about ? '-' + about : '') + '-qr.png' }); document.body.appendChild(a); a.click(); a.remove();
        })), h('details.bcfb-set', h('summary', t('Put the form in a page of this website')), h('p.bcfb-hint', t('Paste this in a page or post:')), B.copyBox('[boxing_canada_feedback form="' + f.slug + '"' + (about ? ' about="' + about + '"' : '') + ']', t('Shortcode'))));
    }
    var en = h('input.bcu-field', { type: 'text', maxlength: 250, placeholder: t('For example: 2026 Canadian Championships'), 'aria-label': t('Name (English)') }), fr = h('input.bcu-field', { type: 'text', maxlength: 250, placeholder: t('Name in French'), 'aria-label': t('Name in French') });
    var subjects = h('section.bcu-card', h('h2', t('One form for several events or courses')), h('p', t('Add what the form is about, such as each camp or each competition. Every one gets its own link, and its results can be shown apart or side by side.')), s.subjects.length ? h('ul', s.subjects.map(function (x) { return h('li', tx(x, 'label')); })) : null,
      h('div.bcfb-row', en, fr, B.btn(t('Add'), '', function () { return B.api('POST', '/forms/' + f.id + '/subjects', { label: en.value, label_fr: fr.value }).then(function (r) { if (on()) sendPage(r, on); }); })));
    function people() {
      var box = h('textarea.bcu-field.bcfb-people', { 'aria-label': t('Email addresses or participant numbers'), placeholder: t('Email addresses or participant numbers, one per line') }), state = h('p.bcfb-hint', { role: 'status' });
      B.put(peopleBox, h('h2', t('Ask people')), h('p', t('Each person gets their own link, by portal message, email or both, as chosen in Settings.')), mailNote() ? h('div.bcu-note.bcu-note-info', mailNote()) : '', s.subjects.length ? h('p.bcfb-hint', t('About'), ': ', sub() ? tx(sub(), 'label') : t('Nothing in particular')) : '', box,
        h('div.bcfb-row', B.btn(t('Send'), 'bcu-btn-primary', function () {
          var list = box.value.split(/[\n,;]+/).map(function (x) { return x.trim(); }).filter(Boolean), sum = { sent: 0, before: 0, bad: [] };
          list = list.filter(function (x, n) { return list.indexOf(x) === n; });
          if (!list.length) return Promise.reject(new Error(t('Write at least one email address or participant number.')));
          return B.ask(t('Ask {n} people for their feedback?', { n: list.length }), t('Send')).then(function (y) {
            if (!y) return;
            var at = 0;
            return (function next() {
              if (at >= list.length) return;
              state.textContent = t('Sending: {a} of {b}', { a: at, b: list.length });
              return B.api('POST', '/forms/' + f.id + '/invites', { about: about, people: list.slice(at, at + 25) }).then(function (r) { at += 25; sum.sent += r.sent; sum.before += r.before; sum.bad = sum.bad.concat(r.bad); return next(); });
            })().then(function () { return B.api('GET', '/forms/' + f.id + '/send'); }).then(function (r) {
              s = r; box.value = sum.bad.join('\n'); who();
              state.textContent = t('Sent: {a}. Asked before: {b}.', { a: sum.sent, b: sum.before }) + (sum.bad.length ? ' ' + t('Not found or not reachable: {n}. They are still in the box.', { n: sum.bad.length }) : '');
            });
          });
        }), state));
    }
    var whoBox = h('section.bcu-card');
    function who() {
      whoBox.hidden = !s.n;
      B.put(whoBox, h('h2', t('People who were asked')), h('div.bcfb-row.between', h('p', t('{a} of {b} have answered.', { a: s.done, b: s.n })), s.done < s.n ? B.btn(t('Remind those who haven’t'), '', function () {
        return B.ask(t('Remind everyone who was asked at least three days ago and hasn’t answered?'), t('Send reminders')).then(function (y) {
          var n = 0;
          return y && (function next() { return B.api('POST', '/forms/' + f.id + '/remind').then(function (r) { n += r.sent; return r.more ? next() : null; }); })().then(function () { B.toast(t('Reminders sent: {n}', { n: n })); });
        });
      }) : null), h('div.bcfb-scroll', h('table.bcfb-table.bcu-stack', h('thead', h('tr', [t('Name'), t('About'), t('Asked'), t('Answered')].map(function (x) { return h('th', x); }))), h('tbody', s.invites.map(function (i) {
        var a = s.subjects.filter(function (x) { return x.key === i.about; })[0];
        return h('tr', h('td', i.name || i.email, i.name && i.email ? h('small', i.email) : null), h('td', a ? tx(a, 'label') : ''), h('td', i.state === 'waiting' ? h('span.bcfb-hint', t('On {x}', { x: B.date(i.due) })) : B.date(i.sent), i.reminded ? h('small', t('Reminded {x}', { x: B.date(i.reminded) })) : null), h('td', i.done ? h('span.bcfb-pill.ok', t('Yes')) : ''));
      })))));
    }
    links(); people(); who();
    B.formPage(f, 'send', s.open ? h('div', h('section.bcu-card', linkBox), h('section.bcu-card', peopleBox), whoBox, subjects) : h('div', h('div.bcu-note.bcu-note-warn', t('Publish the form first. Then you can send it.'), ' ', h('a', { href: '#/form/' + f.id }, t('Go to the questions'))), subjects, whoBox));
  }
})();
