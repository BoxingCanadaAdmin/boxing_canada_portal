/* Boxing Canada Athlete Review: the ring map, drawn live beside the bout video from the positions the analysis saved
   (cfg.map, see BCAR_View::map). Nothing is played: at every moment it is drawn for the time the bout video is at, so
   it follows play, pause, jumps and slow motion by itself. Vector graphics, 1280 x 720 units, the same layout as the
   animations that used to be video files. Built on window.BCARReview (review.js). */
(function () {
  'use strict';
  var R = window.BCARReview, host = document.getElementById('bcar-map');
  if (!R || !host || !R.cfg.map) return;
  var M = R.cfg.map, t = R.t, NS = 'http://www.w3.org/2000/svg';
  var S = 620, X0 = 60, Y0 = 50, PX = 740, CX1 = PX + 400, CX2 = PX + 490, K = S / M.ring;   // the ring's square, the text's left edge, the two columns of counts
  var C = { bg: '#14171C', canvas: '#222830', grid: '#343C46', rope: '#D6DBE1', ink: '#ECEFF3', muted: '#969EA8', grey: '#6E757E', red: '#E03131', blue: '#338AED', ref: '#FFFFFF', flash: '#FFD400' };
  var TRAIL = 1.6, FLASH = 0.24, WHO = ['ref', 'blue', 'red'], stats = !!M.stats;

  function make(tag, a, into) { var e = document.createElementNS(NS, tag), k; for (k in a) e.setAttribute(k, a[k]); if (into) into.appendChild(e); return e; }
  function write(x, y, size, s, o) {   // y is the middle of the line
    o = o || {};
    var e = make('text', { x: x, y: y, 'font-size': size, fill: o.fill || C.ink, 'text-anchor': o.at || 'start', 'dominant-baseline': 'central' }, o.into || svg);
    if (o.bold) e.setAttribute('font-weight', '700');
    e.textContent = s; return e;
  }
  function set(e, k, v) { if (e['_' + k] !== v) { e['_' + k] = v; e.setAttribute(k, v); } }
  function say(e, s) { if (e._s !== s) { e._s = s; e.textContent = s; } }
  function show(e, on) { set(e, 'visibility', on ? 'visible' : 'hidden'); }
  function ft(x) { var s = Number(x).toFixed(1); return R.cfg.lang === 'fr' ? s.replace('.', ',') : s; }
  function ms(s) { return Math.floor(s / 60) + ':' + ('0' + Math.floor(s % 60)).slice(-2); }
  function hms(s) { s = Math.floor(s); return s >= 3600 ? Math.floor(s / 3600) + ':' + ('0' + Math.floor(s % 3600 / 60)).slice(-2) + ':' + ('0' + s % 60).slice(-2) : ('0' + Math.floor(s / 60)).slice(-2) + ':' + ('0' + s % 60).slice(-2); }
  /* how many values of the sorted list a are at or before x */
  function upto(a, x) { var i = 0, j = a.length, k; while (i < j) { k = (i + j) >> 1; if (a[k] <= x) i = k + 1; else j = k; } return i; }

  /* ---- the data, made ready: per person the moments whose place is known, straight lines between them ---- */
  var rounds = M.rounds.map(function (r) {
    var o = { round: r.round, start: r.start, end: r.end, zero: r.zero, t: r.t.map(function (x) { return r.start + x / 1000; }), p: {}, clear: r.clear, d: r.dist };
    WHO.forEach(function (w) {
      var q = r[w], i; if (!q) return;
      var k = { t: [], x: [], y: [], m: q.m };
      for (i = 0; i < o.t.length; i++) if (q.x[i] !== null && q.y[i] !== null) { k.t.push(o.t[i]); k.x.push(q.x[i] / 100); k.y.push(q.y[i] / 100); }
      if (k.t.length > 1) o.p[w] = k;
    });
    if (o.d) o.d.at = o.d.t.map(function (x) { return r.start + x / 1000; });
    return o;
  });
  var thrown = { red: [], blue: [] };
  (R.cfg.punches || []).forEach(function (p) { thrown[p[1] === 'b' ? 'blue' : 'red'].push(p[0]); });
  thrown.red.sort(function (a, b) { return a - b; }); thrown.blue.sort(function (a, b) { return a - b; });

  function place(k, s) {
    var n = k.t.length, i = upto(k.t, s), f;
    if (i <= 0) return [k.x[0], k.y[0]];
    if (i >= n) return [k.x[n - 1], k.y[n - 1]];
    f = (s - k.t[i - 1]) / (k.t[i] - k.t[i - 1] || 1);
    return [k.x[i - 1] + f * (k.x[i] - k.x[i - 1]), k.y[i - 1] + f * (k.y[i] - k.y[i - 1])];
  }
  /* measured: both samples around the moment were */
  function sure(r, k, s) { var i = Math.max(1, Math.min(upto(r.t, s), r.t.length - 1)); return k.m.charAt(i - 1) === '1' && k.m.charAt(i) === '1'; }
  /* the distance between the boxers: [feet, 1 measured | 2 rough], or null */
  function apart(r, s) {
    var d = r.d, i, a, b, f; if (!d || d.at.length < 2) return null;
    b = Math.max(1, Math.min(upto(d.at, s), d.at.length - 1)); a = b - 1;
    if (d.k[a] && d.k[b] && d.at[b] - d.at[a] < 0.6) { f = Math.max(0, Math.min(1, (s - d.at[a]) / (d.at[b] - d.at[a] || 1))); return [d.d[a] + f * (d.d[b] - d.d[a]), Math.max(d.k[a], d.k[b])]; }
    for (i = 0; i < 2; i++) { f = i ? b : a; if (d.k[f] && Math.abs(s - d.at[f]) < 0.12) return [d.d[f], d.k[f]]; }
    return null;
  }
  function stopped(s) { return (M.stops || []).some(function (q) { return s >= q[0] && s <= q[1]; }); }
  /* the round clock: fitted to the broadcast's own clock when that could be read, otherwise what is left to box */
  function clock(r, s) {
    if (r.zero !== null && r.zero !== undefined) return Math.min(Math.round(r.end - r.start), Math.max(0, Math.floor(r.zero - s)));
    var left = r.end - s; (M.stops || []).forEach(function (q) { left -= Math.max(0, Math.min(r.end, q[1]) - Math.max(s, q[0])); });
    return Math.max(0, Math.ceil(left - 1e-6));
  }
  function clear(r, w, s) { return !r.clear || !r.clear[w] || r.clear[w].some(function (q) { return s >= q[0] && s < q[1]; }); }

  /* ---- what stands still ---- */
  var svg = make('svg', { viewBox: '0 0 1280 720', role: 'img', 'aria-label': t('Ring map') }), i, x;
  make('rect', { width: 1280, height: 720, fill: C.bg }, svg);
  make('rect', { x: X0, y: Y0, width: S, height: S, fill: C.canvas }, svg);
  for (i = M.grid; i < M.ring - 0.01; i += M.grid) { x = i * K; make('path', { d: 'M' + (X0 + x) + ' ' + (Y0 + 2) + 'V' + (Y0 + S - 2) + 'M' + (X0 + 2) + ' ' + (Y0 + x) + 'H' + (X0 + S - 2), stroke: C.grid }, svg); }
  var clip = make('clipPath', { id: 'bcar-map-ring' }, make('defs', {}, svg)); make('rect', { x: X0, y: Y0, width: S, height: S }, clip);
  var under = make('g', { 'clip-path': 'url(#bcar-map-ring)' }, svg);
  make('rect', { x: X0 - 1, y: Y0 - 1, width: S + 2, height: S + 2, fill: 'none', stroke: C.rope, 'stroke-width': 3 }, svg);
  [['FL', 0, 0], ['FR', 1, 0], ['NR', 1, 1], ['NL', 0, 1]].forEach(function (c) {
    var who = M.corners[c[0]], cx = X0 + c[1] * S, cy = Y0 + c[2] * S;
    make('rect', { x: cx - 11, y: cy - 11, width: 22, height: 22, fill: who ? C[who] : '#F0F0F0', stroke: C.bg, 'stroke-width': 2 }, svg);
    if (who) write(c[1] ? X0 + S - 18 : X0 + 18, c[2] ? Y0 + S + 22 : Y0 - 22, 13, who === 'red' ? t('RED CORNER') : t('BLUE CORNER'), { bold: 1, fill: C[who], at: c[1] ? 'end' : 'start' });
  });
  write(X0 + S / 2, Y0 + S + 22, 15, M.side, { fill: C.muted, at: 'middle' });
  write(X0 + S / 2, Y0 - 22, 13, t('{n} ft × {n} ft ring · grid = {g} ft', { n: M.ring, g: M.grid }), { fill: C.muted, at: 'middle' });
  write(PX, 74, 26, M.title, { bold: 1 }); write(PX, 105, 16, M.event, { fill: C.muted });

  var y = 352, count = {}, distT = null;
  function dot(cx, cy, r, fill) { return make('circle', { cx: cx, cy: cy, r: r, fill: fill, stroke: '#000', 'stroke-width': 2 }, svg); }
  if (stats) { write(PX, y - 34, 12, t('PUNCHES COUNTED'), { bold: 1, fill: C.muted }); write(CX1, y - 34, 12, t('ROUND'), { bold: 1, fill: C.muted, at: 'end' }); write(CX2, y - 34, 12, t('BOUT'), { bold: 1, fill: C.muted, at: 'end' }); }
  ['red', 'blue', 'ref'].forEach(function (w, n) {
    dot(PX + 13, y, 12, C[w]); write(PX + 42, y, 19, w === 'ref' ? t('Referee') : M.who[n]);
    if (stats && w !== 'ref') count[w] = [write(CX1, y, 22, '', { bold: 1, at: 'end' }), write(CX2, y, 22, '', { bold: 1, at: 'end' })];
    y += 40;
  });
  if (stats) {
    make('path', { d: 'M' + (PX + 6) + ' ' + y + 'h14', stroke: '#C8CED6', 'stroke-width': 2 }, svg); dot(PX + 5, y, 5, C.red).setAttribute('stroke-width', 1); dot(PX + 21, y, 5, C.blue).setAttribute('stroke-width', 1);
    write(PX + 42, y - 3, 19, t('Distance between boxers')); distT = write(CX2, y - 3, 22, '', { bold: 1, at: 'end' });
    write(PX + 42, y + 22, 13, t('centre to centre, about ± {n} ft · ≈ rough value in a close-up', { n: M.near === 0.5 ? '½' : M.near }), { fill: C.muted }); y += 58;
    if (M.zones) {
      [[13, 0.22], [9, 0.31], [5, 0.45]].forEach(function (z) { make('circle', { cx: PX + 13, cy: y, r: z[0], fill: C.red, 'fill-opacity': z[1], stroke: C.red, 'stroke-opacity': 0.6 }, svg); });
      write(PX + 42, y - 3, 15, t('Punch range: farthest · most frequent · closest punch'));
      write(PX + 42, y + 17, 13, ['red', 'blue'].filter(function (w) { return M.zones[w]; }).map(function (w) { return t(w === 'red' ? 'red {a} ft' : 'blue {a} ft', { a: M.zones[w].map(ft).join(' · ') }); }).join('\u2003') + '\u2003' + t('between the boxers'), { fill: C.muted }); y += 46;
    }
    dot(PX + 13, y, 12, C.red); make('circle', { cx: PX + 13, cy: y, r: 8, fill: C.flash }, svg); write(PX + 42, y, 15, t('yellow flash = punch thrown'), { fill: C.muted }); y += 30;
    write(PX + 13, y, 15, '12', { bold: 1, fill: C.grey, at: 'middle' }); write(PX + 42, y, 15, t('grey count = no clear view of the arms, not counting'), { fill: C.muted }); y += 30;
  }
  make('circle', { cx: PX + 13, cy: y, r: 11.5, fill: 'none', stroke: C.muted, 'stroke-width': 3 }, svg); write(PX + 42, y, 15, t('hollow = position estimated in a close-up'), { fill: C.muted });

  /* ---- what moves ---- */
  var big = write(PX, 190, 60, '', { bold: 1 }), clockT = write(PX, 260, 48, ''), small = write(PX + 180, 266, 16, '', { fill: C.muted }), head = write(PX, 180, 34, '', { bold: 1 }), sub = write(PX, 226, 20, '');
  var zone = {}, trail = {}, body = {};
  if (M.zones) ['blue', 'red'].forEach(function (w) {
    if (!M.zones[w]) return;
    zone[w] = M.zones[w].map(function (r, n) { return make('circle', { r: r * K, fill: C[w], 'fill-opacity': n === 2 ? 0.14 : 0.1, stroke: C[w], 'stroke-opacity': 0.5 }, under); });
  });
  ['red', 'blue', 'ref'].forEach(function (w) { trail[w] = make('polyline', { fill: 'none', stroke: C[w], 'stroke-width': 2, 'stroke-opacity': 0.45, 'stroke-linejoin': 'round' }, svg); });
  var line = make('line', { stroke: '#C8CED6', 'stroke-width': 2 }, svg);
  WHO.forEach(function (w) { body[w] = { c: make('circle', {}, svg), halo: make('circle', { fill: 'none', stroke: C.flash, 'stroke-width': 2 }, svg), spark: make('circle', { r: 8, fill: C.flash }, svg) }; });
  host.appendChild(svg);

  function put(e, p) { set(e, 'cx', p[0]); set(e, 'cy', p[1]); }
  function draw(s) {
    var r = null, next = null, on = {}, good = {}, i, d, c, n, last;
    for (i = 0; i < rounds.length; i++) { if (s >= rounds[i].start && s < rounds[i].end) r = rounds[i]; if (!next && s < rounds[i].start) next = rounds[i]; }
    [big, clockT, small].forEach(function (e) { show(e, !!r); }); [head, sub].forEach(function (e) { show(e, !r); });
    WHO.forEach(function (w) {
      var k = r && r.p[w], b = body[w], p, ok, pts, a, g;
      show(b.c, !!k); show(trail[w], !!k); (zone[w] || []).forEach(function (z) { show(z, !!k); });
      if (!k) { show(b.halo, false); show(b.spark, false); return; }
      p = place(k, s); p = [(X0 + p[0] * K).toFixed(2), (Y0 + p[1] * K).toFixed(2)]; ok = sure(r, k, s); on[w] = p; good[w] = ok;
      put(b.c, p); set(b.c, 'r', ok ? 13 : 12); set(b.c, 'fill', ok ? C[w] : 'none'); set(b.c, 'stroke', ok ? '#000' : C[w]); set(b.c, 'stroke-width', ok ? 2 : 3);
      (zone[w] || []).forEach(function (z) { put(z, p); });
      for (pts = [], a = Math.max(r.start, s - TRAIL); a < s; a += 0.1) { g = place(k, a); pts.push((X0 + g[0] * K).toFixed(1) + ',' + (Y0 + g[1] * K).toFixed(1)); }
      pts.push(p.join(',')); set(trail[w], 'points', pts.join(' '));
      last = -1; if (stats && thrown[w]) { n = upto(thrown[w], s); if (n && s - thrown[w][n - 1] < FLASH && thrown[w][n - 1] >= r.start) last = (s - thrown[w][n - 1]) / FLASH; }
      show(b.halo, last >= 0); show(b.spark, last >= 0);
      if (last >= 0) { put(b.halo, p); put(b.spark, p); set(b.halo, 'r', (16 + 9 * last).toFixed(1)); }
    });
    d = r && stats ? apart(r, s) : null;
    c = !!(d && d[1] === 1 && good.red && good.blue); show(line, c);
    if (c) { set(line, 'x1', on.red[0]); set(line, 'y1', on.red[1]); set(line, 'x2', on.blue[0]); set(line, 'y2', on.blue[1]); }
    if (r) {
      say(big, t('ROUND {n}', { n: r.round })); say(clockT, ms(clock(r, s))); say(small, stopped(s) ? t('clock stopped') : t('source video {t}', { t: hms(s) }));
    } else if (next) {
      say(head, next === rounds[0] ? t('Before the bout') : t('Between rounds')); say(sub, t('Round {n} starts in {t}', { n: next.round, t: ms(Math.ceil(next.start - s)) }));
    } else { say(head, t('After the bout')); say(sub, M.result || ''); }
    if (stats) {
      ['red', 'blue'].forEach(function (w) {
        var all = upto(thrown[w], s), from = r ? upto(thrown[w], r.start - 1e-6) : 0, ink = !r || clear(r, w, s) ? C.ink : C.grey;
        say(count[w][0], r ? String(all - from) : ''); say(count[w][1], String(all)); set(count[w][0], 'fill', ink); set(count[w][1], 'fill', ink);
      });
      // four times a second is as fast as the number can be read
      if (!d !== !distT._has || Math.abs(s - (distT._t || 0)) >= 0.25) { distT._t = s; distT._has = !!d; say(distT, !d ? '–' : (d[1] === 2 ? '≈ ' : '') + ft(d[0]) + ' ' + t('ft')); set(distT, 'fill', d && d[1] === 1 ? C.ink : C.grey); }
    }
    svg.setAttribute('data-t', s.toFixed(2));
  }

  /* The bout video says its time only now and then, so the map keeps a clock of its own that runs at the video's speed
     and leans towards what the video says; a jump, or being off by more than a third of a second, is followed at once. */
  var at = null, before = 0;
  function frame(now) {
    var y = R.sync(), drag = R.dragging(), want = drag !== null ? drag : y ? y.live() : R.lo(), dt = Math.min(0.25, (now - before) / 1000), run = drag === null && y && y.moving();
    before = now;
    if (at === null || !run || Math.abs(want - at) > 0.35) at = want;
    else { at += dt * y.speed(); at += (want - at) * Math.min(1, dt * 3); }
    if (frame.last !== at) { frame.last = at; draw(at); }
    window.requestAnimationFrame(frame);
  }
  window.requestAnimationFrame(frame);
})();
