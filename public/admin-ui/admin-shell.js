/* Mirrors the Kerjayaku appearance (set by theme.js) onto the attributes YNEX and Bootstrap read. */
(() => {
  const root = document.documentElement;
  const sync = () => {
    const theme = root.dataset.theme === 'dark' ? 'dark' : 'light';
    root.setAttribute('data-theme-mode', theme);
    root.setAttribute('data-bs-theme', theme);
    root.setAttribute('data-header-styles', theme);
  };
  sync();
  new MutationObserver(sync).observe(root, { attributes: true, attributeFilter: ['data-theme'] });
})();
