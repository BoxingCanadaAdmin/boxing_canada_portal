/* Athlete Review: the two players stay in step (athlete-review/boxing-canada-athlete-review/assets/sync.js).
   node tests/athlete_review_sync_test.js
   Two stand-in YouTube players on a made-up clock. Like the real ones, they report their time only now and then, take
   a moment to obey, may land a jump on the keyframe before it, and may run a hair fast or slow. Every case is run for
   players that report their time all the time, four times a second and twice a second. */
'use strict';
const path = require('path');
const Sync = require(path.join(__dirname, '../athlete-review/boxing-canada-athlete-review/assets/sync.js'));

let fails = 0, passes = 0;
function ok(what, cond, detail) {
  if (cond) { passes++; if (process.env.VERBOSE) console.log('ok  ', what); }
  else { fails++; console.log('FAIL', what, detail === undefined ? '' : '- ' + detail); }
}

function World() { this.now = 1e6; this.timers = []; this.players = []; this.sync = null; this.sinceTick = 0; }
World.prototype.after = function (ms, fn) { this.timers.push({ at: this.now + ms, fn: fn }); };
World.prototype.run = function (ms, each) {
  const end = this.now + ms, STEP = 5;
  while (this.now < end) {
    this.now += STEP;
    this.players.forEach(p => p.advance(STEP));
    const due = this.timers.filter(t => t.at <= this.now); this.timers = this.timers.filter(t => t.at > this.now);
    due.sort((a, b) => a.at - b.at).forEach(t => t.fn());
    this.sinceTick += STEP;
    if (this.sync && this.sinceTick >= 50) { this.sinceTick = 0; this.sync.tick(); }
    if (each) each();
  }
};

function Player(w, o) {
  o = o || {};
  this.w = w; w.players.push(this);
  this.cadence = o.cadence || 0; this.startLag = o.startLag === undefined ? 120 : o.startLag; this.seekLag = o.seekLag === undefined ? 250 : o.seekLag;
  this.rateLag = o.rateLag === undefined ? 80 : o.rateLag; this.snap = o.snap || 0; this.skew = o.skew || 1; this.dur = o.duration || 900;
  this.t = 0; this.state = 5; this.rate = 1; this.reported = 0; this.last = -1e9; this.want = 'pause'; this.frozen = 0; this.buf = [0, 15];
  this.calls = { seekTo: 0, playVideo: 0, pauseVideo: 0, setPlaybackRate: 0 };
  this.phase = Math.floor(Math.random() * 200); this.rates = o.rates || [0.25, 0.5, 0.75, 1, 1.25, 1.5, 1.75, 2];
}
Player.prototype.advance = function (ms) {
  if (this.state === 1 && this.w.now >= this.frozen) {
    this.t += ms / 1000 * this.rate * this.skew; this.buf[1] = Math.max(this.buf[1], this.t + 15);
    if (this.t >= this.dur) { this.t = this.dur; this.state = 0; this.want = 'pause'; }
  }
  if (!this.cadence || this.w.now + this.phase - this.last >= this.cadence) { this.reported = this.t; this.last = this.w.now + this.phase; }
};
Player.prototype.getCurrentTime = function () { return this.reported; };
Player.prototype.getPlayerState = function () { return this.state; };
Player.prototype.getPlaybackRate = function () { return this.rate; };
Player.prototype.getAvailablePlaybackRates = function () { return this.rates; };
Player.prototype.getDuration = function () { return this.dur; };
Player.prototype.playVideo = function () {
  this.calls.playVideo++; if (this.want === 'play') return;
  this.want = 'play'; if (this.state === 0) this.t = 0;
  if (this.startLag) this.state = 3;
  this.w.after(this.startLag, () => { if (this.want === 'play') this.state = 1; });
};
Player.prototype.pauseVideo = function () {
  this.calls.pauseVideo++; this.want = 'pause';
  this.w.after(20, () => { if (this.want === 'pause' && this.state !== 0) this.state = 2; });
};
Player.prototype.seekTo = function (x) {
  this.calls.seekTo++;
  x = Math.max(0, Math.min(x, this.dur));
  const playing = this.want === 'play'; if (playing) this.state = 3;
  this.w.after(this.seekLag, () => {
    const inBuf = x >= this.buf[0] && x <= this.buf[1];
    this.t = this.snap && !inBuf ? Math.floor(x / this.snap) * this.snap : x;
    if (!inBuf) this.buf = [this.t, this.t + 15];
    this.reported = this.t; this.last = this.w.now + this.phase;
    if (this.want === 'play') this.state = 1; else if (this.state !== 0 || this.t < this.dur) this.state = 2;
  });
};
Player.prototype.setPlaybackRate = function (r) { this.calls.setPlaybackRate++; if (this.rates.indexOf(r) < 0) return; this.w.after(this.rateLag, () => { this.rate = r; }); };
Player.prototype.stall = function (ms) { this.frozen = this.w.now + ms; };   // an advert or a network stall: "playing", but the time stands still

function setup(o) {
  const w = new World(), main = new Player(w, Object.assign({}, o, o.main)), anim = o.alone ? null : new Player(w, Object.assign({}, o, o.anim));
  w.sync = new Sync(main, anim, { now: () => w.now });
  return { w, main, anim, sync: w.sync, gap: () => anim.t - main.t };
}
/* The largest distance between the two over the next ms. */
function worst(s, ms) { let m = 0; s.w.run(ms, () => { m = Math.max(m, Math.abs(s.gap())); }); return m; }
const r2 = x => Math.round(x * 100) / 100;

const KINDS = [
  { name: 'reports all the time', cadence: 0 },
  { name: 'reports 4 times a second', cadence: 250 },
  { name: 'reports twice a second', cadence: 500 },
  { name: 'reports 4 times a second, jumps land on keyframes', cadence: 250, snap: 2 },
  { name: 'slow to obey', cadence: 250, anim: { startLag: 900, seekLag: 800, rateLag: 300 } },
  { name: 'reports once a second', cadence: 1000, loose: 0.15 },
  { name: 'has one speed only', cadence: 250, rates: [1] },
];

for (const kind of KINDS) {
  const T = what => what + ' (' + kind.name + ')', L = kind.loose || 0;
  let s, m;

  // play from the start
  s = setup(kind); s.sync.play(); s.w.run(4000);
  ok(T('both play after Play'), s.main.state === 1 && s.anim.state === 1, s.main.state + '/' + s.anim.state);
  { let sum = 0, n = 0; m = 0; s.w.run(20000, () => { const g = Math.abs(s.gap()); m = Math.max(m, g); sum += g; n++; }); if (process.env.VERBOSE) console.log('     typical distance', r2(sum / n), 's, worst', r2(m), 's'); }
  ok(T('in step while playing'), m <= 0.2 + L, 'worst ' + r2(m) + ' s');
  ok(T('no flurry of jumps'), s.anim.calls.seekTo <= 3, s.anim.calls.seekTo + ' jumps');

  // an animation that runs a hair fast, and one that runs a hair slow, for two minutes
  for (const skew of [1.003, 0.997]) {
    s = setup(Object.assign({}, kind, { anim: Object.assign({}, kind.anim, { skew: skew }) })); s.sync.play(); s.w.run(5000);
    // a player with one speed can only be corrected by jumping, which is rougher
    m = worst(s, 120000); ok(T('stays in step when the animation runs at ' + skew), m <= (kind.rates ? 0.5 : 0.25 + L), 'worst ' + r2(m) + ' s');
    ok(T('corrected with few jumps, at ' + skew), s.anim.calls.seekTo <= (kind.rates ? 7 : 3), s.anim.calls.seekTo + ' jumps');
  }

  // 5 seconds forward, then back, while playing
  s = setup(kind); s.sync.play(); s.w.run(6000);
  s.sync.step(5); s.w.run(4000); m = worst(s, 6000); ok(T('in step after +5 s'), m <= 0.2 + L && s.main.t > 14, 'worst ' + r2(m) + ' s at ' + r2(s.main.t));
  s.sync.step(-5); s.w.run(4000); m = worst(s, 6000); ok(T('in step after −5 s'), m <= 0.2 + L, 'worst ' + r2(m) + ' s');

  // pause: both stop on the same moment
  s.sync.pause(); s.w.run(5000);
  ok(T('both stop on Pause'), s.main.state === 2 && s.anim.state === 2, s.main.state + '/' + s.anim.state);
  ok(T('paused on the same moment'), Math.abs(s.gap()) <= 0.1, r2(s.gap()) + ' s apart');
  const before = s.anim.calls.seekTo; s.w.run(20000);
  ok(T('left alone while paused'), s.anim.calls.seekTo - before <= 1 && s.anim.state === 2, (s.anim.calls.seekTo - before) + ' more jumps');

  // a far jump while paused, then 5-second steps while paused
  s.sync.seek(400); s.w.run(6000);
  ok(T('a far jump while paused lands both on the moment'), Math.abs(s.main.t - 400) < 0.01 && Math.abs(s.gap()) <= 0.1 && s.anim.state === 2, r2(s.main.t) + ', ' + r2(s.gap()) + ' apart');
  s.sync.step(5); s.w.run(5000);
  ok(T('+5 s while paused'), Math.abs(s.main.t - 405) < 0.01 && Math.abs(s.gap()) <= 0.1 && s.main.state === 2 && s.anim.state === 2, r2(s.main.t) + ', ' + r2(s.gap()) + ' apart');
  s.sync.play(); s.w.run(4000); m = worst(s, 8000); ok(T('in step after playing on from there'), m <= 0.2 + L, 'worst ' + r2(m) + ' s');

  // half speed and quarter speed
  for (const rate of kind.rates ? [] : [0.5, 0.25]) {
    s.sync.setRate(rate); s.w.run(5000); m = worst(s, 15000);
    ok(T('in step at ' + rate + '×'), m <= 0.2 + L && s.main.rate === rate && s.anim.rate === rate, 'worst ' + r2(m) + ' s, speeds ' + s.main.rate + '/' + s.anim.rate);
  }
  s.sync.setRate(1); s.w.run(5000); m = worst(s, 8000); ok(T('in step back at 1×'), m <= 0.2 + L && s.anim.rate === 1, 'worst ' + r2(m) + ' s');

  // the bout video's own controls: pause, jump, speed
  s.main.pauseVideo(); s.w.run(3000); ok(T('pausing in the video itself stops the animation'), s.anim.state === 2 && Math.abs(s.gap()) <= 0.1, s.anim.state + ', ' + r2(s.gap()));
  s.main.playVideo(); s.main.seekTo(200); s.w.run(6000 + 8 * kind.cadence); /* judged on three reports: a slow reporter takes longer */ m = worst(s, 6000); ok(T('jumping in the video itself takes the animation along'), m <= 0.2 + L && s.main.t > 200, 'worst ' + r2(m) + ' s');
  if (!kind.rates) {
    s.main.setPlaybackRate(0.5); s.w.run(6000); m = worst(s, 8000); ok(T('changing speed in the video itself'), m <= 0.2 + L && s.anim.rate === 0.5, 'worst ' + r2(m) + ' s, ' + s.anim.rate);
    s.main.setPlaybackRate(1); s.w.run(5000);
  }

  // an advert on the bout video: its time stands still for 12 s while it says "playing"
  s = setup(kind); s.sync.play(); s.w.run(8000);
  s.main.stall(12000); m = worst(s, 11500);
  ok(T('the animation stops during an advert'), m <= Math.max(1.7, 3 * kind.cadence / 1000 + 0.2) && s.anim.state === 2, 'ran ' + r2(m) + ' s ahead, state ' + s.anim.state);
  ok(T('and waits on the moment the video stopped at'), Math.abs(s.gap()) <= 0.15, r2(s.gap()) + ' s apart');
  s.w.run(5000); m = worst(s, 8000); ok(T('in step again after the advert'), m <= 0.2 + L && s.anim.state === 1, 'worst ' + r2(m) + ' s');

  // the animation stalls for 3 s
  s.anim.stall(3000); s.w.run(9000); m = worst(s, 8000);
  ok(T('in step again after the animation stalled'), m <= 0.2 + L, 'worst ' + r2(m) + ' s');
  ok(T('the video was not disturbed'), s.main.calls.seekTo === 0 && s.main.calls.pauseVideo === 0, JSON.stringify(s.main.calls));

  // the end: an animation a little shorter than the video
  s = setup(Object.assign({}, kind, { duration: 40, anim: Object.assign({}, kind.anim, { duration: 39.8 }) })); s.sync.play(); s.w.run(30000);
  const j = s.anim.calls.seekTo + s.anim.calls.playVideo; s.w.run(20000);
  ok(T('both stop at the end'), s.main.state === 0 && s.anim.state !== 1, s.main.state + '/' + s.anim.state);
  ok(T('nothing loops at the end'), s.anim.calls.seekTo + s.anim.calls.playVideo - j <= 3, (s.anim.calls.seekTo + s.anim.calls.playVideo - j) + ' commands');
  s.sync.seek(10); s.sync.play(); s.w.run(5000); m = worst(s, 5000); ok(T('plays again from a jump back after the end'), m <= 0.2 + L && s.main.state === 1 && s.anim.state === 1, 'worst ' + r2(m) + ' s, ' + s.main.state + '/' + s.anim.state);
}

// the bout video alone (no animation on YouTube yet, or its player failed)
{
  const s = setup({ cadence: 250, alone: true }); s.sync.play(); s.w.run(3000);
  ok('alone: plays', s.main.state === 1 && s.sync.info.playing && s.sync.info.time > 2);
  s.sync.step(5); s.w.run(2000); ok('alone: +5 s', s.main.t > 9.5);
  s.sync.pause(); s.w.run(500); ok('alone: pauses', s.main.state === 2 && !s.sync.info.playing);
  const t = setup({ cadence: 250 }); t.sync.play(); t.w.run(4000); t.sync.alone(); t.w.run(3000);
  ok('an animation dropped halfway leaves the video playing', t.main.state === 1 && t.sync.info.inStep);
}

// what the page is told
{
  const s = setup({ cadence: 250 }); s.sync.play(); s.w.run(6000);
  ok('the page is told the time and that the two are in step', Math.abs(s.sync.info.time - s.main.t) < 0.35 && s.sync.info.inStep && s.sync.info.playing, JSON.stringify(s.sync.info));
  s.sync.seek(300); ok('a jump shows at once', s.sync.tick().time === 300); s.w.run(200); ok('and stays shown while the player gets there', Math.abs(s.sync.info.time - 300) < 1);
  s.sync.seek(1e6); s.w.run(3000); ok('a jump past the end stops just before it', s.main.t <= 900 && s.main.t > 899, r2(s.main.t));
  s.sync.seek(-5); s.w.run(3000); ok('a jump before the start goes to the start', s.main.t < 3.5, r2(s.main.t));
}

console.log(fails ? fails + ' FAILED, ' + passes + ' passed' : 'All ' + passes + ' checks passed');
process.exit(fails ? 1 : 0);
