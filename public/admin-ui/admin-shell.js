/* Mirrors the Kerjayaku appearance (set by theme.js before first paint) onto Bootstrap's theme attribute. */
(() => {
  const root = document.documentElement;
  const sync = () => {
    const theme = root.dataset.theme === 'dark' ? 'dark' : 'light';
    root.setAttribute('data-bs-theme', theme);
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.content = theme === 'dark' ? '#120e11' : '#f4f3f4';
  };
  sync();
  new MutationObserver(sync).observe(root, { attributes: true, attributeFilter: ['data-theme'] });
})();
