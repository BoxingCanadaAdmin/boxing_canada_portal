/* The portal's worker: shows notifications, puts the number on the app's icon and opens the right page when one is
   tapped. It keeps no pages: the portal always loads from the website. PORTAL and ICON are written above by
   BCP_Push::files(). */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
const setBadge = n => { try { const p = n ? self.navigator.setAppBadge(n) : self.navigator.clearAppBadge(); return p.catch(() => {}); } catch (e) { return Promise.resolve(); } };   // not on every device
self.addEventListener('push', e => {
  let m = {};
  try { m = e.data.json(); } catch (err) { /* shown without its text: every push has to show something */ }
  e.waitUntil(Promise.all([
    self.registration.showNotification(m.title || 'Boxing Canada', { body: m.body || '', icon: ICON, tag: m.id || 'portal', renotify: true, data: { id: m.id || '' } }),
    typeof m.badge === 'number' ? setBadge(m.badge) : null,
  ]));
});
self.addEventListener('notificationclick', e => {
  e.notification.close();
  const id = (e.notification.data || {}).id || '', url = new URL(PORTAL);
  if (id !== 'test') url.searchParams.set('open', id && id !== 'several' ? 'n:' + id : 'alerts');
  e.waitUntil((async () => {
    const open = (await self.clients.matchAll({ type: 'window' })).find(c => { const u = new URL(c.url); return u.pathname === url.pathname && !u.searchParams.has('view_as'); });
    if (!open) return self.clients.openWindow(url.href);
    open.postMessage({ bcpOpen: url.searchParams.get('open') || '' });
    return open.focus();
  })());
});
