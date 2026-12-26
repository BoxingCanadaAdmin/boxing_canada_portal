/* A feedback form in a page: its frame is as tall as the form, and a new part starts at the top. */
window.addEventListener('message', function (e) {
  if (!e.data || !e.data.bcfb) return;
  document.querySelectorAll('iframe.bcfb-frame').forEach(function (f) {
    if (f.contentWindow !== e.source) return;
    if (e.data.bcfb === 'height') f.style.height = Math.min(20000, Math.max(200, +e.data.height || 0)) + 'px';
    if (e.data.bcfb === 'top' && f.getBoundingClientRect().top < 0) f.scrollIntoView();
  });
});
