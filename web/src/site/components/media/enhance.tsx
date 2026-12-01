import { createRoot, type Root } from 'react-dom/client';
import { MediaPlayer } from './MediaPlayer';

/**
 * Sostituisce gli elementi <audio> e <video> dei contenuti HTML (già sanitizzati, §9.1) con il player
 * (P19). Ogni player è una radice React separata montata al posto dell'elemento; senza JavaScript resta
 * il player nativo. Restituisce la funzione di pulizia da chiamare quando il contenuto cambia o sparisce.
 */
export function enhanceMediaIn(root: HTMLElement): () => void {
  const roots: Root[] = [];
  for (const element of Array.from(
    root.querySelectorAll<HTMLMediaElement>('audio[src], video[src]'),
  )) {
    if (element.closest('[data-mycms-player]') !== null) continue;
    const src = element.getAttribute('src') ?? '';
    const kind = element instanceof HTMLVideoElement ? 'video' : 'audio';
    const host = document.createElement('div');
    host.dataset.mycmsPlayer = '';
    element.replaceWith(host);
    const reactRoot = createRoot(host);
    reactRoot.render(
      <MediaPlayer
        kind={kind}
        src={src}
        poster={element instanceof HTMLVideoElement ? element.getAttribute('poster') : null}
        label={element.getAttribute('title') ?? (kind === 'video' ? 'Video' : 'Audio')}
        loop={element.loop}
      />,
    );
    roots.push(reactRoot);
  }
  return () => {
    // Fuori dal ciclo di rendering in corso: React non permette di smontare una radice durante un render.
    queueMicrotask(() => {
      for (const reactRoot of roots) reactRoot.unmount();
    });
  };
}
