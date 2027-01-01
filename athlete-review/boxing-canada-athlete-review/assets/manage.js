/* Boxing Canada Athlete Review: /athlete-review/manage/. The connection to the bout-analysis repository, who may see
   the reviews, and the bouts (each one's animation link, and whether it shows). Talks to bcar/v1.
   The token is typed here and sent once: the server never sends it back. */
(function () {
  'use strict';
  var box = document.getElementById('bcar-manage'), cfgEl = document.getElementById('bcar-config');
  if (!box || !cfgEl) return;
  var cfg = JSON.parse(cfgEl.textContent), T = cfg.t || {}, state = null, note = null;

  function t(s, vars) {
    var out = T[s] || s, k;
    if (cfg.lang === 'fr' && !T[s] && window.console) console.warn('No French for: ' + s);
    for (k in vars || {}) out = out.split('{' + k + '}').join(vars[k]);
    return out;
  }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function when(iso) { var d = new Date(iso); return isNaN(d) ? '' : d.toLocaleString(cfg.lang === 'fr' ? 'fr-CA' : 'en-CA', { dateStyle: 'medium', timeStyle: 'short' }); }

  /* One call to the server. A page left open overnight gets a new pass and tries once more. */
  function api(method, path, body, again) {
    return fetch(cfg.rest + path, {
      method: method, credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
      body: body ? JSON.stringify(body) : undefined
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (r.ok) return j;
        if (r.status === 403 && j && j.code === 'rest_cookie_invalid_nonce' && !again) {
          return fetch(cfg.page + (cfg.page.indexOf('?') < 0 ? '?' : '&') + 'fresh=1', { credentials: 'same-origin' }).then(function (x) { return x.json(); }).then(function (n) {
            if (!n.nonce) throw new Error(t('You are signed out. Sign in again, then reload this page.'));
            cfg.nonce = n.nonce; return api(method, path, body, true);
          });
        }
        throw new Error((j && j.message) || t('That didn’t work (error {c}).', { c: r.status }));
      });
    });
  }

  /* An action starts: the buttons wait, and what the last action said goes away. */
  function busy(on) {
    var old = document.getElementById('m-note');
    if (on && old) old.remove();
    Array.prototype.forEach.call(box.querySelectorAll('button'), function (b) { b.disabled = on; });
  }
  function run(promise, done) {
    busy(true); note = null;
    promise.then(function (s) { state = s; note = { ok: true, text: done(s) }; draw(); })
      .catch(function (e) { note = { ok: false, text: e.message }; draw(); });
  }

  function draw() {
    var s = state.settings, h = '';
    if (note) h += '<p class="bcu-note ' + (note.ok ? 'bcu-note-ok' : 'bcu-note-bad') + '" role="status" id="m-note">' + esc(note.text) + '</p>';

    h += '<section class="bcu-card"><h2>' + esc(t('Connection')) + '</h2>';
    h += '<p class="bcar-small">' + esc(t('The bouts are read from the private bout-analysis repository on GitHub. This website only reads it: it needs a token that can read that one repository and nothing else.')) + '</p>';
    h += '<label>' + esc(t('Repository')) + '<input class="bcu-field" id="m-repo" value="' + esc(s.repo) + '" autocomplete="off" spellcheck="false"></label>';
    h += '<label>' + esc(t('GitHub token')) + '<input class="bcu-field" id="m-token" type="password" autocomplete="off" spellcheck="false" placeholder="' + esc(s.has_token ? t('A token is saved. Paste a new one to replace it.') : t('Paste the token here')) + '"></label>';
    h += '<p class="bcar-small">' + esc(t('To make one: on GitHub, open Settings, Developer settings, Personal access tokens, Fine-grained tokens. Choose “Only select repositories” and pick bout-analysis. Under Repository permissions set Contents to “Read-only”. Copy the token and paste it here.')) + '</p>';
    h += '<label class="bcar-check"><input type="checkbox" id="m-auto"' + (s.auto ? ' checked' : '') + '> ' + esc(t('Look for new bouts every hour')) + '</label>';
    h += '<div class="bcar-row"><button type="button" class="bcu-btn bcu-btn-primary" id="m-save">' + esc(t('Save')) + '</button>';
    h += '<button type="button" class="bcu-btn" id="m-import"' + (s.has_token ? '' : ' disabled title="' + esc(t('Save a token first')) + '"') + '>' + esc(t('Import now')) + '</button>';
    h += '<button type="button" class="bcu-btn bcu-btn-quiet" id="m-again"' + (s.has_token ? '' : ' disabled') + '>' + esc(t('Import everything again')) + '</button>';
    if (s.has_token) h += '<button type="button" class="bcu-btn bcu-btn-danger" id="m-clear">' + esc(t('Remove the token')) + '</button>';
    h += '</div>';
    h += '<p class="bcar-small">' + esc(s.has_token ? [state.last ? t('Last import: {d}', { d: when(state.last.at) }) : '', state.next ? t('Next one: {d}', { d: when(state.next) }) : t('The hourly import is off.')].filter(Boolean).join(' · ') : t('No token yet: nothing is imported.')) + '</p>';
    if (state.log && state.log.length) {
      h += '<details><summary>' + esc(t('What the last imports did')) + '</summary><ul class="bcar-log">';
      state.log.forEach(function (l) { h += '<li><time>' + esc(when(l.at)) + '</time>' + esc(l.line) + '</li>'; });
      h += '</ul></details>';
    }
    h += '</section>';

    h += '<section class="bcu-card"><h2>' + esc(t('Who can see the reviews')) + '</h2>';
    h += '<p class="bcar-small">' + esc(t('Everyone has to sign in. The people who manage Athlete review always see every bout. Others see the bouts that are shown.')) + '</p>';
    h += '<label class="bcar-check"><input type="radio" name="m-open" value="listed"' + (s.open_to === 'listed' ? ' checked' : '') + '> ' + esc(t('Only the people listed here')) + '</label>';
    h += '<label class="bcar-check"><input type="radio" name="m-open" value="signed_in"' + (s.open_to === 'signed_in' ? ' checked' : '') + '> ' + esc(t('Everyone with an account on this website')) + '</label>';
    h += '<label>' + esc(t('Email addresses of their accounts on this website, one on each line')) + '<textarea class="bcu-field" id="m-viewers" spellcheck="false">' + esc((s.viewers || []).join('\n')) + '</textarea></label>';
    h += '<div class="bcar-row"><button type="button" class="bcu-btn bcu-btn-primary" id="m-access">' + esc(t('Save')) + '</button></div></section>';

    h += '<section class="bcu-card"><h2>' + esc(t('Bouts')) + ' <span class="bcu-count">' + state.bouts.length + '</span></h2>';
    if (!state.bouts.length) h += '<p>' + esc(t('No bouts yet.')) + '</p>';
    else {
      h += '<p class="bcar-small">' + esc(t('The bout video and the animation play side by side once the animation is on YouTube. Upload it there as unlisted, then paste its link here.')) + '</p>';
      h += '<div class="bcar-scroll"><table class="bcar-table bcar-bouts"><thead><tr><th scope="col">' + esc(t('Bout')) + '</th><th scope="col">' + esc(t('Animation on YouTube')) + '</th><th scope="col">' + esc(t('Shown')) + '</th></tr></thead><tbody>';
      state.bouts.forEach(function (b) {
        h += '<tr data-tag="' + esc(b.tag) + '"><th scope="row"><a href="' + esc(cfg.bout.replace('TAG', b.tag)) + '">' + esc(b.title || b.tag) + '</a><small>' + esc([b.event, b.analysed ? t('Analysed {d}', { d: b.analysed }) : ''].filter(Boolean).join(' · ')) + '</small>';
        h += b.source_video ? '<small><a href="https://www.youtube.com/watch?v=' + esc(b.source_video) + '" target="_blank" rel="noopener">' + esc(t('Bout video on YouTube')) + '</a></small>' : '';
        h += '</th><td class="bcar-num"><div class="bcar-link"><input class="bcu-field m-anim" aria-label="' + esc(t('Link of the animation on YouTube')) + '" placeholder="https://youtu.be/…" value="' + esc(b.animation_video ? 'https://youtu.be/' + b.animation_video : '') + '" spellcheck="false">';
        h += '<button type="button" class="bcu-btn bcu-btn-sm m-anim-save">' + esc(t('Save')) + '</button></div>';
        h += b.animation_timeline === 'rounds' ? '<small>' + esc(t('Older short animation: it can’t play in step with the video.')) + '</small>' : '';
        h += '</td><td class="bcar-num"><button type="button" class="bcu-btn bcu-btn-sm m-show" aria-pressed="' + (b.status === 'shown') + '">' + esc(b.status === 'shown' ? t('Shown: hide it') : t('Hidden: show it')) + '</button></td></tr>';
      });
      h += '</tbody></table></div>';
    }
    h += '</section><p class="bcar-small">' + esc(t('Version {v}. New versions install by themselves.', { v: state.version })) + '</p>';
    box.innerHTML = h;
    if (note) { var n = document.getElementById('m-note'); if (n && n.scrollIntoView) n.scrollIntoView({ block: 'nearest' }); }
  }

  function val(id) { return document.getElementById(id).value; }
  function imported(promise) {
    busy(true); note = null;
    promise.then(function (s) {
      var i = s.import || {}, errs = i.errors || [];
      state = s;
      note = { ok: !!i.ok && !errs.length, text: (i.ok ? t('Import: {a} new, {u} updated, {s} unchanged.', { a: i.added, u: i.updated, s: i.same }) : t('The import did not work.')) + (errs.length ? ' ' + errs.slice(0, 3).join(' ') : '') };
      draw();
    }).catch(function (e) { note = { ok: false, text: e.message }; draw(); });
  }

  box.addEventListener('click', function (ev) {
    var b = ev.target.closest ? ev.target.closest('button') : null, row, tag;
    if (!b || b.disabled) return;
    if (b.id === 'm-save') {
      var body = { repo: val('m-repo'), auto: document.getElementById('m-auto').checked }, tok = val('m-token').trim();
      if (tok) body.token = tok;
      run(api('POST', '/settings', body), function () { return tok ? t('Saved, with the new token.') : t('Saved.'); });
    } else if (b.id === 'm-clear') {
      if (window.confirm(t('Remove the token? Nothing is imported until a new one is saved. The bouts already here stay.'))) run(api('POST', '/settings', { clear_token: true }), function () { return t('The token is removed.'); });
    } else if (b.id === 'm-import') imported(api('POST', '/import', {}));
    else if (b.id === 'm-again') imported(api('POST', '/import', { again: true }));
    else if (b.id === 'm-access') {
      var open = box.querySelector('input[name="m-open"]:checked');
      run(api('POST', '/settings', { viewers: val('m-viewers'), open_to: open ? open.value : 'listed' }), function (s) { var n = s.settings.viewers.length; return n === 1 ? t('Saved: 1 person listed.') : t('Saved: {n} people listed.', { n: n }); });
    } else if ((row = b.closest('tr[data-tag]'))) {
      tag = row.getAttribute('data-tag');
      if (b.classList.contains('m-anim-save')) run(api('POST', '/bouts/' + tag, { animation: row.querySelector('.m-anim').value }), function () { return t('Saved.'); });
      else if (b.classList.contains('m-show')) run(api('POST', '/bouts/' + tag, { status: b.getAttribute('aria-pressed') === 'true' ? 'hidden' : 'shown' }), function () { return t('Saved.'); });
    }
  });

  api('GET', '/state').then(function (s) { state = s; draw(); }).catch(function (e) { box.innerHTML = '<p class="bcu-note bcu-note-bad">' + esc(e.message) + '</p>'; });
})();
