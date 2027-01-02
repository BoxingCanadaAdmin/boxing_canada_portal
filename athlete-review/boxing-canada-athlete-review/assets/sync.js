/* Boxing Canada Athlete Review: keeps two YouTube players in step.

   The bout video leads and the animation follows. The animation runs on the bout video's own clock (second N of one
   is second N of the other), so "in step" means: the same time in both players.

   What is known about a YouTube player from outside its frame is coarse: getCurrentTime() answers the last time the
   frame reported, which may be a quarter of a second old, and a command (play, seek, speed) takes effect a little
   later. So each player's time is estimated from when its report last changed, the difference is judged over a few
   reports, and the animation is corrected in the gentlest way that works:
     ahead by a little   it plays slower until the bout video has caught up (or stands still, at the slowest speed)
     behind by a little  it plays faster until it has caught up
     far off             it jumps to where the bout video is
   While the bout video is paused, loading, showing an advert or over, the animation waits at the same moment.

   new BCARSync(main, anim or null, options).start()  then  play() pause() toggle() seek(t) step(±s) setRate(r);
   tick() returns { time, playing, inStep, drift, state } for the page to draw. Both players only need YouTube's own
   methods. No DOM in here, so it also runs under Node for tests/athlete_review_sync_test.js. */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.BCARSync = factory();
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';
  var ENDED = 0, PLAYING = 1, BUFFERING = 3;

  function call(p, fn, a, b) {
    try { return typeof p[fn] === 'function' ? p[fn](a, b) : undefined; } catch (e) { return undefined; }
  }

  /* One player's clock, from its reports. */
  function Est(p, stallMs) { this.p = p; this.v = 0; this.at = 0; this.state = -1; this.rate = 1; this.changed = false; this.stallMs = stallMs; this.gap = 0; }
  Est.prototype.read = function (now) {
    var v = Number(call(this.p, 'getCurrentTime')), s = call(this.p, 'getPlayerState'), r = Number(call(this.p, 'getPlaybackRate'));
    if (!isFinite(v)) v = this.v;
    this.changed = v !== this.v;
    if (this.changed) {
      // how often this player reports, learned while it plays: a slow reporter is not a stalled one
      if (this.state === PLAYING && s === PLAYING && now - this.at < 3000) this.gap = this.gap ? this.gap * 0.8 + (now - this.at) * 0.2 : now - this.at;
      this.v = v; this.at = now;
    }
    this.state = typeof s === 'number' ? s : -1;
    this.rate = r > 0 ? r : 1;
  };
  /* Playing, and its time moved lately (during an advert or a stall the state says "playing" while the time stands still). */
  Est.prototype.moving = function (now) { return this.state === PLAYING && now - this.at < Math.max(this.stallMs, this.gap * 3); };
  Est.prototype.time = function (now) {
    return this.moving(now) ? this.v + Math.min(now - this.at, Math.max(600, this.gap * 1.5)) / 1000 * this.rate : this.v;
  };
  Est.prototype.set = function (t, now) { this.v = t; this.at = now; };

  function Sync(main, anim, o) {
    o = o || {};
    this.m = main; this.f = anim || null;
    this.now = o.now || function () { return Date.now(); };
    this.tol = o.tol || 0.12;                 // seconds the animation may be off before it is corrected
    this.far = o.far || 2;                    // beyond this, jump instead of trimming the speed
    this.every = o.every || 50;               // ms between looks at the players
    this.em = new Est(main, o.stallMs || 800);
    this.ef = anim ? new Est(anim, o.stallMs || 800) : null;
    this.rate = 1;
    this.hold = null;                         // a correction under way: { kind: 'trim' | 'wait' | 'creep', until }
    this.settle = 0;                          // no judging before this time: a command is still taking effect
    this.lead = 0.1;                          // how far ahead of the bout video a jump aims, learned from how jumps land
    this.lag = 100;                           // ms a paused player needs to start again, learned the same way
    this.samples = [];
    this.learn = null;                        // what the next judgement teaches: 'jump' or 'wait'
    this.aligned = { t: -1, n: 0, at: 0 };    // tries at lining the paused animation up with this moment
    this.rateHold = 0;
    this.seeking = null;
    this.timer = null;
    this.setI = o.setInterval || function (fn, ms) { return setInterval(fn, ms); };
    this.clearI = o.clearInterval || function (id) { clearInterval(id); };
    this.on = o.onTick || null;
    this.info = { time: 0, playing: false, inStep: true, drift: 0, state: -1, jumps: 0, waits: 0, trims: 0 };
  }

  Sync.prototype.start = function () {
    var me = this;
    if (!this.timer) this.timer = this.setI(function () { var i = me.tick(); if (me.on) me.on(i); }, this.every);
    return this;
  };
  Sync.prototype.stop = function () { if (this.timer) { this.clearI(this.timer); this.timer = null; } };

  /* The animation can't be played (its player failed): carry on with the bout video alone. */
  Sync.prototype.alone = function () { this.f = null; this.ef = null; this.hold = null; };

  Sync.prototype.duration = function () { var d = Number(call(this.m, 'getDuration')); return d > 0 ? d : 0; };
  Sync.prototype.time = function () { return this.info.time; };
  /* For what is drawn at every frame of the screen (the live ring map): the bout video's time right now, whether that
     time is running, and how fast. */
  Sync.prototype.live = function () { return this.seeking ? this.seeking.t : this.em.time(this.now()); };
  Sync.prototype.moving = function () { return !this.seeking && this.em.moving(this.now()); };
  Sync.prototype.speed = function () { return this.em.rate; };

  Sync.prototype.play = function () { call(this.m, 'playVideo'); };
  Sync.prototype.pause = function () {
    call(this.m, 'pauseVideo');
    if (this.f) { this.drop(); call(this.f, 'pauseVideo'); }
  };
  Sync.prototype.toggle = function () { if (this.info.playing) this.pause(); else this.play(); };

  Sync.prototype.seek = function (t) {
    var now = this.now(), d = this.duration();
    t = Math.max(0, d ? Math.min(t, Math.max(0, d - 0.25)) : t);
    call(this.m, 'seekTo', t, true);
    this.em.set(t, now);
    this.seeking = { t: t, until: now + 1500 };
    this.info.time = t;
    if (this.f) {
      this.drop();
      call(this.f, 'seekTo', t, true);
      this.ef.set(t, now);
      this.settle = now + 800; this.samples = []; this.learn = null;
    }
  };
  Sync.prototype.step = function (s) { this.seek(this.info.time + s); };

  Sync.prototype.setRate = function (r) {
    this.rate = r; this.rateHold = this.now() + 1500;
    call(this.m, 'setPlaybackRate', r);
    if (this.f) { this.drop(); call(this.f, 'setPlaybackRate', r); this.settle = this.now() + 500; this.samples = []; }
  };

  /* Ends a correction early, putting the animation's speed back. */
  Sync.prototype.drop = function () {
    if (this.hold && this.hold.kind === 'trim') call(this.f, 'setPlaybackRate', this.rate);
    if (this.hold && this.hold.kind === 'creep') call(this.f, 'pauseVideo');
    this.hold = null; this.learn = null;
  };

  /* Another speed for a short while: the fastest up to twice the current one (dir 1) or the slowest down to half of it
     (dir -1); 0 when the player has none. */
  Sync.prototype.other = function (dir) {
    var list = call(this.f, 'getAvailablePlaybackRates'), best = 0, i, x;
    if (!list || !list.length) list = [0.25, 0.5, 1, 1.5, 2];
    for (i = 0; i < list.length; i++) {
      x = list[i];
      if (dir > 0 && x > this.rate * 1.2 && x <= this.rate * 2 + 1e-9 && x > best) best = x;
      if (dir < 0 && x < this.rate / 1.2 && x >= this.rate / 2 - 1e-9 && (!best || x < best)) best = x;
    }
    return best;
  };

  Sync.prototype.jump = function (now, mt) {
    call(this.f, 'seekTo', mt + this.lead * this.rate, true);
    this.settle = now + 900; this.samples = []; this.learn = 'jump'; this.info.jumps++;
  };

  Sync.prototype.tick = function () {
    var now = this.now(), m = this.em, f = this.ef, i = this.info, mt, ft, d, adv;
    m.read(now);
    mt = m.time(now); adv = m.moving(now);
    if (this.rate !== m.rate && now >= this.rateHold) this.rate = m.rate;       // the speed was changed in the player itself
    if (this.seeking && (now >= this.seeking.until || Math.abs(mt - this.seeking.t) < 1.5)) this.seeking = null;
    i.time = this.seeking ? this.seeking.t : mt;
    i.state = m.state;
    i.playing = m.state === PLAYING || m.state === BUFFERING;
    if (!f) { i.inStep = true; i.drift = 0; return i; }

    f.read(now);
    ft = f.time(now);

    if (this.hold && this.hold.kind === 'creep') {
      // paused, and a jump left the animation a little early: it plays up to the moment, then stops
      if (adv) { this.hold = null; this.samples = []; this.settle = now + 300; }
      else if (now < this.hold.until && m.state !== PLAYING && m.state !== BUFFERING && Math.abs(mt - this.hold.t) < 0.01) return i;
      else { call(this.f, 'pauseVideo'); this.hold = null; this.settle = now + 350; return i; }
    }
    if (this.hold) {
      if (!adv) this.drop();                                   // the bout video stopped meanwhile
      else if (now < this.hold.until) return i;
      else {
        if (this.hold.kind === 'wait') { call(this.f, 'playVideo'); this.learn = 'wait'; this.settle = now + 600; }
        else { call(this.f, 'setPlaybackRate', this.rate); this.settle = now + 500; }
        this.hold = null; this.samples = [];
        return i;
      }
    }

    if (!adv) {
      // paused, loading, an advert, or over: the animation waits at the same moment
      if (f.state === PLAYING || (f.state === BUFFERING && m.state !== PLAYING && m.state !== BUFFERING)) {
        call(this.f, 'pauseVideo'); this.settle = now + 350; this.samples = []; this.learn = null;
      } else if (m.state !== BUFFERING && now >= this.settle && Math.abs(ft - mt) > 0.06) {
        if (this.aligned.t !== mt) this.aligned = { t: mt, n: 0, at: 0 };
        if (this.aligned.n === 0 || (this.aligned.n === 1 && (ft > mt || mt - ft > 8))) {
          call(this.f, 'seekTo', m.state === ENDED ? Math.max(0, mt - 0.3) : mt, true);
          this.aligned.n++; this.aligned.at = now; this.settle = now + 600;
        } else if (this.aligned.n < 3 && ft < mt && m.state !== ENDED && m.state !== PLAYING) {
          call(this.f, 'playVideo');                           // the jump landed early (on a keyframe): play up to the moment
          this.hold = { kind: 'creep', t: mt, until: now + Math.max(40, (mt - ft) / f.rate * 1000 + this.lag) };
          this.aligned.n++;
        }
      }
      i.drift = ft - mt; i.inStep = Math.abs(i.drift) <= 0.3;
      return i;
    }

    // the bout video is playing
    if (f.state !== PLAYING) {
      i.inStep = false;
      var fd = Number(call(this.f, 'getDuration'));
      if (fd > 0 && mt > fd - 0.6) return i;                   // the animation is over a moment before the video: leave it
      if (now >= this.settle && f.state !== BUFFERING) {
        if (Math.abs(ft - mt) > this.tol) { call(this.f, 'seekTo', mt + this.lead * this.rate, true); this.info.jumps++; }
        if (f.rate !== this.rate) call(this.f, 'setPlaybackRate', this.rate);
        call(this.f, 'playVideo');
        this.settle = now + 900; this.samples = []; this.learn = 'jump';
      }
      return i;
    }
    if (now < this.settle) return i;
    if (f.rate !== this.rate) { call(this.f, 'setPlaybackRate', this.rate); this.settle = now + 450; this.samples = []; return i; }
    if (!f.changed) return i;                                  // judge on a fresh report of the animation's time only

    this.samples.push(f.v - mt);
    if (this.samples.length > 3) this.samples.shift();
    if (this.samples.length < 3) return i;
    d = this.samples.slice().sort(function (a, b) { return a - b; })[1];   // the middle of the last three
    i.drift = d; i.inStep = Math.abs(d) <= Math.max(0.25, this.tol * 2);

    if (this.learn === 'jump') this.lead = Math.max(-0.3, Math.min(1.5, this.lead - d * 0.6 / this.rate));
    if (this.learn === 'wait') this.lag = Math.max(0, Math.min(500, this.lag - d * 600));
    this.learn = null;

    if (Math.abs(d) <= this.tol) return i;
    this.samples = [];
    if (Math.abs(d) > this.far) { this.jump(now, mt); return i; }
    var x = this.other(d > 0 ? -1 : 1);
    if (x) {                                                   // a little slower or faster until level
      call(this.f, 'setPlaybackRate', x);
      this.hold = { kind: 'trim', until: now + Math.abs(d) / Math.abs(x - this.rate) * 1000 };
      i.trims++;
    } else if (d > 0) {                                        // ahead at the slowest speed: stand still meanwhile
      call(this.f, 'pauseVideo');
      this.hold = { kind: 'wait', until: now + Math.max(40, d / this.rate * 1000 - this.lag) };
      i.waits++;
    } else this.jump(now, mt);
    return i;
  };

  Sync.PLAYING = PLAYING; Sync.ENDED = ENDED; Sync.BUFFERING = BUFFERING;
  return Sync;
});
