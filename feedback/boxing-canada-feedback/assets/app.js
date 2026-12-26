/* Boxing Canada Feedback: shared pieces (elements, server calls, addresses) and the start of the app for staff. */
(function () {
  'use strict';
  var C = window.BCFB_CFG;
  var B = window.BCFB = { cfg: C, screens: {} };
  var fr = C.lang === 'fr';
  B.fr = fr;

  /** Text in the page's language. English is the key; {x} is filled from vars. */
  B.t = function (s, vars) {
    var out = fr && window.BCFB_FR[s] || s;
    if (fr && !window.BCFB_FR[s] && window.console) console.warn('No French for: ' + s);
    return vars ? out.replace(/\{(\w+)\}/g, function (m, k) { return k in vars ? vars[k] : m; }) : out;
  };
  /** A text with a French version: o.title / o.title_fr. The other language stands in for a missing one. */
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

  /** Replaces what is in an element; takes the same children as B.h. */
  B.put = function (e) {
    var kids = B.h('div', [].slice.call(arguments, 1));
    e.replaceChildren.apply(e, [].slice.call(kids.childNodes));
  };

  B.id = function () { return 'x' + Math.random().toString(36).slice(2, 11); };

  /* ---- server ---- */

  function send(method, path, body, again) {
    var o = { method: method, credentials: 'same-origin', headers: C.nonce ? { 'X-WP-Nonce': C.nonce } : {} };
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
            if (!x.nonce && path.indexOf('/fill/') !== 0) throw new Error(t('You have been signed out. Reload the page to sign in again.'));
            C.nonce = x.nonce;
            return send(method, path, body, true);
          });
        }
        var e = new Error(d.message ? t(d.message) : t('Something went wrong on the website. Try again.'));
        e.status = r.status; e.key = d.message; e.data = d.data || {};
        throw e;
      });
    });
  }
  B.api = function (method, path, body) { return send(method, path, body).then(function (r) { return r.json(); }); };

  /* ---- small interface pieces ---- */

  var toastBox;
  B.toast = function (text, bad) {
    if (!toastBox) document.body.appendChild(toastBox = h('div.bcfb-toasts', { role: 'status', 'aria-live': 'polite' }));
    var n = h('div.bcfb-toast' + (bad ? '.bad' : ''), text);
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
      var d = h('dialog.bcfb-ask', h('p', text), h('div.bcfb-row',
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

  /* ---- frame around every screen ---- */

  /** crumbs: [ [label, hash], ... ]; the last one is the page itself. */
  B.page = function (o) {
    var tabs = [[t('Forms'), '#/', 'forms'], [t('Graphs'), '#/graphs', 'graphs']];
    var root = document.getElementById('bcfb');
    root.replaceChildren(
      h('div.bcu-head', h('div.bcu-head-in', h('a.bcu-app', { href: '#/' }, t('Feedback'))),
        tabs.length > 1 ? h('nav.bcu-tabs', { 'aria-label': t('Feedback') }, tabs.map(function (x) { return h('a', { href: x[1], 'aria-current': x[2] === o.tab ? 'page' : null }, x[0]); })) : h('div', { style: 'height:10px' })),
      h('main.bcfb-in' + (o.wide ? '.wide' : ''),
        o.crumbs && o.crumbs.length > 1 ? h('nav.bcu-crumbs', { 'aria-label': t('You are here') }, o.crumbs.map(function (c, i) {
          return i === o.crumbs.length - 1 ? h('span', { 'aria-current': 'page' }, c[0]) : [h('a', { href: c[1] }, c[0]), h('span.bcu-sep', { 'aria-hidden': 'true' }, '›')];
        })) : null,
        o.title ? h('div.bcfb-title', h('h1.bcu-title', o.title), o.side) : null, o.body));
  };
  B.loading = function (tab) { B.page({ tab: tab, body: h('p.bcfb-hint', t('Loading…')) }); };

  /* ---- addresses: #/ , #/form/5 , #/form/5/french , #/graphs , #/graph/new ---- */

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
    B.loading(name.indexOf('graph') === 0 ? 'graphs' : 'forms');
    Promise.resolve(left).then(function () { if (tok === B.token) return s(p.slice(1), function () { return tok === B.token; }); }).catch(function (e) {
      if (tok !== B.token) return;
      B.page({ tab: name.indexOf('graph') === 0 ? 'graphs' : 'forms', body: h('div.bcu-note.bcu-note-bad', e.message || String(e)) });
    });
    window.scrollTo(0, 0);
  }
  B.start = function () { window.addEventListener('hashchange', route); route(); };
  B.reload = route;
})();
