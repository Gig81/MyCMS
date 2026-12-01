import { Node } from '@tiptap/core';

export const ALIGNMENTS = [
  { value: '', label: 'Nessuno' },
  { value: 'align-left', label: 'A sinistra' },
  { value: 'align-center', label: 'Al centro' },
  { value: 'align-right', label: 'A destra' },
] as const;

export const READ_MORE = '<hr class="read-more">';

/** Immagine della media library con didascalia e allineamento: <figure class><img><figcaption>. */
export const FigureImage = Node.create({
  name: 'figureImage',
  group: 'block',
  atom: true,
  draggable: true,
  addAttributes() {
    return {
      src: { default: '' },
      alt: { default: '' },
      caption: { default: '' },
      align: { default: '' },
    };
  },
  parseHTML() {
    return [
      {
        tag: 'figure',
        getAttrs: (element) => {
          const img = element.querySelector('img');
          if (img === null) return false;
          const align = Array.from(element.classList).find((c) => c.startsWith('align-')) ?? '';
          return {
            src: img.getAttribute('src') ?? '',
            alt: img.getAttribute('alt') ?? '',
            caption: element.querySelector('figcaption')?.textContent ?? '',
            align,
          };
        },
      },
      {
        tag: 'img[src]',
        getAttrs: (element) => ({
          src: element.getAttribute('src') ?? '',
          alt: element.getAttribute('alt') ?? '',
          caption: '',
          align: '',
        }),
      },
    ];
  },
  renderHTML({ node }) {
    const attrs = node.attrs as { src: string; alt: string; caption: string; align: string };
    const figure: Record<string, string> = attrs.align === '' ? {} : { class: attrs.align };
    const img = ['img', { src: attrs.src, alt: attrs.alt, loading: 'lazy' }] as const;
    return attrs.caption === ''
      ? ['figure', figure, img]
      : ['figure', figure, img, ['figcaption', {}, attrs.caption]];
  },
});

/** Iframe (video, mappe): solo host in content.iframe_hosts, verificati anche dal server. */
export const Embed = Node.create({
  name: 'embed',
  group: 'block',
  atom: true,
  draggable: true,
  addAttributes() {
    return { src: { default: '' }, title: { default: '' } };
  },
  parseHTML() {
    return [
      {
        tag: 'iframe[src]',
        getAttrs: (element) => ({
          src: element.getAttribute('src') ?? '',
          title: element.getAttribute('title') ?? '',
        }),
      },
    ];
  },
  renderHTML({ node }) {
    const attrs = node.attrs as { src: string; title: string };
    return [
      'iframe',
      {
        src: attrs.src,
        title: attrs.title,
        width: '560',
        height: '315',
        frameborder: '0',
        allowfullscreen: 'true',
      },
    ];
  },
});

/**
 * Audio o video (P19): file della media library (src relativo) o https da content.media_hosts, verificato
 * dal server. Sul sito diventa il player con play, pausa, stop, ripeti e barra di avanzamento.
 */
export const MediaFile = Node.create({
  name: 'mediaFile',
  group: 'block',
  atom: true,
  draggable: true,
  addAttributes() {
    return { kind: { default: 'audio' }, src: { default: '' } };
  },
  parseHTML() {
    return (['audio', 'video'] as const).map((kind) => ({
      tag: `${kind}[src]`,
      getAttrs: (element: HTMLElement) => ({ kind, src: element.getAttribute('src') ?? '' }),
    }));
  },
  renderHTML({ node }) {
    const attrs = node.attrs as { kind: 'audio' | 'video'; src: string };
    return [
      attrs.kind === 'video' ? 'video' : 'audio',
      { src: attrs.src, controls: 'controls', preload: 'metadata' },
    ];
  },
});

/** Separatore "Leggi tutto" (A4): esiste solo nell'editor, al salvataggio divide intro e corpo. */
export const ReadMore = Node.create({
  name: 'readMore',
  group: 'block',
  atom: true,
  parseHTML() {
    return [{ tag: 'hr.read-more', priority: 100 }];
  },
  renderHTML() {
    return ['hr', { class: 'read-more' }];
  },
});

/** "https://www.youtube.com/watch?v=ID" → indirizzo di incorporamento senza cookie. */
export function embedUrl(url: string): string {
  const trimmed = url.trim();
  const watch = /^https?:\/\/(?:www\.)?(?:youtube\.com\/watch\?v=|youtu\.be\/)([\w-]{6,})/i.exec(
    trimmed,
  );
  if (watch?.[1] !== undefined) {
    return `https://www.youtube-nocookie.com/embed/${watch[1]}`;
  }
  const vimeo = /^https?:\/\/(?:www\.)?vimeo\.com\/(\d+)/i.exec(trimmed);
  if (vimeo?.[1] !== undefined) {
    return `https://player.vimeo.com/video/${vimeo[1]}`;
  }
  return trimmed;
}

/** Divide l'HTML dell'editor in introduzione e corpo al separatore "Leggi tutto". */
export function splitReadMore(html: string): { intro: string; body: string } {
  const index = html.search(/<hr[^>]*class="read-more"[^>]*>/);
  if (index === -1) {
    return { intro: html, body: '' };
  }
  const end = html.indexOf('>', index) + 1;
  return { intro: html.slice(0, index), body: html.slice(end) };
}

export function joinReadMore(intro: string, body: string): string {
  return body.trim() === '' ? intro : `${intro}${READ_MORE}${body}`;
}
