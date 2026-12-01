import { useCallback, useEffect, useRef, type MouseEvent } from 'react';
import { useNavigate } from 'react-router';
import { basePath } from '../../shared/basePath';
import { enhanceMediaIn } from './media/enhance';

interface Props {
  html: string;
  className?: string;
}

/**
 * HTML dei contenuti, già sanitizzato dal backend (§9.1). I link interni (relativi alla cartella di
 * installazione grazie a <base href>) passano dal router invece di ricaricare la pagina; le ancore
 * "#..." scorrono alla sezione della pagina corrente. Audio e video diventano il player (P19).
 */
export function RichHtml({ html, className }: Props) {
  const navigate = useNavigate();
  const ref = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const root = ref.current;
    return root === null ? undefined : enhanceMediaIn(root);
  }, [html]);

  const onClick = useCallback(
    (event: MouseEvent<HTMLDivElement>) => {
      if (
        event.defaultPrevented ||
        event.button !== 0 ||
        event.metaKey ||
        event.ctrlKey ||
        event.shiftKey ||
        event.altKey
      ) {
        return;
      }
      const anchor = (event.target as HTMLElement).closest('a');
      if (anchor === null || anchor.target === '_blank' || anchor.hasAttribute('download')) {
        return;
      }
      const raw = anchor.getAttribute('href') ?? '';
      if (raw.startsWith('#')) {
        event.preventDefault();
        document.getElementById(decodeURIComponent(raw.slice(1)))?.scrollIntoView();
        return;
      }
      const url = new URL(anchor.href);
      const base = basePath();
      if (
        url.origin !== window.location.origin ||
        !(url.pathname === base || url.pathname.startsWith(`${base}/`))
      ) {
        return;
      }
      if (/^\/(api|media|assets)\//.test(url.pathname.slice(base.length))) {
        return;
      }
      event.preventDefault();
      void navigate(`${url.pathname.slice(base.length) || '/'}${url.search}${url.hash}`);
    },
    [navigate],
  );

  return (
    <div
      ref={ref}
      className={className}
      onClick={onClick}
      dangerouslySetInnerHTML={{ __html: html }}
    />
  );
}
