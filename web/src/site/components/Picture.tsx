import type { Schemas } from '../../shared/api';
import { withBase } from '../../shared/basePath';

type Image = Schemas['Image'];
type VariantName = 'thumb' | 'medium' | 'large' | 'original';

interface Props {
  image: Image;
  /** Attributo sizes del srcset (es. "(min-width: 60rem) 25vw, 50vw"). */
  sizes: string;
  /** Variante di ripiego per src. */
  fallback?: VariantName;
  className?: string;
  eager?: boolean;
  alt?: string;
  /** "high" per l'immagine principale della pagina (LCP). */
  fetchPriority?: 'high' | 'low' | 'auto';
}

function srcset(image: Image, ext: 'webp' | 'original'): string {
  const entries: string[] = [];
  for (const name of ['thumb', 'medium', 'large'] as const) {
    const variant = image.variants[name];
    if (variant === undefined) {
      continue;
    }
    const url =
      ext === 'webp'
        ? variant.urls.webp
        : Object.entries(variant.urls).find(([key]) => key !== 'webp')?.[1];
    if (url !== undefined) {
      entries.push(`${withBase(url)} ${String(variant.width)}w`);
    }
  }
  return entries.join(', ');
}

/** Immagine responsive (P9): WebP con srcset e ripiego nel formato originale, lazy-loading. */
export function Picture({
  image,
  sizes,
  fallback = 'medium',
  className,
  eager = false,
  alt,
  fetchPriority,
}: Props) {
  const variant = image.variants[fallback] ?? image.variants.thumb;
  const src = Object.values(variant.urls)[0] ?? '';
  const webp = srcset(image, 'webp');
  const original = srcset(image, 'original');
  return (
    <picture>
      {webp !== '' && <source type="image/webp" srcSet={webp} sizes={sizes} />}
      <img
        className={className}
        src={withBase(src)}
        srcSet={original !== '' ? original : undefined}
        sizes={sizes}
        width={variant.width}
        height={variant.height}
        alt={alt ?? image.alt}
        fetchPriority={fetchPriority}
        loading={eager ? 'eager' : 'lazy'}
        decoding="async"
      />
    </picture>
  );
}
