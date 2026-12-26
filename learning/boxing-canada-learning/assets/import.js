/* Turns a presentation into slide pictures, in the browser: PowerPoint, PDF, or a Google Slides link.
   The website only ever receives pictures and notes, so it needs no extra software. */
(function () {
  'use strict';
  var B = window.BCL, t = B.t;
  var WIDTH = 1600;   // pixels across a slide's picture
  var V = B.cfg.assets + 'vendor/';

  function lib(path) { return import(V + path + '?ver=' + B.cfg.ver); }

  var zipReady;
  function JSZip() {
    if (!zipReady) zipReady = new Promise(function (ok, no) {
      var s = document.createElement('script');
      s.src = V + 'jszip.min.js?ver=' + B.cfg.ver; s.onload = function () { ok(window.JSZip); };
      s.onerror = function () { zipReady = null; no(new Error(t('No connection to the website. Check your internet and try again.'))); };
      document.head.appendChild(s);
    });
    return zipReady;
  }

  function toBlob(canvas) {
    return new Promise(function (ok, no) { canvas.toBlob(function (b) { b ? ok(b) : no(new Error(t('This browser could not draw a slide.'))); }, 'image/jpeg', 0.9); });
  }
  function blank(w, h) {
    var c = document.createElement('canvas'); c.width = Math.round(w); c.height = Math.round(h);
    var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
    return c;
  }

  /* ---- PDF ---- */

  function fromPdf(bytes, each) {
    var task;
    return lib('pdfjs/pdf.min.js').then(function (pdfjs) {
      pdfjs.GlobalWorkerOptions.workerSrc = V + 'pdfjs/pdf.worker.min.js?ver=' + B.cfg.ver;
      task = pdfjs.getDocument({ data: bytes, standardFontDataUrl: V + 'pdfjs/standard_fonts/', wasmUrl: V + 'pdfjs/wasm/' });
      return task.promise;
    }).catch(function (e) {
      throw new Error(e && e.name === 'PasswordException' ? t('This PDF has a password. Save a copy without one.') : t('This PDF could not be read.'));
    }).then(function (doc) {
      var n = doc.numPages, i = 0;
      function next() {
        if (i >= n) return task.destroy();
        return doc.getPage(++i).then(function (p) {
          var v = p.getViewport({ scale: 1 });
          v = p.getViewport({ scale: WIDTH / v.width });
          var c = blank(v.width, v.height);
          return p.render({ canvas: c, viewport: v }).promise.then(function () { return toBlob(c); }).then(function (b) { return each(b, i - 1, n); });
        }).then(next);
      }
      return next();
    });
  }

  /* ---- PowerPoint: what is in the file ---- */

  function rels(zip, part) {
    var p = part.split('/'), f = p.pop();
    var file = zip.file(p.join('/') + '/_rels/' + f + '.rels');
    if (!file) return Promise.resolve([]);
    return file.async('string').then(function (x) {
      return [].map.call(new DOMParser().parseFromString(x, 'application/xml').getElementsByTagNameNS('*', 'Relationship'), function (r) {
        var to = r.getAttribute('Target') || '', base = to[0] === '/' ? [] : p.slice();
        to.replace(/^\//, '').split('/').forEach(function (s) { if (s === '..') base.pop(); else if (s !== '.') base.push(s); });
        return { id: r.getAttribute('Id'), type: (r.getAttribute('Type') || '').split('/').pop(), path: base.join('/') };
      });
    });
  }

  function notesText(xml) {
    var out = '';
    [].forEach.call(xml.getElementsByTagNameNS('*', 'sp'), function (sp) {
      var ph = sp.getElementsByTagNameNS('*', 'ph')[0];
      if (!ph || ph.getAttribute('type') !== 'body') return;
      out += [].map.call(sp.getElementsByTagNameNS('*', 'p'), function (p) {
        return [].map.call(p.getElementsByTagName('*'), function (n) { return n.localName === 't' ? n.textContent : n.localName === 'br' ? '\n' : ''; }).join('');
      }).join('\n');
    });
    return out.trim();
  }

  /* The words of a slide, paragraph by paragraph. The same words are the same text everywhere on the slide. */

  function children(e, name) { return [].filter.call(e.childNodes, function (n) { return n.localName === name; }); }
  function flat(s) { return s.replace(/\s+/g, ' ').trim(); }
  function words(p) {
    // slide numbers, dates and formulas are left as they are
    if ([].some.call(p.childNodes, function (n) { return n.nodeType === 1 && !/^(pPr|r|br|endParaRPr)$/.test(n.localName); })) return '';
    var s = [].map.call(p.childNodes, function (n) { return n.localName === 'r' ? children(n, 't').map(function (x) { return x.textContent; }).join('') : n.localName === 'br' ? '\n' : ''; }).join('');
    s = s.replace(/[\u0000-\u0008\u000b-\u001f\u007f]/g, '').trim();
    return /\p{L}/u.test(s) ? s : '';
  }
  function slideTexts(xml) {
    var had = {}, out = [];
    [].forEach.call(xml.getElementsByTagNameNS('*', 'p'), function (p) {
      var s = p.namespaceURI.indexOf('/drawingml/') > 0 ? words(p) : '';
      if (s && !had[flat(s)]) { had[flat(s)] = true; out.push(s); }
    });
    return out;
  }

  /** Puts French in place of the English, in the look of the longest piece of each paragraph. */
  function putFrench(xml, texts) {
    var by = {};
    texts.forEach(function (x) { if (x.fr) by[flat(x.en)] = x.fr; });
    [].forEach.call(xml.getElementsByTagNameNS('*', 'txBody'), function (body) {
      var before = 0, after = 0;
      children(body, 'p').forEach(function (p) {
        var en = words(p), fr = en && by[flat(en)];
        before += en.length; after += (fr || en).length;
        if (!fr) return;
        var runs = children(p, 'r'), size = function (r) { return children(r, 't').map(function (x) { return x.textContent; }).join('').length; };
        var keep = runs.reduce(function (a, b) { return size(b) > size(a) ? b : a; }), first = runs[0];
        var pr = children(keep, 'rPr')[0];
        if (pr) pr.setAttribute('lang', 'fr-CA');
        fr.split('\n').forEach(function (line, i) {
          if (i) p.insertBefore(xml.createElementNS(p.namespaceURI, 'a:br'), first);
          var r = keep.cloneNode(true);
          children(r, 't').forEach(function (x, k) { if (k) x.remove(); else x.textContent = line; });
          p.insertBefore(r, first);
        });
        runs.concat(children(p, 'br').filter(function (b) { return first.compareDocumentPosition(b) & 4; })).forEach(function (n) { n.remove(); });
      });
      // French is longer: a little smaller, so it stays inside its box
      var box = children(body, 'bodyPr')[0];
      if (!box || body.parentNode.localName === 'tc' || after < before * 1.08 || children(box, 'spAutoFit').length) return;
      var fit = children(box, 'normAutofit')[0], was = fit ? parseInt(fit.getAttribute('fontScale'), 10) || 100000 : 100000;
      if (!fit) {
        children(box, 'noAutofit').forEach(function (n) { n.remove(); });
        fit = xml.createElementNS(children(body, 'p')[0].namespaceURI, 'a:normAutofit');
        var warp = children(box, 'prstTxWarp')[0];
        box.insertBefore(fit, warp ? warp.nextSibling : box.firstChild);
      }
      fit.setAttribute('fontScale', String(Math.round(was * Math.max(0.6, Math.sqrt(before / after)) / 1000) * 1000));
    });
  }

  function openDeck(bytes) {
    return JSZip().then(function (Z) { return Z.loadAsync(bytes); }).catch(function () {
      throw new Error(t('This PowerPoint file could not be read. If it has a password, save a copy without one.'));
    }).then(function (zip) {
      var pres = 'ppt/presentation.xml';
      if (!zip.file(pres)) throw new Error(t('This PowerPoint file could not be read. If it has a password, save a copy without one.'));
      return Promise.all([zip.file(pres).async('string'), rels(zip, pres)]).then(function (r) {
        var x = new DOMParser().parseFromString(r[0], 'application/xml'), by = {};
        r[1].forEach(function (k) { by[k.id] = k.path; });
        var paths = [].map.call(x.getElementsByTagNameNS('*', 'sldId'), function (s) {
          return by[s.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id') || s.getAttribute('r:id')];
        }).filter(function (p) { return p && zip.file(p); });
        return { zip: zip, paths: paths };
      });
    });
  }

  /** In order, for every slide: { n: its place, hidden, notes, texts, fixed: has a chart or diagram, blank: has no words at all }. */
  function outline(bytes) {
    return openDeck(bytes).then(function (d) {
      var zip = d.zip;
      return Promise.all(d.paths.map(function (p, at) {
        return Promise.all([zip.file(p).async('string'), rels(zip, p)]).then(function (s) {
          var note = s[1].filter(function (k) { return k.type === 'notesSlide'; })[0];
          var x = new DOMParser().parseFromString(s[0], 'application/xml'), hidden = x.documentElement.getAttribute('show'), texts = slideTexts(x);
          var fixed = [].some.call(x.getElementsByTagNameNS('*', 'graphicData'), function (g) { return !/\/table$/.test(g.getAttribute('uri') || ''); });
          return (note && zip.file(note.path) ? zip.file(note.path).async('string').then(function (n) { return notesText(new DOMParser().parseFromString(n, 'application/xml')); }) : Promise.resolve('')).then(function (n) {
            return { n: at, hidden: hidden === '0' || hidden === 'false', notes: n, texts: texts, fixed: fixed, blank: !texts.length && !fixed && !x.getElementsByTagNameNS('*', 'pic').length };
          });
        });
      }));
    });
  }

  /** The presentation with French words on the given slides ([ { n, texts: [ { en, fr } ] } ]), as a file's bytes. */
  B.frenchDeck = function (bytes, slides) {
    return openDeck(bytes).then(function (d) {
      return Promise.all(slides.map(function (s) {
        var path = d.paths[s.n];
        return path && d.zip.file(path).async('string').then(function (x) {
          var xml = new DOMParser().parseFromString(x, 'application/xml');
          putFrench(xml, s.texts);
          d.zip.file(path, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n' + new XMLSerializer().serializeToString(xml.documentElement));
        });
      })).then(function () { return d.zip.generateAsync({ type: 'arraybuffer', compression: 'DEFLATE' }); });
    });
  };

  /* ---- PowerPoint: drawing a slide, then taking its picture ---- */

  function dataUrl(url) {
    return fetch(url).then(function (r) { return r.blob(); }).then(function (b) {
      return new Promise(function (ok) { var f = new FileReader(); f.onload = function () { ok(f.result); }; f.readAsDataURL(b); });
    });
  }

  /** A picture can't load anything from outside itself, so everything the slide uses is put inside it. */
  function inline(el) {
    var copy = el.cloneNode(true), jobs = [], cache = {};
    function get(u) { return cache[u] || (cache[u] = dataUrl(u).catch(function () { return ''; })); }
    var from = el.querySelectorAll('canvas'), to = copy.querySelectorAll('canvas');
    [].forEach.call(from, function (c, i) {
      var im = document.createElement('img');
      im.src = c.toDataURL('image/png'); im.setAttribute('style', c.getAttribute('style') || ''); im.style.width = c.clientWidth + 'px'; im.style.height = c.clientHeight + 'px';
      to[i].replaceWith(im);
    });
    [].forEach.call(copy.querySelectorAll('video,audio,iframe,script'), function (n) { n.remove(); });
    [].forEach.call([copy].concat([].slice.call(copy.querySelectorAll('*'))), function (n) {
      ['src', 'href', 'xlink:href'].forEach(function (a) {
        var v = n.getAttribute(a);
        if (v && /^blob:/.test(v)) jobs.push(get(v).then(function (d) { n.setAttribute(a, d); }));
        else if (v && n.tagName === 'A') n.removeAttribute(a);
      });
      var s = n.getAttribute('style');
      if (s && /url\(["']?blob:/.test(s)) {
        var urls = s.match(/blob:[^"')]+/g);
        jobs.push(Promise.all(urls.map(get)).then(function (d) {
          urls.forEach(function (u, i) { s = s.split(u).join(d[i]); });
          n.setAttribute('style', s);
        }));
      }
    });
    return Promise.all(jobs).then(function () { return copy; });
  }

  function picture(el, w, h) {
    return inline(el).then(function (copy) {
      copy.style.margin = '0';
      copy.style.boxShadow = 'none';
      var xml = new XMLSerializer().serializeToString(copy);
      var scale = WIDTH / w;
      var svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' + WIDTH + '" height="' + Math.round(h * scale) + '" viewBox="0 0 ' + w + ' ' + h + '"><foreignObject width="' + w + '" height="' + h + '"><div xmlns="http://www.w3.org/1999/xhtml" style="width:' + w + 'px;height:' + h + 'px;overflow:hidden;font:16px/normal sans-serif;color:#000">' + xml + '</div></foreignObject></svg>';
      var im = new Image();
      im.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
      return im.decode().then(function () {
        // Safari paints pictures inside the picture only from the second time on
        return new Promise(function (ok) { setTimeout(ok, /^((?!chrome|android).)*safari/i.test(navigator.userAgent) ? 250 : 0); });
      }).then(function () {
        var c = blank(WIDTH, h * scale), g = c.getContext('2d');
        g.drawImage(im, 0, 0); g.drawImage(im, 0, 0);
        return toBlob(c);
      });
    });
  }

  function settle(el) {
    var imgs = [].map.call(el.querySelectorAll('img'), function (i) { return i.decode ? i.decode().catch(function () {}) : null; });
    return Promise.all(imgs.concat(document.fonts ? document.fonts.ready : null)).then(function () {
      // charts draw themselves over a few frames
      return new Promise(function (ok) { setTimeout(ok, el.querySelector('canvas') ? 1200 : 60); });
    });
  }

  function fromPptx(bytes, slides, each) {
    var keep = slides.map(function (s, i) { return i; }).filter(function (i) { return !slides[i].hidden; });
    var room = document.createElement('div');
    room.setAttribute('aria-hidden', 'true');
    room.style.cssText = 'position:fixed;left:-20000px;top:0;width:1280px;background:#fff;color:#000;font:16px/normal sans-serif';
    document.body.appendChild(room);
    var viewer;
    return lib('pptx/pptx-renderer.js').then(function (m) {
      return m.PptxViewer.open(bytes, room, { zipLimits: m.RECOMMENDED_ZIP_LIMITS, lazySlides: true, listOptions: { windowed: true, initialSlides: 1 }, externalMedia: 'block', pdfjs: { moduleUrl: V + 'pdfjs/pdf.min.js', workerUrl: V + 'pdfjs/pdf.worker.min.js' } });
    }).then(function (v) {
      viewer = v;
      var k = 0;
      function next() {
        if (k >= keep.length) return;
        var box = document.createElement('div');
        room.replaceChildren(box);
        var handle = viewer.renderSlideToContainer(keep[k], box);
        return settle(box).then(function () {
          var el = box.firstElementChild, w = el.offsetWidth, h = el.offsetHeight;
          return picture(el, w, h);
        }).then(function (b) {
          if (handle && handle.dispose) handle.dispose();
          return each(b, k, keep.length, slides[keep[k]]);
        }).then(function () { k++; return next(); });
      }
      return next();
    }).finally(function () { try { if (viewer) viewer.destroy(); } catch (e) { /* already gone */ } room.remove(); });
  }

  /* ---- the whole import ---- */

  var PIECE = 1048576;
  /** Sends a file in pieces, because websites limit the size of one upload. Resolves its name on the website. */
  B.sendFile = function (path, file, progress) {
    function piece(id, at, tries) {
      var last = at + PIECE >= file.size;
      return B.api('POST', path + '&id=' + id + '&at=' + at + (last ? '&last=1' : ''), file.slice(at, at + PIECE)).then(function (r) {
        if (progress) progress(Math.min(at + PIECE, file.size), file.size);
        return last ? r.file : piece(r.id, at + PIECE, 3);
      }, function (e) {
        if (tries > 1 && !e.status) return new Promise(function (ok) { setTimeout(ok, 1500); }).then(function () { return piece(id, at, tries - 1); });
        throw e;
      });
    }
    return piece('', 0, 3);
  };

  /** Keeps the PowerPoint with the course. Without it the course still works, only French slides can't be drawn from it. */
  function keepDeck(course, bytes) {
    return B.sendFile('/manage/courses/' + course + '/deck?keep=1', new Blob([bytes])).catch(function (e) { B.oops(e); return ''; });
  }

  /** Draws slides in French and uploads the pictures. each(slide, file) for every one. slides: items of one deck. */
  B.drawFrench = function (course, deck, slides, each) {
    return B.deckBytes(course, deck).then(function (bytes) { return B.frenchDeck(bytes, slides); }).then(function (bytes) {
      return outline(bytes).then(function (all) {
        all.forEach(function (s) { s.of = slides.filter(function (x) { return x.n === s.n; }); s.hidden = !s.of.length; });
        return fromPptx(bytes, all, function (b, i, n, s) {
          return upload(course, b, 3).then(function (r) { s.of.forEach(function (x) { each(x, r.file); }); });
        });
      });
    });
  };
  B.deckBytes = function (course, deck) {
    return fetch(B.slideUrl(course, deck), { credentials: 'same-origin' }).then(function (r) {
      if (!r.ok) throw new Error(t('The PowerPoint is no longer on the website. Use “Replace the slide pictures” with it first.'));
      return r.arrayBuffer();
    });
  };

  function upload(course, blob, tries) {
    var f = new FormData();
    f.append('file', blob, 'slide.jpg');
    return B.api('POST', '/manage/courses/' + course + '/files', f).catch(function (e) {
      if (tries > 1 && !e.status) return new Promise(function (ok) { setTimeout(ok, 1500); }).then(function () { return upload(course, blob, tries - 1); });
      throw e;
    });
  }

  /**
   * source: a File (pptx or pdf) or a Google Slides link. progress(done, of) is called along the way.
   * keep: also store the PowerPoint, for French slides later.
   * Resolves { slides: [ { file, notes, and from a PowerPoint: deck, n, texts, fixed, blank } ], hidden: number left out, pptx: true when drawn from PowerPoint }.
   */
  B.importDeck = function (course, source, progress, keep) {
    var out = { slides: [], hidden: 0, pptx: false };
    function each(blob, i, n, from) {
      return upload(course, blob, 3).then(function (r) { out.slides.push(Object.assign({ notes: '' }, from, { file: r.file })); progress(i + 1, n); });
    }
    function store(bytes) {
      return keep && out.slides.length ? keepDeck(course, bytes).then(function (d) { out.slides.forEach(function (s) { s.deck = d; }); return out; }) : out;
    }
    progress(0, 0);
    if (typeof source === 'string') {
      var q = '/manage/google?url=' + encodeURIComponent(source) + '&as=';
      return B.apiBytes(q + 'pdf').then(function (pdf) {
        return fromPdf(pdf, each);
      }).then(function () {
        // the notes come from the PowerPoint version; the pictures are complete without them
        return B.apiBytes(q + 'pptx').then(function (b) { return outline(b).then(function (all) { return [all, b]; }); }).catch(function () { return [[]]; });
      }).then(function (r) {
        var all = r[0], shown = all.filter(function (s) { return !s.hidden; });
        var use = all.length === out.slides.length ? all : shown.length === out.slides.length ? shown : null;
        if (use) out.slides.forEach(function (s, i) { Object.assign(s, use[i], { file: s.file }); });
        return use ? store(r[1]) : out;
      });
    }
    var name = source.name.toLowerCase();
    if (/\.ppt$/.test(name)) return Promise.reject(new Error(t('This is an old PowerPoint file (.ppt). Open it in PowerPoint and save it as .pptx.')));
    if (!/\.(pptx|ppsx|pdf)$/.test(name)) return Promise.reject(new Error(t('Choose a PowerPoint (.pptx) or PDF file.')));
    return source.arrayBuffer().then(function (bytes) {
      if (/\.pdf$/.test(name)) return fromPdf(bytes, each).then(function () { return out; });
      return outline(bytes).then(function (slides) {
        out.pptx = true;
        out.hidden = slides.filter(function (s) { return s.hidden; }).length;
        return fromPptx(bytes, slides, each).then(function () { return store(bytes); });
      });
    });
  };
})();
