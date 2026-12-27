/* Boxing Canada Hall of Fame, the public pages: filters of the list, larger photos, the suggestion form, and the height inside other websites. */
(function () {
  'use strict';
  function each(sel, fn, root) { [].forEach.call((root || document).querySelectorAll(sel), fn); }
  function make(tag, attrs, text) {
    var e = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { e.setAttribute(k, attrs[k]); });
    if (text) e.textContent = text;
    return e;
  }

  /* ---- the list ---- */
  each('.bchof-find', function (form) {
    var box = form.closest('.bchof'), f = form.elements;
    var years = [].slice.call(box.querySelectorAll('.bchof-year')), items = [].slice.call(box.querySelectorAll('.bchof-grid > li'));
    var none = box.querySelector('.bchof-none'), count = box.querySelector('.bchof-count'), parent = years.length ? years[0].parentNode : null;
    var flat = make('section', { 'class': 'bchof-year' }), all = make('ul', { 'class': 'bchof-grid' }), home = items.map(function (li) { return li.parentNode; });
    var key = 'bchof:' + location.pathname;
    flat.appendChild(all);
    var plain = function (s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[’'"“”]/g, '').trim(); };
    function val(k) { return f[k] ? f[k].value : ''; }
    function run() {
      var words = plain(val('q')).split(/\s+/), n = 0, byName = val('order') === 'name';
      items.forEach(function (li) {
        var ok = words.every(function (w) { return plain(li.dataset.name).indexOf(w) >= 0; }) && (!val('cat') || (' ' + li.dataset.cat + ' ').indexOf(' ' + val('cat') + ' ') >= 0) && (!val('year') || li.dataset.year === val('year'));
        li.hidden = !ok;
        if (ok) n++;
      });
      if (byName) items.slice().sort(function (a, b) { return a.dataset.name < b.dataset.name ? -1 : 1; }).forEach(function (li) { all.appendChild(li); });
      else items.forEach(function (li, i) { home[i].appendChild(li); });
      if (parent) { if (byName) parent.insertBefore(flat, none); else flat.remove(); }
      years.forEach(function (y) { y.hidden = byName || !y.querySelector('li:not([hidden])'); });
      box.classList.toggle('by-name', byName);
      none.hidden = n > 0;
      count.textContent = n === 1 ? count.dataset.one : count.dataset.many.replace('{n}', n);
      try { sessionStorage.setItem(key, JSON.stringify(['q', 'cat', 'year', 'order'].map(val))); } catch (e) { /* private window */ }
    }
    form.hidden = false;
    form.addEventListener('submit', function (e) { e.preventDefault(); });
    form.addEventListener('input', run);
    var reset = none.querySelector('button');
    if (reset) reset.onclick = function () { ['q', 'cat', 'year'].forEach(function (k) { if (f[k]) f[k].value = ''; }); run(); };
    // coming back from a profile: the same filters as before
    try {
      var nav = performance.getEntriesByType('navigation')[0], back = nav && nav.type === 'back_forward' || document.referrer.indexOf(location.origin + location.pathname) === 0;
      var old = back && JSON.parse(sessionStorage.getItem(key));
      if (old) ['q', 'cat', 'year', 'order'].forEach(function (k, i) { if (f[k]) f[k].value = old[i]; });
    } catch (e) { /* no memory */ }
    run();
  });

  /* ---- a photo, larger ---- */
  each('.bchof-zoom', function (a) {
    a.addEventListener('click', function (e) {
      if (e.ctrlKey || e.metaKey || e.shiftKey || !window.HTMLDialogElement) return;
      e.preventDefault();
      var fig = a.closest('figure'), cap = fig.querySelector('figcaption'), fr = a.closest('.bchof').lang === 'fr';
      var d = make('dialog', { 'class': 'bchof-big' }), bar = make('div'), x = make('button', { type: 'button', 'class': 'bchof-btn' }, fr ? 'Fermer' : 'Close');
      d.appendChild(make('img', { src: a.href, alt: a.querySelector('img').alt }));
      bar.appendChild(make('span', {}, cap ? cap.textContent : ''));
      bar.appendChild(x); d.appendChild(bar);
      x.onclick = function () { d.close(); };
      d.onclick = function (ev) { if (ev.target === d) d.close(); };
      d.onclose = function () { d.remove(); a.focus({ preventScroll: true }); };
      a.closest('.bchof').appendChild(d);
      d.showModal();
      // in a tall frame of another website the middle of the frame may be out of sight
      if (window.parent !== window) { d.style.margin = '0 auto'; d.style.top = Math.max(0, a.getBoundingClientRect().top - 20) + 'px'; }
    });
  });

  /* ---- the suggestion form ---- */
  each('.bchof-form', function (form) {
    var c = JSON.parse(form.dataset.cfg), t = function (s) { return c.t[s] || s; }, f = form.elements;
    var err = form.querySelector('.bchof-err'), start = form.querySelector('.bchof-start'), how = form.querySelector('.bchof-how'), text = f.text;
    var urls = form.querySelector('.bchof-urls'), addUrl = form.querySelector('.bchof-addurl'), pick = form.querySelector('.bchof-pick input'), list = form.querySelector('.bchof-photos'), rights = form.querySelector('.bchof-rights');
    var photos = [];
    function fail(m) { err.textContent = m; err.hidden = !m; if (m) err.scrollIntoView({ block: 'center' }); }

    function part() {   // offer the current text to correct, for the parts that have one
      if (f.replace.value && text.value === f.replace.dataset.text) text.value = '';
      f.replace.value = ''; how.textContent = t('Write what should be added or corrected.');
      start.hidden = !c.now[f.part.value];
    }
    f.part.onchange = part; part();
    start.onclick = function () {
      var now = c.now[f.part.value];
      text.value = now + (text.value.trim() ? '\n' + text.value : '');
      f.replace.value = '1'; f.replace.dataset.text = now;
      how.textContent = t('Change the text below. What you send would replace the current text.');
      text.rows = 16; start.hidden = true; text.focus();
    };
    addUrl.onclick = function () {
      var row = urls.firstElementChild.cloneNode(true);
      each('input', function (i) { i.value = ''; }, row);
      urls.appendChild(row); row.querySelector('input').focus();
      addUrl.hidden = urls.children.length >= 5;
    };

    pick.onchange = function () {
      fail('');
      [].forEach.call(pick.files, function (file) {
        if (['image/jpeg', 'image/png', 'image/webp'].indexOf(file.type) < 0) return fail(t('Use a JPG, PNG or WebP picture.'));
        if (file.size > c.bytes) return fail(t('This picture is too large.'));
        if (photos.length < c.max) add(file);
      });
      pick.value = '';
    };
    function add(file) {
      var row = make('div', { 'class': 'bchof-photo' }), img = make('img', { alt: '' }), side = make('div'), p = { file: file, slot: make('select') };
      img.src = URL.createObjectURL(file);
      [['more', 'Another photo'], ['head', 'Headshot'], ['boxing', 'Boxing photo']].forEach(function (o) { p.slot.appendChild(make('option', { value: o[0] }, t(o[1]))); });
      var l = make('label'); l.appendChild(make('span', {}, t('What is it?'))); l.appendChild(p.slot); side.appendChild(l);
      [['caption', 'Who is in it, where and when', 500], ['credit', 'Who took it', 200]].forEach(function (o) {
        var x = make('label'); p[o[0]] = make('input', { type: 'text', maxlength: o[2] });
        x.appendChild(make('span', {}, t(o[1]))); x.appendChild(p[o[0]]); side.appendChild(x);
      });
      var rm = make('button', { type: 'button', 'class': 'bchof-btn' }, t('Remove'));
      rm.onclick = function () { photos.splice(photos.indexOf(p), 1); URL.revokeObjectURL(img.src); row.remove(); rights.hidden = !photos.length; f.rights.required = photos.length > 0; };
      side.appendChild(rm); row.appendChild(img); row.appendChild(side); list.appendChild(row);
      photos.push(p); rights.hidden = false; f.rights.required = true;
    }

    form.onsubmit = function (e) {
      e.preventDefault(); fail('');
      if (!text.value.trim() && !photos.length && ![].some.call(urls.querySelectorAll('[name="url[]"]'), function (i) { return i.value.trim(); })) return fail(t('Add a text, a link or a photo first.'));
      var d = new FormData(form), b = form.querySelector('[type=submit]'), label = b.textContent;
      d.append('token', c.token);
      photos.forEach(function (p, i) {
        d.append('photo[' + i + ']', p.file); d.append('slot[' + i + ']', p.slot.value); d.append('caption[' + i + ']', p.caption.value); d.append('credit[' + i + ']', p.credit.value);
      });
      b.disabled = true; b.textContent = t('Sending…');
      fetch(c.rest, { method: 'POST', body: d, credentials: 'omit' }).then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (x) { if (!r.ok) throw new Error(x.message || ''); });
      }).then(function () {
        var done = form.parentNode.querySelector('.bchof-thanks');
        form.hidden = true; done.hidden = false; done.focus(); done.scrollIntoView({ block: 'center' });
      }).catch(function (x) {
        b.disabled = false; b.textContent = label;
        fail(x instanceof TypeError || !x.message ? t('Something went wrong. Check your internet and try again.') : x.message);
      });
    };
  });

  /* ---- inside another website: assets/embed.js there sets the height ---- */
  if (window.parent !== window && document.body.classList.contains('is-embed')) {
    var last = 0, tell = function () {
      var h = Math.ceil(document.querySelector('main').getBoundingClientRect().height);
      if (h !== last) window.parent.postMessage({ bchof: 'height', height: last = h }, '*');
    };
    window.parent.postMessage({ bchof: 'open' }, '*');
    new ResizeObserver(tell).observe(document.querySelector('main'));
    tell();
  }
})();
