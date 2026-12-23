import { basePath } from '../shared/basePath';

/** Path del router (con query) di un link a una pagina dell'installazione; null per tutto il resto. */
export function internalPath(
  anchor: HTMLAnchorElement,
): { path: string; search: string; hash: string } | null {
  if (anchor.target === '_blank' || anchor.hasAttribute('download')) return null;
  const url = new URL(anchor.href);
  const base = basePath();
  if (
    url.origin !== window.location.origin ||
    !(url.pathname === base || url.pathname.startsWith(`${base}/`))
  ) {
    return null;
  }
  const path = url.pathname.slice(base.length) || '/';
  if (/^\/(api|media|assets)\//.test(path)) return null;
  return { path, search: url.search, hash: url.hash };
}
