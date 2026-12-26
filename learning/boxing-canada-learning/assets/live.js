/* Boxing Canada Learning: a live class. The instructor moves the slides; everyone sees the same one, with the video beside it. */
(function () {
  'use strict';
  var B = window.BCL, h = B.h, t = B.t, tx = B.tx;
  var EVERY = 3000;

  B.screens.live = function (p, on) {
    var id = p[0];
    return B.api('GET', '/live/' + id).then(function (d) { if (on()) room(id, d, on); });
  };

  function room(id, d, on) {
    var s = d.session, st = d.state, host = d.host, cid = d.course.id, map = d.map;
    var stage = h('div.bcl-stage'), video = h('div.bcl-call'), tools = h('div.bcl-tools'), people = h('div.bcl-people'), notes = h('div.bcl-notes');
    var sig = '', videoOn = false, timer, alive = true, form = null, missed = 0;

    function where() { return '/live/' + id; }
    function control(body) { return B.api('POST', where() + '/control', body).then(function (r) { st = r; draw(); }); }
    function setNow() { return map && map.sets.filter(function (x) { return x.id === st.set; })[0]; }
    function move(by) {
      var n = setNow(); if (!n) return;
      var at = st.at + by;
      if (at >= 0 && at < n.items.length) return control({ set: st.set, at: at });
    }

    /* what everyone sees */
    function quiz(q) {
      var m = st.mine;
      if (host) return h('div.bcl-quiz', h('h2', tx(q, 'title') || t('Quiz')), tally(q));
      form = B.quizForm({ quiz: q, answers: m ? m.answers : {}, locked: !!m || st.reveal, solved: st.reveal, right: m && m.right });
      return h('div.bcl-quiz', h('h2', tx(q, 'title') || t('Quiz')),
        m ? h('div.bcu-note.bcu-note-ok', m.score !== null ? t('You scored {s}.', { s: B.pct(m.score) }) : t('Your answers are in. Wait for the instructor.')) : null,
        form.el, m || st.reveal ? null : h('div.bcl-row', B.btn(t('Hand in'), 'bcu-btn-primary', function () {
          return B.api('POST', where() + '/answer', { item: q.id, answers: form.answers() }).then(function (r) { st = r; draw(); });
        })));
    }

    function tally(q) {
      var T = st.tally || { n: 0, questions: {} };
      return h('div', h('p.bcl-hint', T.n === 1 ? t('1 person has answered.') : t('{n} people have answered.', { n: T.n })), q.questions.map(function (x, i) {
        var r = T.questions[x.id] || { right: 0, options: {} };
        return h('div.bcl-q', h('p', h('span.bcl-qn', String(i + 1)), h('b', tx(x, 'text'))),
          x.kind === 'short' ? h('p', t('Accepted answer: {a}', { a: x.answers.join(' / ') })) : x.options.map(function (o) {
            var n = r.options[o.id] || 0;
            return h('div.bcl-tally' + (o.ok ? '.is-right' : ''), h('i', { style: 'width:' + (T.n ? Math.round(100 * n / T.n) : 0) + '%' }), h('span', tx(o, 'text')), h('b', String(n)));
          }),
          h('p.bcl-hint', t('{n} right', { n: r.right })));
      }));
    }

    function draw() {
      // redraw the stage only when it changed, so nobody loses half-typed answers to the clock
      var i = st.item, now = JSON.stringify([st.status, st.set, st.at, st.reveal, st.mine, host && st.tally, i && i.id]);
      if (now !== sig) {
        sig = now;
        var el;
        if (st.status === 'ended') el = h('div.bcl-done', h('h2', t('This class has ended.')), h('a.bcu-btn', { href: host ? '#/manage/' + cid + '/live' : '#/' }, host ? t('Attendance') : t('My courses')));
        else if (st.status !== 'live') el = h('div.bcl-done', h('h2', tx(s, 'title') || tx(d.course, 'title')), h('p', B.date(s.starts, true)), h('p.bcl-hint', host ? t('Press Start class when you are ready.') : t('The class has not started. This page opens it by itself.')));
        else if (!i) el = h('p.bcl-hint', t('Loading…'));
        else if (i.type === 'slide') el = h('img.bcl-slide', { src: B.slideUrl(cid, B.slideFile(i)), alt: t('Slide {n}', { n: st.at + 1 }) });
        else if (i.type === 'video') el = h('div', tx(i, 'title') ? h('h2.bcl-vtitle', tx(i, 'title')) : null, B.videoFrame(i));
        else el = quiz(i);
        stage.replaceChildren(el);
        notes.replaceChildren();
        if (i && i.type === 'slide' && tx(i, 'notes')) notes.append(h('h3', t('Notes')), h('p', tx(i, 'notes')));
        if (host) hostTools();
      }
      if (host && st.people) {
        var here = st.people.filter(function (x) { return x.here; });
        people.replaceChildren(h('h3', t('Here now: {n}', { n: here.length })), h('p', here.map(function (x) { return x.name; }).join(', ')));
      }
      if (st.status === 'live' && !videoOn) startVideo();
      if (st.status === 'ended' && videoOn) { videoOn = false; video.replaceChildren(); }
    }

    /* the instructor's controls */
    function hostTools() {
      var n = setNow();
      if (!map) { tools.replaceChildren(h('div.bcu-note.bcu-note-warn', t('Publish the course first.'))); return; }
      if (st.status !== 'live') {
        tools.replaceChildren(h('div.bcl-row', B.btn(st.status === 'ended' ? t('Open the class again') : t('Start class'), st.status === 'ended' ? '' : 'bcu-btn-primary', function () {
          return control({ do: 'start' }).then(function () { return B.api('GET', where()); }).then(function (x) { map = x.map; sig = ''; draw(); });
        })));
        return;
      }
      var i = st.item, prev = B.btn(t('Back'), 'bcu-btn-lg', function () { return move(-1); }), next = B.btn(t('Next'), 'bcu-btn-lg.bcu-btn-primary', function () { return move(1); });
      if (n) { if (st.at === 0) prev.disabled = true; if (st.at >= n.items.length - 1) next.disabled = true; }
      tools.replaceChildren(h('div.bcl-row', prev, h('span.bcl-count', n ? t('{a} of {b}', { a: st.at + 1, b: n.items.length }) : ''), next,
        i && i.type === 'quiz' ? B.btn(st.reveal ? t('Hide the answers') : t('Show the answers'), '', function () { return control({ reveal: !st.reveal }); }) : null,
        map.sets.length > 1 ? h('label.bcl-inline', t('Slide set'), h('select.bcu-field', { value: st.set, onchange: function () { control({ set: this.value, at: 0 }).catch(B.oops); } }, map.sets.map(function (x, k) { return h('option', { value: x.id }, tx(x, 'name') || t('Slide set {n}', { n: k + 1 })); }))) : null,
        h('span.bcl-grow'),
        B.btn(t('End class'), 'bcu-btn-danger', function () { return B.ask(t('End the class for everyone?'), t('End class')).then(function (y) { if (y) return control({ do: 'end' }); }); })));
      if (n) tools.append(h('div.bcl-strip', n.items.map(function (x, k) {
        return h('button.bcl-thumb' + (k === st.at ? '.is-on' : ''), { type: 'button', 'aria-label': t('Go to {n}', { n: k + 1 }), onclick: function () { control({ set: st.set, at: k }).catch(B.oops); } },
          x.type === 'slide' ? h('img', { src: B.slideUrl(cid, B.slideFile(x)), alt: '', loading: 'lazy' }) : h('span', x.type === 'quiz' ? t('Quiz') : t('Video')), h('small', String(k + 1)));
      })));
      var cur = tools.querySelector('.bcl-thumb.is-on');
      if (cur) cur.parentNode.scrollLeft = cur.offsetLeft - cur.parentNode.clientWidth / 2;
    }

    /* the video call; it is made once and never redrawn, or the call would drop */
    function startVideo() {
      if (s.video === 'none') return;
      videoOn = true;
      video.replaceChildren(h('p.bcl-hint', t('Opening the video…')));
      B.api('GET', where() + '/video?lang=' + B.cfg.lang).then(function (v) {
        if (!on() || !videoOn) return;
        if (v.kind === 'frame') video.replaceChildren(h('iframe', { src: v.url, title: t('Video call'), allow: 'camera; microphone; fullscreen; display-capture; autoplay; speaker-selection' }));
        else if (v.kind === 'link') video.replaceChildren(h('div.bcu-card', h('p', t('The video call opens in its own window. Keep this page open for the slides.')), h('a.bcu-btn.bcu-btn-primary', { href: v.url, target: '_blank', rel: 'noopener' }, t('Join the video call'))));
        else video.replaceChildren();
      }).catch(function (e) {
        if (on()) video.replaceChildren(h('div.bcu-card', h('p', e.message), B.btn(t('Try again'), '', function () { startVideo(); })));
      });
    }

    function tick() {
      timer = setTimeout(function () {
        B.api('GET', where() + '/state').then(function (r) {
          if (!alive) return;
          missed = 0; st = r; draw(); tick();
        }).catch(function (e) {
          if (!alive) return;
          if (++missed === 3) B.oops(e);
          tick();
        });
      }, missed ? Math.min(30000, EVERY * missed * 2) : EVERY);
    }

    B.onLeave(function () { alive = false; clearTimeout(timer); });
    var title = tx(s, 'title') || tx(d.course, 'title');
    B.page({ tab: host ? 'manage' : 'learn', wide: true, crumbs: host ? [[t('Manage courses'), '#/manage'], [tx(d.course, 'title'), '#/manage/' + cid + '/live'], [tx(s, 'title') || t('Live class')]] : [[t('My courses'), '#/'], [title]],
      body: h('div.bcl-room' + (s.video === 'none' ? '.no-video' : ''), h('div.bcl-main', tools, stage, notes, B.fileList(cid, d.files)), h('aside', video, people)) });
    draw();
    tick();
  }
})();
