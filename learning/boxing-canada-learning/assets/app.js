/* Boxing Canada Learning: shared pieces (elements, server calls, addresses) and the start of the app. */
(function () {
  'use strict';
  var C = window.BCL_CFG;
  var B = window.BCL = { cfg: C, screens: {} };
  var fr = C.lang === 'fr';
  B.fr = fr;

  /** Text in the page's language. English is the key; {x} is filled from vars. */
  B.t = function (s, vars) {
    var out = fr && window.BCL_FR[s] || s;
    if (fr && !window.BCL_FR[s] && window.console) console.warn('No French for: ' + s);
    return vars ? out.replace(/\{(\w+)\}/g, function (m, k) { return k in vars ? vars[k] : m; }) : out;
  };
  /** A course text with a French version: o.title / o.title_fr. The other language stands in for a missing one. */
  B.tx = function (o, k) { return fr ? o[k + '_fr'] || o[k] || '' : o[k] || o[k + '_fr'] || ''; };

  /** h('button.bcu-btn', { onclick: f }, 'Text', child, [children]) */
  B.h = function (tag, attrs) {
    var p = tag.split('.');
    var e = document.createElement(p[0] || 'div');
    if (p.length > 1) e.className = p.slice(1).join(' ');
    var kids = [].slice.call(arguments, 1);
    if (attrs && typeof attrs === 'object' && !attrs.nodeType && !Array.isArray(attrs)) {
      kids.shift();
      Object.keys(attrs).forEach(function (k) {
        var v = attrs[k];
        if (v === null || v === undefined || v === false) return;
        if (k === 'value' || k === 'checked' || k === 'disabled' || k.slice(0, 2) === 'on') e[k] = v;
        else e.setAttribute(k, v === true ? '' : v);
      });
    }
    (function add(list) {
      list.forEach(function (c) {
        if (Array.isArray(c)) add(c);
        else if (c !== null && c !== undefined && c !== false) e.appendChild(c.nodeType ? c : document.createTextNode(c));
      });
    })(kids);
    // a select's value can only be set once its options are there
    if (e.tagName === 'SELECT' && attrs && attrs.value !== undefined) e.value = attrs.value;
    return e;
  };
  var h = B.h, t = B.t;

  B.id = function () { return 'x' + Math.random().toString(36).slice(2, 11); };
  B.slideUrl = function (course, file) { return C.page + (C.page.indexOf('?') < 0 ? '?' : '&') + 'slide=' + course + '/' + file; };
  /** The files attached to a course, as learners see them. */
  B.fileList = function (course, files) {
    if (!files || !files.length) return null;
    return h('div.bcl-files', h('h3', t('Course files')), h('ul', files.map(function (f) {
      var l = fr && !f.same && (f.file_fr || f.link_fr) ? '_fr' : '', about = B.tx(f, 'about');
      var to = f['file' + l] ? B.fileUrl(course, f['file' + l]) : f['link' + l];
      return h('li', h('a.bcu-btn', { href: to, target: '_blank', rel: 'noopener' }, B.tx(f, 'title')), ' ', h('small', B.fileInfo(f, l)), about ? h('p', about) : null);
    })));
  };
  B.fileUrl = function (course, file) { return C.page + (C.page.indexOf('?') < 0 ? '?' : '&') + 'file=' + course + '/' + file; };
  /** "PDF · 1.2 MB", or the website a link goes to. */
  B.fileInfo = function (f, l) {
    if (f['file' + l]) return f['file' + l].split('.').pop().toUpperCase() + ' · ' + (f['size' + l] < 1e6 ? Math.max(1, Math.round(f['size' + l] / 1e3)) + (fr ? ' Ko' : ' KB') : (f['size' + l] / 1e6).toLocaleString(fr ? 'fr-CA' : 'en-CA', { maximumFractionDigits: 1 }) + (fr ? ' Mo' : ' MB'));
    try { return new URL(f['link' + l]).hostname.replace(/^www\./, ''); } catch (e) { return ''; }
  };
  B.slideFile = function (s) { return fr ? s.file_fr || s.file : s.file || s.file_fr; };

  /* ---- server ---- */

  function send(method, path, body, again) {
    var o = { method: method, credentials: 'same-origin', headers: { 'X-WP-Nonce': C.nonce } };
    if (body instanceof FormData) o.body = body;
    else if (body instanceof Blob) { o.body = body; o.headers['Content-Type'] = 'application/octet-stream'; }
    else if (body) { o.body = JSON.stringify(body); o.headers['Content-Type'] = 'application/json'; }
    var url = C.rest + path;
    if (C.rest.indexOf('?') >= 0) url = C.rest + path.replace('?', '&');   // websites without pretty addresses
    return fetch(url, o).catch(function () {
      throw new Error(t('No connection to the website. Check your internet and try again.'));
    }).then(function (r) {
      if (r.ok) return r;
      return r.json().catch(function () { return {}; }).then(function (d) {
        if (d.code === 'rest_cookie_invalid_nonce' && !again) {   // the page was open for a long time
          return fetch(C.page + (C.page.indexOf('?') < 0 ? '?' : '&') + 'fresh=1', { credentials: 'same-origin' }).then(function (x) { return x.json(); }).then(function (x) {
            if (!x.nonce) throw new Error(t('You have been signed out. Reload the page to sign in again.'));
            C.nonce = x.nonce;
            return send(method, path, body, true);
          });
        }
        var e = new Error(d.message ? t(d.message) : t('Something went wrong on the website. Try again.'));
        e.status = r.status;
        throw e;
      });
    });
  }
  B.api = function (method, path, body) { return send(method, path, body).then(function (r) { return r.json(); }); };
  B.apiBytes = function (path) { return send('GET', path).then(function (r) { return r.arrayBuffer(); }); };

  /* ---- small interface pieces ---- */

  var toastBox;
  B.toast = function (text, bad) {
    if (!toastBox) document.body.appendChild(toastBox = h('div.bcl-toasts', { role: 'status', 'aria-live': 'polite' }));
    var n = h('div.bcl-toast' + (bad ? '.bad' : ''), text);
    toastBox.appendChild(n);
    setTimeout(function () { n.remove(); }, bad ? 9000 : 4000);
  };
  B.oops = function (e) { B.toast(e.message || String(e), true); };

  /** A button that can't be pressed twice while its work runs. fn returns a promise (or nothing). */
  B.btn = function (label, cls, fn, attrs) {
    var b = h('button.bcu-btn' + (cls ? '.' + cls : ''), Object.assign({ type: 'button' }, attrs || {}), label);
    b.onclick = function () {
      var p = fn(b);
      if (p && p.then) {
        b.disabled = true;
        p.catch(B.oops).then(function () { b.disabled = false; });
      }
    };
    return b;
  };

  /** Ask before something that can't be undone. Resolves true or false. */
  B.ask = function (text, yes) {
    return new Promise(function (done) {
      var d = h('dialog.bcl-ask', h('p', text), h('div.bcl-row',
        h('button.bcu-btn.bcu-btn-danger', { type: 'button', onclick: function () { d.close('yes'); } }, yes),
        h('button.bcu-btn', { type: 'button', onclick: function () { d.close(''); } }, t('Cancel'))));
      d.onclose = function () { d.remove(); done(d.returnValue === 'yes'); };
      document.body.appendChild(d);
      d.showModal();
    });
  };

  B.date = function (iso, time) {
    return iso ? new Date(iso).toLocaleString(fr ? 'fr-CA' : 'en-CA', time ? { weekday: 'short', month: 'long', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'short' } : { year: 'numeric', month: 'long', day: 'numeric' }) : '';
  };
  B.pct = function (n) { return (fr ? String(n).replace('.', ',') + ' %' : n + '%'); };
  B.money = function (cents, cur) { return new Intl.NumberFormat(fr ? 'fr-CA' : 'en-CA', { style: 'currency', currency: cur || 'CAD' }).format(cents / 100); };

  B.csv = function (name, rows) {
    var text = '\ufeff' + rows.map(function (r) {
      return r.map(function (v) {
        v = v === null || v === undefined ? '' : String(v);
        if (/^[=+\-@\t]/.test(v) && isNaN(v)) v = "'" + v;   // a name must not run as a spreadsheet formula
        return '"' + v.replace(/"/g, '""') + '"';
      }).join(',');
    }).join('\r\n');
    var a = h('a', { href: URL.createObjectURL(new Blob([text], { type: 'text/csv' })), download: name });
    document.body.appendChild(a); a.click(); a.remove();
  };

  /**
   * The questions of a quiz as a form, used by the player and in live classes.
   * o: { quiz, answers, right, solved, locked }. Returns { el, answers(), missing() }.
   */
  B.quizForm = function (o) {
    var given = Object.assign({}, o.answers || {});
    var el = h('div.bcl-questions');
    o.quiz.questions.forEach(function (q, n) {
      var name = 'q-' + q.id + '-' + B.id();
      var ok = o.right ? o.right[q.id] : null;
      var body;
      if (q.kind === 'short') {
        body = h('input.bcu-field', { type: 'text', value: given[q.id] || '', disabled: !!o.locked, 'aria-label': t('Your answer'), oninput: function () { given[q.id] = this.value; } });
        if (o.solved && q.answers && !ok) body = h('div', body, h('p.bcl-right', t('Accepted answer: {a}', { a: (fr && q.answers_fr && q.answers_fr.length ? q.answers_fr : q.answers).join(' / ') })));
      } else {
        var many = q.kind === 'many';
        var cur = [].concat(given[q.id] || []);
        body = h('div.bcl-options', q.options.map(function (a) {
          var i = h('input', { type: many ? 'checkbox' : 'radio', name: name, checked: cur.indexOf(a.id) >= 0, disabled: !!o.locked, onchange: function () {
            if (!many) given[q.id] = [a.id];
            else given[q.id] = this.checked ? [].concat(given[q.id] || [], a.id) : (given[q.id] || []).filter(function (x) { return x !== a.id; });
          } });
          return h('label.bcl-option' + (o.solved && a.ok ? '.is-right' : ''), i, h('span', B.tx(a, 'text')), o.solved && a.ok ? h('b.bcl-tag', t('Correct answer')) : null);
        }));
      }
      el.appendChild(h('fieldset.bcl-q', h('legend', h('span.bcl-qn', String(n + 1)), h('span', B.tx(q, 'text')), ok === true ? h('b.bcl-tag.ok', t('Right')) : ok === false ? h('b.bcl-tag.bad', t('Wrong')) : null),
        q.kind === 'many' && !o.locked ? h('p.bcl-hint', t('Choose all that apply.')) : null, body,
        o.solved && B.tx(q, 'why') ? h('p.bcl-why', B.tx(q, 'why')) : null));
    });
    return {
      el: el,
      answers: function () { return given; },
      missing: function () { return o.quiz.questions.filter(function (q) { var a = given[q.id]; return !a || !a.length || (typeof a === 'string' && !a.trim()); }).length; }
    };
  };

  B.videoFrame = function (v) {
    return h('div.bcl-video', h('iframe', { src: fr && v.embed_fr || v.embed, title: B.tx(v, 'title') || t('Video'), allow: 'autoplay; encrypted-media; picture-in-picture; fullscreen', allowfullscreen: true, referrerpolicy: 'strict-origin-when-cross-origin' }));
  };

  /* ---- frame around every screen ---- */

  /** crumbs: [ [label, hash], ... ]; the last one is the page itself. */
  B.page = function (o) {
    var tabs = [[t('My courses'), '#/', 'learn']];
    if (C.manages || C.teaches) tabs.push([t('Manage courses'), '#/manage', 'manage']);
    var root = document.getElementById('bcl');
    root.replaceChildren(
      h('div.bcu-head', h('div.bcu-head-in', h('a.bcu-app', { href: '#/' }, t('Learning'))),
        tabs.length > 1 ? h('nav.bcu-tabs', { 'aria-label': t('Learning') }, tabs.map(function (x) { return h('a', { href: x[1], 'aria-current': x[2] === o.tab ? 'page' : null }, x[0]); })) : h('div', { style: 'height:10px' })),
      h('main.bcl-in' + (o.wide ? '.wide' : ''),
        o.crumbs && o.crumbs.length > 1 ? h('nav.bcu-crumbs', { 'aria-label': t('You are here') }, o.crumbs.map(function (c, i) {
          return i === o.crumbs.length - 1 ? h('span', { 'aria-current': 'page' }, c[0]) : [h('a', { href: c[1] }, c[0]), h('span.bcu-sep', { 'aria-hidden': 'true' }, '›')];
        })) : null,
        o.title ? h('div.bcl-title', h('h1.bcu-title', o.title), o.side) : null, o.body));
  };
  B.loading = function (tab) { B.page({ tab: tab, body: h('p.bcl-hint', t('Loading…')) }); };

  /* ---- addresses: #/ , #/take/12 , #/live/3 , #/manage , #/manage/5/learners ---- */

  var leave = null;
  /** A screen that has something running or unsaved sets this; it is called when the person goes elsewhere. */
  B.onLeave = function (fn) { leave = fn; };
  B.token = 0;

  function route() {
    var p = location.hash.replace(/^#\/?/, '').split('/').filter(Boolean).map(decodeURIComponent);
    var tok = ++B.token, left = leave && leave();   // what was being edited is saved before the next screen reads it
    leave = null;
    // English / Français reloads the page: come back to the same place
    document.querySelectorAll('.bcu-lang a').forEach(function (a) { a.href = a.href.split('#')[0] + location.hash; });
    var name = p[0] || 'home';
    var s = B.screens[name] || B.screens.home;
    B.loading(name === 'manage' ? 'manage' : 'learn');
    Promise.resolve(left).then(function () { if (tok === B.token) return s(p.slice(1), function () { return tok === B.token; }); }).catch(function (e) {
      if (tok !== B.token) return;
      B.page({ tab: name === 'manage' ? 'manage' : 'learn', body: h('div.bcu-note.bcu-note-bad', e.message || String(e)) });
    });
    window.scrollTo(0, 0);
  }
  B.start = function () { window.addEventListener('hashchange', route); route(); };
  B.reload = route;
})();
