/* Boxing Canada Club Finder: a map and search of boxing clubs, from the Boxing Canada National Portal. */
(function () {
  'use strict';
  var T = {
    en: { search: 'Postal code, city or club name', go: 'Search', near: 'Use my location', within: 'Within', any: 'Any distance', programs: 'Programs', clear: 'Clear', results: function (n) { return n === 1 ? '1 club' : n + ' clubs'; }, near_label: function (l) { return 'near ' + l; }, none: 'No clubs match. Try a larger distance or fewer programs.', notFound: 'That place wasn’t found. Showing clubs whose name or city matches instead.', locating: 'Finding your location…', noGeo: 'Your location isn’t available. Search by postal code or city instead.', km: 'km', phone: 'Phone', email: 'Email', web: 'Website', coach: 'Head coach', directions: 'Directions', onMap: 'Show on map', unmapped: function (n) { return n === 1 ? '1 club without a map location isn’t included.' : n + ' clubs without a map location aren’t included.'; }, notOnMap: 'Not on the map yet', you: 'Your search', empty: 'No clubs are listed yet.', cert: 'Boxing Canada Certified Club', certOnly: 'Certified clubs only', stale: '' },
    fr: { search: 'Code postal, ville ou nom du club', go: 'Rechercher', near: 'Utiliser ma position', within: 'Dans un rayon de', any: 'Toute distance', programs: 'Programmes', clear: 'Effacer', results: function (n) { return n === 1 ? '1 club' : n + ' clubs'; }, near_label: function (l) { return 'près de ' + l; }, none: 'Aucun club ne correspond. Essayez une plus grande distance ou moins de programmes.', notFound: 'Ce lieu est introuvable. Voici plutôt les clubs dont le nom ou la ville correspond.', locating: 'Recherche de votre position…', noGeo: 'Votre position n’est pas disponible. Cherchez plutôt par code postal ou ville.', km: 'km', phone: 'Téléphone', email: 'Courriel', web: 'Site Web', coach: 'Entraîneur-chef', directions: 'Itinéraire', onMap: 'Voir sur la carte', unmapped: function (n) { return n === 1 ? '1 club sans emplacement sur la carte n’est pas inclus.' : n + ' clubs sans emplacement sur la carte ne sont pas inclus.'; }, notOnMap: 'Pas encore sur la carte', you: 'Votre recherche', empty: 'Aucun club n’est encore inscrit.', cert: 'Club certifié de Boxe Canada', certOnly: 'Clubs certifiés seulement' }
  };
  var PROV = { AB: 'Alberta', BC: 'British Columbia', MB: 'Manitoba', NB: 'New Brunswick', NL: 'Newfoundland and Labrador', NS: 'Nova Scotia', NT: 'Northwest Territories', NU: 'Nunavut', ON: 'Ontario', PE: 'Prince Edward Island', QC: 'Québec', SK: 'Saskatchewan', YT: 'Yukon' };
  var PROV_FR = { BC: 'Colombie-Britannique', NB: 'Nouveau-Brunswick', NL: 'Terre-Neuve-et-Labrador', NS: 'Nouvelle-Écosse', NT: 'Territoires du Nord-Ouest', PE: 'Île-du-Prince-Édouard' };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var norm = function (s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); };
  var dist = function (a, b) { var R = 6371, r = Math.PI / 180, dLat = (b.lat - a.lat) * r, dLng = (b.lng - a.lng) * r, x = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.sin(dLng / 2) * Math.sin(dLng / 2); return 2 * R * Math.asin(Math.sqrt(x)); };
  var el = function (tag, attrs, html) { var e = document.createElement(tag); for (var k in attrs || {}) { if (k === 'class') e.className = attrs[k]; else e.setAttribute(k, attrs[k]); } if (html != null) e.innerHTML = html; return e; };

  function start(root) {
    var cfg; try { cfg = JSON.parse(root.querySelector('.bccf-data').textContent); } catch (e) { return; }
    var t = T[cfg.lang] || T.en, L = window.L;
    var now = new Date(), today = now.getFullYear() + '-' + ('0' + (now.getMonth() + 1)).slice(-2) + '-' + ('0' + now.getDate()).slice(-2);   // the list can be a kept copy: a certification that has ended since isn't shown
    var clubs = (cfg.clubs || []).map(function (c, i) { c._i = i; c._cert = !!c.certified && (!c.certifiedUntil || c.certifiedUntil >= today); c._has = typeof c.lat === 'number' && typeof c.lng === 'number' && !isNaN(c.lat); return c; });
    var progName = function (k) { var p = (cfg.programs || []).filter(function (x) { return x.key === k; })[0]; return p ? (p[cfg.lang] || p.en) : k; };
    var state = { origin: null, radius: 50, progs: [], cert: false, text: '', active: null };
    var uid = root.id;

    root.innerHTML = '';
    var form = el('form', { class: 'bccf-bar', role: 'search' });
    form.innerHTML = '<label class="bccf-sr" for="' + uid + '-q">' + esc(t.search) + '</label><input id="' + uid + '-q" class="bccf-q" type="search" autocomplete="postal-code" placeholder="' + esc(t.search) + '">' +
      '<button type="submit" class="bccf-btn">' + esc(t.go) + '</button>' +
      (navigator.geolocation ? '<button type="button" class="bccf-btn bccf-ghost bccf-near">' + esc(t.near) + '</button>' : '') +
      '<label class="bccf-within">' + esc(t.within) + ' <select class="bccf-r">' + [10, 25, 50, 100, 250].map(function (k) { return '<option value="' + k + '"' + (k === 50 ? ' selected' : '') + '>' + k + ' ' + t.km + '</option>'; }).join('') + '<option value="0">' + esc(t.any) + '</option></select></label>';
    root.appendChild(form);
    var chips = el('div', { class: 'bccf-progs', role: 'group', 'aria-label': t.programs });
    if (clubs.some(function (c) { return c._cert; })) chips.appendChild(el('button', { type: 'button', class: 'bccf-chip bccf-certchip', 'aria-pressed': 'false', 'data-cert': '1' }, '✓ ' + esc(t.certOnly)));
    var used = {}; clubs.forEach(function (c) { (c.programs || []).forEach(function (k) { used[k] = 1; }); });
    (cfg.programs || []).filter(function (p) { return used[p.key]; }).forEach(function (p) { var b = el('button', { type: 'button', class: 'bccf-chip', 'aria-pressed': 'false', 'data-k': p.key }, esc(p[cfg.lang] || p.en)); chips.appendChild(b); });
    if (chips.children.length) root.appendChild(chips);
    var status = el('p', { class: 'bccf-status', 'aria-live': 'polite' });
    root.appendChild(status);
    var body = el('div', { class: 'bccf-body' });
    var list = el('ol', { class: 'bccf-list' });
    var mapBox = el('div', { class: 'bccf-map', role: 'region', 'aria-label': 'Map' });
    body.appendChild(list); body.appendChild(mapBox); root.appendChild(body);

    var map = null, markers = {}, youMark = null;
    if (L) {
      map = L.map(mapBox, { scrollWheelZoom: false, zoomControl: false });
      L.control.zoom(cfg.lang === 'fr' ? { zoomInTitle: 'Zoom avant', zoomOutTitle: 'Zoom arrière' } : {}).addTo(map);
      L.tileLayer(cfg.tiles, { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' }).addTo(map);
      var icon = L.icon({ iconUrl: cfg.images + 'marker-icon.png', iconRetinaUrl: cfg.images + 'marker-icon-2x.png', shadowUrl: cfg.images + 'marker-shadow.png', iconSize: [25, 41], iconAnchor: [12, 41], popupAnchor: [1, -34], shadowSize: [41, 41] });
      clubs.forEach(function (c) { if (!c._has) return; var m = L.marker([c.lat, c.lng], { icon: icon, title: c.name, alt: c.name }); m.bindPopup(function () { return pop(c); }, { maxWidth: 260, autoPanPadding: [16, 16] }); m.on('click', function () { highlight(c, false); }); markers[c._i] = m; });
    }

    function card(c, short) {
      var where = [c.address, c.city, c.province, c.postal].filter(Boolean).join(', ');
      var web = c.website ? (/^https?:/i.test(c.website) ? c.website : 'https://' + c.website) : '';
      var h = '<div class="bccf-card"><strong class="bccf-name">' + esc(c.name) + '</strong>' + (c._cert ? '<span class="bccf-cert">✓ ' + esc(t.cert) + '</span>' : '') +
        '<div class="bccf-where">' + esc(where || [c.city, (cfg.lang === 'fr' && PROV_FR[c.province]) || PROV[c.province] || c.province].filter(Boolean).join(', ')) + (c._d != null ? ' · <b>' + (c._d < 10 ? c._d.toFixed(1) : Math.round(c._d)) + ' ' + t.km + '</b>' : '') + '</div>';
      if ((c.programs || []).length) h += '<ul class="bccf-tags">' + c.programs.map(function (k) { return '<li>' + esc(progName(k)) + '</li>'; }).join('') + '</ul>';
      if (c.otherPrograms) h += '<p class="bccf-other">' + esc(c.otherPrograms) + '</p>';
      var rows = [];
      if (c.headCoach) rows.push([t.coach, esc(c.headCoach)]);
      if (c.phone) rows.push([t.phone, '<a href="tel:' + esc(String(c.phone).replace(/[^0-9+]/g, '')) + '">' + esc(c.phone) + '</a>']);
      if (c.email) rows.push([t.email, '<a href="mailto:' + esc(c.email) + '">' + esc(c.email) + '</a>']);
      if (web) rows.push([t.web, '<a href="' + esc(web) + '" target="_blank" rel="noopener">' + esc(c.website.replace(/^https?:\/\//i, '').replace(/\/$/, '')) + '</a>']);
      if (rows.length) h += '<dl class="bccf-dl">' + rows.map(function (r) { return '<dt>' + esc(r[0]) + '</dt><dd>' + r[1] + '</dd>'; }).join('') + '</dl>';
      if (c.notes && !short) h += '<p class="bccf-notes">' + esc(c.notes) + '</p>';
      if (c._has) h += '<a class="bccf-dir" target="_blank" rel="noopener" href="https://www.google.com/maps/dir/?api=1&destination=' + c.lat + ',' + c.lng + '">' + esc(t.directions) + ' ↗</a>';
      return h + '</div>';
    }

    function pop(c) {
      var h = '<div class="bccf-pop"><strong>' + esc(c.name) + '</strong>' + (c._cert ? '<span class="bccf-cert">✓ ' + esc(t.cert) + '</span>' : '') + '<div class="bccf-where">' + esc([c.address, c.city, c.province].filter(Boolean).join(', ')) + (c._d != null ? ' · <b>' + (c._d < 10 ? c._d.toFixed(1) : Math.round(c._d)) + ' ' + t.km + '</b>' : '') + '</div>';
      if (c.phone) h += '<div><a href="tel:' + esc(String(c.phone).replace(/[^0-9+]/g, '')) + '">' + esc(c.phone) + '</a></div>';
      return h + '<a class="bccf-dir" target="_blank" rel="noopener" href="https://www.google.com/maps/dir/?api=1&destination=' + c.lat + ',' + c.lng + '">' + esc(t.directions) + ' ↗</a></div>';
    }

    function highlight(c, pan) {
      state.active = c._i;
      [].forEach.call(list.querySelectorAll('.bccf-item'), function (li) { li.classList.toggle('bccf-on', +li.getAttribute('data-i') === c._i); });
      var li = list.querySelector('.bccf-item[data-i="' + c._i + '"]'); if (li && !pan) li.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      if (pan && map && markers[c._i]) { var r = mapBox.getBoundingClientRect(); if (r.top < 0 || r.bottom > window.innerHeight) mapBox.scrollIntoView({ block: 'center', behavior: 'smooth' }); map.setView([c.lat, c.lng], Math.max(map.getZoom(), 13)); markers[c._i].openPopup(); }
    }

    function render(note) {
      var shown = clubs.filter(function (c) { return (!state.cert || c._cert) && state.progs.every(function (k) { return (c.programs || []).indexOf(k) >= 0; }); });
      var unmapped = 0;
      if (state.origin) {
        shown = shown.filter(function (c) { if (!c._has) { unmapped++; return false; } c._d = dist(state.origin, c); return !state.radius || c._d <= state.radius; }).sort(function (a, b) { return a._d - b._d; });
      } else {
        clubs.forEach(function (c) { c._d = null; });
        if (state.text) { var q = norm(state.text); shown = shown.filter(function (c) { return norm([c.name, c.city, c.address, c.postal].join(' ')).indexOf(q) >= 0; }); }
        shown.sort(function (a, b) { return (a.province || '').localeCompare(b.province || '') || (a.city || '').localeCompare(b.city || '') || a.name.localeCompare(b.name); });
      }
      list.innerHTML = '';
      shown.forEach(function (c) {
        var li = el('li', { class: 'bccf-item', 'data-i': c._i }, card(c, false));
        if (c._has) { var b = el('button', { type: 'button', class: 'bccf-show' }, esc(t.onMap)); b.addEventListener('click', function () { highlight(c, true); }); li.querySelector('.bccf-card').appendChild(b); }
        else li.querySelector('.bccf-card').insertAdjacentHTML('beforeend', '<span class="bccf-nomap">' + esc(t.notOnMap) + '</span>');
        list.appendChild(li);
      });
      var msg = clubs.length ? (shown.length ? t.results(shown.length) + (state.origin ? ' ' + t.near_label(state.origin.label) : '') : t.none) : t.empty;
      if (unmapped && state.origin) msg += ' ' + t.unmapped(unmapped);
      status.textContent = (note ? note + ' ' : '') + msg;
      if (map) {
        Object.keys(markers).forEach(function (i) { map.removeLayer(markers[i]); });
        var pts = [];
        shown.forEach(function (c) { if (markers[c._i]) { markers[c._i].addTo(map); pts.push([c.lat, c.lng]); } });
        if (youMark) { map.removeLayer(youMark); youMark = null; }
        if (state.origin) { youMark = L.circleMarker([state.origin.lat, state.origin.lng], { radius: 8, color: '#1D4E89', weight: 3, fillColor: '#fff', fillOpacity: 1 }).bindTooltip(t.you).addTo(map); pts.push([state.origin.lat, state.origin.lng]); }
        if (pts.length > 1) map.fitBounds(pts, { padding: [30, 30], maxZoom: 13 }); else if (pts.length === 1) map.setView(pts[0], 12); else map.setView([56, -96], 3);
      }
    }

    form.addEventListener('submit', function (e) {
      e.preventDefault(); var q = form.querySelector('.bccf-q').value.trim();
      if (!q) { state.origin = null; state.text = ''; render(); return; }
      status.textContent = '…';
      fetch(cfg.geocode + (cfg.geocode.indexOf('?') >= 0 ? '&' : '?') + 'q=' + encodeURIComponent(q) + '&province=' + encodeURIComponent(cfg.province || ''), { headers: { Accept: 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (hit) { if (hit && typeof hit.lat === 'number') { state.origin = { lat: hit.lat, lng: hit.lng, label: q }; state.text = ''; render(); } else { state.origin = null; state.text = q; render(t.notFound); } })
        .catch(function () { state.origin = null; state.text = q; render(t.notFound); });
    });
    var near = form.querySelector('.bccf-near');
    if (near) near.addEventListener('click', function () { status.textContent = t.locating; navigator.geolocation.getCurrentPosition(function (p) { state.origin = { lat: p.coords.latitude, lng: p.coords.longitude, label: t.you.toLowerCase() }; state.text = ''; render(); }, function () { status.textContent = t.noGeo; }, { timeout: 10000, maximumAge: 600000 }); });
    form.querySelector('.bccf-r').addEventListener('change', function (e) { state.radius = +e.target.value; render(); });
    chips.addEventListener('click', function (e) { var b = e.target.closest('.bccf-chip'); if (!b) return; if (b.getAttribute('data-cert')) { state.cert = !state.cert; b.setAttribute('aria-pressed', state.cert ? 'true' : 'false'); render(); return; } var k = b.getAttribute('data-k'), on = state.progs.indexOf(k) < 0; state.progs = on ? state.progs.concat(k) : state.progs.filter(function (x) { return x !== k; }); b.setAttribute('aria-pressed', on ? 'true' : 'false'); render(); });
    render();
    root.bccf = { state: state, render: render };
  }
  var boot = function () { [].forEach.call(document.querySelectorAll('.bccf'), function (r) { if (!r.bccf && r.querySelector('.bccf-data')) start(r); }); };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
