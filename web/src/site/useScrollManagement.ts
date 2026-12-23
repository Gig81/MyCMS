import { useEffect, useLayoutEffect, useRef } from 'react';
import { NavigationType, useLocation, useNavigationType } from 'react-router';

const STORAGE_KEY = 'mycms-scroll';

function load(): Record<string, number> {
  try {
    return JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? '{}') as Record<string, number>;
  } catch {
    return {};
  }
}

/**
 * Scorrimento e focus del sito (§9.4). Avanti: pagina in cima e focus sul contenuto, anche quando
 * cambia solo la query (?page=). Indietro e Avanti del browser: si torna dov'era la pagina. Si
 * agisce quando il nuovo contenuto è pronto (`ready`), non mentre si vede ancora quello precedente.
 */
export function useScrollManagement(ready: boolean): void {
  const location = useLocation();
  const type = useNavigationType();
  const id = `${location.key}:${location.pathname}${location.search}`;
  const positions = useRef<Record<string, number>>(null);
  positions.current ??= load();
  const shown = useRef(id);
  const initial = useRef<string | null>(id);

  useEffect(() => {
    const previous = window.history.scrollRestoration;
    window.history.scrollRestoration = 'manual';
    const onScroll = () => {
      if (positions.current !== null) positions.current[shown.current] = window.scrollY;
    };
    const onHide = () => {
      try {
        sessionStorage.setItem(STORAGE_KEY, JSON.stringify(positions.current));
      } catch {
        // Senza archiviazione si perde solo la posizione dopo una ricarica.
      }
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('pagehide', onHide);
    return () => {
      window.history.scrollRestoration = previous;
      window.removeEventListener('scroll', onScroll);
      window.removeEventListener('pagehide', onHide);
    };
  }, []);

  useLayoutEffect(() => {
    if (!ready) return;
    if (initial.current !== null && initial.current === id) {
      initial.current = null;
      // Ricarica o ritorno da un altro sito: con scrollRestoration "manual" ci si pensa qui.
      const [entry] = performance.getEntriesByType('navigation');
      const kind = (entry as PerformanceNavigationTiming | undefined)?.type;
      const saved = positions.current?.[id];
      if ((kind === 'reload' || kind === 'back_forward') && saved !== undefined) {
        window.scrollTo(0, saved);
      }
      return;
    }
    if (shown.current === id) return;
    initial.current = null;
    shown.current = id;
    if (type === NavigationType.Pop) {
      window.scrollTo(0, positions.current?.[id] ?? 0);
    } else {
      window.scrollTo(0, 0);
      document.getElementById('contenuto')?.focus({ preventScroll: true });
    }
  }, [ready, id, type]);
}
