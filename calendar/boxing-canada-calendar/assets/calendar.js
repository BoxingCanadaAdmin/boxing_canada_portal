/* Boxing Canada Calendar: the calendar page and its embedded version. Data: /wp-json/bccal/v1/. No libraries. */
(function () {
  'use strict';
  var C = window.BCCAL, root = document.getElementById('bccal');
  if (!C || !root) return;

  var FR = C.lang === 'fr', LOC = FR ? 'fr-CA' : 'en-CA', me = C.me;
  function L(en, fr) { return FR ? fr : en; }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function fold(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }

  // messages the server gives, in French
  var SERVER_FR = {
    'Add a title, a start date and a location.': 'Ajoutez un titre, une date de début et un lieu.',
    'The end date can’t be before the start date.': 'La date de fin ne peut pas précéder la date de début.',
    'An event can last three months at most. Check the dates.': 'Un événement peut durer trois mois au maximum. Vérifiez les dates.',
    'The end time must be after the start time.': 'L’heure de fin doit être après l’heure de début.',
    'Add a start time too.': 'Ajoutez aussi une heure de début.',
    'Say until when the event repeats.': 'Indiquez jusqu’à quand l’événement se répète.',
    'An event can repeat for two years at most.': 'Un événement peut se répéter pendant deux ans au maximum.',
    'The event is longer than the time between two dates of the series.': 'L’événement est plus long que l’intervalle entre deux dates de la série.',
    'Give the organizer a reason.': 'Donnez une raison à l’organisateur.',
    'This event is no longer on the calendar.': 'Cet événement n’est plus au calendrier.',
    'Only the organizer and administrators can change this event.': 'Seuls l’organisateur et les administrateurs peuvent modifier cet événement.',
    'Only the organizer and administrators can remove this event.': 'Seuls l’organisateur et les administrateurs peuvent retirer cet événement.',
    'This event isn’t waiting for your approval.': 'Cet événement n’attend pas votre approbation.',
    'This event isn’t on the calendar, or you need to sign in to see it.': 'Cet événement n’est pas au calendrier, ou vous devez vous connecter pour le voir.',
    'Sign in as a coach, an official, a medical official or an administrator to add events.': 'Connectez-vous comme entraîneur, officiel, officiel médical ou administrateur pour ajouter des événements.',
    'The event couldn’t be saved. Please try again.': 'L’événement n’a pas pu être enregistré. Veuillez réessayer.'
  };

  /* ---------- days ("YYYY-MM-DD") ---------- */
  function utc(d) { return new Date(d + 'T00:00:00Z'); }
  function iso(x) { return x.toISOString().slice(0, 10); }
  function add(d, n) { var x = utc(d); x.setUTCDate(x.getUTCDate() + n); return iso(x); }
  function addMonths(d, n) { var x = utc(d.slice(0, 7) + '-01'); x.setUTCMonth(x.getUTCMonth() + n); return iso(x); }
  function gap(a, b) { return Math.round((utc(b) - utc(a)) / 864e5); }
  function weekStart(d) { return add(d, -utc(d).getUTCDay()); }
  function fmt(d, o) { o.timeZone = 'UTC'; return utc(d).toLocaleDateString(LOC, o); }
  function cap(s) { return s.charAt(0).toUpperCase() + s.slice(1); }
  function day(d) { return cap(fmt(d, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })); }
  function monthName(d) { return cap(fmt(d, { month: 'long', year: 'numeric' })); }
  function range(a, b) {
    if (a === b) return fmt(a, { month: 'short', day: 'numeric', year: 'numeric' });
    return fmt(a, a.slice(0, 4) === b.slice(0, 4) ? { month: 'short', day: 'numeric' } : { month: 'short', day: 'numeric', year: 'numeric' }) + L(' to ', ' au ') + fmt(b, { month: 'short', day: 'numeric', year: 'numeric' });
  }
  function time(t) {
    if (!t) return '';
    var h = +t.slice(0, 2), m = t.slice(3);
    return FR ? h + ' h' + (m === '00' ? '' : ' ' + m) : (h % 12 || 12) + ':' + m + (h < 12 ? ' a.m.' : ' p.m.');
  }
  // the moment a clock in time zone tz shows this day and time
  function moment(d, t, tz) {
    var guess = Date.parse(d + 'T' + t + ':00Z'), at = guess;
    for (var i = 0; i < 2; i++) {
      var p = {};
      new Intl.DateTimeFormat('en-US', { timeZone: tz, hourCycle: 'h23', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit' }).formatToParts(new Date(at)).forEach(function (x) { p[x.type] = x.value; });
      at += guess - Date.parse(p.year + '-' + p.month + '-' + p.day + 'T' + p.hour + ':' + p.minute + ':00Z');
    }
    return new Date(at);
  }
  function zone(e) {
    if (!e.startTime || !e.tz) return '';
    try {
      var p = new Intl.DateTimeFormat(LOC, { timeZone: e.tz, timeZoneName: 'short' }).formatToParts(moment(e.start, e.startTime, e.tz));
      return (p.filter(function (x) { return x.type === 'timeZoneName'; })[0] || {}).value || '';
    } catch (x) { return ''; }
  }
  function times(e) {
    if (e.async) return time(e.startTime) + L(' (first day) to ', ' (premier jour) à ') + time(e.endTime) + L(' (last day) ', ' (dernier jour) ') + zone(e);
    if (!e.startTime) return '';
    return time(e.startTime) + (e.endTime && !(e.days || []).length ? L(' to ', ' à ') + time(e.endTime) : '') + ' ' + zone(e);
  }

  /* ---------- words ---------- */
  var TYPE = {}; C.types.forEach(function (t) { TYPE[t.key] = t; });
  function typeOne(k) { return L(TYPE[k].one, TYPE[k].oneFr); }
  function typeMany(k) { return L(TYPE[k].en, TYPE[k].fr); }
  // a text in the reader's language, or in the other one where only that is filled in
  function tx(e, k) { return (FR ? e[k + 'Fr'] || e[k] : e[k] || e[k + 'Fr']) || ''; }
  function title(e) { return tx(e, 'title'); }
  function place(p) { return p ? (C.provinces[p] ? L(C.provinces[p].en, C.provinces[p].fr) : p) : L('National', 'National'); }
  function host(e) { return tx(e, 'host'); }
  function where(e) { return [tx(e, 'location'), e.delivery === 'online' ? L('Online', 'En ligne') : e.delivery === 'hybrid' ? L('In person and online', 'En personne et en ligne') : ''].filter(function (x, i, a) { return x && a.indexOf(x) === i; }).join(' · '); }
  var APP = { competitions: L('Competitions', 'Compétitions'), governance: L('Governance', 'Gouvernance'), portal: L('the Member Portal', 'le Portail des membres') };
  function appIn(a) { return { competitions: L('in Competitions', 'dans Compétitions'), governance: L('in Governance', 'dans Gouvernance'), portal: L('in the Member Portal', 'dans le Portail des membres') }[a]; }
  function badge(e) {
    var b = {
      both: ['warn', L('Awaiting PTSO and Boxing Canada approval', 'En attente de l’OSPT et de Boxe Canada')],
      ptso: ['warn', L('Awaiting PTSO approval', 'En attente de l’OSPT')],
      nso: ['warn', L('Awaiting Boxing Canada approval', 'En attente de Boxe Canada')],
      rejected: ['bad', L('Not approved', 'Non approuvé')],
      sanction: ['warn', L('Sanction requested, not approved yet', 'Sanction demandée, pas encore approuvée')],
      private: ['info', L('Not public yet', 'Pas encore public')],
      members: ['info', L('Committee members only', 'Membres du comité seulement')]
    }[e.state];
    var out = b ? tag(b[0], b[1]) : '';
    if (e.status === 'cancelled') out = tag('bad', L('Cancelled', 'Annulé')) + out;
    if (e.status === 'postponed') out = tag('warn', L('Postponed', 'Reporté')) + out;
    return out;
  }
  function tag(tone, text) { return '<span class="bccal-tag bccal-tag-' + tone + '">' + esc(text) + '</span>'; }
  function dot(k) { return '<i class="bccal-dot" style="background:' + TYPE[k].color + '" aria-hidden="true"></i>'; }
  function mineText(e) {
    var w = { boxer: L('You are competing', 'Vous êtes en compétition'), coach: L('You are coaching', 'Vous êtes entraîneur'), official: L('You are officiating', 'Vous êtes officiel'), medical: L('You are on the medical team', 'Vous faites partie de l’équipe médicale'), member: L('You are on this committee', 'Vous êtes membre de ce comité'), organizer: L('You added this', 'Vous l’avez ajouté') };
    return (e.mine || []).map(function (k) { return w[k] || ''; }).filter(Boolean).join(' · ');
  }

  /* ---------- state ---------- */
  var small = window.matchMedia && matchMedia('(max-width: 640px)').matches;
  var types0 = String(C.start.type || '').split(',').filter(function (k) { return TYPE[k]; });
  var S = {
    view: ['month', 'week', 'list'].indexOf(C.start.view) >= 0 ? C.start.view : small ? 'list' : 'month',
    date: C.start.date || C.today,
    ptso: C.start.ptso === 'ALL' ? '' : C.start.ptso === 'NAT' || C.provinces[C.start.ptso] ? C.start.ptso : (me.signed && !me.nso ? me.province : ''),
    types: types0, q: '', mine: false, months: 3,
    from: '', to: '', events: null, inbox: { approve: [], mine: [] }, error: ''
  };
  var defaults = { view: small ? 'list' : 'month', ptso: me.signed && !me.nso ? me.province : '' };

  function api(path, opt) {
    opt = opt || {};
    var h = { Accept: 'application/json' };
    if (C.nonce) h['X-WP-Nonce'] = C.nonce;
    if (opt.body) h['Content-Type'] = 'application/json';
    return fetch(C.rest + path, { method: opt.method || 'GET', headers: h, body: opt.body ? JSON.stringify(opt.body) : undefined, credentials: C.embed ? 'omit' : 'same-origin' }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (r.ok) return j;
        if (j && j.code === 'rest_cookie_invalid_nonce') throw new Error(L('This page has been open a long time. Load it again, then retry.', 'Cette page est ouverte depuis longtemps. Rechargez-la, puis réessayez.'));
        var m = j && j.code === 'bccal' ? j.message : L('The calendar couldn’t be reached. Please try again.', 'Le calendrier est inaccessible. Veuillez réessayer.');
        throw new Error(FR && SERVER_FR[m] ? SERVER_FR[m] : m);
      });
    });
  }

  var loadNo = 0;
  function load(force) {
    var lo = addMonths(S.date, -1), hi = add(addMonths(S.date, S.view === 'list' ? S.months + 1 : 2), 7);
    if (!force && S.events && lo >= S.from && hi <= S.to) { draw(); return Promise.resolve(); }
    var from = addMonths(S.date, -3), to = addMonths(S.date, Math.max(14, Math.min(S.months + 2, 22))), no = ++loadNo;
    if (!S.events) draw();
    return api('events?from=' + from + '&to=' + to).then(function (r) {
      if (no !== loadNo) return;
      S.events = r.events; S.inbox = r.inbox; S.from = from; S.to = to; S.error = '';
      draw();
    }).catch(function (x) { if (no === loadNo) { S.error = x.message; S.events = S.events || []; draw(); } });
  }

  function shown() {
    var words = fold(S.q).split(/\s+/).filter(Boolean);
    return (S.events || []).filter(function (e) {
      if (S.ptso === 'NAT' ? e.province : S.ptso && e.province && e.province !== S.ptso) return false;
      if (S.types.length && S.types.indexOf(e.type) < 0) return false;
      if (S.mine && !(e.mine || []).length) return false;
      if (!words.length) return true;
      var text = fold([e.title, e.titleFr, e.location, e.locationFr, e.host, e.hostFr, e.description, e.descriptionFr, typeOne(e.type), typeMany(e.type), e.province ? place(e.province) + ' ' + e.province : 'national', e.details && [e.details.level, e.details.levelFr, e.details.instructor].join(' ')].join(' '));
      return words.every(function (w) { return text.indexOf(w) >= 0; });
    });
  }

  function remember() {
    if (C.embed) return;
    try {
      var u = new URL(location.href), p = u.searchParams;
      ['view', 'ptso', 'type', 'date', 'event'].forEach(function (k) { p.delete(k); });
      if (S.view !== defaults.view) p.set('view', S.view);
      if (S.ptso !== defaults.ptso) p.set('ptso', S.ptso || 'ALL');
      if (S.types.length) p.set('type', S.types.join(','));
      if (S.date.slice(0, 7) !== C.today.slice(0, 7)) p.set('date', S.date);
      history.replaceState(null, '', u);
    } catch (x) { /* the address stays as it was */ }
  }

  /* ---------- the page ---------- */
  function frame() {
    var provs = Object.keys(C.provinces).sort(function (a, b) { return place(a).localeCompare(place(b), LOC); });
    var btn = function (act, cls, text) { return '<button type="button" class="bcu-btn ' + cls + '" data-act="' + act + '">' + text + '</button>'; };
    root.innerHTML =
      '<div class="bccal-head"><div><h1 class="bccal-h1">' + L('Calendar', 'Calendrier') + '</h1><p class="bccal-sub">' + L('Boxing shows, tournaments, courses and committee meetings across Canada.', 'Galas de boxe, tournois, formations et réunions de comités partout au Canada.') + '</p></div><div class="bccal-actions" data-bcu="more">' +
      (C.signIn ? '<a class="bcu-btn" data-bcu="hide" href="' + esc(C.signIn) + '">' + L('Sign in', 'Se connecter') + '</a>' : '') +
      btn('subscribe', '', L('Subscribe', 'S’abonner')) + (C.embed ? '' : btn('csv', '', L('Export', 'Exporter'))) +
      (canAdd() ? btn('add', 'bcu-btn-primary', L('Add event', 'Ajouter un événement')) : '') + '</div></div>' +
      '<div class="bccal-inbox"></div>' +
      '<div class="bccal-bar"><div class="bccal-nav">' + btn('prev', 'bcu-btn-sm" aria-label="' + L('Earlier', 'Précédent'), '‹') + btn('today', 'bcu-btn-sm', L('Today', 'Aujourd’hui')) + btn('next', 'bcu-btn-sm" aria-label="' + L('Later', 'Suivant'), '›') + '<h2 class="bccal-period" aria-live="polite"></h2></div>' +
      '<div class="bcu-seg bccal-views" data-bcu="choice" data-bcu-label="' + L('View', 'Affichage') + '" role="group" aria-label="' + L('View', 'Affichage') + '">' + [['month', L('Month', 'Mois')], ['week', L('Week', 'Semaine')], ['list', L('List', 'Liste')]].map(function (v) { return '<button type="button" data-act="view" data-v="' + v[0] + '">' + v[1] + '</button>'; }).join('') + '</div>' +
      '<button type="button" data-bcu="more" class="bcu-btn bccal-fbtn" data-act="filters" aria-expanded="false"></button></div>' +
      '<div class="bccal-fbox"><div class="bccal-filters"><input type="search" class="bcu-field bccal-q" placeholder="' + L('Search events, places, clubs', 'Chercher un événement, un lieu, un club') + '" aria-label="' + L('Search', 'Chercher') + '">' +
      '<select class="bcu-field bccal-ptso" data-bcu="choice" data-bcu-always data-bcu-label="' + L('Where', 'Où') + '" aria-label="PTSO"><option value="">' + L('All of Canada', 'Tout le Canada') + '</option><option value="NAT">' + L('National events only', 'Événements nationaux seulement') + '</option>' + provs.map(function (p) { return '<option value="' + p + '">' + esc(place(p)) + L(' and national', ' et nationaux') + '</option>'; }).join('') + '</select>' +
      (me.signed ? '<label class="bccal-check"><input type="checkbox" class="bccal-mine"> ' + L('Only mine', 'Les miens seulement') + '</label>' : '') + '</div>' +
      '<div class="bccal-types" role="group" aria-label="' + L('Kinds of event', 'Types d’événements') + '"></div></div>' +
      '<div class="bccal-body" aria-busy="true"></div><p class="bccal-foot">' + (C.embed && C.url ? '<a target="_blank" rel="noopener" href="' + esc(C.url) + '">' + L('Open the full Boxing Canada calendar', 'Ouvrir le calendrier complet de Boxe Canada') + '</a>' : '') + '</p>';
    root.querySelector('.bccal-ptso').value = S.ptso;
    root.querySelector('.bccal-q').addEventListener('input', function (ev) { S.q = ev.target.value; draw(); });
    root.querySelector('.bccal-ptso').addEventListener('change', function (ev) { S.ptso = ev.target.value; remember(); draw(); });
    if (me.signed) root.querySelector('.bccal-mine').addEventListener('change', function (ev) { S.mine = ev.target.checked; draw(); });
  }
  function canAdd() { return !C.embed && (me.canAdd || C.add.competition || C.add.committees.length); }

  function draw() {
    var list = shown(), body = root.querySelector('.bccal-body');
    root.querySelectorAll('.bccal-views button').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.v === S.view); b.classList.toggle('is-on', b.dataset.v === S.view); });
    root.querySelector('.bccal-types').innerHTML = C.types.map(function (t) {
      var on = S.types.indexOf(t.key) >= 0;
      return '<button type="button" class="bccal-type' + (on ? ' is-on' : S.types.length ? ' is-off' : '') + '" aria-pressed="' + on + '" data-act="type" data-k="' + t.key + '">' + dot(t.key) + esc(typeMany(t.key)) + '</button>';
    }).join('') + (S.types.length ? '<button type="button" class="bcu-btn bcu-btn-sm bcu-btn-quiet" data-act="alltypes">' + L('Show all', 'Tout afficher') + '</button>' : '');
    // phones: the filters are behind one button that says how many are on
    var nf = (S.q ? 1 : 0) + (S.types.length ? 1 : 0) + (S.mine ? 1 : 0) + (S.ptso ? 1 : 0), fb = root.querySelector('.bccal-fbtn');
    fb.setAttribute('aria-expanded', S.filters ? 'true' : 'false'); fb.classList.toggle('is-on', !!S.filters);
    fb.textContent = (S.filters ? L('Hide filters', 'Masquer les filtres') : L('Filters', 'Filtres')) + (nf && !S.filters ? ' (' + nf + ')' : '');
    root.querySelector('.bccal-fbox').classList.toggle('is-open', !!S.filters);
    var ws = weekStart(S.date);
    root.querySelector('.bccal-period').textContent = S.view === 'week' ? range(ws, add(ws, 6)) : monthName(S.date);
    var n = S.inbox.approve.length, m = S.inbox.mine.length;
    root.querySelector('.bccal-inbox').innerHTML =
      (n ? '<div class="bcu-note bcu-note-warn bccal-note"><span>' + (n === 1 ? L('1 event is waiting for your approval.', '1 événement attend votre approbation.') : L(n + ' events are waiting for your approval.', n + ' événements attendent votre approbation.')) + '</span><button type="button" class="bcu-btn bcu-btn-sm" data-act="inbox">' + L('Review', 'Examiner') + '</button></div>' : '') +
      (m ? '<div class="bcu-note bcu-note-info bccal-note"><span>' + (m === 1 ? L('1 event you added is not on the calendar yet.', '1 événement que vous avez ajouté n’est pas encore au calendrier.') : L(m + ' events you added are not on the calendar yet.', m + ' événements que vous avez ajoutés ne sont pas encore au calendrier.')) + '</span><button type="button" class="bcu-btn bcu-btn-sm" data-act="submitted">' + L('See them', 'Les voir') + '</button></div>' : '') +
      (S.error ? '<div class="bcu-note bcu-note-bad bccal-note"><span>' + esc(S.error) + '</span><button type="button" class="bcu-btn bcu-btn-sm" data-act="retry">' + L('Try again', 'Réessayer') + '</button></div>' : '');
    body.setAttribute('aria-busy', S.events ? 'false' : 'true');
    body.innerHTML = !S.events ? '<p class="bccal-empty">' + L('Loading the calendar…', 'Chargement du calendrier…') + '</p>' : S.view === 'month' ? month(list) : S.view === 'week' ? week(list) : agenda(list);
  }

  function on(list, d) { return list.filter(function (e) { return e.start <= d && e.end >= d; }); }
  function timeOn(e, d) {
    var x = (e.days || []).filter(function (y) { return y.date === d; })[0];
    if (x) return x.start;
    // a tournament's other days have times of their own, and an open vote starts once; a course starts at the same time daily
    return d !== e.start && (e.async || e.src === 'competitions') ? '' : e.startTime;
  }
  function cls(e) { return (['published', 'members'].indexOf(e.state) < 0 ? ' is-pending' : '') + (e.status === 'cancelled' ? ' is-cancelled' : '') + ((e.mine || []).length ? ' is-mine' : ''); }

  function month(list) {
    var first = S.date.slice(0, 7) + '-01', start = weekStart(first), last = add(addMonths(first, 1), -1), h = '';
    h += '<div class="bccal-month"><div class="bccal-dow" aria-hidden="true">' + [0, 1, 2, 3, 4, 5, 6].map(function (i) { return '<span>' + esc(fmt(add(start, i), { weekday: 'short' }).replace('.', '')) + '</span>'; }).join('') + '</div>';
    for (var w = start; w <= last; w = add(w, 7)) {
      var end = add(w, 6), lanes = [], more = [0, 0, 0, 0, 0, 0, 0], bars = '', MAX = 4;
      var evs = list.filter(function (e) { return e.start <= end && e.end >= w; }).sort(function (a, b) {
        var la = gap(a.start, a.end), lb = gap(b.start, b.end);
        return (la > 0) !== (lb > 0) ? (la > 0 ? -1 : 1) : a.start.localeCompare(b.start) || lb - la || (a.startTime || '').localeCompare(b.startTime || '');
      });
      // each event takes the first free line of the week; days with too many show "+2 more"
      var placed = evs.map(function (e) {
        var a = Math.max(0, gap(w, e.start)), b = Math.min(6, gap(w, e.end)), l = 0;
        while (lanes[l] && lanes[l].slice(a, b + 1).some(Boolean)) l++;
        lanes[l] = lanes[l] || [0, 0, 0, 0, 0, 0, 0];
        for (var i = a; i <= b; i++) lanes[l][i] = 1;
        return { e: e, a: a, b: b, l: l };
      });
      var cut = lanes.length > MAX ? MAX - 1 : MAX;
      placed.forEach(function (p) {
        if (p.l >= cut) { for (var i = p.a; i <= p.b; i++) more[i]++; return; }
        var e = p.e, t = timeOn(e, add(w, p.a));
        bars += '<button type="button" class="bccal-ev' + cls(e) + (e.start < w ? ' is-from' : '') + (e.end > end ? ' is-on-to' : '') + '" style="grid-column:' + (p.a + 1) + '/span ' + (p.b - p.a + 1) + ';grid-row:' + (p.l + 2) + ';--c:' + TYPE[e.type].color + '" data-act="open" data-id="' + esc(e.id) + '" title="' + esc(title(e) + ' · ' + typeOne(e.type)) + '">' + (t ? '<small>' + esc(time(t)) + '</small> ' : '') + '<span>' + esc(title(e)) + '</span></button>';
      });
      h += '<div class="bccal-week" style="--lanes:' + Math.max(2, Math.min(lanes.length, cut)) + '">';
      for (var i = 0; i < 7; i++) {
        var d = add(w, i), n = on(list, d).length;
        h += '<div class="bccal-cell' + (d.slice(0, 7) !== first.slice(0, 7) ? ' is-out' : '') + (d === C.today ? ' is-today' : '') + '" style="grid-column:' + (i + 1) + '"></div>' +
          '<button type="button" class="bccal-num' + (d === C.today ? ' is-today' : '') + (d.slice(0, 7) !== first.slice(0, 7) ? ' is-out' : '') + '" style="grid-column:' + (i + 1) + '" data-act="day" data-d="' + d + '" aria-label="' + esc(day(d) + ', ' + (n === 1 ? L('1 event', '1 événement') : n + L(' events', ' événements'))) + '">' + (+d.slice(8)) + '</button>';
        if (more[i]) h += '<button type="button" class="bccal-more" style="grid-column:' + (i + 1) + ';grid-row:' + (cut + 2) + '" data-act="day" data-d="' + d + '">+' + more[i] + L(' more', ' autres') + '</button>';
      }
      h += bars + '</div>';
    }
    return h + '</div>' + (list.some(function (e) { return e.start <= last && e.end >= first; }) ? '' : empty());
  }

  function card(e, d) {
    var t = d ? timeOn(e, d) : e.startTime;
    return '<button type="button" class="bccal-card' + cls(e) + '" style="--c:' + TYPE[e.type].color + '" data-act="open" data-id="' + esc(e.id) + '">' +
      (t ? '<small>' + esc(time(t)) + '</small>' : '') + '<b>' + esc(title(e)) + '</b><small>' + esc(tx(e, 'location') || (e.delivery === 'online' ? L('Online', 'En ligne') : host(e) || '')) + '</small></button>';
  }
  function week(list) {
    var w = weekStart(S.date), h = '<div class="bccal-days">';
    for (var i = 0; i < 7; i++) {
      var d = add(w, i), evs = on(list, d).sort(function (a, b) { return (timeOn(a, d) || '').localeCompare(timeOn(b, d) || ''); });
      h += '<section class="bccal-daycol' + (d === C.today ? ' is-today' : '') + (evs.length ? '' : ' is-empty') + '"><h3>' + esc(cap(fmt(d, { weekday: 'short' }).replace('.', ''))) + ' <span>' + (+d.slice(8)) + '</span></h3>' + evs.map(function (e) { return card(e, d); }).join('') + '</section>';
    }
    return h + '</div>' + (list.some(function (e) { return e.start <= add(w, 6) && e.end >= w; }) ? '' : empty());
  }

  function row(e) {
    return '<li><button type="button" class="bccal-row' + cls(e) + '" data-act="open" data-id="' + esc(e.id) + '" style="--c:' + TYPE[e.type].color + '">' +
      '<span class="bccal-date"><small>' + esc(fmt(e.start, { month: 'short' }).replace('.', '')) + '</small><b>' + (+e.start.slice(8)) + '</b><small>' + esc(fmt(e.start, { weekday: 'short' }).replace('.', '')) + '</small></span>' +
      '<span class="bccal-what"><b>' + esc(title(e)) + '</b> ' + badge(e) + '<span class="bccal-meta">' + dot(e.type) + esc([typeOne(e.type), e.start !== e.end ? range(e.start, e.end) : '', times(e), where(e)].filter(Boolean).join(' · ')) + '</span>' + ((e.mine || []).length ? '<span class="bccal-meta bccal-you">' + esc(mineText(e)) + '</span>' : '') + '</span>' +
      '<span class="bccal-prov">' + esc(e.province || L('National', 'National')) + '</span></button></li>';
  }
  function agenda(list) {
    var first = S.date.slice(0, 7) + '-01', stop = addMonths(first, S.months), now = first.slice(0, 7) === C.today.slice(0, 7) ? C.today : first, h = '', m = '';
    var evs = list.filter(function (e) { return e.end >= now && e.start < stop; });
    evs.forEach(function (e) {
      var k = (e.start < now ? now : e.start).slice(0, 7);
      if (k !== m) { h += (m ? '</ul>' : '') + '<h3 class="bccal-mh">' + esc(monthName(k + '-01')) + '</h3><ul class="bccal-list">'; m = k; }
      h += row(e);
    });
    return (h ? h + '</ul>' : empty()) + (S.months < 18 ? '<p class="bccal-center"><button type="button" class="bcu-btn" data-act="later">' + L('Show later events', 'Afficher les événements suivants') + '</button></p>' : '');
  }
  function empty() {
    var f = S.q || S.types.length || S.mine || S.ptso;
    return '<p class="bccal-empty">' + (f ? L('No events match these filters.', 'Aucun événement ne correspond à ces filtres.') + ' <button type="button" class="bcu-btn bcu-btn-sm bcu-btn-quiet" data-act="clear">' + L('Clear the filters', 'Effacer les filtres') + '</button>' : L('No events in this period.', 'Aucun événement pour cette période.')) + '</p>';
  }

  /* ---------- windows ---------- */
  var dlg = null;
  function modal(head, body, foot, cls2) {
    closeModal();
    dlg = document.createElement('dialog');
    dlg.className = 'bccal-dlg ' + (cls2 || '');
    dlg.setAttribute('aria-labelledby', 'bccal-dt');
    dlg.innerHTML = '<div class="bccal-dh"><h2 id="bccal-dt">' + esc(head) + '</h2><button type="button" class="bccal-x" data-act="close" aria-label="' + L('Close', 'Fermer') + '">×</button></div><div class="bccal-db">' + body + '</div>' + (foot ? '<div class="bccal-df">' + foot + '</div>' : '');
    root.appendChild(dlg);
    var d = dlg;
    d.addEventListener('close', function () { d.remove(); if (dlg === d) dlg = null; });
    // a click on the dark area closes it, except a form being filled in
    d.addEventListener('mousedown', function (ev) { if (ev.target === d && !d.querySelector('form')) d.close(); });
    if (d.showModal) d.showModal(); else d.setAttribute('open', '');
    return d;
  }
  function closeModal() { if (dlg) { var d = dlg; dlg = null; if (d.close && d.open) d.close(); d.remove(); } }
  function say(text, bad) {
    var n = document.createElement('div');
    n.className = 'bccal-toast' + (bad ? ' is-bad' : ''); n.setAttribute('role', 'status'); n.textContent = text;
    root.appendChild(n); setTimeout(function () { n.remove(); }, 6000);
  }

  function find(id) {
    var all = (S.events || []).concat(S.inbox.approve, S.inbox.mine);
    return all.filter(function (e) { return e.id === id; })[0] || extra[id] || null;
  }
  var extra = {}, current = null;

  function details(e) {
    current = e;
    var rows = [], F = function (k, v, long) { if (v) rows.push('<div' + (long ? ' class="is-long"' : '') + '><dt>' + esc(k) + '</dt><dd>' + v + '</dd></div>'); };
    F(L('When', 'Quand'), esc(e.start === e.end ? day(e.start) : range(e.start, e.end)) + (times(e) && !(e.days || []).length ? '<br>' + esc(times(e)) : ''));
    if ((e.days || []).length) F(L('Daily times', 'Heures par jour'), e.days.map(function (x) { return esc(cap(fmt(x.date, { weekday: 'short', month: 'short', day: 'numeric' }))) + (x.start ? ', ' + esc(time(x.start) + (x.end ? L(' to ', ' à ') + time(x.end) : '')) : ''); }).join('<br>') + '<br><small>' + esc(zone(e)) + '</small>', true);
    try {
      var mineTz = Intl.DateTimeFormat().resolvedOptions().timeZone;
      if (e.startTime && e.tz && mineTz) {
        var at = moment(e.start, e.startTime, e.tz), o = { weekday: 'short', hour: 'numeric', minute: '2-digit', timeZoneName: 'short' }, o2 = { weekday: 'short', hour: 'numeric', minute: '2-digit', timeZone: e.tz };
        if (at.toLocaleString(LOC, { weekday: 'short', hour: 'numeric', minute: '2-digit' }) !== at.toLocaleString(LOC, o2)) F(L('Starts, in your time', 'Début, à votre heure'), esc(at.toLocaleString(LOC, o)));
      }
    } catch (x) { /* the event's own time is shown */ }
    if (e.repeat) F(L('Repeats', 'Répétition'), esc({ weekly: L('Every week', 'Chaque semaine'), biweekly: L('Every two weeks', 'Toutes les deux semaines'), monthly: L('Every month', 'Chaque mois') }[e.repeat] + L(', until ', ', jusqu’au ') + fmt(e.repeatUntil, { month: 'short', day: 'numeric', year: 'numeric' })));
    F(L('Where', 'Lieu'), linked(where(e)));
    F('PTSO', esc(e.province ? place(e.province) : L('National (Boxing Canada)', 'National (Boxe Canada)')));
    F(e.src === 'governance' ? L('Committee', 'Comité') : L('Host', 'Hôte'), esc(host(e)));
    var x = e.details || {};
    F(L('Course', 'Formation'), esc(tx(x, 'level'))); F(L('Instructor', 'Formateur'), esc(x.instructor));
    F(L('Language', 'Langue'), esc({ en: L('English', 'Anglais'), fr: L('French', 'Français'), both: L('English and French', 'Anglais et français') }[e.language] || ''));
    F(L('Cost', 'Coût'), esc(tx(x, 'cost'))); F(L('Places', 'Places'), esc(tx(x, 'capacity'))); F(L('Register by', 'Inscription avant le'), x.registerBy ? esc(range(x.registerBy, x.registerBy)) : '');
    F('Contact', [esc(e.contactName), e.contactEmail ? '<a href="mailto:' + esc(e.contactEmail) + '">' + esc(e.contactEmail) + '</a>' : ''].filter(Boolean).join('<br>'));
    var text = tx(e, 'description'), h = '<p class="bccal-tags"><span class="bccal-tag">' + dot(e.type) + esc(typeOne(e.type)) + '</span>' + badge(e) + '</p>';
    if ((e.mine || []).length) h += '<p class="bccal-you">' + esc(mineText(e)) + '</p>';
    h += '<dl class="bccal-dl">' + rows.join('') + '</dl>' + (text ? '<div class="bccal-text">' + linked(text).replace(/\n/g, '<br>') + '</div>' : '');
    if (tx(e, 'link')) h += '<p><a class="bcu-btn" target="_blank" rel="noopener" href="' + esc(tx(e, 'link')) + '">' + (TYPE[e.type].own && e.type !== 'meeting' ? L('Register or learn more', 'S’inscrire ou en savoir plus') : L('More information', 'Plus de renseignements')) + '</a></p>';
    if (e.can && e.can.edit) {
      var ok = function (who, a) { return '<li>' + (a ? tag('ok', who) + ' ' + esc([a.by, a.at].filter(Boolean).join(', ')) : tag('warn', who) + ' ' + L('not yet', 'pas encore')) + '</li>'; };
      h += '<div class="bccal-appr"><h3>' + L('Approvals', 'Approbations') + '</h3><ul>' + (e.province ? ok('PTSO', e.ptsoOk) : '') + (!e.province || C.nsoStep ? ok(L('Boxing Canada', 'Boxe Canada'), e.nsoOk) : '') + '</ul>' +
        (e.rejection ? '<p class="bcu-note bcu-note-bad">' + L('Not approved', 'Non approuvé') + (e.rejection.by ? ' (' + esc(e.rejection.by) + ')' : '') + L(': ', ' : ') + esc(e.rejection.reason) + '</p>' : '') +
        (lacks(e) ? '<p class="bcu-note bcu-note-warn">' + esc(lacks(e)) + '</p>' : '') +
        '<p class="bccal-meta">' + (e.addedBy ? L('Added by ', 'Ajouté par ') + esc(e.addedBy) + '. ' : '') + (e.isPublic ? L('Everyone can see it.', 'Tout le monde peut le voir.') : L('Only signed-in people can see it.', 'Seules les personnes connectées peuvent le voir.')) + '</p>' +
        (e.can.approve ? '<div class="bccal-decide"><button type="button" class="bcu-btn bcu-btn-primary" data-act="approve">' + L('Approve', 'Approuver') + '</button><button type="button" class="bcu-btn bcu-btn-danger" data-act="refuse">' + L('Don’t approve', 'Ne pas approuver') + '</button></div>' : '') + '</div>';
    }
    var f = '', tgt = C.embed ? ' target="_blank" rel="noopener"' : '';
    if (e.edit) f += '<a class="bcu-btn bcu-btn-primary" href="' + esc(e.edit.url) + '">' + (e.state === 'sanction' ? L('Open the request ', 'Ouvrir la demande ') : L('Edit ', 'Modifier ')) + esc(appIn(e.edit.app)) + '</a>';
    if (e.view) f += '<a class="bcu-btn' + (e.edit ? '' : ' bcu-btn-primary') + '" href="' + esc(e.view.url) + '"' + tgt + '>' + (e.src === 'competitions' ? L('Schedule and results', 'Horaire et résultats') : e.src === 'governance' ? L('Meeting page', 'Page de la réunion') : L('Open ', 'Ouvrir ') + esc(appIn(e.view.app))) + '</a>';
    if (e.can && e.can.edit) f += '<button type="button" class="bcu-btn' + (e.can.approve ? '' : ' bcu-btn-primary') + '" data-act="edit">' + L('Edit', 'Modifier') + '</button><button type="button" class="bcu-btn bcu-btn-danger" data-act="remove">' + L('Remove', 'Retirer') + '</button>';
    if (e.state !== 'rejected') f += '<a class="bcu-btn" href="' + esc(C.home + (C.home.indexOf('?') < 0 ? '?' : '&') + 'bccal_ics=1&lang=' + C.lang + '&event=' + encodeURIComponent(e.id)) + '">' + L('Add to my calendar', 'Ajouter à mon calendrier') + '</a><a class="bcu-btn" target="_blank" rel="noopener" href="' + esc(google(e)) + '">Google</a>';
    if (C.url && (e.isPublic || me.signed)) f += '<button type="button" class="bcu-btn" data-act="copylink">' + L('Copy link', 'Copier le lien') + '</button>';
    modal(title(e), h, f);
  }
  // the texts filled in in one language only: what the organizer and the approvers still have to complete
  var PAIRS = [['title', L('title', 'titre')], ['location', L('location', 'lieu')], ['description', 'description'], ['host', L('host', 'hôte')], ['level', L('course or level', 'formation ou niveau')], ['cost', L('cost', 'coût')], ['capacity', L('places', 'places')]];
  function lacks(e) {   // “20” or “$150” is the same in both
    var x = e.details || {}, get = function (k) { return e[k] || x[k] || ''; };
    var no = function (from, to) { return PAIRS.filter(function (p) { return /[a-zà-ÿ]/i.test(get(p[0] + from)) && !get(p[0] + to); }).map(function (p) { return p[1]; }).join(', '); };
    var fr = no('', 'Fr'), en = no('Fr', '');
    return [fr ? L('Missing in French: ', 'Il manque en français : ') + fr + '.' : '', en ? L('Missing in English: ', 'Il manque en anglais : ') + en + '.' : ''].filter(Boolean).join(' ') + (fr || en ? ' ' + L('Until then, people see the other language there.', 'D’ici là, l’autre langue s’affiche.') : '');
  }
  function linked(s) { return esc(s).replace(/https?:\/\/[^\s<]+/g, function (u) { var end = (u.match(/(?:[.,;:!?)]|&#39;|&quot;)+$/) || [''])[0]; u = u.slice(0, u.length - end.length); return '<a target="_blank" rel="noopener" href="' + u + '">' + u + '</a>' + end; }); }
  function link(e) { return C.url + (C.url.indexOf('?') < 0 ? '?' : '&') + 'event=' + encodeURIComponent(e.id); }
  function google(e) {
    var d;
    if (e.startTime && (e.start === e.end || e.async)) {
      var z = function (x) { return x.toISOString().replace(/[-:]|\.\d+/g, ''); }, a = moment(e.start, e.startTime, e.tz || C.siteTz), b = e.endTime ? moment(e.end, e.endTime, e.tz || C.siteTz) : new Date(+a + 72e5);
      d = z(a) + '/' + z(b);
    } else d = e.start.replace(/-/g, '') + '/' + add(e.end, 1).replace(/-/g, '');
    return 'https://calendar.google.com/calendar/render?action=TEMPLATE&text=' + encodeURIComponent(title(e)) + '&dates=' + d + '&location=' + encodeURIComponent(where(e)) + '&details=' + encodeURIComponent(C.url ? link(e) : '');
  }

  function listModal(head, evs) { modal(head, evs.length ? '<ul class="bccal-list">' + evs.map(row).join('') + '</ul>' : '<p class="bccal-empty">' + L('No events.', 'Aucun événement.') + '</p>'); }

  /* ---------- adding and editing ---------- */
  var addDay = '';
  function chooser() {
    var h = '<div class="bccal-choose">', opt = function (k, text, sub, attrs, tagName) { return '<' + tagName + ' class="bccal-opt" style="--c:' + TYPE[k].color + '" ' + attrs + '><b>' + esc(text) + '</b><small>' + esc(sub) + '</small></' + tagName + '>'; };
    if (C.add.competition) h += opt('show', L('Boxing show or tournament', 'Gala de boxe ou tournoi'), L('Opens Competitions, where every event is set up', 'Ouvre Compétitions, où chaque événement est préparé'), 'href="' + esc(C.add.competition) + '"', 'a');
    if (C.add.sanction) h += opt('show', L('Boxing show or tournament', 'Gala de boxe ou tournoi'), L('Opens the Member Portal to request a sanction', 'Ouvre le Portail des membres pour demander une sanction'), 'href="' + esc(C.add.sanction) + '"', 'a');
    if (me.canAdd) {
      h += opt('coaching', typeOne('coaching'), L('NCCP and other coach training', 'PNCE et autres formations'), 'type="button" data-act="new" data-k="coaching"', 'button');
      h += opt('officials', typeOne('officials'), L('Referee, judge and supervisor courses', 'Arbitres, juges et superviseurs'), 'type="button" data-act="new" data-k="officials"', 'button');
    }
    if (C.add.committees.length) h += opt('meeting', L('Committee meeting', 'Réunion de comité'), L('Opens the committee in Governance', 'Ouvre le comité dans Gouvernance'), 'type="button" data-act="committees"', 'button');
    if (me.canAdd) {
      h += opt('meeting', L('Other meeting', 'Autre réunion'), L('For a meeting that isn’t run in Governance', 'Pour une réunion hors de Gouvernance'), 'type="button" data-act="new" data-k="meeting"', 'button');
      ['camp', 'sparring', 'medical', 'other'].forEach(function (k) { h += opt(k, typeOne(k), '', 'type="button" data-act="new" data-k="' + k + '"', 'button'); });
    }
    modal(L('What are you adding?', 'Que voulez-vous ajouter?'), h + '</div>');
  }
  function committees() {
    modal(L('Which committee?', 'Quel comité?'), '<p class="bccal-meta">' + L('The meeting is created in Governance and shows here by itself.', 'La réunion est créée dans Gouvernance et s’affiche ici d’elle-même.') + '</p><div class="bccal-choose">' + C.add.committees.map(function (c) { return '<a class="bccal-opt" style="--c:' + TYPE.meeting.color + '" href="' + esc(c.url) + '"><b>' + esc(FR && c.nameFr ? c.nameFr : c.name) + '</b><small>' + esc(place(c.province)) + '</small></a>'; }).join('') + '</div>');
  }

  var editing = null;
  function form(e, type) {
    editing = e || null;
    e = e || { type: type, province: me.nso ? '' : me.province, start: addDay, end: '', contactName: me.name, contactEmail: me.email, isPublic: true, status: 'scheduled', details: {} };
    var x = e.details || {}, start = e.firstDay || e.start || '', end = e.start && e.end !== e.start ? add(start, gap(e.start, e.end)) : '';
    var inp = function (n, label, v, o) { o = o || {}; return '<label class="bccal-f' + (o.wide ? ' is-wide' : '') + (o.course ? ' is-course' : '') + '"><span>' + label + (o.req ? ' *' : '') + '</span><input class="bcu-field" name="' + n + '" type="' + (o.type || 'text') + '" value="' + esc(v) + '"' + (o.ph ? ' placeholder="' + esc(o.ph) + '"' : '') + (o.lang ? ' lang="' + o.lang + '"' : '') + (o.list ? ' list="' + o.list + '"' : '') + '>' + (o.hint ? '<small>' + o.hint + '</small>' : '') + '</label>'; };
    var sel = function (n, label, v, opts, o) { o = o || {}; return '<label class="bccal-f' + (o.course ? ' is-course' : '') + '"><span>' + label + '</span><select class="bcu-field" name="' + n + '">' + opts.map(function (p) { return '<option value="' + esc(p[0]) + '"' + (p[0] === (v || '') ? ' selected' : '') + '>' + esc(p[1]) + '</option>'; }).join('') + '</select></label>'; };
    // every text is asked for twice, side by side: English, French
    var two = function (n, en, fr, from, o) {
      o = o || {};
      return [['', 'en', L('English', 'anglais')], ['Fr', 'fr', L('French', 'français')]].map(function (l) {
        var label = L(en, fr) + ' <em>' + l[2] + '</em>', name = n + l[0];
        if (o.area) return '<label class="bccal-f"><span>' + label + '</span><textarea class="bcu-field" rows="4" name="' + name + '" lang="' + l[1] + '">' + esc(from[name]) + '</textarea></label>';
        return inp(name, label, from[name], { ph: o.ph, course: o.course, req: o.req, list: o.list ? 'bccal-levels' + l[0] : '', lang: l[1] });
      }).join('');
    };
    var provs = Object.keys(C.provinces).sort(function (a, b) { return place(a).localeCompare(place(b), LOC); });
    var zones = {}; provs.forEach(function (p) { zones[C.provinces[p].tz] = 1; });
    var zn = function (z) { try { return cap((new Intl.DateTimeFormat(LOC, { timeZone: z, timeZoneName: 'longGeneric' }).formatToParts(new Date()).filter(function (q) { return q.type === 'timeZoneName'; })[0] || {}).value || z) + ' (' + z.split('/')[1].replace('_', ' ') + ')'; } catch (q) { return z; } };
    var h = '<form class="bccal-form" novalidate><div class="bccal-err" role="alert"></div><p class="bcu-note bcu-note-info bccal-needs"></p><p class="bcu-note bcu-note-warn bccal-lacks" hidden></p><div class="bccal-grid">' +
      sel('type', L('Kind of event', 'Type d’événement'), e.type, C.types.filter(function (t) { return t.own; }).map(function (t) { return [t.key, typeOne(t.key)]; })) +
      sel('province', 'PTSO', e.province, [['', L('National (Boxing Canada)', 'National (Boxe Canada)')]].concat(provs.map(function (p) { return [p, place(p)]; }))) +
      two('title', 'Title', 'Titre', e, { req: 1 }) +
      inp('start', L('Start date', 'Date de début'), start, { type: 'date', req: 1 }) + inp('end', L('End date, if more than one day', 'Date de fin, si plus d’un jour'), end, { type: 'date' }) +
      inp('startTime', L('Start time', 'Heure de début'), e.startTime, { type: 'time' }) + inp('endTime', L('End time', 'Heure de fin'), e.endTime, { type: 'time' }) +
      sel('tz', L('Time zone', 'Fuseau horaire'), e.id ? e.tz : '', [['', L('The PTSO’s own time', 'L’heure de l’OSPT')]].concat(Object.keys(zones).sort().map(function (z) { return [z, zn(z)]; }))) +
      sel('delivery', L('Format', 'Formule'), e.delivery, [['', L('In person', 'En personne')], ['online', L('Online', 'En ligne')], ['hybrid', L('In person and online', 'En personne et en ligne')]]) +
      two('location', 'Location', 'Lieu', e, { ph: L('Venue and city', 'Lieu et ville') }) +
      sel('repeat', L('Repeats', 'Répétition'), e.repeat, [['', L('Does not repeat', 'Ne se répète pas')], ['weekly', L('Every week', 'Chaque semaine')], ['biweekly', L('Every two weeks', 'Toutes les deux semaines')], ['monthly', L('Every month, same weekday', 'Chaque mois, même jour de semaine')]]) + inp('repeatUntil', L('Repeats until', 'Se répète jusqu’au'), e.repeatUntil, { type: 'date' }) +
      two('level', 'Course or level', 'Formation ou niveau', x, { course: 1, list: 1 }) + two('cost', 'Cost', 'Coût', x, { course: 1 }) + two('capacity', 'Places', 'Places', x, { course: 1 }) +
      inp('instructor', L('Instructor', 'Formateur'), x.instructor, { course: 1 }) + sel('language', L('Language of the course', 'Langue de la formation'), e.language, [['', '—'], ['en', L('English', 'Anglais')], ['fr', L('French', 'Français')], ['both', L('English and French', 'Anglais et français')]], { course: 1 }) +
      inp('registerBy', L('Register by', 'Inscription avant le'), x.registerBy, { type: 'date', course: 1, wide: 1 }) +
      two('host', 'Host club or organization', 'Club ou organisme hôte', e) + two('link', 'Registration or information link', 'Lien d’inscription ou d’information', e, { ph: 'https://' }) +
      two('description', 'Description', 'Description', e, { area: 1 }) +
      inp('contactName', L('Contact name', 'Personne-ressource'), e.contactName) + inp('contactEmail', L('Contact email', 'Courriel'), e.contactEmail, { type: 'email', hint: L('Shown to signed-in people only.', 'Visible seulement aux personnes connectées.') }) +
      (e.id ? sel('status', L('Status', 'État'), e.status, [['scheduled', L('Going ahead', 'Maintenu')], ['postponed', L('Postponed', 'Reporté')], ['cancelled', L('Cancelled', 'Annulé')]]) : '') +
      '<label class="bccal-check is-wide"><input type="checkbox" name="isPublic"' + (e.isPublic ? ' checked' : '') + '> ' + L('Show it to everyone, also without signing in', 'L’afficher à tous, même sans connexion') + '</label></div>' +
      '<datalist id="bccal-levels"></datalist><datalist id="bccal-levelsFr"></datalist></form>';
    var d = modal(e.id ? L('Edit event', 'Modifier l’événement') : L('Add an event', 'Ajouter un événement'), h, '<button type="button" class="bcu-btn" data-act="close">' + L('Cancel', 'Annuler') + '</button><button type="button" class="bcu-btn bcu-btn-primary" data-act="save">' + L('Save', 'Enregistrer') + '</button>', 'is-form');
    var f = d.querySelector('form');
    var LEVELS = { coaching: [['Club Instructor', 'Instructeur de club'], ['Competition Introduction', 'Compétition – Introduction'], ['Competition Development', 'Compétition – Développement']], officials: [1, 2, 3, 4].map(function (n) { return ['Level ' + n, 'Niveau ' + n]; }), medical: [] };
    var fit = function () {
      var t = f.elements.type.value, p = f.elements.province.value, course = ['coaching', 'officials', 'medical'].indexOf(t) >= 0;
      f.querySelectorAll('.is-course').forEach(function (n) { n.hidden = !course; });
      f.elements.repeatUntil.closest('label').hidden = !f.elements.repeat.value;
      f.elements.repeat.closest('label').classList.toggle('is-wide', !f.elements.repeat.value);
      ['', 'Fr'].forEach(function (l, i) { f.querySelector('#bccal-levels' + l).innerHTML = (LEVELS[t] || []).map(function (v) { return '<option value="' + esc(v[i]) + '">'; }).join(''); });
      // a level from the list is known in both languages
      (LEVELS[t] || []).forEach(function (v) { var a = f.elements.level, b = f.elements.levelFr; if (a.value === v[0] && !b.value) b.value = v[1]; else if (b.value === v[1] && !a.value) a.value = v[0]; });
      var now = {}; PAIRS.forEach(function (q) { ['', 'Fr'].forEach(function (l) { var n = f.elements[q[0] + l]; now[q[0] + l] = n.closest('label').hidden ? '' : n.value.trim(); }); });
      var gapText = lacks(now), gapBox = f.querySelector('.bccal-lacks'); gapBox.hidden = !gapText; gapBox.textContent = gapText;
      var ptso = p && me.ptso !== p, nso = !me.nso && (!p || C.nsoStep);
      if (nso && e.id && p && me.ptso === p && e.nsoOk && p === e.province && t === e.type) nso = false;
      if (me.nso && e.id && e.ptsoOk && p === e.province && t === e.type) ptso = false;
      f.querySelector('.bccal-needs').textContent = ptso && nso ? L('It shows on the calendar once the PTSO and Boxing Canada approve it.', 'Il s’affichera au calendrier une fois approuvé par l’OSPT et Boxe Canada.') : ptso ? L('It shows on the calendar once the PTSO approves it.', 'Il s’affichera au calendrier une fois approuvé par l’OSPT.') : nso ? L('It shows on the calendar once Boxing Canada approves it.', 'Il s’affichera au calendrier une fois approuvé par Boxe Canada.') : L('It shows on the calendar as soon as you save it.', 'Il s’affichera au calendrier dès l’enregistrement.');
    };
    f.addEventListener('change', fit); f.addEventListener('submit', function (ev) { ev.preventDefault(); save(); }); fit();
  }
  function save() {
    var f = dlg && dlg.querySelector('form'); if (!f) return;
    var b = {}, btn = dlg.querySelector('[data-act=save]');
    Array.prototype.forEach.call(f.elements, function (n) { if (n.name) b[n.name] = n.type === 'checkbox' ? n.checked : n.value.trim(); });
    btn.disabled = true;
    api('events' + (editing ? '/' + editing.id.replace(/^own-(\d+).*/, '$1') : ''), { method: 'POST', body: b }).then(function (e) {
      closeModal();
      say(e.state === 'published' ? L('Saved. It is on the calendar.', 'Enregistré. Il est au calendrier.') : L('Saved. ', 'Enregistré. ') + ({ both: L('It waits for the PTSO and Boxing Canada.', 'En attente de l’OSPT et de Boxe Canada.'), ptso: L('It waits for the PTSO.', 'En attente de l’OSPT.'), nso: L('It waits for Boxing Canada.', 'En attente de Boxe Canada.') }[e.state] || ''));
      S.date = e.start; return load(true);
    }).catch(function (x) { btn.disabled = false; var n = f.querySelector('.bccal-err'); n.innerHTML = '<p class="bcu-note bcu-note-bad">' + esc(x.message) + '</p>'; n.scrollIntoView({ block: 'center' }); });
  }
  function num(e) { return e.id.replace(/^own-(\d+).*/, '$1'); }
  function decide(ok, reason) {
    var e = current;
    return api('events/' + num(e) + '/decide', { method: 'POST', body: { ok: ok, reason: reason || '' } }).then(function (r) {
      closeModal();
      say(!ok ? L('Not approved. The organizer is told why.', 'Non approuvé. L’organisateur est informé de la raison.') : r.state === 'published' ? L('Approved. It is on the calendar.', 'Approuvé. Il est au calendrier.') : L('Approved. ', 'Approuvé. ') + (r.state === 'nso' ? L('Boxing Canada approves it next.', 'Boxe Canada doit maintenant l’approuver.') : L('The PTSO approves it next.', 'L’OSPT doit maintenant l’approuver.')));
      return load(true);
    });
  }

  /* ---------- subscribing, exporting ---------- */
  function feedUrl(own, mine) {
    var u = new URL(own ? C.feed : C.home), p = u.searchParams;
    p.set('bccal_ics', '1');
    if (C.provinces[S.ptso] && !mine) p.set('ptso', S.ptso);
    if (S.types.length && !mine) p.set('type', S.types.join(','));
    if (mine) p.set('mine', '1');
    if (FR) p.set('lang', 'fr');
    return u.toString();
  }
  function feedBox(label, sub, url) {
    var web = url.replace(/^https?:/, 'webcal:');
    return '<section class="bccal-feed"><h3>' + esc(label) + '</h3><p class="bccal-meta">' + esc(sub) + '</p><div class="bccal-feedrow"><a class="bcu-btn bcu-btn-sm" href="' + esc(web) + '">' + L('Outlook or Apple Calendar', 'Outlook ou Calendrier Apple') + '</a><a class="bcu-btn bcu-btn-sm" target="_blank" rel="noopener" href="' + esc('https://calendar.google.com/calendar/r?cid=' + encodeURIComponent(web)) + '">' + L('Google Calendar', 'Google Agenda') + '</a><button type="button" class="bcu-btn bcu-btn-sm" data-act="copy" data-t="' + esc(url) + '">' + L('Copy the link', 'Copier le lien') + '</button></div></section>';
  }
  function subscribe() {
    var what = [C.provinces[S.ptso] ? place(S.ptso) + L(' and national events', ' et événements nationaux') : L('All of Canada', 'Tout le Canada')].concat(S.types.map(typeMany)).join(', ');
    var h = '<p>' + L('Your own calendar app keeps these dates up to date by itself.', 'Votre application de calendrier garde ces dates à jour d’elle-même.') + '</p>';
    if (C.feed) {
      h += feedBox(L('My events', 'Mes événements'), L('Competitions you take part in, your committees’ meetings and events you added.', 'Vos compétitions, les réunions de vos comités et les événements que vous avez ajoutés.'), feedUrl(true, true));
      h += feedBox(L('Everything I can see', 'Tout ce que je peux voir'), what, feedUrl(true));
      h += '<p class="bccal-meta">' + L('These two links are private: anyone who has them sees what you see.', 'Ces deux liens sont privés : quiconque les possède voit ce que vous voyez.') + ' <button type="button" class="bcu-btn bcu-btn-sm bcu-btn-quiet" data-act="newkey">' + L('Replace my private links', 'Remplacer mes liens privés') + '</button></p>';
    }
    h += feedBox(L('Public calendar', 'Calendrier public'), what, feedUrl(false));
    if (!C.embed) {
      var src = new URL(C.home); src.searchParams.set('bccal_embed', '1'); if (C.provinces[S.ptso]) src.searchParams.set('ptso', S.ptso); if (S.types.length) src.searchParams.set('type', S.types.join(',')); if (FR) src.searchParams.set('lang', 'fr');
      var code = '<iframe src="' + src + '" title="' + L('Boxing Canada Calendar', 'Calendrier de Boxe Canada') + '" style="width:100%;height:900px;border:0"></iframe>';
      h += '<section class="bccal-feed"><h3>' + L('On a PTSO or club website', 'Sur le site d’un OSPT ou d’un club') + '</h3><p class="bccal-meta">' + L('Paste this code into a page to show the public calendar with the filters you have now.', 'Collez ce code dans une page pour afficher le calendrier public avec vos filtres actuels.') + '</p><textarea class="bcu-field" rows="3" readonly>' + esc(code) + '</textarea><p><button type="button" class="bcu-btn bcu-btn-sm" data-act="copy" data-t="' + esc(code) + '">' + L('Copy the code', 'Copier le code') + '</button></p></section>';
    }
    modal(L('Subscribe to the calendar', 'S’abonner au calendrier'), h);
  }
  function copy(t) {
    var ok = function () { say(L('Copied.', 'Copié.')); }, no = function () { window.prompt(L('Copy this:', 'Copiez ceci :'), t); };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(t).then(ok, no); else no();
  }
  function csv() {
    var first = S.date.slice(0, 7) + '-01', stop = addMonths(first, 12), list = shown().filter(function (e) { return e.end >= first && e.start < stop; });
    if (!list.length) { say(L('No events to export with these filters.', 'Aucun événement à exporter avec ces filtres.'), true); return; }
    var q = function (v) { v = String(v == null ? '' : v); if (/^[=+\-@\t\r]/.test(v)) v = "'" + v; return '"' + v.replace(/"/g, '""') + '"'; };
    var cols = [[L('Title', 'Titre'), title], [L('Kind', 'Type'), function (e) { return typeOne(e.type); }], ['PTSO', function (e) { return e.province || 'National'; }], [L('Start date', 'Date de début'), function (e) { return e.start; }], [L('End date', 'Date de fin'), function (e) { return e.end; }], [L('Start time', 'Heure de début'), function (e) { return e.startTime; }], [L('End time', 'Heure de fin'), function (e) { return e.endTime; }], [L('Time zone', 'Fuseau horaire'), zone], [L('Location', 'Lieu'), where], [L('Host', 'Hôte'), host], [L('Link', 'Lien'), function (e) { return tx(e, 'link') || (e.view && e.view.url) || ''; }], ['Description', function (e) { return tx(e, 'description'); }], [L('Status', 'État'), function (e) { var n = document.createElement('div'); n.innerHTML = badge(e); return Array.prototype.map.call(n.children, function (c) { return c.textContent; }).join(', ') || L('On the calendar', 'Au calendrier'); }]];
    var text = '\uFEFF' + [cols.map(function (c) { return q(c[0]); }).join(',')].concat(list.map(function (e) { return cols.map(function (c) { return q(c[1](e)); }).join(','); })).join('\r\n');
    var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([text], { type: 'text/csv;charset=utf-8' })); a.download = 'boxing-canada-calendar-' + first.slice(0, 7) + '.csv'; document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 5000);
    say(list.length === 1 ? L('1 event exported.', '1 événement exporté.') : L(list.length + ' events exported, from ', list.length + ' événements exportés, à partir de ') + monthName(first) + L(' for 12 months.', ', pour 12 mois.'));
  }

  /* ---------- clicks ---------- */
  function move(n) { S.date = n === 0 ? C.today : S.view === 'week' ? add(S.date, 7 * n) : addMonths(S.date, n); if (n && S.view !== 'week' && S.date.slice(0, 7) === C.today.slice(0, 7)) S.date = C.today; remember(); load(); }
  root.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-act]'); if (!b || b.disabled) return;
    var d = b.dataset, e;
    switch (d.act) {
      case 'prev': move(-1); break;
      case 'next': move(1); break;
      case 'today': move(0); break;
      case 'view': S.view = d.v; remember(); load(); break;
      case 'type': S.types = S.types.indexOf(d.k) >= 0 ? S.types.filter(function (k) { return k !== d.k; }) : S.types.concat(d.k); remember(); draw(); break;
      case 'filters': S.filters = !S.filters; draw(); break;
      case 'alltypes': S.types = []; remember(); draw(); break;
      case 'clear': S.types = []; S.q = ''; S.mine = false; S.ptso = ''; root.querySelector('.bccal-q').value = ''; root.querySelector('.bccal-ptso').value = ''; if (me.signed) root.querySelector('.bccal-mine').checked = false; remember(); draw(); break;
      case 'later': S.months = Math.min(18, S.months + 3); load(); break;
      case 'retry': load(true); break;
      case 'open': e = find(d.id); if (e) details(e); break;
      case 'day':
        addDay = d.d; listModal(day(d.d), on(shown(), d.d));
        if (canAdd()) { var f = document.createElement('div'); f.className = 'bccal-df'; f.innerHTML = '<button type="button" class="bcu-btn bcu-btn-primary" data-act="addon">' + L('Add event', 'Ajouter un événement') + '</button>'; dlg.appendChild(f); }
        break;
      case 'close': closeModal(); break;
      case 'add': addDay = ''; chooser(); break;
      case 'addon': chooser(); break;
      case 'committees': committees(); break;
      case 'new': form(null, d.k); break;
      case 'edit': form(current); break;
      case 'save': save(); break;
      case 'remove':
        if (!d.sure) { d.sure = 1; b.textContent = current.repeat ? L('Remove every date? Click again', 'Retirer toutes les dates? Cliquez encore') : L('Sure? Click again', 'Certain? Cliquez encore'); break; }
        b.disabled = true;
        api('events/' + num(current), { method: 'DELETE' }).then(function () { closeModal(); say(L('Removed from the calendar.', 'Retiré du calendrier.')); return load(true); }).catch(function (x) { b.disabled = false; say(x.message, true); });
        break;
      case 'approve': b.disabled = true; decide(true).catch(function (x) { b.disabled = false; say(x.message, true); }); break;
      case 'refuse': b.parentNode.innerHTML = '<label class="bccal-f"><span>' + L('Reason, shown to the organizer', 'Raison, communiquée à l’organisateur') + '</span><textarea class="bcu-field bccal-why" rows="3"></textarea></label><button type="button" class="bcu-btn bcu-btn-danger" data-act="refused">' + L('Don’t approve', 'Ne pas approuver') + '</button>'; dlg.querySelector('.bccal-why').focus(); break;
      case 'refused': b.disabled = true; decide(false, dlg.querySelector('.bccal-why').value.trim()).catch(function (x) { b.disabled = false; say(x.message, true); }); break;
      case 'inbox': listModal(L('Waiting for your approval', 'En attente de votre approbation'), S.inbox.approve); break;
      case 'submitted': listModal(L('Events you added', 'Événements que vous avez ajoutés'), S.inbox.mine); break;
      case 'subscribe': subscribe(); break;
      case 'newkey': b.disabled = true; api('feed-key', { method: 'POST' }).then(function (r) { C.feed = r.url; subscribe(); say(L('Your private links are new. The old ones no longer work.', 'Vos liens privés sont nouveaux. Les anciens ne fonctionnent plus.')); }).catch(function (x) { b.disabled = false; say(x.message, true); }); break;
      case 'copy': copy(d.t); break;
      case 'copylink': copy(link(current)); break;
      case 'csv': csv(); break;
    }
  });

  frame();
  load().then(function () {
    var id = C.start.event; if (!id) return;
    var e = find(id); if (e) { details(e); return; }
    api('event/' + encodeURIComponent(id)).then(function (x) { extra[x.id] = x; S.date = x.start; load(); details(x); }).catch(function (x) { say(x.message, true); });
  });
  // back on the page after a while: the other apps may have changed something
  var seen = Date.now();
  document.addEventListener('visibilitychange', function () { if (document.hidden) seen = Date.now(); else if (Date.now() - seen > 60000 && !dlg) load(true); });
})();
