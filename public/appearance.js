(() => {
  const key = 'shoreline.appearance';
  const device = matchMedia('(prefers-color-scheme: dark)');
  const root = document.documentElement;
  const lightTheme = root.dataset.theme;
  let mode = 'system';
  function apply() {
    const dark = mode === 'dark' || (mode === 'system' && device.matches);
    root.dataset.theme = dark ? 'dark' : lightTheme;
  }
  function restore() {
    try {
      const saved = localStorage.getItem(key);
      mode = ['light', 'dark'].includes(saved) ? saved : 'system';
    } catch { /* Storage may be disabled. Keep the current selection. */ }
    apply();
    const picker = document.getElementById('appearance');
    if (picker) picker.value = mode;
  }
  restore();
  device.addEventListener('change', apply);
  window.addEventListener('storage', restore);
  window.addEventListener('pageshow', restore);
  // Inertia replaces the header on navigation. Bind each new control in Vue.
  window.shorelineAppearance = {
    get mode() { return mode; },
    select(value) {
      mode = value;
      apply();
      try {
        if (mode === 'system') localStorage.removeItem(key);
        else localStorage.setItem(key, mode);
      } catch { /* Keep the selection in memory when storage is disabled. */ }
    }
  };
})();
