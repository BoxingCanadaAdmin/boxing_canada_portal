/*!
 * Boxing books: many photos at once, from a computer.
 *
 *   BCPBookUpload.fromFiles(fileList) / fromDrop(dataTransfer)   → Promise of photos { name, folder, blob() }
 *   BCPBookUpload.groups(photos)                                 → [{ name, photos: [{ …, kind }] }], one for each boxer
 *   BCPBookUpload.prepare(photo, heicScript)                     → Promise of { blob, info }: cut out and straightened
 *
 * Each boxer's photos are in a folder with the boxer's name, or in a ZIP of such folders. iPhone photos (HEIC) are
 * opened with heic-to (libheif, LGPL), loaded only when the browser can't open them itself. Nothing is sent by this file.
 */
(function () {
	'use strict';
	if (window.BCPBookUpload) { return; }
	var PHOTO = /\.(jpe?g|png|heic|heif|webp)$/i;

	function photo(path, blob) {
		var parts = path.normalize('NFC').split('/').filter(Boolean), name = parts.pop();
		return { name: name, folder: parts.length ? parts[parts.length - 1] : '', depth: parts.length, path: parts.concat(name).join('/'), blob: blob };
	}
	function wanted(path) { var p = path.split('/'); return PHOTO.test(path) && p.indexOf('__MACOSX') < 0 && p[p.length - 1][0] !== '.'; }

	/* ---- a ZIP: its list of contents is at the end; only what is asked for is unpacked */
	function part(file, from, to) { return file.slice(from, to).arrayBuffer().then(function (b) { return new DataView(b); }); }
	function unzip(file) {
		var from = Math.max(0, file.size - 65557), bad = new Error('This ZIP file can’t be opened. Unpack it and choose the folder instead.');
		return part(file, from, file.size).then(function (v) {
			var at = v.byteLength - 22;
			while (at >= 0 && v.getUint32(at, true) !== 0x06054b50) { at--; }
			if (at < 0) { throw bad; }
			var size = v.getUint32(at + 12, true), start = v.getUint32(at + 16, true);
			if (start === 0xffffffff || start + size > file.size) { throw bad; }
			return part(file, start, start + size);
		}).then(function (v) {
			var out = [], p = 0;
			while (p + 46 <= v.byteLength && v.getUint32(p, true) === 0x02014b50) {
				var how = v.getUint16(p + 10, true), size = v.getUint32(p + 20, true), n = v.getUint16(p + 28, true), at = v.getUint32(p + 42, true);
				var name = new TextDecoder('utf-8').decode(new Uint8Array(v.buffer, v.byteOffset + p + 46, n));
				if (wanted(name) && (how === 0 || how === 8)) { out.push(photo(name, unpack.bind(null, file, at, size, how))); }
				p += 46 + n + v.getUint16(p + 30, true) + v.getUint16(p + 32, true);
			}
			return out;
		});
	}
	function unpack(file, at, size, how) {
		return part(file, at, at + 30).then(function (v) {
			var from = at + 30 + v.getUint16(26, true) + v.getUint16(28, true), b = file.slice(from, from + size);
			return how === 0 ? b : new Response(b.stream().pipeThrough(new DecompressionStream('deflate-raw'))).blob();
		});
	}

	function all(files) {   // [{ path, file }]
		return Promise.all(files.map(function (f) {
			if (/\.zip$/i.test(f.path)) { return unzip(f.file); }
			return wanted(f.path) ? [photo(f.path, function () { return Promise.resolve(f.file); })] : [];
		})).then(function (l) { return [].concat.apply([], l); });
	}
	function fromFiles(list) { return all([].map.call(list, function (f) { return { path: f.webkitRelativePath || f.name, file: f }; })); }
	function fromDrop(dt) {
		var entries = [].map.call(dt.items || [], function (i) { return i.webkitGetAsEntry ? i.webkitGetAsEntry() : null; }).filter(Boolean);
		if (!entries.length) { return fromFiles(dt.files); }
		var walk = function (e, path) {
			if (e.isFile) { return new Promise(function (ok, no) { e.file(function (f) { ok([{ path: path + e.name, file: f }]); }, no); }); }
			var r = e.createReader(), kids = [];
			var more = function () {   // a folder is handed over in portions
				return new Promise(function (ok, no) { r.readEntries(ok, no); }).then(function (l) { if (!l.length) { return kids; } kids = kids.concat(l); return more(); });
			};
			return more().then(function (l) { return Promise.all(l.map(function (k) { return walk(k, path + e.name + '/'); })); }).then(function (l) { return [].concat.apply([], l); });
		};
		return Promise.all(entries.map(function (e) { return walk(e, ''); })).then(function (l) { return all([].concat.apply([], l)); });
	}

	/* ---- whose book, and what the photo shows */
	function plain(s) { return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim(); }
	function stem(name) { return name.replace(/\.[^.]+$/, ''); }
	// a camera's own file name says nothing about the boxer
	function camera(name) { return !/[a-z]{2,}[^a-z]+[a-z]{2,}/.test(plain(name).replace(/^(img|dsc|dscn|pxl|image|photo|screenshot|capture|whatsapp|scan)\b/, '')); }
	/** The page with the boxer's own photo is named after the boxer, or "ID"; the others are the bouts. */
	function kind(p) { var s = plain(stem(p.name)), f = plain(p.folder); return s && (s === f || (f && s.indexOf(f + ' ') === 0 && f.indexOf(' ') > 0 && !/\b(img|page)\b/.test(s) && !/ \d{1,2}$/.test(s)) || /^(id|photo id|identification)\b/.test(s)) ? 'book-id' : 'book-bouts'; }

	function groups(photos) {
		var by = {}, out = [], hasDeeper = photos.some(function (p) { return p.depth > 1; });
		photos.slice().sort(function (a, b) { return a.path.localeCompare(b.path, undefined, { numeric: true }); }).forEach(function (p) {
			// photos beside the boxers' folders, or in no folder: their own name can be the boxer's
			var loose = !p.depth || (p.depth === 1 && hasDeeper), name = loose ? (camera(stem(p.name)) ? '' : stem(p.name).replace(/[\s_-]*\(?\d+\)?$/, '')) : p.folder;
			var k = loose ? 'x' + plain(name) : 'f' + p.path.slice(0, p.path.lastIndexOf('/'));
			if (!by[k]) { by[k] = { key: k, name: name.replace(/_/g, ' ').trim(), photos: [] }; out.push(by[k]); }
			p.kind = loose ? 'book-bouts' : kind(p);
			by[k].photos.push(p);
		});
		return out;
	}

	/* ---- opening a photo */
	var heic = null;
	function heicLibrary(src) {
		return heic || (heic = new Promise(function (ok, no) {
			var s = document.createElement('script'); s.src = src; s.onload = function () { ok(window.HeicTo); };
			s.onerror = function () { heic = null; s.remove(); no(new Error('The tool for iPhone photos couldn’t be loaded. Check your connection and try again.')); };
			document.head.appendChild(s);
		}));
	}
	function picture(blob, heicScript) {
		return createImageBitmap(blob, { imageOrientation: 'from-image' }).catch(function () {
			return blob.slice(4, 8).text().then(function (t) {
				if (t !== 'ftyp') { throw new Error('This photo can’t be opened.'); }
				return heicLibrary(heicScript).then(function (to) { return to({ blob: blob, type: 'bitmap' }); }).catch(function (e) { throw e instanceof Error ? e : new Error('This photo can’t be opened.'); });
			});
		});
	}
	function sign(blob) {   // tells the same photo again, so that nothing is uploaded twice
		if (!window.crypto || !crypto.subtle) { return Promise.resolve(''); }
		return blob.arrayBuffer().then(function (b) { return crypto.subtle.digest('SHA-256', b); }).then(function (h) { return [].map.call(new Uint8Array(h), function (x) { return ('0' + x.toString(16)).slice(-2); }).join(''); });
	}
	function prepare(p, heicScript) {
		return p.blob().then(function (b) {
			return Promise.all([picture(b, heicScript), sign(b)]);
		}).then(function (r) {
			return window.BCPBookCamera.prepare(r[0], p.kind, 'upload').then(function (x) { if (r[0].close) { r[0].close(); } x.info.source = r[1]; return x; });
		});
	}

	window.BCPBookUpload = { fromFiles: fromFiles, fromDrop: fromDrop, groups: groups, prepare: prepare };
})();
