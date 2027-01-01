/* Boxing Canada Athlete Review: the list's search, and the review page. The bout video and the animation are two
   YouTube players; sync.js keeps them in step, this file is the one set of controls and what the page shows.
   The words come from the page (English, or French from class-bcar-text.php). */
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
  function draw() {
    all('.bcar-mark').forEach(function (e) { e.remove(); });
    if (!dur) return;
    function mark(cls, at, width) {
      var e = document.createElement('div'); e.className = 'bcar-mark ' + cls; e.style.left = Math.max(0, Math.min(100, at / dur * 100)) + '%';
      if (width) e.style.width = Math.max(0, width / dur * 100) + '%';
      track.insertBefore(e, fill);
    }
    (cfg.rounds || []).forEach(function (r) { mark('bcar-band', r.start, r.end - r.start); });
    (cfg.punches || []).forEach(function (p) { mark(p[1] === 'b' ? 'bcar-tick bcar-b' : 'bcar-tick bcar-r', p[0]); });
    (cfg.stepins || []).forEach(function (s) { mark('bcar-ref', s); });
    seek.setAttribute('aria-valuemax', Math.round(dur));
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
    var at = drag !== null ? drag : i.time, w = where(at), pct = dur ? Math.max(0, Math.min(100, at / dur * 100)) : 0;
    put('time', timeL, fmt(at) + (dur ? ' / ' + fmt(dur) : ''));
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

  function player(id, video, main) {
    var vars = main ? { playsinline: 1, rel: 0 } : { playsinline: 1, rel: 0, controls: 0, disablekb: 1, fs: 0, iv_load_policy: 3, mute: 1 };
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
    sync = new window.BCARSync(players.main, players.anim || null, { onTick: paint }).start();
    dur = sync.duration() || dur; draw();
    var rates = []; try { rates = players.main.getAvailablePlaybackRates() || []; } catch (e) {}
    all('.bcar-rate option').forEach(function (o) { if (rates.length && rates.indexOf(parseFloat(o.value)) < 0) o.remove(); });
    all('.bcar-back, .bcar-play, .bcar-fwd, .bcar-goto, .bcar-rate').forEach(function (b) { b.disabled = false; });
    root.classList.add('bcar-ready');
  }

  /* ---- the one set of controls ---- */
  playB.addEventListener('click', function () { if (sync) sync.toggle(); });
  $('.bcar-back').addEventListener('click', function () { if (sync) sync.step(-5); });
  $('.bcar-fwd').addEventListener('click', function () { if (sync) sync.step(5); });
  rateS.addEventListener('change', function () { if (sync) sync.setRate(parseFloat(rateS.value)); });
  all('.bcar-goto').forEach(function (b) { b.addEventListener('click', function () { if (sync) sync.seek(parseFloat(b.getAttribute('data-t'))); }); });
  all('.bcar-at').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!sync) return;
      sync.seek(parseFloat(b.getAttribute('data-t'))); sync.play();
      if (stage.scrollIntoView) stage.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  });

  function at(ev) { var r = track.getBoundingClientRect(); return dur ? Math.max(0, Math.min(1, (ev.clientX - r.left) / Math.max(1, r.width))) * dur : 0; }
  seek.addEventListener('pointerdown', function (ev) {
    if (!sync || !dur || (ev.button !== undefined && ev.button > 0)) return;
    drag = at(ev); try { seek.setPointerCapture(ev.pointerId); } catch (e) {}
    paint(sync.info); ev.preventDefault(); seek.focus();
  });
  seek.addEventListener('pointermove', function (ev) { if (drag !== null) { drag = at(ev); paint(sync.info); } });
  function drop(ev) { if (drag === null) return; var to = ev.type === 'pointerup' ? at(ev) : null; drag = null; if (to !== null) sync.seek(to); paint(sync.info); }
  seek.addEventListener('pointerup', drop); seek.addEventListener('pointercancel', drop);
  seek.addEventListener('keydown', function (ev) {
    if (!sync) return;
    var k = ev.key, d = k === 'ArrowRight' || k === 'ArrowUp' ? 5 : k === 'ArrowLeft' || k === 'ArrowDown' ? -5 : k === 'PageUp' ? 30 : k === 'PageDown' ? -30 : 0;
    if (d) sync.step(d); else if (k === 'Home') sync.seek(0); else if (k === 'End') sync.seek(dur); else if (k === ' ' || k === 'Enter') sync.toggle(); else return;
    ev.preventDefault(); ev.stopPropagation();
  });
  document.addEventListener('keydown', function (ev) {
    var el = ev.target, tag = el && el.tagName;
    if (!sync || ev.altKey || ev.ctrlKey || ev.metaKey || tag === 'INPUT' || tag === 'SELECT' || tag === 'TEXTAREA' || tag === 'BUTTON' || tag === 'A' || (el && el.isContentEditable)) return;
    if (ev.key === ' ' || ev.key === 'k') sync.toggle(); else if (ev.key === 'ArrowLeft') sync.step(-5); else if (ev.key === 'ArrowRight') sync.step(5); else return;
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

  draw();
  paint({ time: 0, playing: false, inStep: true });
  api(function () {
    players.main = player('bcar-p1', cfg.main, true);
    if (cfg.anim) players.anim = player('bcar-p2', cfg.anim, false);
  });
})();
