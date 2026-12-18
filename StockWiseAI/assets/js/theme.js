// Applies the theme before first paint (no flash). Preference: user setting → localStorage → OS.
(function () {
  var root = document.documentElement;
  var pref = root.getAttribute('data-theme-pref') || localStorage.getItem('sw-theme') || 'system';
  var dark = pref === 'dark' || (pref === 'system' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
  root.setAttribute('data-theme', dark ? 'dark' : 'light');
})();
