/**
 * Dopo un deploy i chunk con il vecchio hash non esistono più: Vite lo segnala con
 * `vite:preloadError` e si ricarica la pagina, che prende la versione nuova. Una sola volta: se il
 * chunk manca ancora subito dopo, resta il messaggio dell'ErrorBoundary (niente ricariche a ciclo).
 */
const KEY = 'mycms-chunk-reload';
const WINDOW_MS = 60_000;

export function handlePreloadError(reload: () => void): void {
  try {
    const last = Number(sessionStorage.getItem(KEY) ?? 0);
    if (Date.now() - last < WINDOW_MS) return;
    sessionStorage.setItem(KEY, String(Date.now()));
  } catch {
    return; // senza la guardia non si ricarica in automatico
  }
  reload();
}

export function installPreloadRecovery(): void {
  window.addEventListener('vite:preloadError', () => {
    handlePreloadError(() => {
      window.location.reload();
    });
  });
}
