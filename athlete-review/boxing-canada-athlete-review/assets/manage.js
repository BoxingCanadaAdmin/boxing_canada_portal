/* Boxing Canada Athlete Review: /athlete-review/manage/. The connection to the bout-analysis repository, who may see
   the reviews, the bouts (each one's animation link, and whether it shows) and what has been tagged. Talks to bcar/v1.
   The token is typed here and sent once: the server never sends it back. */
(function () {
  'use strict';
  var box = document.getElementById('bcar-manage'), cfgEl = document.getElementById('bcar-config');
  if (!box || !cfgEl) return;
  var cfg = JSON.parse(cfgEl.textContent), T = cfg.t || {}, state = null, note = null, jq = '';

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

    // the bouts, with the boxes for their animations' links: first on the page once there are any
    var b = '';
    b += '<section class="bcu-card" id="m-bouts"><h2>' + esc(t('Bouts')) + ' <span class="bcu-count">' + state.bouts.length + '</span></h2>';
    if (!state.bouts.length) b += '<p>' + esc(t('No bouts yet.')) + '</p>';
    else {
      b += '<p class="bcar-small">' + esc(t('The ring map plays beside the bout video. Bouts analysed since January 2027 have it built in. An older bout needs its animation on YouTube: upload it there as unlisted, then paste its link here.')) + '</p>';
      b += '<div class="bcar-scroll"><table class="bcar-table bcar-bouts bcar-links"><thead><tr><th scope="col">' + esc(t('Bout')) + '</th><th scope="col">' + esc(t('Animation on YouTube')) + '</th><th scope="col">' + esc(t('Ring, in feet')) + '</th><th scope="col">' + esc(t('Shown')) + '</th></tr></thead><tbody>';
      state.bouts.forEach(function (x) {
        b += '<tr data-tag="' + esc(x.tag) + '"><th scope="row"><a href="' + esc(cfg.bout.replace('TAG', x.tag)) + '">' + esc(x.title || x.tag) + '</a><small>' + esc([x.event, x.analysed ? t('Analysed {d}', { d: x.analysed }) : ''].filter(Boolean).join(' · ')) + '</small>';
        b += x.source_video ? '<small><a href="https://www.youtube.com/watch?v=' + esc(x.source_video) + '" target="_blank" rel="noopener">' + esc(t('Bout video on YouTube')) + '</a></small>' : '';
        b += x.live ? '</th><td class="bcar-num">' + esc(t('Not needed: the ring map is drawn on the bout’s page.')) : '</th><td class="bcar-num"><div class="bcar-link"><input class="bcu-field m-anim" aria-label="' + esc(t('Link of the animation on YouTube')) + '" placeholder="https://youtu.be/…" value="' + esc(x.animation_video ? 'https://youtu.be/' + x.animation_video : '') + '" spellcheck="false">';
        if (!x.live) b += '<button type="button" class="bcu-btn bcu-btn-sm m-anim-save">' + esc(t('Save')) + '</button></div>';
        b += x.animation_timeline === 'rounds' && !x.live ? '<small>' + esc(t('Older short animation: it can’t play in step with the video.')) + '</small>' : '';
        b += '</td><td class="bcar-num"><div class="bcar-link"><input class="bcu-field m-ring" inputmode="decimal" autocomplete="off" aria-label="' + esc(t('Size of the ring inside the ropes, in feet')) + '" value="' + esc(size((x.ring_guess || x.ring).ft)) + '"><button type="button" class="bcu-btn bcu-btn-sm m-ring-save">' + esc(x.ring.sure ? t('Save') : t('Confirm')) + '</button></div><small>' + esc(x.ring.sure ? t('Ring size confirmed') : t('Ring not confirmed: {n} ft assumed', { n: size(x.ring.ft) })) + '</small>';
        b += '</td><td class="bcar-num"><button type="button" class="bcu-btn bcu-btn-sm m-show" aria-pressed="' + (x.status === 'shown') + '">' + esc(x.status === 'shown' ? t('Shown: hide it') : t('Hidden: show it')) + '</button></td></tr>';
      });
      b += '</tbody></table></div>';
    }
    b += '</section>';

    if (state.bouts.length) h += b;

    h += '<section class="bcu-card"><h2>' + esc(t('Connection')) + '</h2>';
    h += '<p class="bcar-small">' + esc(t('The bouts are read from the private bout-analysis repository on GitHub. This website only reads it: it needs a token that can read that one repository and nothing else.')) + '</p>';
    h += '<label>' + esc(t('Repository')) + '<input class="bcu-field" id="m-repo" value="' + esc(s.repo) + '" autocomplete="off" spellcheck="false"></label>';
    h += '<label>' + esc(t('GitHub token')) + '<input class="bcu-field" id="m-token" type="password" autocomplete="off" spellcheck="false" placeholder="' + esc(s.has_token ? t('A token is saved. Paste a new one to replace it.') : t('Paste the token here')) + '"></label>';
    h += '<p class="bcar-small">' + esc(t('To make one: on GitHub, open Settings, Developer settings, Personal access tokens, Fine-grained tokens. Choose “Only select repositories” and pick bout-analysis. Under Repository permissions set Contents to “Read-only”. Copy the token and paste it here.')) + '</p>';
    h += '<p class="bcar-small">' + esc(t('To ask for analyses from this page as well, also set Issues to “Read and write”.')) + '</p>';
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

    h += '<section class="bcu-card"><h2>' + esc(t('Who tags the referee')) + '</h2>';
    h += '<p class="bcar-small">' + esc(t('These people open every shown bout, from the same menu or from Officials Programs in the Member Portal, and tag only what the referee did. They don’t see the boxers’ statistics and can’t tag punches, unless they are also in the list above.')) + '</p>';
    h += '<label>' + esc(t('Email addresses of their accounts on this website, one on each line')) + '<textarea class="bcu-field" id="m-referees" spellcheck="false">' + esc((s.referees || []).join('\n')) + '</textarea></label>';
    h += '<div class="bcar-row"><button type="button" class="bcu-btn bcu-btn-primary" id="m-ref-access">' + esc(t('Save')) + '</button></div></section>';

    if (state.judging) {
      h += '<section class="bcu-card" id="m-judging"><h2>' + esc(t('Ask for an analysis')) + ' <span class="bcu-count">' + state.judging.length + '</span></h2>';
      h += '<p class="bcar-small">' + esc(t('The bouts of Judging practice are already on YouTube, with their round times and the judges’ scores. Asking puts a bout in the analysis queue. It shows under Bouts once it is analysed.')) + '</p>';
      if (!state.judging.length) h += '<p>' + esc(t('Judging practice has no videos yet.')) + '</p>';
      else {
        if (state.judging.length > 8) h += '<p class="bcar-find"><input class="bcu-field" type="search" id="m-jq" value="' + esc(jq) + '" placeholder="' + esc(t('Search the videos')) + '" aria-label="' + esc(t('Search the videos')) + '"></p>';
        h += '<div class="bcar-scroll"><table class="bcar-table bcar-bouts"><thead><tr><th scope="col">' + esc(t('Bout')) + '</th><th scope="col">' + esc(t('Video')) + '</th><th scope="col">' + esc(t('Analysis')) + '</th></tr></thead><tbody>';
        state.judging.forEach(function (v) {
          h += '<tr data-find="' + esc(plain(v.title + ' ' + v.who)) + '"><th scope="row">' + esc(v.title) + (v.who ? '<small>' + esc(v.who) + '</small>' : '') + (v.published ? '' : '<small>' + esc(t('Draft in Judging practice')) + '</small>') + '</th>';
          h += '<td class="bcar-num"><a href="https://youtu.be/' + esc(v.yt) + '?t=' + v.at + '" target="_blank" rel="noopener">' + esc(t('YouTube, from {t}', { t: clock(v.at) })) + '</a><small>' + esc(v.rounds === 1 ? t('1 round') : t('{n} rounds', { n: v.rounds })) + '</small></td><td class="bcar-num">';
          if (v.state === 'analysed') h += '<a href="' + esc(cfg.bout.replace('TAG', v.tag)) + '">' + esc(t('Analysed: open it')) + '</a>';
          else if (v.state === 'asked') h += esc(t('Asked {d}', { d: when(v.asked.at) })) + (v.asked.url ? '<small><a href="' + esc(v.asked.url) + '" target="_blank" rel="noopener">' + esc(t('Queue item {n}', { n: v.asked.number })) + '</a></small>' : '');
          else h += '<button type="button" class="bcu-btn bcu-btn-sm m-ask" data-id="' + v.id + '"' + (s.has_token ? '' : ' disabled title="' + esc(t('Save a token first')) + '"') + '>' + esc(t('Ask for an analysis')) + '</button>';
          h += '</td></tr>';
        });
        h += '</tbody></table></div><p class="bcu-note bcu-note-info" id="m-jnone" hidden>' + esc(t('No video matches.')) + '</p>';
      }
      h += '</section>';
    }

    if (!state.bouts.length) h += b;

    if (state.tags) {
      h += '<section class="bcu-card" id="m-tags"><h2>' + esc(t('Tags')) + ' <span class="bcu-count">' + state.tags.tags + '</span></h2>';
      h += '<p class="bcar-small">' + esc(t('On a bout’s page, “Tag punches” lets the people who see the reviews say what each punch was (landed, didn’t land, a feint, not a punch), add the punches the analysis missed and mark the clinches. The analysis learns from these tags.')) + '</p>';
      h += '<p>' + esc(t('Tags: {n} · Bouts tagged: {b} · People tagging: {p}', { n: state.tags.tags, b: state.tags.bouts, p: state.tags.people })) + '</p>';
      h += '<div class="bcar-row"><button type="button" class="bcu-btn" id="m-tags-get"' + (state.tags.tags ? '' : ' disabled') + '>' + esc(t('Download the tags')) + '</button></div></section>';
    }
    if (state.ref_tags) {
      h += '<section class="bcu-card" id="m-ref-tags"><h2>' + esc(t('Referee tags')) + ' <span class="bcu-count">' + state.ref_tags.tags + '</span></h2>';
      h += '<p class="bcar-small">' + esc(t('On a bout’s page, “Tag the referee” lets the people listed for it say what the referee did each time they stepped in, for which boxer and why, and add the step-ins the analysis missed.')) + '</p>';
      h += '<p>' + esc(t('Tags: {n} · Bouts tagged: {b} · People tagging: {p}', { n: state.ref_tags.tags, b: state.ref_tags.bouts, p: state.ref_tags.people })) + '</p>';
      h += '<div class="bcar-row"><button type="button" class="bcu-btn" id="m-ref-tags-get"' + (state.ref_tags.tags ? '' : ' disabled') + '>' + esc(t('Download the referee tags')) + '</button></div></section>';
    }
    h += '<p class="bcar-small">' + esc(t('Version {v}. New versions install by themselves.', { v: state.version })) + '</p>';
    box.innerHTML = h;
    find();
    if (note) { var n = document.getElementById('m-note'); if (n && n.scrollIntoView) n.scrollIntoView({ block: 'nearest' }); }
  }

  function size(ft) { return cfg.lang === 'fr' ? String(ft).replace('.', ',') : String(ft); }
  function val(id) { return document.getElementById(id).value; }
  function plain(x) { return String(x).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, ' ').trim(); }
  function clock(x) { x = Math.max(0, Math.floor(x)); var h = Math.floor(x / 3600), m = Math.floor(x % 3600 / 60), c = ('0' + (x % 60)).slice(-2); return h ? h + ':' + ('0' + m).slice(-2) + ':' + c : m + ':' + c; }
  /* The Judging practice list, narrowed to what was typed. */
  function find() {
    var words = plain(jq).split(' ').filter(Boolean), shown = 0, none = document.getElementById('m-jnone');
    Array.prototype.forEach.call(box.querySelectorAll('#m-judging tbody tr'), function (tr) {
      var hay = tr.getAttribute('data-find') || '', hit = words.every(function (w) { return hay.indexOf(w) >= 0; });
      tr.hidden = !hit; shown += hit ? 1 : 0;
    });
    if (none) none.hidden = shown > 0 || !words.length;
  }
  box.addEventListener('input', function (ev) { if (ev.target && ev.target.id === 'm-jq') { jq = ev.target.value; find(); } });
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
    else if (b.id === 'm-access' || b.id === 'm-ref-access') {
      var open = box.querySelector('input[name="m-open"]:checked');
      // both lists go along, so what was typed in the other one isn't lost
      run(api('POST', '/settings', { viewers: val('m-viewers'), referees: val('m-referees'), open_to: open ? open.value : 'listed' }), function (s) { var n = s.settings[b.id === 'm-access' ? 'viewers' : 'referees'].length; return n === 1 ? t('Saved: 1 person listed.') : t('Saved: {n} people listed.', { n: n }); });
    } else if (b.id === 'm-tags-get' || b.id === 'm-ref-tags-get') {
      // everyone's tags as one file, the same the analysis fetches
      busy(true); note = null;
      api('GET', b.id === 'm-tags-get' ? '/tags/export' : '/referee-tags/export').then(function (j) {
        var a = document.createElement('a'), url = URL.createObjectURL(new Blob([JSON.stringify(j, null, 1)], { type: 'application/json' }));
        a.href = url; a.download = b.id === 'm-tags-get' ? 'athlete-review-tags.json' : 'referee-tags.json'; document.body.appendChild(a); a.click(); a.remove();
        setTimeout(function () { URL.revokeObjectURL(url); }, 2000);
        draw();
      }).catch(function (e) { note = { ok: false, text: e.message }; draw(); });
    } else if (b.classList.contains('m-ask')) {
      run(api('POST', '/judging/' + b.getAttribute('data-id') + '/request', {}), function () { return t('Asked: the bout is in the analysis queue.'); });
    } else if ((row = b.closest('tr[data-tag]'))) {
      tag = row.getAttribute('data-tag');
      if (b.classList.contains('m-anim-save')) run(api('POST', '/bouts/' + tag, { animation: row.querySelector('.m-anim').value }), function () { return t('Saved.'); });
      else if (b.classList.contains('m-ring-save')) run(api('POST', '/bouts/' + tag, { ring_ft: row.querySelector('.m-ring').value }), function () { return t('Saved. The distances of this bout are worked out for that ring.'); });
      else if (b.classList.contains('m-show')) run(api('POST', '/bouts/' + tag, { status: b.getAttribute('aria-pressed') === 'true' ? 'hidden' : 'shown' }), function () { return t('Saved.'); });
    }
  });

  api('GET', '/state').then(function (s) { state = s; draw(); }).catch(function (e) { box.innerHTML = '<p class="bcu-note bcu-note-bad">' + esc(e.message) + '</p>'; });
})();
