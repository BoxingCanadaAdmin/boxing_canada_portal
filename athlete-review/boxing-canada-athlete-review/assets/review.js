/* Boxing Canada Athlete Review: the list's search, and the review page. The bout video and the animation are two
   YouTube players; sync.js keeps them in step, this file is the one set of controls and what the page shows.
   The words come from the page (English, or French from class-bcar-text.php). Tagging (tagging.js for the
   punches, referee.js for the referee) builds on
   window.BCARReview, at the end of this file. */
(function () {
  'use strict';

  /* ---- the list: search as you type ---- */
  var q = document.getElementById('bcar-q');
  if (q) {
    var plain = function (s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, ' ').trim(); };
    q.addEventListener('input', function () {
      var words = plain(q.value).split(' ').filter(Boolean), shown = 0;
      Array.prototype.forEach.call(document.querySelectorAll('.bcar-list > li'), function (li) {
        var hay = li.getAttribute('data-find') || '', hit = words.every(function (w) { return hay.indexOf(w) >= 0; });
        li.hidden = !hit; shown += hit ? 1 : 0;
      });
      var none = document.querySelector('.bcar-none'); if (none) none.hidden = shown > 0;
    });
  }

  /* ---- one bout ---- */
  var root = document.getElementById('bcar-review'), cfgEl = document.getElementById('bcar-config');
  if (!root || !cfgEl) return;
  var cfg; try { cfg = JSON.parse(cfgEl.textContent); } catch (e) { return; }
  if (!cfg.main) return;

  var T = cfg.t || {};
  function t(s, vars) {
    var out = T[s] || s, k;
    if (cfg.lang === 'fr' && !T[s] && window.console) console.warn('No French for: ' + s);
    for (k in vars || {}) out = out.split('{' + k + '}').join(vars[k]);
    return out;
  }
  function $(sel) { return root.querySelector(sel); }
  function all(sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); }
  function fmt(s) { s = Math.max(0, Math.floor(s)); return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2); }

  var stage = $('.bcar-stage'), seek = $('.bcar-seek'), track = $('.bcar-track'), fill = $('.bcar-fill'), knob = $('.bcar-knob'),
      playB = $('.bcar-play'), timeL = $('.bcar-time'), whereL = $('.bcar-where'), rateS = $('.bcar-rate'), msg = $('.bcar-msg'),
      syncL = $('.bcar-sync'), fullB = $('.bcar-full');
  var sync = null, dur = cfg.duration || 0, players = {}, ok = { main: false, anim: !cfg.anim }, drag = null, shown = {}, hint = false;
  var hooks = { draw: [], paint: [], mode: [], ready: [] };   // what tagging.js and referee.js add to the bar and to each tick of the clock

  /* A bout inside a longer video: everything (the bar, the time shown, the jumps) is kept to its part of the video. */
  function lo() { return cfg.span ? cfg.span[0] : 0; }
  function hi() { return cfg.span ? Math.min(cfg.span[1], dur || cfg.span[1]) : dur; }
  function share(s) { var a = lo(), b = hi(); return b > a ? Math.max(0, Math.min(1, (s - a) / (b - a))) : 0; }
  /* One picture of the video back or forward. It pauses, and aims at the middle of the picture so that rounding can't land
     on the one before or after. While the player is still on its way, the next press counts on from where it is going. */
  var aim = null;
  function frame(by) {
    if (!sync) return;
    var fps = cfg.fps || 30, now = Date.now(), from = aim && now - aim.at < 1200 && Math.abs(sync.time() - aim.t) < 1 ? aim.t : sync.live();
    if (sync.info.playing) { sync.pause(); }
    var t = Math.max(lo(), Math.min((Math.floor(from * fps + 0.01) + by + 0.5) / fps, hi() || Infinity));
    aim = { t: t, at: now }; sync.seek(t);
  }
  function go2(s) { aim = null; if (sync) sync.seek(Math.max(lo(), Math.min(s, hi() || s))); }

  /* Between rounds the animation has nothing to show, so its window is covered with the round's figures: a row for each
     measure, the red boxer's bar growing to the left and the blue boxer's to the right, each row on its own scale. */
  var over = $('.bcar-over'), overNow = -1;
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; }
  function panel(s) {
    var ps = cfg.panels || [], i, n = -1;
    for (i = 0; i < ps.length; i++) if (s >= ps[i].from && s < ps[i].to) n = i;
    if (!over || n === overNow) return;
    overNow = n; over.hidden = n < 0; over.textContent = '';
    if (n < 0) return;
    var p = ps[n], head = el('div', 'bcar-over-head'), rows = el('div', 'bcar-over-rows');
    head.appendChild(el('span', 'bcar-over-red', cfg.names[0])); head.appendChild(el('strong', '', p.title)); head.appendChild(el('span', 'bcar-over-blue', cfg.names[1]));
    p.rows.forEach(function (r) {
      var max = Math.max(r.r, r.b, 1e-9), row = el('div', 'bcar-over-row'), left = el('div', 'bcar-over-l'), right = el('div', 'bcar-over-r'), a = el('i'), b = el('i');
      a.style.width = Math.round(r.r / max * 100) + '%'; b.style.width = Math.round(r.b / max * 100) + '%';
      var ta = el('span', 'bcar-over-t'), tb = el('span', 'bcar-over-t'); ta.appendChild(a); tb.appendChild(b);
      left.appendChild(el('b', '', r.rs)); left.appendChild(ta); right.appendChild(tb); right.appendChild(el('b', '', r.bs));
      row.appendChild(el('div', 'bcar-over-label', r.label)); row.appendChild(left); row.appendChild(right); rows.appendChild(row);
    });
    over.appendChild(head); over.appendChild(rows);
    if (p.note) over.appendChild(el('p', 'bcar-over-note', p.note));
    over.setAttribute('role', 'group'); over.setAttribute('aria-label', p.title);
  }

  function say(text, link) {
    hint = false;
    msg.textContent = text || '';
    if (text && link) {
      var a = document.createElement('a'); a.href = link; a.target = '_blank'; a.rel = 'noopener'; a.textContent = t('Watch it on YouTube');
      msg.appendChild(document.createTextNode(' ')); msg.appendChild(a);
    }
    msg.hidden = !text;
  }

  /* The bar: a band for each round, a tick for each punch (red above, blue below), a marker where the referee stepped in. */
  function mark(cls, at, width) {
    if (!dur || at + (width || 0) < lo() || at > hi()) return null;
    var e = document.createElement('div'); e.className = 'bcar-mark ' + cls; e.style.left = share(at) * 100 + '%';
    if (width) e.style.width = Math.max(0, (share(at + width) - share(at)) * 100) + '%';
    track.insertBefore(e, fill);
    return e;
  }
  function draw() {
    all('.bcar-mark').forEach(function (e) { e.remove(); });
    if (!dur) return;
    (cfg.rounds || []).forEach(function (r) { mark('bcar-band', r.start, r.end - r.start); });
    (cfg.punches || []).forEach(function (p, n) { var e = mark(p[1] === 'b' ? 'bcar-tick bcar-b' : 'bcar-tick bcar-r', p[0]); if (e) e.setAttribute('data-i', n); });
    (cfg.stepins || []).forEach(function (s, n) { var e = mark('bcar-ref', s); if (e) e.setAttribute('data-i', n); });
    seek.setAttribute('aria-valuemin', Math.round(lo())); seek.setAttribute('aria-valuemax', Math.round(hi()));
    hooks.draw.forEach(function (f) { f(); });
  }

  function where(s) {
    var rs = cfg.rounds || [], i;
    for (i = 0; i < rs.length; i++) if (s >= rs[i].start && s < rs[i].end) return { round: rs[i].round, text: t('Round {n}', { n: rs[i].round }) };
    if (!rs.length) return { round: 0, text: '' };
    if (s < rs[0].start) return { round: 0, text: t('Before the bout') };
    if (s >= rs[rs.length - 1].end) return { round: 0, text: t('After the bout') };
    return { round: 0, text: t('Break') };
  }

  function put(key, el, value, attr) {
    if (!el || shown[key] === value) return;
    shown[key] = value;
    if (attr) el.setAttribute(attr, value); else el.textContent = value;
  }

  function paint(i) {
    if (!dur && sync) { dur = sync.duration(); if (dur) draw(); }
    var at = drag !== null ? drag : i.time, w = where(at), pct = dur ? share(at) * 100 : 0;
    put('time', timeL, fmt(at - lo()) + (dur ? ' / ' + fmt(hi() - lo()) : ''));
    panel(at);
    if (cfg.span && i.playing && drag === null && i.time >= cfg.span[1] && sync) sync.pause();   // the next bout of the video is not this one
    put('where', whereL, w.text);
    put('play', playB, i.playing ? t('Pause') : t('Play'));
    put('now', seek, String(Math.round(at)), 'aria-valuenow');
    put('text', seek, fmt(at) + (w.text ? ', ' + w.text : ''), 'aria-valuetext');
    if (shown.pct !== pct) { shown.pct = pct; fill.style.width = pct + '%'; knob.style.left = pct + '%'; }
    if (shown.round !== w.round) {
      shown.round = w.round;
      all('.bcar-goto').forEach(function (b, n) { if ((cfg.rounds[n] || {}).round === w.round) b.setAttribute('aria-current', 'true'); else b.removeAttribute('aria-current'); });
    }
    if (syncL) {
      var state = !players.anim ? '' : !i.playing ? '' : i.inStep ? t('in step') : t('catching up');
      if (shown.sync !== state) { shown.sync = state; syncL.textContent = state; syncL.className = 'bcar-sync' + (state && !i.inStep ? ' bcar-sync-off' : ''); }
    }
    if (i.playing && hint) say('');
    hooks.paint.forEach(function (f) { f(i); });
  }

  /* ---- YouTube ---- */
  function api(then) {
    if (window.YT && window.YT.Player) return then();
    var before = window.onYouTubeIframeAPIReady;
    window.onYouTubeIframeAPIReady = function () { if (typeof before === 'function') before(); then(); };
    var s = document.createElement('script'); s.src = 'https://www.youtube.com/iframe_api'; s.async = true;
    s.onerror = function () { say(t('YouTube could not be reached, so the videos can’t play. Check the connection and load the page again.'), cfg.watch); };
    document.head.appendChild(s);
  }

  function failed(main, code) {
    if (!main) {
      // the animation can't play: carry on with the bout video alone
      if (sync) sync.alone();
      delete players.anim; stage.classList.add('bcar-one');
      say(t('The ring-map animation can’t be played here (YouTube error {c}), so the bout video plays alone.', { c: code }));
      ok.anim = true; if (!sync && ok.main) go();
      return;
    }
    var why = code === 101 || code === 150 ? t('The owner of this video doesn’t allow it to play on other websites.')
      : code === 100 ? t('This video was removed or made private.')
      : code === 153 ? t('YouTube refused to play the video here because this page did not say which website it is (error 153). A privacy setting or plugin may be hiding it.')
      : t('YouTube could not play this video (error {c}).', { c: code });
    say(why, cfg.watch);
  }

  /* The animation of a bout inside a longer video starts at that bout: its time 0 is the video's time cfg.offset. */
  function shifted(p, off) {
    if (!off) return p;
    var w = {};
    ['getPlayerState', 'getPlaybackRate', 'getAvailablePlaybackRates', 'playVideo', 'pauseVideo', 'setPlaybackRate'].forEach(function (k) { w[k] = function (a, b) { return p[k](a, b); }; });
    w.getCurrentTime = function () { return p.getCurrentTime() + off; };
    w.getDuration = function () { var d = p.getDuration(); return d > 0 ? d + off : d; };
    w.seekTo = function (t, ahead) { return p.seekTo(Math.max(0, t - off), ahead); };
    return w;
  }

  function player(id, video, main) {
    var vars = main ? { playsinline: 1, rel: 0 } : { playsinline: 1, rel: 0, controls: 0, disablekb: 1, fs: 0, iv_load_policy: 3, mute: 1 };
    if (main && cfg.span) vars.start = Math.floor(cfg.span[0]);
    vars.origin = location.origin;
    return new window.YT.Player(id, {
      videoId: video, width: '100%', height: '100%', playerVars: vars,
      events: {
        onReady: function (e) {
          if (!main) { try { e.target.mute(); } catch (x) {} }
          var f = e.target.getIframe && e.target.getIframe(); if (f) f.setAttribute('title', main ? t('Bout video') : t('Ring map'));
          ok[main ? 'main' : 'anim'] = true; if (!sync && ok.main && ok.anim) go();
        },
        onError: function (e) { failed(main, e.data); },
        onAutoplayBlocked: function () {
          if (main) say(t('Your browser did not let the video start from here. Press play in the bout video itself.'));
          else { var sh = $('.bcar-shield'); if (sh) sh.hidden = true; say(t('Your browser did not let the ring map start by itself. Press play in the ring map once.')); }
          hint = true;
        }
      }
    });
  }

  function go() {
    sync = new window.BCARSync(players.main, players.anim ? shifted(players.anim, cfg.offset) : null, { onTick: paint }).start();
    dur = sync.duration() || dur; draw();
    if (cfg.span) sync.seek(cfg.span[0]);
    var rates = []; try { rates = players.main.getAvailablePlaybackRates() || []; } catch (e) {}
    all('.bcar-rate option').forEach(function (o) { if (rates.length && rates.indexOf(parseFloat(o.value)) < 0) o.remove(); });
    all('.bcar-back, .bcar-play, .bcar-fwd, .bcar-frame-by, .bcar-goto, .bcar-rate, .bcar-tag-on, .bcar-ref-on').forEach(function (b) { b.disabled = false; });
    root.classList.add('bcar-ready');
    hooks.ready.forEach(function (f) { f(); });
  }

  /* ---- the one set of controls ---- */
  playB.addEventListener('click', function () { aim = null; if (sync) sync.toggle(); });
  all('.bcar-frame-by').forEach(function (b) { b.addEventListener('click', function () { frame(parseInt(b.getAttribute('data-by'), 10)); }); });
  $('.bcar-back').addEventListener('click', function () { if (sync) go2(sync.time() - 5); });
  $('.bcar-fwd').addEventListener('click', function () { if (sync) go2(sync.time() + 5); });
  rateS.addEventListener('change', function () { if (sync) sync.setRate(parseFloat(rateS.value)); });
  all('.bcar-goto').forEach(function (b) { b.addEventListener('click', function () { if (sync) sync.seek(parseFloat(b.getAttribute('data-t'))); }); });
  all('.bcar-at').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!sync) return;
      sync.seek(parseFloat(b.getAttribute('data-t'))); sync.play();
      if (stage.scrollIntoView) stage.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  });

  function at(ev) { var r = track.getBoundingClientRect(); return dur ? lo() + Math.max(0, Math.min(1, (ev.clientX - r.left) / Math.max(1, r.width))) * (hi() - lo()) : 0; }
  seek.addEventListener('pointerdown', function (ev) {
    if (!sync || !dur || (ev.button !== undefined && ev.button > 0)) return;
    drag = at(ev); try { seek.setPointerCapture(ev.pointerId); } catch (e) {}
    paint(sync.info); ev.preventDefault(); seek.focus();
  });
  seek.addEventListener('pointermove', function (ev) { if (drag !== null) { drag = at(ev); paint(sync.info); } });
  function drop(ev) { if (drag === null) return; var to = ev.type === 'pointerup' ? at(ev) : null; drag = null; if (to !== null) go2(to); paint(sync.info); }
  seek.addEventListener('pointerup', drop); seek.addEventListener('pointercancel', drop);
  seek.addEventListener('keydown', function (ev) {
    if (!sync) return;
    var k = ev.key, d = k === 'ArrowRight' || k === 'ArrowUp' ? 5 : k === 'ArrowLeft' || k === 'ArrowDown' ? -5 : k === 'PageUp' ? 30 : k === 'PageDown' ? -30 : 0;
    if (d) go2(sync.time() + d); else if (k === 'Home') go2(lo()); else if (k === 'End') go2(hi()); else if (k === ' ' || k === 'Enter') sync.toggle(); else return;
    ev.preventDefault(); ev.stopPropagation();
  });
  document.addEventListener('keydown', function (ev) {
    var el = ev.target, tag = el && el.tagName;
    if (!sync || ev.altKey || ev.ctrlKey || ev.metaKey || tag === 'INPUT' || tag === 'SELECT' || tag === 'TEXTAREA' || tag === 'BUTTON' || tag === 'A' || (el && el.isContentEditable)) return;
    if (ev.key === ' ' || ev.key === 'k') sync.toggle(); else if (ev.key === 'ArrowLeft') go2(sync.time() - 5); else if (ev.key === 'ArrowRight') go2(sync.time() + 5);
    else if ((ev.key === ',' || ev.key === '.') && !$('.bcar-tagging:not([hidden])')) frame(ev.key === ',' ? -1 : 1);   // while tagging, these keys move a fifth of a second
    else return;
    ev.preventDefault();
  });

  /* Full screen: both players and the controls together, for a projector or a tablet. */
  var goFull = stage.requestFullscreen || stage.webkitRequestFullscreen;
  if (!goFull) fullB.hidden = true;
  fullB.addEventListener('click', function () {
    var on = document.fullscreenElement || document.webkitFullscreenElement;
    if (on) (document.exitFullscreen || document.webkitExitFullscreen).call(document);
    else { var p = goFull.call(stage); if (p && p.catch) p.catch(function () {}); }
  });
  function fullNow() { var on = (document.fullscreenElement || document.webkitFullscreenElement) === stage; stage.classList.toggle('bcar-isfull', on); fullB.textContent = on ? t('Leave full screen') : t('Full screen'); }
  document.addEventListener('fullscreenchange', fullNow); document.addEventListener('webkitfullscreenchange', fullNow);

  /* One call to the server for a kind of tags (c: its address, its pass and where to get a new pass). A page left open
     overnight gets a new pass and tries once more. */
  function caller(c) {
    return function api(method, body, again) {
      return fetch(c.rest, {
        method: method, credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': c.nonce },
        body: body ? JSON.stringify(body) : undefined
      }).then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (j) {
          if (r.ok) return j;
          if (r.status === 403 && j && j.code === 'rest_cookie_invalid_nonce' && !again) {
            return fetch(c.fresh, { credentials: 'same-origin' }).then(function (x) { return x.json(); }).then(function (n) {
              if (!n.nonce) throw new Error(t('You are signed out. Sign in again, then reload this page.'));
              c.nonce = n.nonce; return api(method, body, true);
            });
          }
          throw new Error((j && j.message) || t('That didn’t work (error {c}).', { c: r.status }));
        });
      });
    };
  }
  /* No animation yet: a manager pastes its YouTube link here, and the page comes back with both players. */
  var addF = $('.bcar-addanim');
  if (addF && cfg.link) {
    addF.addEventListener('submit', function (ev) {
      var link = addF.querySelector('input'), b = addF.querySelector('button'), bad = addF.querySelector('.bcu-note');
      ev.preventDefault(); bad.hidden = true;
      if (!link.value.trim()) { link.focus(); return; }
      b.disabled = true;
      caller(cfg.link)('POST', { animation: link.value }).then(function () { window.location.reload(); })
        .catch(function (e) { b.disabled = false; bad.textContent = e.message; bad.hidden = false; });
    });
  }

  /* The size of the ring, which a manager confirms or corrects: the page comes back with the distances worked out again. */
  var ringF = $('.bcar-ringsize');
  if (ringF && cfg.save) {
    ringF.addEventListener('submit', function (ev) {
      var size = ringF.querySelector('input'), b = ringF.querySelector('button'), bad = ringF.querySelector('.bcu-note');
      ev.preventDefault(); bad.hidden = true; b.disabled = true;
      caller(cfg.save)('POST', { ring_ft: size.value }).then(function () { window.location.reload(); })
        .catch(function (e) { b.disabled = false; bad.textContent = e.message; bad.hidden = false; });
    });
  }

  /* A button of a tagging panel, with its key. */
  function button(key, text, cls, fn) {
    var b = el('button', 'bcu-btn bcu-btn-sm' + (cls ? ' ' + cls : ''));
    b.type = 'button'; b.appendChild(el('kbd', '', key)); b.appendChild(el('span', '', text));
    b.addEventListener('click', function (ev) { fn(); if (ev.detail) b.blur(); });   // after a press of the mouse, the space bar is the player's again
    return b;
  }
  /* A key that is not for tagging: a shortcut of the browser, or typed in a field. */
  function typing(ev) {
    var x = ev.target, tag = x && x.tagName;
    return ev.altKey || ev.ctrlKey || ev.metaKey || tag === 'INPUT' || tag === 'SELECT' || tag === 'TEXTAREA' || !!(x && x.isContentEditable);
  }

  /* What tagging.js and referee.js build on: the page's words, the bar and the one set of controls. Only one of their
     panels is open at a time: mode() tells the others which one opens. */
  window.BCARReview = {
    cfg: cfg, root: root, t: t, fmt: fmt, lo: lo, hi: hi, share: share, where: where, mark: mark, go: go2,
    sync: function () { return sync; },
    dragging: function () { return drag; },   // the moment under the finger while the bar is dragged, or null
    redraw: draw, make: el, button: button, caller: caller, typing: typing,
    mode: function (m) { hooks.mode.forEach(function (f) { f(m); }); },
    on: function (what, fn) { if (hooks[what]) hooks[what].push(fn); }
  };

  draw();
  paint({ time: lo(), playing: false, inStep: true });
  api(function () {
    players.main = player('bcar-p1', cfg.main, true);
    if (cfg.anim) players.anim = player('bcar-p2', cfg.anim, false);
  });
})();
