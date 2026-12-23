// Applica il tema scelto (localStorage) prima del primo paint. Script classico e bloccante, servito come
// file (la CSP vieta quelli inline); la build lo copia in assets/ (vedi vite.config.ts).
// La chiave è la stessa di src/shared/theme.ts.
try {
  var theme = localStorage.getItem('mycms-theme');
  if (theme === 'light' || theme === 'dark') {
    document.documentElement.setAttribute('data-theme', theme);
  }
} catch {
  // Archiviazione non disponibile: resta il tema del sistema.
}
