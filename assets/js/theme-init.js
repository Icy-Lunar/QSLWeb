(() => {
  const storageKey = 'qsl-theme';
  const allowed = new Set(['system', 'light', 'dark']);
  const media = window.matchMedia('(prefers-color-scheme: dark)');
  let preference = 'system';

  try {
    const stored = window.localStorage.getItem(storageKey);
    if (allowed.has(stored)) preference = stored;
  } catch (_) {
    // Storage can be unavailable in strict privacy modes; system theme still works.
  }

  const resolve = () => preference === 'system' ? (media.matches ? 'dark' : 'light') : preference;
  const apply = () => {
    const resolved = resolve();
    document.documentElement.dataset.theme = resolved;
    document.documentElement.dataset.themePreference = preference;
    document.documentElement.style.colorScheme = resolved;
    const themeColor = document.querySelector('meta[name="theme-color"]');
    if (themeColor) themeColor.content = resolved === 'dark' ? '#0b1015' : '#f2f5f4';
  };

  const setPreference = (nextPreference) => {
    if (!allowed.has(nextPreference)) return;
    preference = nextPreference;
    try {
      window.localStorage.setItem(storageKey, preference);
    } catch (_) {
      // Keep the current-page choice even if persistence is unavailable.
    }
    apply();
  };

  const handleSystemChange = () => {
    if (preference === 'system') apply();
  };
  if (media.addEventListener) media.addEventListener('change', handleSystemChange);
  else media.addListener?.(handleSystemChange);

  window.qslTheme = { apply, getPreference: () => preference, setPreference };
  apply();
})();
