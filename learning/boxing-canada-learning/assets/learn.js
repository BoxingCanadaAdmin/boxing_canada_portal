/* Boxing Canada Learning: the list of courses, and the player. */
(function () {
  'use strict';
  var B = window.BCL, h = B.h, t = B.t, tx = B.tx;

  /* ------------------------------------------------ my courses */

  function status(c) {
    if (c.result === 'passed') return h('span.bcl-pill.ok', t('Passed') + (c.score !== null ? ' · ' + B.pct(c.score) : ''));
    if (c.going) return h('span.bcl-pill.go', t('In progress'));
    if (c.result === 'failed') return h('span.bcl-pill.bad', t('Not passed') + (c.score !== null ? ' · ' + B.pct(c.score) : ''));
    if (c.enrolled === 'unpaid') return h('span.bcl-pill.warn', t('Payment needed'));
    return null;
  }

  function card(c) {
    var act = null;
    if (c.enrolled === 'unpaid') {
      act = c.pay_url ? h('a.bcu-btn.bcu-btn-primary', { href: c.pay_url }, t('Pay {p}', { p: B.money(c.price, c.currency) }))
        : h('p.bcl-hint', t('You asked for a place. Boxing Canada will open the course once your payment of {p} is recorded.', { p: B.money(c.price, c.currency) }));
    } else if (!c.enrolled && c.price > 0) {
      act = B.btn(t('Ask for a place ({p})', { p: B.money(c.price, c.currency) }), 'bcu-btn-primary', function () {
        return B.api('POST', '/courses/' + c.id + '/enrol').then(B.reload);
      });
    } else if (c.self_paced && c.tries_left === 0 && !c.going) {
      act = h('p.bcl-hint', t('You have used all your tries for this course.'));
    } else if (c.self_paced) {
      act = h('a.bcu-btn' + (c.result === 'passed' && !c.going ? '' : '.bcu-btn-primary'), { href: '#/take/' + c.id }, c.going ? t('Continue') : c.result === 'passed' ? t('Take it again') : c.result ? t('Try again') : t('Start'));
    }
    return h('article.bcu-card.bcl-course', h('div.bcl-row.between', h('h2', tx(c, 'title')), status(c)),
      tx(c, 'about') ? h('p.bcl-about', tx(c, 'about')) : null,
      c.completed && c.result === 'passed' ? h('p.bcl-hint', t('Completed {d}', { d: B.date(c.completed) })) : null,
      c.live.length ? h('ul.bcl-live-list', c.live.map(function (s) {
        return h('li', h('span', h('b', s.status === 'live' ? t('Live now') : t('Live class')), ' ' + (tx(s, 'title') ? tx(s, 'title') + ', ' : '') + B.date(s.starts, true)),
          c.enrolled === 'active' || !c.price ? h('a.bcu-btn.bcu-btn-sm' + (s.status === 'live' ? '.bcu-btn-primary' : ''), { href: '#/live/' + s.id }, t('Open')) : null);
      })) : null,
      B.fileList(c.id, c.files),
      act ? h('div.bcl-row', act) : null);
  }

  B.screens.home = function (p, on) {
    return B.api('GET', '/courses').then(function (list) {
      if (!on()) return;
      B.page({ tab: 'learn', title: t('My courses'), body: list.length ? h('div.bcl-courses', list.map(card))
        : h('div.bcu-card', h('p', t('No courses are open to you yet.')), B.cfg.manages ? h('a.bcu-btn.bcu-btn-primary', { href: '#/manage' }, t('Make a course')) : null) });
    });
  };

  /* ------------------------------------------------ the player */

  B.screens.take = function (p, on) { return play(p[0], false, on); };
  B.screens.preview = function (p, on) { return play(p[0], true, on); };

  function play(course, preview, on) {
    return B.api('POST', '/courses/' + course + '/start', { preview: preview }).then(function (r) { return B.api('GET', '/attempts/' + r.attempt); }).then(function (a) {
      if (on()) player(a, on);
    });
  }

  function player(a, on) {
    var busy = false, stage = h('div.bcl-stage'), bar = h('div.bcl-bar'), foot = h('div.bcl-foot'), side = h('div.bcl-notes');
    var shown = a.view.at;     // looking back doesn't change where the learner is
    var draft = {};            // answers typed but not handed in
    var name = tx(a.course, 'title');

    function send(path, body, keep) {
      if (busy) return Promise.resolve();
      busy = true;
      buttons();
      return B.api('POST', '/attempts/' + a.id + path, body).then(function (r) {
        if (!on()) return;
        a = r; busy = false;
        if (!keep) shown = a.view.at;
        draw();
      }).catch(function (e) { busy = false; if (on()) { buttons(); B.oops(e); } });
    }

    function item() { return a.view.items[shown]; }
    function blocked() {
      var i = item();
      return i && i.type === 'quiz' && !(a.view.quiz[i.id] && a.view.quiz[i.id].go);
    }
    function next() {
      if (busy || a.done || blocked() || shown >= a.view.items.length) return;
      // Only ask the website when this is new ground; slides already seen just show
      if (shown + 1 <= a.view.max && shown + 1 < a.view.items.length) { shown++; draw(); return; }
      send('/go', { to: shown + 1 });
    }
    function back() { if (!busy && !a.done && shown > 0) { shown--; draw(); } }

    var bBack = h('button.bcu-btn.bcu-btn-lg', { type: 'button', onclick: back }, t('Back'));
    var bNext = h('button.bcu-btn.bcu-btn-lg.bcu-btn-primary', { type: 'button', onclick: next }, t('Next'));
    var count = h('span.bcl-count');
    foot.append(bBack, count, bNext);

    function buttons() {
      bBack.disabled = busy || shown === 0;
      bNext.disabled = busy || !!blocked();
      bNext.style.visibility = shown >= a.view.items.length ? 'hidden' : '';
    }

    function quiz(q) {
      var rec = a.view.quiz[q.id];
      var again = rec && !rec.closed;
      var form = B.quizForm({ quiz: q, answers: rec && rec.closed ? rec.answers : draft[q.id] || {}, solved: rec && rec.closed, right: rec && rec.right, locked: rec && rec.closed });
      draft[q.id] = form.answers();
      var left = q.tries && rec ? q.tries - rec.n : q.tries;
      var note = null;
      if (rec) {
        note = h('div.bcu-note.' + (rec.passed ? 'bcu-note-ok' : 'bcu-note-warn'), { role: 'status' },
          t('You scored {s}.', { s: B.pct(rec.last) }) + ' ' + (rec.passed ? (q.pass ? t('Quiz passed.') : '') : (q.must ? t('You need {p} to go on.', { p: B.pct(q.pass) }) : t('The pass mark is {p}.', { p: B.pct(q.pass) })) + (again ? ' ' + t('You can try again.') : '')));
      }
      var hand = B.btn(rec ? t('Hand in again') : t('Hand in'), rec && rec.go ? '' : 'bcu-btn-primary', function () {
        var m = form.missing();
        var ok = m ? B.ask(m === 1 ? t('One question has no answer. Hand in anyway?') : t('{n} questions have no answer. Hand in anyway?', { n: m }), t('Hand in')) : Promise.resolve(true);
        return ok.then(function (y) { if (y) return send('/quiz', { item: q.id, answers: form.answers() }, true).then(function () { stage.scrollIntoView({ block: 'start' }); }); });
      });
      return h('div.bcl-quiz', h('h2', tx(q, 'title') || t('Quiz')),
        !rec || again ? h('p.bcl-hint', [q.pass ? t('Pass mark: {p}.', { p: B.pct(q.pass) }) : '', q.pass && q.tries ? (left === 1 ? t('One try left.') : t('{n} tries left.', { n: left })) : ''].filter(Boolean).join(' ')) : null,
        note, form.el, !rec || again ? h('div.bcl-row', hand) : null);
    }

    function choice(c) {
      return h('div.bcl-choice', h('h2', tx(c, 'prompt') || t('Choose your path')), h('div.bcl-paths', c.options.map(function (o) {
        return h('button.bcl-path', { type: 'button', onclick: function () { send('/choose', { option: o.id }); } }, tx(o, 'label'));
      })));
    }

    function done(d) {
      var acts = [];
      if (a.preview) acts.push(h('a.bcu-btn.bcu-btn-primary', { href: '#/manage/' + a.course.id }, t('Back to editing')));
      else {
        if (!d.passed && d.tries_left !== 0) acts.push(B.btn(t('Start again'), 'bcu-btn-primary', function () { B.reload(); }));
        if (d.feedback) acts.push(h('a.bcu-btn' + (d.passed ? '.bcu-btn-primary' : ''), { href: d.feedback }, t('Give feedback on this course')));
        acts.push(h('a.bcu-btn', { href: '#/' }, t('My courses')));
      }
      return h('div.bcl-done', h('div.bcl-verdict' + (d.passed ? '.ok' : '.bad'), d.passed ? (d.score === null ? t('Completed') : t('Passed')) : t('Not passed')),
        h('h2', name),
        d.score !== null ? h('p.bcl-score', B.pct(d.score)) : null,
        d.failed_quiz ? h('p', t('A quiz that has to be passed was not, and it has no tries left.')) : d.score !== null && a.course.pass_mark ? h('p', t('The pass mark is {p}.', { p: B.pct(a.course.pass_mark) })) : null,
        h('p.bcl-hint', B.date(d.at)),
        !d.passed && d.tries_left === 0 ? h('p', t('You have used all your tries for this course.')) : null,
        h('div.bcl-row.center', acts));
    }

    function draw() {
      side.replaceChildren();
      if (a.done) {
        stage.replaceChildren(done(a.done)); foot.style.display = 'none'; bar.style.display = 'none';
        return;
      }
      var n = a.view.items.length, i = item(), el;
      if (!i) el = choice(a.view.choice);
      else if (i.type === 'slide') {
        el = h('img.bcl-slide', { src: B.slideUrl(a.course.id, B.slideFile(i)), alt: t('Slide {n}', { n: shown + 1 }), onclick: next });
        if (tx(i, 'notes')) side.append(h('h3', t('Notes')), h('p', tx(i, 'notes')));
      } else if (i.type === 'video') el = h('div', tx(i, 'title') ? h('h2.bcl-vtitle', tx(i, 'title')) : null, B.videoFrame(i));
      else el = quiz(i);
      stage.replaceChildren(el);
      var up = a.view.items[shown + 1];
      if (up && up.type === 'slide') new Image().src = B.slideUrl(a.course.id, B.slideFile(up));
      bar.replaceChildren(h('i', { style: 'width:' + Math.round(100 * Math.min(shown + 1, n) / n) + '%' }));
      count.textContent = i ? t('{a} of {b}', { a: shown + 1, b: n }) : '';
      buttons();
    }

    function key(e) {
      if (/INPUT|TEXTAREA|SELECT|BUTTON|A/.test(e.target.tagName) || document.querySelector('dialog[open]')) return;
      if (e.key === 'ArrowRight' || e.key === 'PageDown') { e.preventDefault(); next(); }
      if (e.key === 'ArrowLeft' || e.key === 'PageUp') { e.preventDefault(); back(); }
    }
    document.addEventListener('keydown', key);
    B.onLeave(function () { document.removeEventListener('keydown', key); });

    B.page({ tab: a.preview ? 'manage' : 'learn', crumbs: a.preview ? [[t('Manage courses'), '#/manage'], [name, '#/manage/' + a.course.id], [t('Preview')]] : [[t('My courses'), '#/'], [name]],
      body: h('div.bcl-player', a.preview ? h('div.bcu-note.bcu-note-info', t('This is a preview. Nothing is recorded.')) : null, bar, stage, foot, side, B.fileList(a.course.id, a.files)) });
    draw();
  }
})();
