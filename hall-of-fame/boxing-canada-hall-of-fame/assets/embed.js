/*
 * The Boxing Canada Hall of Fame on another website. Put this where it should appear:
 *   <script async src="https://…/boxing-canada-hall-of-fame/assets/embed.js" data-src="https://…/hall-of-fame/?embed=1" data-lang="en"></script>
 * Optional: data-lang="fr", data-member="lennox-lewis" (or "champions", "champions-u23", "champions-u19", "champions-u17", "awards"), data-category="coach", data-year="2023".
 */
(function () {
  'use strict';
  var me = document.currentScript, d = me.dataset, u;
  try { u = new URL(d.src); } catch (e) { return; }
  if (d.member) {
    if (u.searchParams.has('bchof')) u.searchParams.set('bchof', d.member);
    else u.pathname = u.pathname.replace(/\/?$/, '/') + encodeURIComponent(d.member) + '/';
  }
  u.searchParams.set('embed', '1');
  u.searchParams.set('lang', d.lang || (/^fr/i.test(document.documentElement.lang) ? 'fr' : 'en'));
  if (d.category) u.searchParams.set('cat', d.category);
  if (d.year) u.searchParams.set('year', d.year);
  var f = document.createElement('iframe');
  f.src = u.href;
  f.title = u.searchParams.get('lang') === 'fr' ? 'Panthéon de Boxe Canada' : 'Boxing Canada Hall of Fame';
  f.style.cssText = 'display:block;width:100%;height:900px;border:0';
  me.parentNode.insertBefore(f, me);
  var first = true;
  window.addEventListener('message', function (e) {
    if (e.source !== f.contentWindow || !e.data || !e.data.bchof) return;
    if (e.data.bchof === 'height') f.style.height = Math.min(60000, Math.max(200, +e.data.height || 0) + 20) + 'px';
    if (e.data.bchof === 'open') {
      if (!first && f.getBoundingClientRect().top < 0) f.scrollIntoView();   // another profile was opened from far down the page
      first = false;
    }
  });
})();
