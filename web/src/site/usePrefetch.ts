import { useQueryClient } from '@tanstack/react-query';
import { useEffect, useRef, type SyntheticEvent } from 'react';
import { resolveQuery } from './data';
import { internalPath } from './internalPath';

export const PREFETCH_DELAY = 150;

/**
 * Risoluzione anticipata della pagina quando il mouse o il focus restano su un link interno per
 * almeno 150 ms, al massimo una volta per indirizzo (l'hosting ha limiti di CPU, §3). Un solo
 * gestore sul contenitore: copre anche i link dentro i contenuti HTML.
 */
export function useLinkPrefetch() {
  const client = useQueryClient();
  const done = useRef(new Set<string>());
  const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

  const cancel = () => {
    clearTimeout(timer.current);
  };
  const schedule = (event: SyntheticEvent) => {
    const anchor = (event.target as Element).closest('a[href]');
    if (!(anchor instanceof HTMLAnchorElement)) return;
    if (anchor.getAttribute('href')?.startsWith('#')) return;
    const target = internalPath(anchor);
    // File (sitemap.xml, documenti) e pannello non passano dalla risoluzione.
    if (target === null || /\.[a-z0-9]+$|^\/(admin|setup)(\/|$)/i.test(target.path)) return;
    const key = target.path + target.search;
    if (done.current.has(key)) return;
    cancel();
    timer.current = setTimeout(() => {
      done.current.add(key);
      client
        .query({ ...resolveQuery(target.path, target.search), retry: false })
        .catch(() => undefined);
    }, PREFETCH_DELAY);
  };
  useEffect(() => cancel, []);

  return { onMouseOver: schedule, onMouseOut: cancel, onFocus: schedule, onBlur: cancel };
}
