import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useId,
  useLayoutEffect,
  useMemo,
  useRef,
  type ReactNode,
  type RefObject,
} from 'react';
export const LEAVE_QUESTION = 'Ci sono modifiche non salvate. Uscire senza salvare?';

/**
 * Stato condiviso con il listener di popstate, che va registrato prima di quello del router (vedi
 * installHistoryGuard) e quindi vive fuori da React.
 */
const guard = {
  isDirty: (): boolean => false,
  clear: (): void => undefined,
};

/** Posizione nella cronologia scritta da React Router (`history.state.idx`). */
function historyIndex(): number | null {
  const state: unknown = window.history.state;
  if (typeof state === 'object' && state !== null && 'idx' in state) {
    return typeof state.idx === 'number' ? state.idx : null;
  }
  return null;
}

let historyGuardInstalled = false;

/**
 * Indietro/Avanti con modifiche non salvate. Senza data router (che finirebbe nel chunk del sito,
 * §9.2) non c'è useBlocker: questo listener di popstate, registrato prima del BrowserRouter, ferma
 * l'evento e riporta la cronologia dov'era se l'utente annulla. Va chiamata prima di montare il router.
 */
export function installHistoryGuard(): void {
  if (historyGuardInstalled) return;
  historyGuardInstalled = true;
  let current = historyIndex();
  let restoring = false;
  window.addEventListener('popstate', (event) => {
    const next = historyIndex();
    if (restoring) {
      restoring = false;
      event.stopImmediatePropagation();
      return;
    }
    if (guard.isDirty() && current !== null && next !== null && next !== current) {
      if (window.confirm(LEAVE_QUESTION)) {
        guard.clear();
      } else {
        event.stopImmediatePropagation();
        restoring = true;
        window.history.go(current - next);
        return;
      }
    }
    current = next;
  });
  // Le navigazioni in avanti (pushState/replaceState) aggiornano la posizione di riferimento.
  for (const method of ['pushState', 'replaceState'] as const) {
    const original = window.history[method].bind(window.history);
    window.history[method] = (...args: Parameters<History['pushState']>) => {
      original(...args);
      current = historyIndex();
    };
  }
}

interface Registry {
  set: (id: string, dirty: boolean) => void;
  any: () => boolean;
}

const UnsavedContext = createContext<Registry>({ set: () => undefined, any: () => false });

/** Valore confrontabile di un form; ignora il paragrafo vuoto che l'editor aggiunge in fondo. */
export function hasChanges(current: unknown, saved: unknown): boolean {
  const serialize = (value: unknown) =>
    JSON.stringify(value, (_key, v: unknown) =>
      typeof v === 'string' ? v.replace(/(<p><\/p>)+$/, '') : v,
    );
  return serialize(current) !== serialize(saved);
}

/**
 * Avviso sulle modifiche non salvate: chiusura della scheda (beforeunload) e navigazione interna
 * (clic sui link intercettati in fase di cattura; Indietro/Avanti con installHistoryGuard).
 */
export function UnsavedProvider({ children }: { children: ReactNode }) {
  const dirty = useRef(new Set<string>());
  const registry = useMemo<Registry>(
    () => ({
      set: (id, value) => {
        if (value) dirty.current.add(id);
        else dirty.current.delete(id);
      },
      any: () => dirty.current.size > 0,
    }),
    [],
  );

  useEffect(() => {
    guard.isDirty = () => dirty.current.size > 0;
    guard.clear = () => {
      dirty.current.clear();
    };
    return () => {
      guard.isDirty = () => false;
    };
  }, []);

  // Link interni: il controllo avviene in fase di cattura su document, prima del listener di React
  // sulla radice, così un "Annulla" ferma sia il <Link> sia la navigazione nativa.
  useEffect(() => {
    const onClick = (event: MouseEvent) => {
      if (dirty.current.size === 0 || event.defaultPrevented || event.button !== 0) return;
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      const target = event.target;
      const anchor = target instanceof Element ? target.closest('a[href]') : null;
      if (!(anchor instanceof HTMLAnchorElement)) return;
      if (anchor.target !== '' && anchor.target !== '_self') return;
      if (anchor.hasAttribute('download') || anchor.origin !== window.location.origin) return;
      if (anchor.pathname === window.location.pathname) return;
      if (window.confirm(LEAVE_QUESTION)) {
        dirty.current.clear();
      } else {
        event.preventDefault();
        event.stopPropagation();
      }
    };
    document.addEventListener('click', onClick, true);
    return () => {
      document.removeEventListener('click', onClick, true);
    };
  }, []);

  useEffect(() => {
    const onBeforeUnload = (event: BeforeUnloadEvent) => {
      if (dirty.current.size > 0) event.preventDefault();
    };
    window.addEventListener('beforeunload', onBeforeUnload);
    return () => {
      window.removeEventListener('beforeunload', onBeforeUnload);
    };
  }, []);

  return <UnsavedContext.Provider value={registry}>{children}</UnsavedContext.Provider>;
}

export function useUnsavedRegistry(): Registry {
  return useContext(UnsavedContext);
}

/**
 * Segnala che il form ha modifiche non salvate. La funzione restituita toglie subito la segnalazione
 * (da chiamare prima di navigare dopo un salvataggio).
 */
export function useUnsaved(dirty: boolean): () => void {
  const registry = useUnsavedRegistry();
  const id = useId();
  useLayoutEffect(() => {
    registry.set(id, dirty);
    return () => {
      registry.set(id, false);
    };
  }, [registry, id, dirty]);
  return useCallback(() => {
    registry.set(id, false);
  }, [registry, id]);
}

/** Ctrl+S / Cmd+S salva il form (quello nella finestra in primo piano, se ce n'è una). */
export function useSaveShortcut(form: RefObject<HTMLFormElement | null>): void {
  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if (!(event.ctrlKey || event.metaKey) || event.altKey || event.key.toLowerCase() !== 's') {
        return;
      }
      event.preventDefault();
      const element = form.current;
      if (element === null || event.repeat) return;
      const top = Array.from(document.querySelectorAll('dialog[open]')).at(-1);
      if (top === undefined || top.contains(element)) {
        // Con una finestra annidata nel form (media, immagine) il salvataggio aspetta.
        element.requestSubmit();
      }
    };
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('keydown', onKey);
    };
  }, [form]);
}
