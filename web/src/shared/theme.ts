/** Tema scelto dal visitatore; "auto" segue il sistema. La chiave è la stessa di theme/theme-init.js. */
export type Theme = 'auto' | 'light' | 'dark';

const KEY = 'mycms-theme';

export function readTheme(): Theme {
  try {
    const value = localStorage.getItem(KEY);
    return value === 'light' || value === 'dark' ? value : 'auto';
  } catch {
    return 'auto';
  }
}

export function applyTheme(theme: Theme): void {
  if (theme === 'auto') {
    document.documentElement.removeAttribute('data-theme');
  } else {
    document.documentElement.setAttribute('data-theme', theme);
  }
  try {
    if (theme === 'auto') localStorage.removeItem(KEY);
    else localStorage.setItem(KEY, theme);
  } catch {
    // Senza archiviazione la scelta vale fino alla prossima visita.
  }
}
