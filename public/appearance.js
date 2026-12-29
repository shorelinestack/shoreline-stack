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
  document.addEventListener('DOMContentLoaded', () => {
    const picker = document.getElementById('appearance');
    picker.value = mode;
    picker.hidden = false;
    picker.addEventListener('change', () => {
      mode = picker.value;
      apply();
      try {
        if (mode === 'system') localStorage.removeItem(key);
        else localStorage.setItem(key, mode);
      } catch { /* The control still works for this page. */ }
    });
  });
})();
