/* Boxing Canada Hall of Fame, the public pages: filters of the list, larger photos, the suggestion form, and the height inside other websites. */
(function () {
  'use strict';
  function each(sel, fn, root) { [].forEach.call((root || document).querySelectorAll(sel), fn); }
  function make(tag, attrs, text) {
    var e = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { e.setAttribute(k, attrs[k]); });
    if (text) e.textContent = text;
    return e;
  }

  /* ---- the list ---- */
  each('.bchof-find:not([data-champions]):not([data-awards])', function (form) {
    var box = form.closest('.bchof'), f = form.elements;
    var years = [].slice.call(box.querySelectorAll('.bchof-year')), items = [].slice.call(box.querySelectorAll('.bchof-grid > li'));
    var none = box.querySelector('.bchof-none'), count = box.querySelector('.bchof-count'), parent = years.length ? years[0].parentNode : null;
    var flat = make('section', { 'class': 'bchof-year' }), all = make('ul', { 'class': 'bchof-grid' }), home = items.map(function (li) { return li.parentNode; });
    var key = 'bchof:' + location.pathname;
    flat.appendChild(all);
    var plain = function (s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[’'"“”]/g, '').trim(); };
    function val(k) { return f[k] ? f[k].value : ''; }
    function run() {
      var words = plain(val('q')).split(/\s+/), n = 0, byName = val('order') === 'name';
      items.forEach(function (li) {
        var ok = words.every(function (w) { return plain(li.dataset.name).indexOf(w) >= 0; }) && (!val('cat') || (' ' + li.dataset.cat + ' ').indexOf(' ' + val('cat') + ' ') >= 0) && (!val('year') || li.dataset.year === val('year'));
        li.hidden = !ok;
        if (ok) n++;
      });
      if (byName) items.slice().sort(function (a, b) { return a.dataset.name < b.dataset.name ? -1 : 1; }).forEach(function (li) { all.appendChild(li); });
      else items.forEach(function (li, i) { home[i].appendChild(li); });
      if (parent) { if (byName) parent.insertBefore(flat, none); else flat.remove(); }
      years.forEach(function (y) { y.hidden = byName || !y.querySelector('li:not([hidden])'); });
      box.classList.toggle('by-name', byName);
      none.hidden = n > 0;
      count.textContent = n === 1 ? count.dataset.one : count.dataset.many.replace('{n}', n);
      try { sessionStorage.setItem(key, JSON.stringify(['q', 'cat', 'year', 'order'].map(val))); } catch (e) { /* private window */ }
    }
    form.hidden = false;
    form.addEventListener('submit', function (e) { e.preventDefault(); });
    form.addEventListener('input', run);
    var reset = none.querySelector('button');
    if (reset) reset.onclick = function () { ['q', 'cat', 'year'].forEach(function (k) { if (f[k]) f[k].value = ''; }); run(); };
    // coming back from a profile: the same filters as before
    try {
      var nav = performance.getEntriesByType('navigation')[0], back = nav && nav.type === 'back_forward' || document.referrer.indexOf(location.origin + location.pathname) === 0;
      var old = back && JSON.parse(sessionStorage.getItem(key));
      if (old) ['q', 'cat', 'year', 'order'].forEach(function (k, i) { if (f[k]) f[k].value = old[i]; });
    } catch (e) { /* no memory */ }
    run();
  });

  /* The weight classes that existed, from each year on until the next: a class that is missing in the results of a year may only have had
     no competitors. The first list also covers earlier years. A new set of weight classes needs a line here. */
  var OLD = '48 51 54 57 60 63.5 67 71 75 81 ', MEN = '50 55 60 65 70 75 80 85 90 +90', WOMEN = '48 51 54 57 60 65 70 75 80 +80', U17 = '46 48 50 52 54 57 60 63 66 70 ';
  var MEN_TO_2023 = [[1930, '50.8 53.5 57.2 61.2 66.7 72.6 79.4 +79.4'], [1952, '51 54 57 60 63.5 67 71 75 81 +81'], [1968, OLD + '+81'], [1981, OLD + '91 +91'],
    [2003, '48 51 54 57 60 64 69 75 81 91 +91'], [2011, '49 52 56 60 64 69 75 81 91 +91'], [2021, '48 51 54 57 60 63.5 67 71 75 80 86 92 +92']];
  var WOMEN_TO_2023 = [[1996, '45 ' + OLD + '+81'], [2003, '46 48 50 52 54 57 60 63 66 70 75 80 86'], [2009, '46 48 51 54 57 60 64 69 75 81 +81'],
    [2010, '48 51 54 57 60 64 69 75 81 +81']];
  var CLASSES = {
    elite: { m: MEN_TO_2023.concat([[2024, MEN]]), w: WOMEN_TO_2023.concat([[2021, '48 50 52 54 57 60 63 65 70 75 80 +80'], [2024, WOMEN]]) },
    u23: { m: [[2024, MEN]], w: [[2024, WOMEN]] },
    u19: { m: MEN_TO_2023.concat([[2025, MEN]]), w: WOMEN_TO_2023.concat([[2021, '48 50 52 54 57 60 63 66 70 75 80 +80'], [2025, WOMEN]]) },
    u17: { m: [[2016, U17 + '75 80 +80']], w: [[2016, U17 + '75 80 +80'], [2024, U17 + '+70']] }
  };
  function existed(level, sex, year) {
    var sets = CLASSES[level][sex];
    return sets.reduce(function (now, x) { return x[0] <= year ? x : now; }, sets[0])[1].split(' ');
  }

  /* The lists of the most decorated: classes that replaced one another (48 kg, then 49, now 50) are one list. Two classes of one list never exist in
     the same year. A weight that is not here gets a list of its own; every open class of a sex is one list. */
  var POUNDS = [50.8, 53.5, 57.2, 61.2, 66.7, 72.6, 79.4];   // from before the classes were in kilograms: left out of the name of a list
  var SAME = { m: ['48 49 50', '50.8 51 52', '53.5 54 55 56', '57 57.2', '60 61.2', '63.5 64 65', '66.7 67 69', '70 71 72.6', '79.4 80 81', '85 86', '90 91 92'],
    w: ['45 46', '51 52', '63 63.5 64', '65 66 67', '69 70 71', '80 81'] };

  /* ---- the national champions: one year at a time, or every year of a weight class or a name ---- */
  each('.bchof-find[data-champions]', function (form) {
    var box = form.closest('.bchof'), f = form.elements, years = [].slice.call(box.querySelectorAll('.bchof-champs')), none = box.querySelector('.bchof-none'), count = box.querySelector('.bchof-count');
    if (!years.length) return;
    var time = timeline(form, box, years), latest = years[0].dataset.year, key = 'bchof:' + location.pathname + location.search;
    var plain = function (s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[’'"“”.]/g, '').replace(/-/g, ' ').trim(); };
    function run() {
      if (time.on()) return;
      var words = plain(f.q.value).split(/\s+/), flat = !!(f.kg.value || words[0]), n = 0;
      years.forEach(function (y) {
        var inYear = !f.year.value || y.dataset.year === f.year.value, any = false;
        each('li', function (li) {
          var ok = inYear && (!f.kg.value || li.dataset.kg === f.kg.value) && words.every(function (w) { return (' ' + li.dataset.name).indexOf(' ' + w) >= 0 || !w; });
          li.hidden = !ok;
          if (ok) { any = true; if (li.dataset.name) n++; }
        }, y);
        y.hidden = !any;
      });
      box.classList.toggle('is-flat', flat);
      none.hidden = years.some(function (y) { return !y.hidden; });
      count.textContent = !flat ? '' : n === 1 ? count.dataset.one : count.dataset.many.replace('{n}', n);
      try { sessionStorage.setItem(key, JSON.stringify([f.year.value, f.kg.value, f.q.value])); } catch (e) { /* private window */ }
    }
    form.hidden = false;
    form.addEventListener('submit', function (e) { e.preventDefault(); });
    // a name or a weight class is looked up in every year, until someone picks a year too
    var auto = true;
    f.year.addEventListener('change', function () { auto = false; });
    form.addEventListener('input', function (e) {
      if (e.target !== f.year && auto) f.year.value = f.q.value.trim() || f.kg.value ? '' : latest;
      run();
    });
    none.querySelector('button').onclick = function () { f.q.value = ''; f.kg.value = ''; f.year.value = latest; auto = true; run(); };
    f.year.value = latest;
    var asked = /^#y(\d{4})$/.exec(location.hash);
    if (asked && box.querySelector('#y' + asked[1])) f.year.value = asked[1];
    else try {   // coming back from a profile
      var nav = performance.getEntriesByType('navigation')[0], old = nav && nav.type === 'back_forward' && JSON.parse(sessionStorage.getItem(key));
      if (old) { f.year.value = old[0]; f.kg.value = old[1]; f.q.value = old[2]; }
    } catch (e) { /* no memory */ }
    run();
    time.start(run);
  });

  /* The people who won the titles, oldest title first. The same name a generation later is someone else. */
  function people(titles) {
    var list = [];
    titles.forEach(function (t) {
      var p = list.filter(function (p) { return p.key === t.key && t.year - p.titles[p.titles.length - 1].year < 16; })[0];
      if (!p) list.push(p = { key: t.key, titles: [] });
      p.name = t.name; p.prov = t.prov || p.prov; p.href = t.href || p.href;
      p.titles.push(t);
    });
    return list;
  }

  /* ---- the most decorated: the champions of a weight class by number of titles ---- */
  function decorated(form, data, T, SEX, kgText) {
    var picked = [], groups = {}, TOP = 10, num = function (kg) { return parseFloat(kg.replace('+', '')); };
    var el = make('div', { 'class': 'bchof-deco', hidden: '' }), pills = make('div', { 'class': 'bchof-pills', 'data-bcu': 'grid', 'data-bcu-label': T['Weight class'] }), out = make('div', { 'class': 'bchof-two' });
    el.append(pills, make('p', { 'class': 'bchof-small' }, T['Classes that replaced one another over the years share one list. Overall counts every title in every class.']), out);
    var order = [];
    ['m', 'w'].forEach(function (sex) {
      var titles = [];
      data.slice().reverse().forEach(function (d) { d.rows.forEach(function (r) { if (r.sex === sex && r.key) titles.push({ key: r.key, name: r.name, prov: r.prov, club: r.club, href: r.href, kg: r.kg, year: d.year }); }); });
      if (!titles.length) return;
      var list = {};
      titles.forEach(function (t) {
        var set = form.dataset.level === 'u17' ? null : SAME[sex].filter(function (s) { return s.split(' ').indexOf(t.kg) >= 0; })[0], k = t.kg[0] === '+' ? '+' : set ? set.split(' ')[0] : t.kg;
        (list[k] = list[k] || []).push(t);
      });
      var row = make('div', { role: 'group', 'aria-label': SEX[sex], 'data-bcu-group': SEX[sex] + ' (kg)', 'data-bcu-short': SEX[sex].charAt(0) });
      row.append(make('span', {}, SEX[sex] + ' (kg)'));
      groups[sex] = { titles: titles, label: T['All weight classes'].charAt(0).toLowerCase() + T['All weight classes'].slice(1), pill: T.Overall };
      var keys = Object.keys(list).sort(function (a, b) { return (a === '+') - (b === '+') || num(a) - num(b); });
      keys.forEach(function (k) {
        var w = list[k].map(function (t) { return num(t.kg); }), now = w.filter(function (x) { return POUNDS.indexOf(x) < 0; });
        if (now.length) w = now;
        var a = Math.min.apply(null, w), z = Math.max.apply(null, w), text = (k === '+' ? '+' : '') + a + (z > a ? '–' + z : '');
        groups[sex + k] = { titles: list[k], label: kgText(text), pill: kgText(text).replace(' kg', '') };
      });
      [''].concat(keys).forEach(function (k) {
        var id = sex + k, b = make('button', { type: 'button', 'data-d': id }, groups[id].pill);
        order.push(id);
        b.onclick = function () {   // the overall lists give way to a weight class, and the other way round
          if (picked.indexOf(id) >= 0) picked = picked.filter(function (x) { return x !== id; });
          else picked = picked.filter(function (x) { return (x.length === 1) === (id.length === 1); }).concat(id);
          if (!picked.length) picked = start();
          api.changed();
        };
        row.append(b);
      });
      pills.append(row);
    });
    function start() { return order.filter(function (k) { return k.length === 1; }); }
    function spans(years) {   // 1990–1992, 1994
      var runs = [];
      years.forEach(function (y) { var r = runs[runs.length - 1]; if (r && r[1] === y - 1) r[1] = y; else if (!r || r[1] !== y) runs.push([y, y]); });
      return runs.map(function (r) { return r[0] === r[1] ? r[0] : r[0] + '–' + r[1]; }).join(', ');
    }
    function unique(p, k) { return p.titles.map(function (t) { return t[k]; }).filter(function (v, i, l) { return v && l.indexOf(v) === i; }); }
    function draw() {
      each('[data-d]', function (b) { b.setAttribute('aria-pressed', String(picked.indexOf(b.dataset.d) >= 0)); }, pills);
      out.textContent = '';
      order.filter(function (k) { return picked.indexOf(k) >= 0; }).forEach(function (k) {
        var g = groups[k], l = people(g.titles), box = make('section', { 'data-d': k }), ol = make('ol', { 'class': 'bchof-top10' }), rank = 0, before = 0;
        l.sort(function (a, b) { return b.titles.length - a.titles.length || a.name.localeCompare(b.name); });
        l.forEach(function (p, i) {
          var n = p.titles.length, li = make('li', { 'data-key': p.key }), who = make('strong'), by = [], from = unique(p, 'prov').concat(unique(p, 'club'));
          if (n !== before) { rank = i + 1; before = n; }
          who.append(p.href ? make('a', { href: p.href, title: T['In the Hall of Fame'] }, p.name) : p.name);
          p.titles.forEach(function (t) { var x = by.filter(function (x) { return x.kg === t.kg; })[0]; if (x) x.years.push(t.year); else by.push({ kg: t.kg, years: [t.year] }); });
          li.append(make('span', { 'class': 'bchof-rank' }, String(rank)), who, make('span', { 'class': 'bchof-n' }, n === 1 ? T['1 title'] : T['{n} titles'].replace('{n}', n)));
          if (from.length) li.append(make('span', { 'class': 'bchof-club' }, from.join(' · ')));
          li.append(make('span', { 'class': 'bchof-when' }, by.map(function (x) { return kgText(x.kg) + (form.closest('.bchof').lang === 'fr' ? ' : ' : ': ') + spans(x.years); }).join(' · ')));
          li.hidden = i >= TOP;
          ol.append(li);
        });
        box.append(make('h3', {}, SEX[k[0]] + ', ' + g.label), ol);
        if (l.length > TOP) {
          var more = make('button', { type: 'button', 'class': 'bchof-btn', 'aria-expanded': 'false' }, T['Show all {n}'].replace('{n}', l.length));
          more.onclick = function () {
            var open = more.getAttribute('aria-expanded') !== 'true';
            [].forEach.call(ol.children, function (li, i) { li.hidden = !open && i >= TOP; });
            more.setAttribute('aria-expanded', String(open)); more.textContent = open ? T['Show fewer'] : T['Show all {n}'].replace('{n}', l.length);
            if (!open) box.scrollIntoView({ block: 'nearest' });
          };
          box.append(more);
        }
        out.append(box);
      });
    }
    var api = { el: el, draw: draw, picked: function () { return picked; }, pick: function (l) { picked = l.filter(function (k) { return order.indexOf(k) >= 0; }); if (!picked.length) picked = start(); }, changed: function () {} };
    api.pick([]);
    return api;
  }

  /* ---- the timeline: one lane per weight class, a bar for every year someone was champion ---- */
  function timeline(form, box, sections) {
    var T = JSON.parse(form.dataset.t), fr = box.lang === 'fr', views = form.querySelectorAll('.bchof-views button'), SEX = { m: T.Men, w: T.Women };
    var data = sections.map(function (s) {   // newest year first, from the list itself
      return { year: +s.dataset.year, rows: [].map.call(s.querySelectorAll('li'), function (li) {
        var a = li.querySelector('strong a');
        return { sex: li.dataset.kg[0], kg: li.dataset.kg.slice(1), key: li.dataset.name, name: li.querySelector('strong').textContent, prov: li.querySelector('.bchof-prov').textContent, club: (li.querySelector('.bchof-club') || {}).textContent || '', href: a && a.getAttribute('href') };
      }) };
    });
    var first = data[data.length - 1].year, last = data[0].year, picked = [], on = 0, back,   // on: 0 the list, 1 the timeline, 2 the most decorated
      wide = 0, at = 0;
    var num = function (kg) { return parseFloat(kg.replace('+', '')); }, open = function (kg) { return kg[0] === '+'; };
    var kgText = function (kg) { return (fr ? kg.replace('.', ',') : kg) + ' kg'; };
    var has = function (rows, sex) { return rows.filter(function (r) { return r.sex === sex; }); };
    // the choice: the classes of the latest championships of men, and of women
    var classes = {};
    ['m', 'w'].forEach(function (sex) {
      var d = data.filter(function (d) { return has(d.rows, sex).length; })[0], seen = {};
      classes[sex] = d ? has(d.rows, sex).map(function (r) { return r.kg; }).filter(function (k) { return seen[k] ? false : (seen[k] = true); }) : [];
    });
    /* Today's class in an earlier year: { kg, rows }. A class that existed and had no competitors has no champion that year. Only when the class
       didn't exist, the closest lighter one of that year stands in, or the lightest when nothing was lighter, and again only if it had a champion.
       The open class (+90) follows the open class of each year. */
    function champions(d, sex, kg) {
      var rows = has(d.rows, sex), all = existed(form.dataset.level, sex, d.year).concat(rows.map(function (r) { return r.kg; })), best = kg;
      if (all.indexOf(kg) < 0) {
        var pool = all.filter(function (k) { return open(k) === open(kg); }).sort(function (a, b) { return num(a) - num(b); });
        if (!pool.length) return { kg: '', rows: [] };
        var under = open(kg) ? pool : pool.filter(function (k) { return num(k) < num(kg); });
        best = under.length ? under[under.length - 1] : pool[0];
      }
      return { kg: rows.length ? best : '', rows: rows.filter(function (r) { return r.kg === best; }) };
    }

    var panel = make('div', { 'class': 'bchof-time', hidden: '' }), pills = make('div', { 'class': 'bchof-pills', 'data-bcu': 'grid', 'data-bcu-label': T['Weight class'] }), wrap = make('div', { 'class': 'bchof-chart' });
    var legend = make('p', { 'class': 'bchof-legend' }), scroll = make('div', { 'class': 'bchof-scroll', tabindex: '0', role: 'region', 'aria-label': T.Timeline }), tip = make('div', { 'class': 'bchof-tip', role: 'status', hidden: '' });
    panel.append(pills, wrap); wrap.append(legend, scroll, tip);
    var top = decorated(form, data, T, SEX, kgText);
    top.changed = function () { show(); };
    form.after(panel, top.el);
    var pen = document.createElement('canvas').getContext('2d');
    ['m', 'w'].forEach(function (sex) {
      if (!classes[sex].length) return;
      var g = make('div', { role: 'group', 'aria-label': SEX[sex], 'data-bcu-group': SEX[sex] + ' (kg)', 'data-bcu-short': SEX[sex].charAt(0) });
      g.append(make('span', {}, SEX[sex] + ' (kg)'));
      classes[sex].concat(classes[sex].length > 1 ? ['all'] : []).forEach(function (kg) {
        var b = make('button', { type: 'button', 'data-k': sex + kg }, kg === 'all' ? T.All : fr ? kg.replace('.', ',') : kg);
        b.onclick = function () {
          var mine = classes[sex].map(function (k) { return sex + k; }), full = mine.every(function (k) { return picked.indexOf(k) >= 0; });
          if (kg === 'all') picked = picked.filter(function (k) { return k[0] !== sex; }).concat(full ? [] : mine);
          else if (picked.indexOf(sex + kg) >= 0) picked = picked.filter(function (k) { return k !== sex + kg; });
          else picked.push(sex + kg);
          show();
        };
        g.append(b);
      });
      pills.append(g);
    });
    var order = [].concat(classes.m.map(function (k) { return 'm' + k; }), classes.w.map(function (k) { return 'w' + k; }));

    function draw() {
      var from = scroll.scrollWidth - scroll.scrollLeft, any = false;   // stay at the same years when a lane is added
      wide = wrap.clientWidth;
      var n = last - first + 1, step = Math.max(12, Math.min(160, Math.floor((wide - 2) / n))), W = Math.max(step * n, Math.min(wide, 300)), every = step >= 36 ? 1 : step >= 20 ? 5 : 10;
      var x = function (year) { return (year - first) * step; };
      pen.font = '600 14px ' + getComputedStyle(box).fontFamily;
      hide();
      scroll.textContent = '';
      order.filter(function (k) { return picked.indexOf(k) >= 0; }).forEach(function (k) {
        var sex = k[0], kg = k.slice(1), titles = [], eras = [];
        data.slice().reverse().forEach(function (d) {
          var c = champions(d, sex, kg), era = eras[eras.length - 1];
          if (era && era.kg === c.kg) era.to = d.year; else if (c.kg) eras.push({ kg: c.kg, from: d.year, to: d.year });
          c.rows.forEach(function (r) {
            if (r.kg !== kg) any = true;
            if (!r.key) return;   // uncontested
            titles.push({ key: r.key, name: r.name, prov: r.prov, club: r.club, href: r.href, year: d.year, kg: r.kg });
          });
        });
        var lane = make('section', { 'class': 'bchof-lane', 'data-k': k }), rows = [];
        lane.style.width = W + 'px';
        lane.append(make('h3', {}, SEX[sex] + ' ' + kgText(kg)));
        var axis = make('div', { 'class': 'bchof-axis', 'aria-hidden': 'true' }), body = make('ul', { 'class': 'bchof-bars' });
        for (var y = first; y <= last; y++) if (y % every === 0 || n < 12) {
          var tick = make('span', {}, String(y)); tick.style.left = x(y) + 'px'; if (x(y) + 40 <= W) axis.append(tick);
          var line = make('i', { 'aria-hidden': 'true' }); line.style.left = x(y) + 'px'; body.append(line);
        }
        lane.append(axis);
        if (eras.some(function (e) { return e.kg !== kg; })) {
          var strip = make('div', { 'class': 'bchof-eras', 'aria-hidden': 'true' });
          eras.forEach(function (e) {
            var w = x(e.to) - x(e.from) + step - 2, s = make('span', { title: kgText(e.kg) + ', ' + e.from + (e.to > e.from ? '–' + e.to : ''), 'class': e.kg === kg ? 'is-same' : '' }, w > 46 ? kgText(e.kg) : w > 26 ? (fr ? e.kg.replace('.', ',') : e.kg) : '');
            s.style.left = x(e.from) + 'px'; s.style.width = w + 'px'; strip.append(s);
          });
          lane.append(strip);
        }
        people(titles).forEach(function (p) {
          // years in a row are one bar; a thin line joins the bars of the same person
          var runs = [], a = x(p.titles[0].year), z = x(p.titles[p.titles.length - 1].year) + step - 2, text = Math.ceil(pen.measureText(p.name).width) + 4;
          p.titles.forEach(function (t) {
            var r = runs[runs.length - 1], same = t.kg === kg;
            if (r && r.to === t.year) return;
            if (r && r.to === t.year - 1 && r.same === same) r.to = t.year; else runs.push({ from: t.year, to: t.year, same: same });
          });
          var room = runs.map(function (r) { return x(r.to) - x(r.from) + step - 2; }), big = room.indexOf(Math.max.apply(null, room)), side = room[big] >= text + 10 ? 'in' : z + 6 + text <= W || a < text + 6 ? 'right' : 'left';
          var left = side === 'left' ? a - text - 6 : a, right = side === 'right' ? z + 6 + text : z, row = 0;
          while (rows[row] !== undefined && rows[row] > left) row++;
          rows[row] = right + 10;
          var li = make('li', {}), b = make('button', { type: 'button', 'data-key': p.key, 'aria-label': p.name + ', ' + p.titles.map(function (t) { return t.year; }).join(', ') });
          li.style.cssText = 'left:' + left + 'px;top:' + row * 28 + 'px;width:' + (right - left) + 'px';
          if (runs.length > 1) { var join = make('i', {}); join.style.cssText = 'left:' + (a - left) + 'px;width:' + (z - a) + 'px'; b.append(join); }
          runs.forEach(function (r, i) {
            var s = make('span', { 'class': 'bchof-bit' + (r.same ? '' : ' is-near') }, side === 'in' && i === big ? p.name : '');
            s.style.cssText = 'left:' + (x(r.from) - left) + 'px;width:' + room[i] + 'px'; b.append(s);
          });
          if (side !== 'in') { var l = make('span', { 'class': 'bchof-nm' }, p.name); l.style[side] = 'auto'; l.style[side === 'left' ? 'right' : 'left'] = (side === 'left' ? right - a : z - left) + 6 + 'px'; b.append(l); }
          b.onmouseenter = function () { if (!tip.dataset.pin) say(b, p); };
          b.onmouseleave = function () { if (!tip.dataset.pin) hide(); };
          b.onfocus = b.onmouseenter;
          b.onclick = function (e) { e.stopPropagation(); if (tip.dataset.pin && b.classList.contains('is-on')) return hide(); say(b, p, true); };
          li.append(b); body.append(li);
        });
        body.style.height = Math.max(1, rows.length) * 28 + 'px';
        lane.append(body); scroll.append(lane);
      });
      if (!picked.length) scroll.append(make('p', { 'class': 'bchof-none' }, T['Choose one or more weight classes.']));
      legend.textContent = ''; legend.hidden = !any;
      if (any) [['', T['This weight class']], [' is-near', T['Years when this class didn’t exist: the closest class, lighter where possible']]].forEach(function (x) { var s = make('span', {}); s.append(make('i', { 'class': 'bchof-bit' + x[0] }), x[1]); legend.append(s); });
      scroll.scrollLeft = scroll.scrollWidth - from;
    }
    function say(b, p, pin) {
      hide();
      tip.append(make('strong', {}, p.name + (p.prov ? ' (' + p.prov + ')' : '')));
      var by = [];
      p.titles.forEach(function (t) { var g = by[by.length - 1]; if (g && g.kg === t.kg && g.club === t.club) g.years.push(t.year); else by.push({ kg: t.kg, club: t.club, years: [t.year] }); });
      by.forEach(function (g) { tip.append(make('span', {}, kgText(g.kg) + (fr ? ' : ' : ': ') + g.years.join(', ') + (g.club ? ' · ' + g.club : ''))); });
      if (p.href && pin) tip.append(make('a', { href: p.href }, T['In the Hall of Fame']));
      each('[data-key]', function (o) { o.classList.toggle('is-on', o.dataset.key === p.key); }, scroll);   // the same person in the other lanes too
      scroll.classList.toggle('has-on', !!pin);
      if (pin) tip.dataset.pin = '1';
      tip.hidden = false; at = scroll.scrollLeft;
      var o = wrap.getBoundingClientRect(), r = b.getBoundingClientRect(), top = r.bottom - o.top + 4;
      if (top + tip.offsetHeight > wrap.offsetHeight && r.top - o.top > tip.offsetHeight) top = r.top - o.top - tip.offsetHeight - 4;
      tip.style.top = top + 'px';
      tip.style.left = Math.max(0, Math.min(Math.max(0, r.left - o.left), wrap.clientWidth - tip.offsetWidth)) + 'px';
    }
    function hide() {
      tip.hidden = true; tip.textContent = ''; delete tip.dataset.pin; scroll.classList.remove('has-on');
      each('.is-on', function (o) { o.classList.remove('is-on'); }, scroll);
    }
    document.addEventListener('click', function (e) { if (!tip.contains(e.target)) hide(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') hide(); });
    scroll.addEventListener('scroll', function () { if (!tip.hidden && Math.abs(scroll.scrollLeft - at) > 24) hide(); });

    function show() {
      box.classList.toggle('is-time', !!on); panel.hidden = on !== 1; top.el.hidden = on !== 2; each('label', function (l) { l.hidden = !!on; }, form);
      views.forEach(function (b, i) { b.setAttribute('aria-pressed', String(on === i)); });
      each('[data-k]', function (b) { var k = b.dataset.k; b.setAttribute('aria-pressed', String(k.slice(1) === 'all' ? classes[k[0]].every(function (c) { return picked.indexOf(k[0] + c) >= 0; }) : picked.indexOf(k) >= 0)); }, pills);
      each('.bchof-bar .bchof-seg a', function (a) { a.href = a.href.split('#')[0] + ['', '#timeline', '#decorated'][on]; }, box);   // another age group opens in the same view
      try { history.replaceState(history.state, '', location.pathname + location.search + ['', '#timeline=' + picked.join(','), '#decorated=' + top.picked().join(',')][on]); } catch (e) { /* a page that may not */ }
      hide();
      if (on === 1) draw(); else if (on) top.draw(); else back();
    }
    views.forEach(function (b, i) { b.onclick = function () { if (on !== i) { on = i; show(); if (on === 1) scroll.scrollLeft = scroll.scrollWidth; } }; });
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(function () { if (on === 1) draw(); });   // the names have their real width now
    if (window.ResizeObserver) new ResizeObserver(function () { if (on === 1 && wrap.clientWidth !== wide) requestAnimationFrame(draw); }).observe(wrap);
    return {
      on: function () { return on > 0; },
      start: function (run) {
        back = run;
        var asked = /^#(timeline|decorated)(?:=(.*))?$/.exec(decodeURIComponent(location.hash)), keys = (asked && asked[2] || '').split(',');
        if (asked && asked[1] === 'decorated') { top.pick(keys); keys = []; }
        picked = keys.join(',').split(',').filter(function (k) { return order.indexOf(k) >= 0; });
        if (!picked.length) picked = ['m', 'w'].filter(function (s) { return classes[s].length; }).map(function (s) { return s + classes[s][0]; });
        if (asked) { on = asked[1] === 'timeline' ? 1 : 2; show(); scroll.scrollLeft = scroll.scrollWidth; }
      }
    };
  }

  /* ---- the awards: by award, year or name; a long list of winners starts with the latest years ---- */
  each('.bchof-find[data-awards]', function (form) {
    var box = form.closest('.bchof'), f = form.elements, awards = [].slice.call(box.querySelectorAll('.bchof-award')), none = box.querySelector('.bchof-none'), open = {}, FIRST = 5, key = 'bchof:' + location.pathname + location.search;
    var plain = function (s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[’'"“”.]/g, '').replace(/-/g, ' ').trim(); };
    function run() {
      var words = plain(f.q.value).split(/\s+/), looking = !!(f.year.value || words[0]);
      awards.forEach(function (a) {
        var id = a.id.slice(1), any = false, seen = [], all = looking || open[id] || f.award.value === id;
        each('.bchof-winners li', function (li) {
          var y = li.dataset.year, ok = (!f.year.value || y === f.year.value) && words.every(function (w) { return !w || (' ' + li.dataset.name).indexOf(' ' + w) >= 0; });
          if (ok && seen.indexOf(y) < 0) seen.push(y);
          li.hidden = !ok || !all && seen.length > FIRST;
          if (ok) any = true;
        }, a);
        a.hidden = !!f.award.value && f.award.value !== id || looking && !any;
        a.querySelector('.bchof-all').hidden = all || seen.length <= FIRST;
      });
      none.hidden = awards.some(function (a) { return !a.hidden; });
      try { sessionStorage.setItem(key, JSON.stringify([f.award.value, f.year.value, f.q.value, open])); } catch (e) { /* private window */ }
    }
    form.hidden = false;
    form.addEventListener('submit', function (e) { e.preventDefault(); });
    form.addEventListener('input', run);
    awards.forEach(function (a) { a.querySelector('.bchof-all').onclick = function () { open[a.id.slice(1)] = 1; run(); }; });
    none.querySelector('button').onclick = function () { f.award.value = f.year.value = f.q.value = ''; run(); };
    try {   // coming back from a profile
      var nav = performance.getEntriesByType('navigation')[0], old = nav && nav.type === 'back_forward' && JSON.parse(sessionStorage.getItem(key));
      if (old) { f.award.value = old[0]; f.year.value = old[1]; f.q.value = old[2]; open = old[3] || {}; }
    } catch (e) { /* no memory */ }
    run();
  });

  /* ---- a profile opened from the national champions or the awards: back to them ---- */
  each('.bchof-back a', function (a) {
    var from = a.closest('.bchof').querySelector('.bchof-profile') && /(?:\/hall-of-fame\/|[?&](?:bchof|hof)=)(champions|awards)(-u(?:23|19|17))?(?![\w-])/.exec(document.referrer), fr = a.closest('.bchof').lang === 'fr';
    if (!from) return;
    a.href = document.referrer;
    a.textContent = '← ' + (from[1] === 'awards' ? (fr ? 'Prix' : 'Awards') : fr ? 'Champions nationaux' : 'National champions');
    a.addEventListener('click', function (e) { if (!e.ctrlKey && !e.metaKey && !e.shiftKey && history.length > 1) { e.preventDefault(); history.back(); } });
  });

  /* ---- a photo, larger ---- */
  each('.bchof-zoom', function (a) {
    a.addEventListener('click', function (e) {
      if (e.ctrlKey || e.metaKey || e.shiftKey || !window.HTMLDialogElement) return;
      e.preventDefault();
      var fig = a.closest('figure'), cap = fig.querySelector('figcaption'), fr = a.closest('.bchof').lang === 'fr';
      var d = make('dialog', { 'class': 'bchof-big' }), bar = make('div'), x = make('button', { type: 'button', 'class': 'bchof-btn' }, fr ? 'Fermer' : 'Close');
      d.appendChild(make('img', { src: a.href, alt: a.querySelector('img').alt }));
      bar.appendChild(make('span', {}, cap ? cap.textContent : ''));
      bar.appendChild(x); d.appendChild(bar);
      x.onclick = function () { d.close(); };
      d.onclick = function (ev) { if (ev.target === d) d.close(); };
      d.onclose = function () { d.remove(); a.focus({ preventScroll: true }); };
      a.closest('.bchof').appendChild(d);
      d.showModal();
      // in a tall frame of another website the middle of the frame may be out of sight
      if (window.parent !== window) { d.style.margin = '0 auto'; d.style.top = Math.max(0, a.getBoundingClientRect().top - 20) + 'px'; }
    });
  });

  /* ---- the suggestion form ---- */
  each('.bchof-form', function (form) {
    var c = JSON.parse(form.dataset.cfg), t = function (s) { return c.t[s] || s; }, f = form.elements;
    var err = form.querySelector('.bchof-err'), start = form.querySelector('.bchof-start'), how = form.querySelector('.bchof-how'), text = f.text;
    var urls = form.querySelector('.bchof-urls'), addUrl = form.querySelector('.bchof-addurl'), pick = form.querySelector('.bchof-pick input'), list = form.querySelector('.bchof-photos'), rights = form.querySelector('.bchof-rights');
    var photos = [];
    function fail(m) { err.textContent = m; err.hidden = !m; if (m) err.scrollIntoView({ block: 'center' }); }

    function part() {   // offer the current text to correct, for the parts that have one
      if (f.replace.value && text.value === f.replace.dataset.text) text.value = '';
      f.replace.value = ''; how.textContent = t('Write what should be added or corrected.');
      start.hidden = !c.now[f.part.value];
    }
    f.part.onchange = part; part();
    start.onclick = function () {
      var now = c.now[f.part.value];
      text.value = now + (text.value.trim() ? '\n' + text.value : '');
      f.replace.value = '1'; f.replace.dataset.text = now;
      how.textContent = t('Change the text below. What you send would replace the current text.');
      text.rows = 16; start.hidden = true; text.focus();
    };
    addUrl.onclick = function () {
      var row = urls.firstElementChild.cloneNode(true);
      each('input', function (i) { i.value = ''; }, row);
      urls.appendChild(row); row.querySelector('input').focus();
      addUrl.hidden = urls.children.length >= 5;
    };

    pick.onchange = function () {
      fail('');
      [].forEach.call(pick.files, function (file) {
        if (['image/jpeg', 'image/png', 'image/webp'].indexOf(file.type) < 0) return fail(t('Use a JPG, PNG or WebP picture.'));
        if (file.size > c.bytes) return fail(t('This picture is too large.'));
        if (photos.length < c.max) add(file);
      });
      pick.value = '';
    };
    function add(file) {
      var row = make('div', { 'class': 'bchof-photo' }), img = make('img', { alt: '' }), side = make('div'), p = { file: file, slot: make('select') };
      img.src = URL.createObjectURL(file);
      [['more', 'Another photo'], ['head', 'Headshot'], ['boxing', 'Boxing photo']].forEach(function (o) { p.slot.appendChild(make('option', { value: o[0] }, t(o[1]))); });
      var l = make('label'); l.appendChild(make('span', {}, t('What is it?'))); l.appendChild(p.slot); side.appendChild(l);
      [['caption', 'Who is in it, where and when', 500], ['credit', 'Who took it', 200]].forEach(function (o) {
        var x = make('label'); p[o[0]] = make('input', { type: 'text', maxlength: o[2] });
        x.appendChild(make('span', {}, t(o[1]))); x.appendChild(p[o[0]]); side.appendChild(x);
      });
      var rm = make('button', { type: 'button', 'class': 'bchof-btn' }, t('Remove'));
      rm.onclick = function () { photos.splice(photos.indexOf(p), 1); URL.revokeObjectURL(img.src); row.remove(); rights.hidden = !photos.length; f.rights.required = photos.length > 0; };
      side.appendChild(rm); row.appendChild(img); row.appendChild(side); list.appendChild(row);
      photos.push(p); rights.hidden = false; f.rights.required = true;
    }

    form.onsubmit = function (e) {
      e.preventDefault(); fail('');
      if (!text.value.trim() && !photos.length && ![].some.call(urls.querySelectorAll('[name="url[]"]'), function (i) { return i.value.trim(); })) return fail(t('Add a text, a link or a photo first.'));
      var d = new FormData(form), b = form.querySelector('[type=submit]'), label = b.textContent;
      d.append('token', c.token);
      photos.forEach(function (p, i) {
        d.append('photo[' + i + ']', p.file); d.append('slot[' + i + ']', p.slot.value); d.append('caption[' + i + ']', p.caption.value); d.append('credit[' + i + ']', p.credit.value);
      });
      b.disabled = true; b.textContent = t('Sending…');
      fetch(c.rest, { method: 'POST', body: d, credentials: 'omit' }).then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (x) { if (!r.ok) throw new Error(x.message || ''); });
      }).then(function () {
        var done = form.parentNode.querySelector('.bchof-thanks');
        form.hidden = true; done.hidden = false; done.focus(); done.scrollIntoView({ block: 'center' });
      }).catch(function (x) {
        b.disabled = false; b.textContent = label;
        fail(x instanceof TypeError || !x.message ? t('Something went wrong. Check your internet and try again.') : x.message);
      });
    };
  });

  /* ---- inside another website: assets/embed.js there sets the height ---- */
  if (window.parent !== window && document.body.classList.contains('is-embed')) {
    var last = 0, tell = function () {
      var h = Math.ceil(document.querySelector('main').getBoundingClientRect().height);
      if (h !== last) window.parent.postMessage({ bchof: 'height', height: last = h }, '*');
    };
    window.parent.postMessage({ bchof: 'open' }, '*');
    new ResizeObserver(tell).observe(document.querySelector('main'));
    tell();
  }
})();
