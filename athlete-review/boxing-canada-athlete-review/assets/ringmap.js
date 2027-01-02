/* Boxing Canada Athlete Review: the ring map, drawn live beside the bout video from the positions the analysis saved
   (cfg.map, see BCAR_View::map), or in its place the wireframes, chosen with the two buttons under it. Nothing is played: at every moment it is drawn for the time the bout video is at, so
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
  function stopped(s) { return between(M.stops, s); }
  /* the round clock: fitted to the broadcast's own clock when that could be read, otherwise what is left to box */
  function clock(r, s) {
    if (r.zero !== null && r.zero !== undefined) return Math.min(Math.round(r.end - r.start), Math.max(0, Math.floor(r.zero - s)));
    var left = r.end - s; (M.stops || []).forEach(function (q) { left -= Math.max(0, Math.min(r.end, q[1]) - Math.max(s, q[0])); });
    return Math.max(0, Math.ceil(left - 1e-6));
  }
  function between(list, s) { return (list || []).some(function (q) { return s >= q[0] && s <= q[1]; }); }
  function clear(r, w, s) { return !r.clear || !r.clear[w] || r.clear[w].some(function (q) { return s >= q[0] && s < q[1]; }); }

  /* half a circle, turned toward +x: the side a boxer can punch to, which is always drawn toward the other boxer */
  function half(r) { return 'M0 ' + -r + 'A' + r + ' ' + r + ' 0 0 1 0 ' + r + 'Z'; }
  /* which way the other boxer is, in degrees, a little steadied so that it doesn't shake in a clinch */
  function toward(a, b, s) {
    var x = 0, y = 0, i, p, q;
    for (i = -2; i <= 2; i++) { p = place(a, s + i * 0.12); q = place(b, s + i * 0.12); x += q[0] - p[0]; y += q[1] - p[1]; }
    return Math.atan2(y, x) * 180 / Math.PI;
  }
  /* feet from the referee to each boxer, or null while one of the two isn't measured */
  function fromRef(r, s) {
    var f = r && r.p.ref, o = {};
    ['red', 'blue'].forEach(function (w) { var k = r && r.p[w], a, b; o[w] = null; if (f && k && sure(r, f, s) && sure(r, k, s)) { a = place(f, s); b = place(k, s); o[w] = Math.sqrt((a[0] - b[0]) * (a[0] - b[0]) + (a[1] - b[1]) * (a[1] - b[1])); } });
    return o;
  }
  function farText(o, hid) {
    var f = function (v) { return v === null ? '–' : ft(v) + ' ' + t('ft'); };
    return t('to red {a} · to blue {b}', { a: f(o.red), b: f(o.blue) }) + (hid ? ' · ' + t('view blocked') : '');
  }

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
  var far = write(PX + 42, y - 18, 15, '', { fill: C.muted }); y += 20;   // the referee's distance to each boxer
  if (stats) {
    make('path', { d: 'M' + (PX + 6) + ' ' + y + 'h14', stroke: '#C8CED6', 'stroke-width': 2 }, svg); dot(PX + 5, y, 5, C.red).setAttribute('stroke-width', 1); dot(PX + 21, y, 5, C.blue).setAttribute('stroke-width', 1);
    write(PX + 42, y - 3, 19, t('Distance between boxers')); distT = write(CX2, y - 3, 22, '', { bold: 1, at: 'end' });
    write(PX + 42, y + 22, 13, t('centre to centre, about ± {n} ft · ≈ rough value in a close-up', { n: M.near === 0.5 ? '½' : M.near }), { fill: C.muted }); y += 58;
    if (M.zones) {
      [[13, 0.22], [9, 0.31], [5, 0.45]].forEach(function (z) { make('path', { d: half(z[0]), transform: 'translate(' + (PX + 7) + ' ' + y + ')', fill: C.red, 'fill-opacity': z[1], stroke: C.red, 'stroke-opacity': 0.6 }, svg); });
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
    zone[w] = M.zones[w].map(function (r, n) { return make('path', { d: half(r * K), 'class': 'bcar-zone', fill: C[w], 'fill-opacity': n === 2 ? 0.14 : 0.1, stroke: C[w], 'stroke-opacity': 0.5 }, under); });
  });
  ['red', 'blue', 'ref'].forEach(function (w) { trail[w] = make('polyline', { fill: 'none', stroke: C[w], 'stroke-width': 2, 'stroke-opacity': 0.45, 'stroke-linejoin': 'round' }, svg); });
  var line = make('line', { stroke: '#C8CED6', 'stroke-width': 2 }, svg), sight = make('line', { 'class': 'bcar-sight', stroke: '#EAB352', 'stroke-width': 3, 'stroke-dasharray': '8 6' }, svg);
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
      a = zone[w] && r.p[w === 'red' ? 'blue' : 'red'];
      if (zone[w]) { g = 'translate(' + p.join(' ') + ') rotate(' + (a ? toward(k, a, s) : 0).toFixed(1) + ')'; zone[w].forEach(function (z) { set(z, 'transform', g); show(z, !!a); }); }
      for (pts = [], a = Math.max(r.start, s - TRAIL); a < s; a += 0.1) { g = place(k, a); pts.push((X0 + g[0] * K).toFixed(1) + ',' + (Y0 + g[1] * K).toFixed(1)); }
      pts.push(p.join(',')); set(trail[w], 'points', pts.join(' '));
      last = -1; if (stats && thrown[w]) { n = upto(thrown[w], s); if (n && s - thrown[w][n - 1] < FLASH && thrown[w][n - 1] >= r.start) last = (s - thrown[w][n - 1]) / FLASH; }
      show(b.halo, last >= 0); show(b.spark, last >= 0);
      if (last >= 0) { put(b.halo, p); put(b.spark, p); set(b.halo, 'r', (16 + 9 * last).toFixed(1)); }
    });
    d = r && stats ? apart(r, s) : null;
    c = !!(d && d[1] === 1 && good.red && good.blue); show(line, c);
    if (c) { set(line, 'x1', on.red[0]); set(line, 'y1', on.red[1]); set(line, 'x2', on.blue[0]); set(line, 'y2', on.blue[1]); }
    // the referee: how far from each boxer, and the line of sight while one boxer hides the other
    var away = fromRef(r, s), hid = !!r && between(M.hidden, s), back = away.red !== null && away.blue !== null && away.red > away.blue ? 'red' : 'blue', see = hid && on.ref && on[back];
    show(sight, !!see); if (see) { set(sight, 'x1', on.ref[0]); set(sight, 'y1', on.ref[1]); set(sight, 'x2', on[back][0]); set(sight, 'y2', on[back][1]); }
    if (!r || hid !== far._hid || Math.abs(s - (far._t || 0)) >= 0.25) { far._t = s; far._hid = hid; say(far, r ? farText(away, hid) : ''); set(far, 'fill', hid ? '#EAB352' : C.muted); }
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

  /* ---- the wireframes: each person's body points, seen from the camera in the same picture as the bout video. They are
     fetched the first time they are asked for (about 1.5 MB before the server packs them). Between two samples the points
     move in straight lines; at a camera cut they jump. Each camera shot is enlarged to the part people were in. ---- */
  var LIMBS = [[5, 7], [7, 9], [6, 8], [8, 10], [5, 6], [5, 11], [6, 12], [11, 12], [11, 13], [13, 15], [12, 14], [14, 16]];
  var AB = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_', wire = null, view = 'map';
  function unpack(q, n) {   // per sample: 17 points [x, y] (0 to 1) or null, or null for nobody
    var out = [], at = 0, i, j, v, two = function (k) { return AB.indexOf(q.xy.charAt(k)) * 64 + AB.indexOf(q.xy.charAt(k + 1)); };
    for (i = 0; i < n; i++) {
      if (q.on.charAt(i) !== '1') { out.push(null); continue; }
      for (v = [], j = 0; j < 17; j++, at += 4) v.push(two(at) > 4000 ? null : [two(at) / 4000, two(at + 2) / 4000]);
      out.push(v);
    }
    return out;
  }
  function buildWire(P) {
    var W = { aspect: P.size[0] / P.size[1], rounds: [] }, TOP = 84, H = 720 - TOP, x, i;
    M.rounds.forEach(function (r) {
      var q = P.rounds[r.round], o, shots = [0], end; if (!q) return;
      o = { start: r.start, end: r.end, t: q.t.map(function (v) { return r.start + v / 1000; }), shot: [], box: [] };
      WHO.forEach(function (w) { if (q[w]) o[w] = unpack(q[w], q.t.length); });
      shots = shots.concat(q.cut || []);
      shots.forEach(function (a, n) {
        var x0 = 1, x1 = 0, y0 = 1, y1 = 0, z, cx, cy; end = n + 1 < shots.length ? shots[n + 1] : q.t.length;
        for (i = a; i < end; i++) { o.shot.push(n); WHO.forEach(function (w) { ((o[w] || [])[i] || []).forEach(function (k) { if (!k) return; x0 = Math.min(x0, k[0]); x1 = Math.max(x1, k[0]); y0 = Math.min(y0, k[1]); y1 = Math.max(y1, k[1]); }); }); }
        if (x1 <= x0) { x0 = y0 = 0; x1 = y1 = 1; }
        // the scale that fits everyone in this shot (with room for the heads), at most 2.5 times the whole picture
        z = Math.min(1180 / ((x1 - x0) * W.aspect), (H - 90) / (y1 - y0), 2.5 * H); cx = (x0 + x1) / 2; cy = (y0 + y1) / 2;
        o.box.push([640 - cx * W.aspect * z, TOP + H / 2 + 20 - cy * z, W.aspect * z, z]);
      });
      W.rounds.push(o);
    });
    var g = W.svg = make('svg', { viewBox: '0 0 1280 720', role: 'img', 'aria-label': t('Wireframe'), 'class': 'bcar-wire' });
    make('rect', { width: 1280, height: 720, fill: C.bg }, g); make('path', { d: 'M0 ' + TOP + 'H1280', stroke: C.grid }, g);
    W.round = write(36, 42, 34, '', { bold: 1, into: g }); W.sub = write(250, 42, 30, '', { into: g });
    W.n = {}; x = 410;
    if (stats) ['red', 'blue'].forEach(function (w) { make('circle', { cx: x, cy: 42, r: 11, fill: C[w], stroke: '#000', 'stroke-width': 2 }, g); W.n[w] = write(x + 22, 42, 24, '', { bold: 1, into: g }); x += 110; });
    W.far = write(1244, 42, 19, '', { fill: C.muted, at: 'end', into: g });
    W.none = write(640, 400, 24, '', { fill: C.muted, at: 'middle', into: g });
    W.who = {};
    WHO.forEach(function (w) {
      var b = W.who[w] = { g: make('g', { 'data-who': w, fill: 'none', stroke: C[w], 'stroke-width': 7, 'stroke-linecap': 'round', 'stroke-linejoin': 'round' }, g) };
      b.limb = make('path', {}, b.g); b.hand = [0, 1].map(function () { return make('circle', { fill: C[w], stroke: 'none' }, b.g); }); b.head = make('circle', { 'stroke-width': 5 }, b.g);
    });
    host.appendChild(g); return W;
  }
  function person(o, w, s) {   // that person's points at a moment, or null
    var q = o[w], i, a, b, f; if (!q) return null;
    i = Math.max(1, Math.min(upto(o.t, s), q.length - 1)); a = q[i - 1]; b = q[i]; f = Math.max(0, Math.min(1, (s - o.t[i - 1]) / (o.t[i] - o.t[i - 1] || 1)));
    if (o.shot[i - 1] !== o.shot[i] || !a || !b) return f < 0.5 ? a : b;
    return a.map(function (k, n) { var m = b[n]; return k && m ? [k[0] + f * (m[0] - k[0]), k[1] + f * (m[1] - k[1])] : f < 0.5 ? k : m; });
  }
  function drawWire(s) {
    var o = null, r = null, W = wire, any = false, i, box;
    for (i = 0; i < W.rounds.length; i++) if (s >= W.rounds[i].start && s < W.rounds[i].end) o = W.rounds[i];
    rounds.forEach(function (x) { if (s >= x.start && s < x.end) r = x; });
    if (o) { i = Math.max(1, Math.min(upto(o.t, s), o.t.length - 1)); box = o.box[o.shot[s - o.t[i - 1] < o.t[i] - s ? i - 1 : i]]; }
    WHO.forEach(function (w) {
      var b = W.who[w], k = o && person(o, w, s), d = '', face, neck, hip, size, n, hot = false, mid = function (a, c) { return a && c ? [(a[0] + c[0]) / 2, (a[1] + c[1]) / 2] : a || c; }, near;
      show(b.g, !!k); if (!k) return; any = true;
      k = k.map(function (p) { return p && [box[0] + p[0] * box[2], box[1] + p[1] * box[3]]; });
      LIMBS.forEach(function (l) { if (k[l[0]] && k[l[1]]) d += 'M' + k[l[0]][0].toFixed(1) + ' ' + k[l[0]][1].toFixed(1) + 'L' + k[l[1]][0].toFixed(1) + ' ' + k[l[1]][1].toFixed(1); });
      neck = mid(k[5], k[6]); hip = mid(k[11], k[12]); size = neck && hip ? Math.max(24, Math.hypot(neck[0] - hip[0], neck[1] - hip[1])) : 60;
      face = k.slice(0, 5).filter(Boolean); near = face.length ? [face.reduce(function (a, p) { return a + p[0]; }, 0) / face.length, face.reduce(function (a, p) { return a + p[1]; }, 0) / face.length] : null;
      if (near && neck) { n = Math.hypot(near[0] - neck[0], near[1] - neck[1]) || 1; if (n > size * 0.24) d += 'M' + neck[0].toFixed(1) + ' ' + neck[1].toFixed(1) + 'L' + (near[0] + (neck[0] - near[0]) * size * 0.24 / n).toFixed(1) + ' ' + (near[1] + (neck[1] - near[1]) * size * 0.24 / n).toFixed(1); }
      set(b.limb, 'd', d); show(b.head, !!near);
      if (stats && thrown[w]) { n = upto(thrown[w], s); hot = n > 0 && s - thrown[w][n - 1] < FLASH && thrown[w][n - 1] >= o.start; }
      if (near) { put(b.head, [near[0].toFixed(1), near[1].toFixed(1)]); set(b.head, 'r', (size * 0.24).toFixed(1)); set(b.head, 'fill', hot ? C.flash : 'none'); }
      [9, 10].forEach(function (j, h) { var p = k[j], e = b.hand[h]; set(e, 'visibility', p ? 'inherit' : 'hidden'); if (p) { put(e, [p[0].toFixed(1), p[1].toFixed(1)]); set(e, 'r', (w === 'ref' ? 6 : Math.max(8, size * 0.13)).toFixed(1)); } });
    });
    say(W.round, r ? t('ROUND {n}', { n: r.round }) : ''); say(W.sub, r ? ms(clock(r, s)) : '');
    say(W.none, any ? '' : r ? t('No clear view of anyone at this moment') : t('The wireframe shows during the rounds'));
    if (stats) ['red', 'blue'].forEach(function (w) { var all = upto(thrown[w], s); say(W.n[w], r ? String(all - upto(thrown[w], r.start - 1e-6)) : String(all)); set(W.n[w], 'fill', !r || clear(r, w, s) ? C.ink : C.grey); });
    var hid = !!r && between(M.hidden, s);
    if (!r || hid !== W._hid || Math.abs(s - (W._t || 0)) >= 0.25) { W._t = s; W._hid = hid; say(W.far, r ? t('Referee') + ' ' + farText(fromRef(r, s), hid) : ''); set(W.far, 'fill', hid ? '#EAB352' : C.muted); }
    W.svg.setAttribute('data-t', s.toFixed(2));
  }
  var picks = Array.prototype.slice.call(document.querySelectorAll('.bcar-view button')), note = document.querySelector('.bcar-view-note');
  function choose(v) {
    view = v; svg.style.display = v === 'map' ? '' : 'none'; if (wire) wire.svg.style.display = v === 'map' ? 'none' : '';
    picks.forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-view') === v ? 'true' : 'false'); });
    frame.last = null;
  }
  picks.forEach(function (b) {
    b.addEventListener('click', function (ev) {
      var v = b.getAttribute('data-view'); if (ev.detail) b.blur();   // after a press of the mouse, the space bar is the player's again
      if (v === 'map' || wire) { choose(v); return; }
      if (b.disabled) return;
      b.disabled = true; note.textContent = t('Loading…');
      R.caller(M.poses)('GET').then(function (P) { wire = buildWire(P); note.textContent = ''; b.disabled = false; choose('wire'); })
        .catch(function (e) { note.textContent = e.message; b.disabled = false; });
    });
  });

  /* The bout video says its time only now and then, so the map keeps a clock of its own that runs at the video's speed
     and leans towards what the video says; a jump, or being off by more than a third of a second, is followed at once. */
  var at = null, before = 0;
  function frame(now) {
    var y = R.sync(), drag = R.dragging(), want = drag !== null ? drag : y ? y.live() : R.lo(), dt = Math.min(0.25, (now - before) / 1000), run = drag === null && y && y.moving();
    before = now;
    if (at === null || !run || Math.abs(want - at) > 0.35) at = want;
    else { at += dt * y.speed(); at += (want - at) * Math.min(1, dt * 3); }
    if (frame.last !== at) { frame.last = at; if (view === 'wire' && wire) drawWire(at); else draw(at); }
    window.requestAnimationFrame(frame);
  }
  window.requestAnimationFrame(frame);
})();
