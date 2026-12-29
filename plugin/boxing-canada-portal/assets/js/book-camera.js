/*!
 * Boxing Canada guided document camera.
 *
 *   BCPBookCamera.open({
 *     kind:  'book-bouts',             // what is photographed: sets the shape of the guide (see SHAPES)
 *     title: 'Record of bouts',        // shown at the top
 *     lang:  'en' | 'fr',
 *     many:  true,                     // offer "Next page" after each photo
 *     onPhoto: function (blob, info) { … return a Promise },   // called for every photo kept
 *     onClose: function (count) { … }
 *   });
 *
 * Several times a second it looks at the camera picture and says what to change: more light, less glare, a shadow, too
 * far, too tilted, hold still. When everything is right it takes the photo by itself. The photo is then cut out along
 * the edges of the page, straightened to a fixed size and its lighting evened out, so every page looks the same whoever
 * took it and wherever. Without a camera (or permission) a photo from the phone gets the same checks.
 *
 * Used by the portal (Boxing book) and by the document check of Competitions. No library, nothing is sent anywhere by this file.
 */
(function (root) {
	'use strict';

	/* ------------------------------------------------------------------ What a good photo is */

	// width / height of the page, and the width in pixels of the straightened photo
	var SHAPES = {
		'book-bouts':    { ratio: 1.42, width: 2400, minPx: 1250 },   // the two open pages
		'book-medical':  { ratio: 1.42, width: 2400, minPx: 1100 },
		'book-rest':     { ratio: 1.42, width: 2400, minPx: 1100 },
		'book-id':       { ratio: 0.71, width: 1300, minPx: 600 },    // the page with the photo
		'annual-medical':{ ratio: 0.77, width: 1700, minPx: 900 },    // a letter-size sheet
		'scat':          { ratio: 0.77, width: 1700, minPx: 900 },
		'pregnancy':     { ratio: 0.77, width: 1700, minPx: 900 },
		'other':         { ratio: 0.77, width: 1700, minPx: 900 }
	};

	var LIMITS = {
		dark: 95,        // brightness of the paper (0 to 255) under this: more light
		glare: 0.06,     // part of the paper that is blown out to pure white
		even: 0.5,       // darkest part of the paper / brightest part under this: a shadow
		small: 0.68,     // part of the picture's width or height the page fills
		tilt: 0.80,      // shorter side / longer side of two opposite edges under this: the phone is tilted
		turn: 9,         // degrees the page is turned
		blur: 22,        // sharpness of the ink edges in the straightened photo under this: blurred
		still: 0.012     // how far a corner may move between two looks (part of the width)
	};

	/* ------------------------------------------------------------------ Looking at a picture (also used by the tests) */

	function otsu(hist, total) {
		var sum = 0, sumB = 0, wB = 0, best = 0, at = 128, i;
		for (i = 0; i < 256; i++) { sum += i * hist[i]; }
		for (i = 0; i < 256; i++) {
			wB += hist[i];
			if (!wB) { continue; }
			var wF = total - wB;
			if (!wF) { break; }
			sumB += i * hist[i];
			var d = sumB / wB - (sum - sumB) / wF, v = wB * wF * d * d;
			if (v > best) { best = v; at = i; }
		}
		return at;
	}

	/**
	 * Finds the page in a small picture (about 240 wide) and measures it.
	 * Paper is grey-white: its weakest colour channel is still bright, unlike wood, skin or the blue cover.
	 */
	function look(img) {
		var w = img.width, h = img.height, d = img.data, n = w * h, i, x, y;
		var m = new Uint8Array(n), lum = new Uint8Array(n), hist = new Uint32Array(256);
		for (i = 0; i < n; i++) {
			var r = d[i * 4], g = d[i * 4 + 1], b = d[i * 4 + 2];
			m[i] = Math.min(r, g, b);
			lum[i] = (r * 77 + g * 151 + b * 28) >> 8;
		}
		// writing and thin table lines must not cut the page into pieces: take the brightest of the neighbours, twice
		var a = spread(spread(m, w, h, true), w, h, true);
		a = spread(spread(a, w, h, false), w, h, false);
		for (i = 0; i < n; i++) { hist[a[i]]++; }
		var t = otsu(hist, n);
		// the largest bright area, counting what is near the middle more
		var label = new Int32Array(n), stack = new Int32Array(n), best = null, id = 0, all = [];
		for (var s = 0; s < n; s++) {
			if (label[s] || a[s] <= t) { continue; }
			id++;
			var top = 0, area = 0, near = 0, c = { id: id, tl: null, tr: null, br: null, bl: null, x0: w, x1: 0, y0: h, y1: 0 };
			var v1 = 1e9, v2 = -1e9, v3 = -1e9, v4 = 1e9;
			stack[top++] = s; label[s] = id;
			while (top) {
				var p = stack[--top]; x = p % w; y = (p - x) / w; area++;
				if (x > w * 0.2 && x < w * 0.8 && y > h * 0.2 && y < h * 0.8) { near++; }
				if (x < c.x0) { c.x0 = x; } if (x > c.x1) { c.x1 = x; } if (y < c.y0) { c.y0 = y; } if (y > c.y1) { c.y1 = y; }
				if (x + y < v1) { v1 = x + y; c.tl = [x, y]; }
				if (x + y > v2) { v2 = x + y; c.br = [x, y]; }
				if (x - y > v3) { v3 = x - y; c.tr = [x, y]; }
				if (x - y < v4) { v4 = x - y; c.bl = [x, y]; }
				if (x > 0 && !label[p - 1] && a[p - 1] > t) { label[p - 1] = id; stack[top++] = p - 1; }
				if (x < w - 1 && !label[p + 1] && a[p + 1] > t) { label[p + 1] = id; stack[top++] = p + 1; }
				if (y > 0 && !label[p - w] && a[p - w] > t) { label[p - w] = id; stack[top++] = p - w; }
				if (y < h - 1 && !label[p + w] && a[p + w] > t) { label[p + w] = id; stack[top++] = p + w; }
			}
			c.area = area; c.score = area + near; c.ids = {}; c.ids[id] = true;
			if (area > n * 0.03) { all.push(c); }
			if (!best || c.score > best.score) { best = c; }
		}
		if (!best || best.area < n * 0.04) { return { found: false }; }
		// an open book: the shadow in the fold can split it in two, side by side; they are put together again
		all.forEach(function (c) {
			if (c === best || c.area < best.area * 0.4) { return; }
			var gap = Math.max(c.x0 - best.x1, best.x0 - c.x1), over = Math.min(c.y1, best.y1) - Math.max(c.y0, best.y0);
			if (gap > w * 0.06 || gap < -w * 0.1 || over < 0.7 * Math.min(c.y1 - c.y0, best.y1 - best.y0)) { return; }
			var pick = function (k, f) { if (f(c[k]) > f(best[k])) { best[k] = c[k]; } };
			pick('tl', function (p) { return -p[0] - p[1]; }); pick('br', function (p) { return p[0] + p[1]; });
			pick('tr', function (p) { return p[0] - p[1]; }); pick('bl', function (p) { return p[1] - p[0]; });
			best.area += c.area; best.ids[c.id] = true;
			best.x0 = Math.min(best.x0, c.x0); best.x1 = Math.max(best.x1, c.x1); best.y0 = Math.min(best.y0, c.y0); best.y1 = Math.max(best.y1, c.y1);
		});
		var q = [best.tl, best.tr, best.br, best.bl];
		var side = function (p1, p2) { return Math.hypot(p1[0] - p2[0], p1[1] - p2[1]); };
		var T = side(q[0], q[1]), R = side(q[1], q[2]), B = side(q[2], q[3]), L = side(q[3], q[0]);
		var quadArea = 0;
		for (i = 0; i < 4; i++) { var p1 = q[i], p2 = q[(i + 1) % 4]; quadArea += p1[0] * p2[1] - p2[0] * p1[1]; }
		quadArea = Math.abs(quadArea) / 2;
		var edge = 0;
		q.forEach(function (p3) { if (p3[0] <= 1 || p3[1] <= 1 || p3[0] >= w - 2 || p3[1] >= h - 2) { edge++; } });
		// the light on the paper: its bright level in a grid of 6 x 6 cells, leaving out the outer edge
		var cells = [], white = 0, seen = 0;
		for (var gy = 0; gy < 6; gy++) {
			for (var gx = 0; gx < 6; gx++) {
				var vals = [];
				for (var sy = 0; sy < 8; sy++) {
					for (var sx = 0; sx < 8; sx++) {
						var u = 0.05 + 0.9 * (gx + sx / 8) / 6, v = 0.05 + 0.9 * (gy + sy / 8) / 6;
						var px = Math.round((1 - v) * ((1 - u) * q[0][0] + u * q[1][0]) + v * ((1 - u) * q[3][0] + u * q[2][0]));
						var py = Math.round((1 - v) * ((1 - u) * q[0][1] + u * q[1][1]) + v * ((1 - u) * q[3][1] + u * q[2][1]));
						var k = py * w + px;
						if (k < 0 || k >= n || !best.ids[label[k]]) { continue; }
						vals.push(lum[k]); seen++;
						if (m[k] >= 252) { white++; }
					}
				}
				if (vals.length > 12) { vals.sort(function (e, f) { return e - f; }); cells.push(vals[Math.floor(vals.length * 0.8)]); }
			}
		}
		cells.sort(function (e, f) { return e - f; });
		var deg = Math.atan2(q[1][1] - q[0][1] + q[2][1] - q[3][1], q[1][0] - q[0][0] + q[2][0] - q[3][0]) * 180 / Math.PI;
		return {
			found: true,
			quad: q.map(function (p4) { return [p4[0] / (w - 1), p4[1] / (h - 1)]; }),
			fill: quadArea / n,
			solid: best.area / Math.max(1, quadArea),
			cut: edge,
			tilt: Math.min(T / B, B / T, L / R, R / L),
			turn: Math.abs(deg),
			ratio: (T + B) / Math.max(1, L + R),
			wide: Math.max(T, B) / w,
			high: Math.max(L, R) / h,
			box: [best.x0 / (w - 1), best.y0 / (h - 1), best.x1 / (w - 1), best.y1 / (h - 1)],
			light: cells.length ? cells[Math.floor(cells.length / 2)] : 0,
			even: cells.length > 4 ? cells[1] / Math.max(1, cells[cells.length - 2]) : 1,
			glare: seen ? white / seen : 0
		};
	}

	function spread(a, w, h, max) {
		var out = new Uint8Array(a.length);
		for (var y = 0; y < h; y++) {
			for (var x = 0; x < w; x++) {
				var v = a[y * w + x];
				for (var j = -1; j <= 1; j++) {
					var yy = y + j;
					if (yy < 0 || yy >= h) { continue; }
					for (var i = -1; i <= 1; i++) {
						var xx = x + i;
						if (xx < 0 || xx >= w) { continue; }
						var z = a[yy * w + xx];
						if (max ? z > v : z < v) { v = z; }
					}
				}
				out[y * w + x] = v;
			}
		}
		return out;
	}

	/** How crisp the ink is: the strongest 2 % of brightness steps, compared with the light on the paper. */
	function sharpness(img) {
		var w = img.width, h = img.height, d = img.data, hist = new Uint32Array(1024), n = 0;
		var L = function (p) { return (d[p] * 77 + d[p + 1] * 151 + d[p + 2] * 28) >> 8; };
		var mean = 0;
		for (var y = 1; y < h - 1; y += 1) {
			for (var x = 1; x < w - 1; x += 1) {
				var p = (y * w + x) * 4, c = L(p);
				var v = Math.abs(4 * c - L(p - 4) - L(p + 4) - L(p - w * 4) - L(p + w * 4));
				hist[Math.min(1023, v)]++; n++; mean += c;
			}
		}
		mean = mean / Math.max(1, n);
		var want = n * 0.02, k = 1023, sum = 0;
		while (k > 0 && sum < want) { sum += hist[k]; k--; }
		return 100 * k / Math.max(40, mean);
	}

	/** What to change, most important first; empty when the photo will be good. */
	function problems(m, shape, sharp, moved) {
		var out = [];
		if (!m || !m.found) { return ['find']; }
		if (m.light < LIMITS.dark) { out.push('dark'); }
		if (m.cut > 1) { out.push('cut'); }
		if (Math.max(m.wide, m.high) < LIMITS.small) { out.push('small'); }
		if (shape && ((shape.ratio > 1) !== (m.ratio > 1))) { out.push(shape.ratio > 1 ? 'both' : 'one'); }
		if (m.turn > LIMITS.turn) { out.push('turn'); }
		if (m.tilt < LIMITS.tilt) { out.push('tilt'); }
		if (m.glare > LIMITS.glare) { out.push('glare'); }
		if (m.even < LIMITS.even) { out.push('shadow'); }
		if (moved != null && moved > LIMITS.still) { out.push('still'); }
		if (sharp != null && sharp < LIMITS.blur) { out.push('blur'); }
		return out;
	}

	/* ------------------------------------------------------------------ Straightening the photo */

	/** The 8 numbers that turn a point of the straight page ( 0..1 , 0..1 ) into a point of the photo. */
	function homography(q) {
		var x0 = q[0][0], y0 = q[0][1], x1 = q[1][0], y1 = q[1][1], x2 = q[2][0], y2 = q[2][1], x3 = q[3][0], y3 = q[3][1];
		var dx1 = x1 - x2, dx2 = x3 - x2, sx = x0 - x1 + x2 - x3, dy1 = y1 - y2, dy2 = y3 - y2, sy = y0 - y1 + y2 - y3;
		var den = dx1 * dy2 - dx2 * dy1, g = (sx * dy2 - dx2 * sy) / den, h = (dx1 * sy - sx * dy1) / den;
		return [x1 - x0 + g * x1, x3 - x0 + h * x3, x0, y1 - y0 + g * y1, y3 - y0 + h * y3, y0, g, h];
	}

	/** Can the page be cut out along its four corners? Otherwise the photo is only trimmed around it. */
	function straightens(m) { return m.found && m.cut <= 1 && m.solid > 0.8 && m.solid < 1.1 && m.tilt > 0.7 && m.turn < 20; }

	/**
	 * src: { data, width, height } of the photo. m: what look() found. Returns { data, width, height } of the page:
	 * straight, shape.width wide at most (never enlarged much), with the light evened out.
	 */
	function flatten(src, m, shape) {
		var sw = src.width, sh = src.height, sd = src.data, H, ow, oh, x, y, i;
		if (straightens(m)) {
			var cx = 0, cy = 0;
			m.quad.forEach(function (p) { cx += p[0] / 4; cy += p[1] / 4; });
			// a little wider than the corners found, so nothing written at the edge is lost
			var q = m.quad.map(function (p) { return [clamp(cx + (p[0] - cx) * 1.02, 0, 1) * (sw - 1), clamp(cy + (p[1] - cy) * 1.02, 0, 1) * (sh - 1)]; });
			H = homography(q);
			var tall = (Math.hypot(q[1][0] - q[0][0], q[1][1] - q[0][1]) + Math.hypot(q[2][0] - q[3][0], q[2][1] - q[3][1])) / 2;
			var ratio = m.ratio * sw / sh, pw = tall, ph = (Math.hypot(q[3][0] - q[0][0], q[3][1] - q[0][1]) + Math.hypot(q[2][0] - q[1][0], q[2][1] - q[1][1])) / 2;
			ratio = pw / Math.max(1, ph);
			ow = Math.round(Math.min(shape.width, pw * 1.15)); oh = Math.round(ow / ratio);
		} else {
			var b = m.found ? m.box : [0, 0, 1, 1], pad = 0.02;
			b = [Math.max(0, b[0] - pad), Math.max(0, b[1] - pad), Math.min(1, b[2] + pad), Math.min(1, b[3] + pad)];
			H = homography([[b[0] * (sw - 1), b[1] * (sh - 1)], [b[2] * (sw - 1), b[1] * (sh - 1)], [b[2] * (sw - 1), b[3] * (sh - 1)], [b[0] * (sw - 1), b[3] * (sh - 1)]]);
			ow = Math.round(Math.min(shape.width, (b[2] - b[0]) * sw)); oh = Math.round(ow * ((b[3] - b[1]) * sh) / ((b[2] - b[0]) * sw));
		}
		var limit = Math.max(ow, oh) / 2500;
		if (limit > 1) { ow = Math.round(ow / limit); oh = Math.round(oh / limit); }
		var out = new Uint8ClampedArray(ow * oh * 4);
		for (y = 0; y < oh; y++) {
			var v = y / (oh - 1);
			for (x = 0; x < ow; x++) {
				var u = x / (ow - 1), w = H[6] * u + H[7] * v + 1;
				var fx = clamp((H[0] * u + H[1] * v + H[2]) / w, 0, sw - 1.001), fy = clamp((H[3] * u + H[4] * v + H[5]) / w, 0, sh - 1.001);
				var ix = fx | 0, iy = fy | 0, ax = fx - ix, ay = fy - iy, p = (iy * sw + ix) * 4, r = p + sw * 4, o = (y * ow + x) * 4;
				var k0 = (1 - ax) * (1 - ay), k1 = ax * (1 - ay), k2 = (1 - ax) * ay, k3 = ax * ay;
				for (i = 0; i < 3; i++) { out[o + i] = sd[p + i] * k0 + sd[p + 4 + i] * k1 + sd[r + i] * k2 + sd[r + 4 + i] * k3; }
				out[o + 3] = 255;
			}
		}
		evenLight(out, ow, oh);
		return { data: out, width: ow, height: oh };
	}

	function clamp(v, a, b) { return v < a ? a : v > b ? b : v; }

	/** Shadows and yellow lamps: the paper's own colour is measured in a coarse grid and brought to the same white everywhere. */
	function evenLight(d, w, h) {
		var gw = 24, gh = Math.max(8, Math.round(24 * h / w)), grid = [], gx, gy, c, x, y;
		for (c = 0; c < 3; c++) { grid.push(new Float32Array(gw * gh)); }
		for (gy = 0; gy < gh; gy++) {
			for (gx = 0; gx < gw; gx++) {
				for (c = 0; c < 3; c++) {
					var v = [];
					for (var j = 0; j < 14; j++) {
						for (var i = 0; i < 14; i++) {
							x = Math.min(w - 1, ((gx + i / 14) * w / gw) | 0); y = Math.min(h - 1, ((gy + j / 14) * h / gh) | 0);
							v.push(d[(y * w + x) * 4 + c]);
						}
					}
					v.sort(function (a, b) { return a - b; });
					grid[c][gy * gw + gx] = Math.max(70, v[Math.floor(v.length * 0.85)]);
				}
			}
		}
		grid = grid.map(function (g) {   // smooth, so no cell edges show
			for (var pass = 0; pass < 2; pass++) {
				var o = new Float32Array(g.length);
				for (var y1 = 0; y1 < gh; y1++) {
					for (var x1 = 0; x1 < gw; x1++) {
						var s = 0, n = 0;
						for (var b = -1; b <= 1; b++) { for (var a = -1; a <= 1; a++) { var xx = x1 + a, yy = y1 + b; if (xx >= 0 && yy >= 0 && xx < gw && yy < gh) { s += g[yy * gw + xx]; n++; } } }
						o[y1 * gw + x1] = s / n;
					}
				}
				g = o;
			}
			return g;
		});
		for (y = 0; y < h; y++) {
			var fy = clamp((y + 0.5) * gh / h - 0.5, 0, gh - 1.001), iy = fy | 0, ay = fy - iy;
			for (x = 0; x < w; x++) {
				var fx = clamp((x + 0.5) * gw / w - 0.5, 0, gw - 1.001), ix = fx | 0, ax = fx - ix, p = iy * gw + ix, k = (y * w + x) * 4;
				for (c = 0; c < 3; c++) {
					var g2 = grid[c], paper = (g2[p] * (1 - ax) + g2[p + 1] * ax) * (1 - ay) + (g2[p + gw] * (1 - ax) + g2[p + gw + 1] * ax) * ay;
					d[k + c] = Math.min(255, d[k + c] * Math.min(2.6, 238 / paper));
				}
			}
		}
	}

	/** Sharpness of a finished page, always measured at the same size so that any two photos compare. */
	function pageSharpness(page) {
		var w = 1200, h = Math.round(page.height * w / page.width), out = new Uint8ClampedArray(w * h * 4), fx = page.width / w, fy = page.height / h;
		for (var y = 0; y < h; y++) {
			for (var x = 0; x < w; x++) {
				var a = [0, 0, 0], n = 0;
				for (var j = 0; j < 2; j++) { for (var i = 0; i < 2; i++) { var p = (Math.min(page.height - 1, ((y + j / 2) * fy) | 0) * page.width + Math.min(page.width - 1, ((x + i / 2) * fx) | 0)) * 4; a[0] += page.data[p]; a[1] += page.data[p + 1]; a[2] += page.data[p + 2]; n++; } }
				var o = (y * w + x) * 4; out[o] = a[0] / n; out[o + 1] = a[1] / n; out[o + 2] = a[2] / n; out[o + 3] = 255;
			}
		}
		// the middle only: the edges of the paper itself are always crisp
		var x0 = 120, y0 = Math.round(h * 0.12), cw = w - 240, ch = h - 2 * y0, crop = new Uint8ClampedArray(cw * ch * 4);
		for (y = 0; y < ch; y++) { crop.set(out.subarray(((y + y0) * w + x0) * 4, ((y + y0) * w + x0 + cw) * 4), y * cw * 4); }
		return sharpness({ data: crop, width: cw, height: ch });
	}

	root.BCPBookCameraCore = { look: look, sharpness: sharpness, pageSharpness: pageSharpness, flatten: flatten, problems: problems, SHAPES: SHAPES, LIMITS: LIMITS };
})(typeof window !== 'undefined' ? window : globalThis);

/* ==================================================================== The camera screen */
(function () {
	'use strict';
	if (typeof window === 'undefined' || !window.document || window.BCPBookCamera) { return; }
	var Core = window.BCPBookCameraCore;

	var TEXT = {
		en: {
			find: 'Point the camera at the page. A dark table works best.', dark: 'Too dark. Move to more light or turn on the lamp.',
			cut: 'Move back a little: the whole page must be in the picture.', small: 'Move closer.', both: 'Open the book flat and show both pages.',
			one: 'Show one page, upright.', turn: 'Turn the phone so the page is straight.', tilt: 'Hold the phone flat above the page.',
			glare: 'Glare on the page. Move the lamp or the book a little.', shadow: 'A shadow on the page. Move your hand or phone out of the light.',
			still: 'Hold still…', blur: 'The photo is not sharp.', good: 'Perfect. Hold still…', sideways: 'Turn your phone sideways.', busy: 'Preparing the photo…',
			light: 'Light', angle: 'Angle', size: 'Size', steady: 'Steady', take: 'Take the photo', cancel: 'Close', lamp: 'Lamp', file: 'Use a photo from this device',
			noCam: 'The camera isn’t available here. Take a photo with your phone or choose one: it gets the same checks.', choose: 'Take or choose a photo',
			check: 'Can you read every line?', problems: 'This photo may be hard to read:', again: 'Take it again', keep: 'Use this photo', anyway: 'Use it anyway',
			saving: 'Saving…', saved: 'Saved', next: 'Next page', done: 'Finished', failed: 'The photo wasn’t saved. Check the connection and try again.', bad: 'That file isn’t a photo this browser can open. Choose a JPEG or PNG.', photo: 'Photo of the page', auto: 'The photo is taken by itself when everything is green.'
		},
		fr: {
			find: 'Placez la page devant la caméra. Une table foncée convient le mieux.', dark: 'Trop sombre. Trouvez plus de lumière ou allumez la lampe.',
			cut: 'Reculez un peu : toute la page doit être dans l’image.', small: 'Rapprochez-vous.', both: 'Ouvrez le livret à plat et montrez les deux pages.',
			one: 'Montrez une seule page, à la verticale.', turn: 'Tournez le téléphone pour que la page soit droite.', tilt: 'Tenez le téléphone à plat au-dessus de la page.',
			glare: 'Reflet sur la page. Déplacez un peu la lampe ou le livret.', shadow: 'Une ombre sur la page. Écartez la main ou le téléphone de la lumière.',
			still: 'Ne bougez plus…', blur: 'La photo n’est pas nette.', good: 'Parfait. Ne bougez plus…', sideways: 'Tournez le téléphone à l’horizontale.', busy: 'Préparation de la photo…',
			light: 'Lumière', angle: 'Angle', size: 'Taille', steady: 'Stable', take: 'Prendre la photo', cancel: 'Fermer', lamp: 'Lampe', file: 'Utiliser une photo de cet appareil',
			noCam: 'La caméra n’est pas disponible ici. Prenez une photo avec votre téléphone ou choisissez-en une : elle est vérifiée de la même façon.', choose: 'Prendre ou choisir une photo',
			check: 'Pouvez-vous lire chaque ligne ?', problems: 'Cette photo pourrait être difficile à lire :', again: 'Reprendre', keep: 'Utiliser cette photo', anyway: 'L’utiliser quand même',
			saving: 'Enregistrement…', saved: 'Enregistrée', next: 'Page suivante', done: 'Terminé', failed: 'La photo n’a pas été enregistrée. Vérifiez la connexion et réessayez.', bad: 'Ce navigateur ne peut pas ouvrir ce fichier. Choisissez un JPEG ou un PNG.', photo: 'Photo de la page', auto: 'La photo se prend toute seule quand tout est vert.'
		}
	};
	// which light of the row each problem belongs to
	var GROUP = { dark: 'light', glare: 'light', shadow: 'light', turn: 'angle', tilt: 'angle', small: 'size', cut: 'size', both: 'size', one: 'size', sideways: 'size', find: 'size', still: 'steady', blur: 'steady' };

	var CSS = '.bcpcam{position:fixed;inset:0;z-index:2147483000;background:#0b0e14;color:#fff;display:flex;flex-direction:column;font:16px/1.35 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;height:100dvh;padding:env(safe-area-inset-top) env(safe-area-inset-right) env(safe-area-inset-bottom) env(safe-area-inset-left);box-sizing:border-box}' +
		'.bcpcam *{box-sizing:border-box}.bcpcam-top{display:flex;align-items:center;gap:10px;padding:8px 12px}.bcpcam-top b{flex:1;min-width:0;font-size:17px}' +
		'.bcpcam button,.bcpcam-file{min-height:44px;border-radius:8px;border:1px solid #5b6474;background:#1b212c;color:#fff;font:600 15px/1.2 inherit;font-family:inherit;padding:8px 14px;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;text-align:center}' +
		'.bcpcam button:focus-visible,.bcpcam-file:focus-within{outline:3px solid #7db4ff;outline-offset:2px}.bcpcam button[disabled]{opacity:.5}.bcpcam button.main{background:#c8102e;border-color:#c8102e}.bcpcam button.on{background:#ffd34d;color:#111}' +
		'.bcpcam-stage{position:relative;flex:1;min-height:0;overflow:hidden;display:flex;align-items:center;justify-content:center}.bcpcam-stage video,.bcpcam-stage canvas,.bcpcam-stage img{max-width:100%;max-height:100%;display:block}' +
		'.bcpcam-stage video,.bcpcam-stage canvas{position:absolute;inset:0;width:100%;height:100%;object-fit:contain}.bcpcam-stage canvas{pointer-events:none}' +
		'.bcpcam-say{padding:8px 14px;text-align:center;font-weight:700;font-size:18px;min-height:56px;display:flex;align-items:center;justify-content:center}.bcpcam-say.good{background:#0f6b3a}.bcpcam-say.fix{background:#7a4b00}' +
		'.bcpcam-marks{display:flex;justify-content:center;gap:8px;padding:6px 8px;flex-wrap:wrap}.bcpcam-marks span{border-radius:99px;padding:3px 11px;background:#2a3140;font-size:14px;font-weight:600}.bcpcam-marks span.ok{background:#0f6b3a}' +
		'.bcpcam-foot{display:flex;gap:8px;justify-content:center;flex-wrap:wrap;padding:8px 12px 12px}.bcpcam-foot small{flex-basis:100%;text-align:center;opacity:.8}.bcpcam-file input{position:absolute;opacity:0;width:1px;height:1px}' +
		'.bcpcam-ask{padding:8px 14px;text-align:center}.bcpcam-ask ul{margin:4px auto 0;padding:0;list-style:none}.bcpcam-stage.zoom{overflow:auto;display:block;-webkit-overflow-scrolling:touch}.bcpcam-stage.zoom img{max-width:none;max-height:none;width:1800px}' +
		'@media (orientation:landscape) and (max-height:520px){.bcpcam{display:grid;grid-template-columns:1fr 190px;grid-template-rows:auto auto 1fr auto}.bcpcam-stage{grid-column:1;grid-row:1/5}.bcpcam-top,.bcpcam-say,.bcpcam-marks,.bcpcam-ask,.bcpcam-foot{grid-column:2}.bcpcam-top{flex-wrap:wrap}.bcpcam-say{font-size:16px}.bcpcam-foot{align-content:end}.bcpcam-foot button,.bcpcam-foot .bcpcam-file{width:100%}}';

	function el(tag, cls, text) { var e = document.createElement(tag); if (cls) { e.className = cls; } if (text) { e.textContent = text; } return e; }
	function btn(text, cls, fn) { var b = el('button', cls, text); b.type = 'button'; b.addEventListener('click', fn); return b; }
	function pixels(source, w, h) { var c = document.createElement('canvas'); c.width = w; c.height = h; var x = c.getContext('2d', { willReadFrequently: true }); x.drawImage(source, 0, 0, w, h); return x.getImageData(0, 0, w, h); }
	function smallLook(source, w, h) { var k = 240 / Math.min(w, h) * 1, sw = Math.round(w * k), sh = Math.round(h * k); return Core.look(pixels(source, sw, sh)); }

	/** A picture (image, canvas or bitmap) cut out, straightened and checked: a promise of { blob, info }. */
	function prepare(source, kind, how) {
		return new Promise(function (ok, no) {
			var shape = Core.SHAPES[kind] || Core.SHAPES.other;
			var w = source.naturalWidth || source.width, h = source.naturalHeight || source.height, k = Math.min(1, 4000 / Math.max(w, h));
			w = Math.round(w * k); h = Math.round(h * k);
			var m = smallLook(source, w, h), page = Core.flatten(pixels(source, w, h), m, shape), sharp = Core.pageSharpness(page);
			var bad = Core.problems(m, shape, sharp, null);
			var c = document.createElement('canvas'); c.width = page.width; c.height = page.height;
			c.getContext('2d').putImageData(new ImageData(page.data, page.width, page.height), 0, 0);
			c.toBlob(function (blob) {
				if (!blob) { no(new Error(TEXT.en.failed)); return; }
				ok({ blob: blob, info: { how: how, problems: bad, sharp: Math.round(sharp), light: Math.round(m.light || 0), width: page.width, height: page.height } });
			}, 'image/jpeg', 0.88);
		});
	}

	function open(opts) {
		opts = opts || {};
		var t = TEXT[opts.lang === 'fr' ? 'fr' : 'en'], shape = Core.SHAPES[opts.kind] || Core.SHAPES.other;
		var stream = null, timer = null, over = false, good = 0, last = null, busy = false, count = 0, back = document.activeElement, shown = null;
		if (!document.getElementById('bcpcam-css')) { var st = el('style'); st.id = 'bcpcam-css'; st.textContent = CSS; document.head.appendChild(st); }
		var box = el('div', 'bcpcam');
		box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', 'true'); box.setAttribute('aria-label', opts.title || t.take);
		box.setAttribute('data-rec-private', '');   // never in the usage recording: these pages can be medical
		var top = el('div', 'bcpcam-top'), stage = el('div', 'bcpcam-stage'), say = el('div', 'bcpcam-say'), marks = el('div', 'bcpcam-marks'), foot = el('div', 'bcpcam-foot');
		say.setAttribute('role', 'status'); say.setAttribute('aria-live', 'polite');
		top.appendChild(el('b', '', opts.title || '')); top.appendChild(btn(t.cancel, '', close));
		[top, stage, say, marks, foot].forEach(function (e) { box.appendChild(e); });
		document.body.appendChild(box);
		var wasOverflow = document.body.style.overflow; document.body.style.overflow = 'hidden';
		document.addEventListener('keydown', key, true);
		top.lastChild.focus();
		var video = el('video'); video.setAttribute('playsinline', ''); video.muted = true;
		var lines = el('canvas');
		start();

		function key(e) {
			if (e.key === 'Escape') { e.stopPropagation(); close(); return; }
			if (e.key !== 'Tab') { return; }
			var f = [].slice.call(box.querySelectorAll('button:not([disabled]),input')), i = f.indexOf(document.activeElement);
			if (!f.length) { return; }
			if (e.shiftKey && i <= 0) { e.preventDefault(); f[f.length - 1].focus(); } else if (!e.shiftKey && i === f.length - 1) { e.preventDefault(); f[0].focus(); }
		}
		function stop() { clearTimeout(timer); timer = null; if (stream) { stream.getTracks().forEach(function (x) { x.stop(); }); stream = null; } }
		function forget() { if (shown) { URL.revokeObjectURL(shown); shown = null; } }
		function close() {
			if (over) { return; }
			over = true; stop(); forget(); box.remove(); document.body.style.overflow = wasOverflow; document.removeEventListener('keydown', key, true);
			if (back && back.focus) { try { back.focus(); } catch (e) { /* it is gone */ } }
			if (opts.onClose) { opts.onClose(count); }
		}
		function fill(node, kids) { node.textContent = ''; kids.forEach(function (k) { if (k) { node.appendChild(k); } }); }
		function tell(text, cls) { if (say.textContent !== text) { say.textContent = text; } say.className = 'bcpcam-say' + (cls ? ' ' + cls : ''); say.hidden = !text; say.style.display = text ? '' : 'none'; }
		function filePick(text, main) {
			var l = el('label', 'bcpcam-file', text), i = el('input'); i.type = 'file'; i.accept = 'image/*';
			if (main) { l.style.cssText = 'background:#c8102e;border-color:#c8102e'; }
			i.addEventListener('change', function () { if (i.files && i.files[0]) { fromFile(i.files[0]); } });
			l.appendChild(i); return l;
		}

		function start() {
			forget(); good = 0; last = null; busy = false;
			stage.className = 'bcpcam-stage';
			var ask = box.querySelector('.bcpcam-ask'); if (ask) { ask.remove(); }
			if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { noCamera(); return; }
			fill(stage, [video, lines]); fill(marks, []); tell(t.find);
			fill(foot, []);
			navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: 'environment' }, width: { ideal: 3840 }, height: { ideal: 2160 } } }).then(function (s) {
				if (over) { s.getTracks().forEach(function (x) { x.stop(); }); return; }
				stream = s; video.srcObject = s;
				var track = s.getVideoTracks()[0], caps = track.getCapabilities ? track.getCapabilities() : {}, lamp = null;
				if (caps.focusMode && caps.focusMode.indexOf('continuous') >= 0) { track.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(function () {}); }
				if (caps.torch) {
					lamp = btn(t.lamp, '', function () { var on = lamp.className !== 'on'; track.applyConstraints({ advanced: [{ torch: on }] }).then(function () { lamp.className = on ? 'on' : ''; lamp.setAttribute('aria-pressed', on); }).catch(function () {}); });
				}
				fill(foot, [btn(t.take, 'main', function () { take(true); }), lamp, filePick(t.file), el('small', '', t.auto)]);
				var p = video.play(); if (p && p.catch) { p.catch(function () {}); }
				tick();
			}).catch(noCamera);
		}
		function noCamera() {
			if (over) { return; }
			stop(); fill(stage, []); fill(marks, []); tell(t.noCam); fill(foot, [filePick(t.choose, true)]);
		}

		function tick() {
			if (over || !stream || busy) { return; }
			var vw = video.videoWidth, vh = video.videoHeight, wait = 160;
			if (vw && vh) {
				var began = Date.now(), m = smallLook(video, vw, vh), moved = null;
				if (m.found && last && last.found) { moved = 0; m.quad.forEach(function (p, i) { moved = Math.max(moved, Math.abs(p[0] - last.quad[i][0]), Math.abs(p[1] - last.quad[i][1])); }); }
				var bad = Core.problems(m, shape, null, moved == null ? 1 : moved);
				// a wide page in an upright phone gets too few pixels: sideways it gets twice as many
				if (m.found && bad.indexOf('small') < 0 && m.wide * vw < shape.minPx) { bad.unshift(shape.ratio > 1 && vh > vw ? 'sideways' : 'small'); }
				last = m; draw(m, vw, vh, bad); lights(bad);
				good = bad.length ? 0 : good + 1;
				if (!bad.length) { tell(t.good, 'good'); } else { tell(t[bad[0]], bad[0] === 'still' ? 'good' : 'fix'); }
				if (good >= 4) { take(false); return; }
				wait = Math.max(90, 200 - (Date.now() - began));
			}
			timer = setTimeout(tick, wait);
		}
		function lights(bad) {
			var off = {}; bad.forEach(function (b) { off[GROUP[b]] = 1; }); if (bad[0] === 'find') { off = { light: 1, angle: 1, size: 1, steady: 1 }; }
			fill(marks, ['light', 'angle', 'size', 'steady'].map(function (k) { return el('span', off[k] ? '' : 'ok', (off[k] ? '○ ' : '✓ ') + t[k]); }));
		}
		function draw(m, vw, vh, bad) {
			if (lines.width !== vw / 2) { lines.width = vw / 2; lines.height = vh / 2; }
			var c = lines.getContext('2d'); c.clearRect(0, 0, lines.width, lines.height);
			if (!m.found) { return; }
			c.beginPath(); m.quad.forEach(function (p, i) { c[i ? 'lineTo' : 'moveTo'](p[0] * lines.width, p[1] * lines.height); }); c.closePath();
			c.lineWidth = Math.max(4, lines.width / 120); c.strokeStyle = bad.length && bad[0] !== 'still' ? '#ffb020' : '#2fd07a'; c.stroke();
		}

		/** The best picture the camera gives: a real photo where the browser can take one, else the video picture. */
		function grab() {
			var vw = video.videoWidth, vh = video.videoHeight;
			var frame = function () { var c = document.createElement('canvas'); c.width = vw; c.height = vh; c.getContext('2d').drawImage(video, 0, 0); return c; };
			var plain = frame(), track = stream && stream.getVideoTracks()[0];
			if (!window.ImageCapture || !track || Math.max(vw, vh) >= 3000) { return Promise.resolve(plain); }
			return Promise.race([
				new Promise(function (ok) { setTimeout(function () { ok(null); }, 3500); }),
				new window.ImageCapture(track).takePhoto().then(function (b) { return createImageBitmap(b, { imageOrientation: 'from-image' }); }).catch(function () { return null; })
			]).then(function (b) { return b && b.width * b.height > vw * vh * 1.2 ? b : plain; });
		}
		function take(byHand) {
			if (busy || !stream) { return; }
			busy = true; clearTimeout(timer); tell(t.busy);
			[].forEach.call(foot.querySelectorAll('button,input'), function (b) { b.disabled = true; });
			grab().then(function (c) { stop(); finish(c, byHand ? 'hand' : 'auto'); }).catch(function () { start(); });
		}
		function fromFile(file) {
			stop(); busy = true; tell(t.busy);
			var url = URL.createObjectURL(file), im = new Image();
			im.onload = function () { finish(im, 'file'); URL.revokeObjectURL(url); };
			im.onerror = function () { URL.revokeObjectURL(url); noCamera(); tell(t.bad, 'fix'); };
			im.src = url;   // the browser applies the photo's own rotation
		}

		function finish(source, how) {
			if (over) { return; }
			prepare(source, opts.kind, how).then(function (p) { if (!over) { review(p.blob, p.info); } }).catch(function () { if (!over) { start(); } });
		}
		function review(blob, info) {
			forget(); shown = URL.createObjectURL(blob);
			var im = el('img'); im.src = shown; im.alt = t.photo;
			im.addEventListener('click', function () { stage.classList.toggle('zoom'); });
			fill(stage, [im]); fill(marks, []); tell('');
			var ask = el('div', 'bcpcam-ask'), old = box.querySelector('.bcpcam-ask'); if (old) { old.remove(); }
			if (info.problems.length) { ask.appendChild(el('b', '', t.problems)); var ul = el('ul'); info.problems.forEach(function (p) { ul.appendChild(el('li', '', t[p])); }); ask.appendChild(ul); } else { ask.appendChild(el('b', '', t.check)); }
			box.insertBefore(ask, foot);
			var keep = btn(info.problems.length ? t.anyway : t.keep, info.problems.length ? '' : 'main', function () {
				keep.disabled = again.disabled = true; keep.textContent = t.saving;
				Promise.resolve().then(function () { return opts.onPhoto ? opts.onPhoto(blob, info) : null; }).then(function () {
					if (over) { return; }
					count++;
					if (!opts.many) { close(); return; }
					ask.textContent = '✓ ' + t.saved + ' (' + count + ')';
					var nx = btn(t.next, '', start); fill(foot, [btn(t.done, 'main', close), nx]); nx.focus();
				}).catch(function (e) {
					keep.disabled = again.disabled = false; keep.textContent = info.problems.length ? t.anyway : t.keep; tell((e && e.message) || t.failed, 'fix');
				});
			});
			var again = btn(t.again, info.problems.length ? 'main' : '', start);
			fill(foot, info.problems.length ? [again, keep] : [keep, again]);
			(info.problems.length ? again : keep).focus();
		}
		return { close: close };
	}

	window.BCPBookCamera = { open: open, prepare: prepare };
})();
