<?php

declare(strict_types=1);

namespace MyCms\Application\Media;

use MyCms\Http\Presenter\MediaPresenter;
use MyCms\Infrastructure\Cache\ContentCache;
use MyCms\Infrastructure\Persistence\MediaRepository;

/**
 * Immagini della media library citate nei campi HTML (§9.2). In uscita (non al salvataggio, così vale
 * anche per i contenuti già scritti) ogni `<img src="media/...">` riceve `width` e `height` (niente
 * salti di layout), `srcset` e `sizes` con le varianti e, se manca, il testo alternativo del media.
 *
 * I dati dei media stanno nella cache dei contenuti (svuotata a ogni upload, modifica o eliminazione):
 * a cache calda non ci sono query. La mappa si legge solo se l'HTML contiene immagini della libreria.
 *
 * L'HTML in ingresso è già passato dal sanitizer: qui si aggiungono solo attributi costruiti
 * dall'applicazione, con escape.
 *
 * @phpstan-type Image array{id: int, alt: string, width: int, height: int, variants: array<string, array{width: int, height: int, urls: array<string, string>}>}
 */
final readonly class MediaImages
{
    /** Larghezza della colonna di lettura del sito. */
    private const COLUMN = '44rem';

    private const SRC = '#^media/(\d{4}/\d{2}/[a-f0-9-]{36})/(original|thumb|medium|large)\.(jpg|png|gif|webp)$#';

    public function __construct(
        private MediaRepository $media,
        private ContentCache $cache,
    ) {}

    public function enrich(string $html): string
    {
        if (!str_contains($html, '<img') || !str_contains($html, 'media/')) {
            return $html;
        }

        return (string) preg_replace_callback('/<img\b[^>]*>/i', fn(array $m): string => $this->enrichTag($m[0]), $html);
    }

    /**
     * Immagini della libreria citate nell'HTML, nell'ordine in cui compaiono.
     *
     * @return list<Image>
     */
    public function fromHtml(string $html): array
    {
        if (!str_contains($html, 'media/') || preg_match_all('/<img\b[^>]*?\ssrc="media\/(\d{4}\/\d{2}\/[a-f0-9-]{36})\//i', $html, $matches) === 0) {
            return [];
        }
        $map = $this->map();
        $images = [];
        foreach ($matches[1] as $path) {
            if (isset($map[$path])) {
                $images[] = $map[$path];
            }
        }

        return $images;
    }

    /**
     * @return array<string, Image> cartella del media => immagine
     */
    private function map(): array
    {
        /** @var array<string, Image> */
        return $this->cache->remember('media-images', function (): array {
            $map = [];
            foreach ($this->media->images() as $media) {
                $map[$media->storagePath] = MediaPresenter::image($media);
            }

            return $map;
        });
    }

    private function enrichTag(string $tag): string
    {
        preg_match_all('/\s([a-zA-Z][a-zA-Z0-9:-]*)="([^"]*)"/', $tag, $matches, PREG_SET_ORDER);
        $attributes = [];
        foreach ($matches as $match) {
            $attributes[strtolower($match[1])] = $match[2];
        }
        if (preg_match(self::SRC, $attributes['src'] ?? '', $src) !== 1) {
            return $tag;
        }
        $image = $this->map()[$src[1]] ?? null;
        $variant = $image['variants'][$src[2]] ?? null;
        if ($image === null || $variant === null || $variant['width'] < 1 || $variant['height'] < 1) {
            return $tag;
        }

        $added = [];
        // Dimensioni scelte nell'editor: restano; se ce n'è una sola, l'altra segue le proporzioni.
        $width = self::positive($attributes['width'] ?? null);
        $height = self::positive($attributes['height'] ?? null);
        if (!isset($attributes['width']) && !isset($attributes['height'])) {
            $added['width'] = (string) $variant['width'];
            $added['height'] = (string) $variant['height'];
            $width = $variant['width'];
        } elseif ($width !== null && !isset($attributes['height'])) {
            $added['height'] = (string) max(1, (int) round($width * $variant['height'] / $variant['width']));
        } elseif ($height !== null && !isset($attributes['width'])) {
            $width = max(1, (int) round($height * $variant['width'] / $variant['height']));
            $added['width'] = (string) $width;
        }

        $srcset = self::srcset($image);
        if ($srcset !== null && !isset($attributes['srcset'])) {
            $added['srcset'] = $srcset;
            $added['sizes'] = self::sizes($width, $attributes['class'] ?? '');
        }

        // HTMLPurifier mette il nome del file come alt quando manca: vale come vuoto.
        $alt = $attributes['alt'] ?? '';
        if (($alt === '' || $alt === basename($attributes['src'])) && $image['alt'] !== '') {
            $tag = (string) preg_replace('/\salt="[^"]*"/i', '', $tag);
            $added['alt'] = $image['alt'];
        }
        if ($added === []) {
            return $tag;
        }

        $extra = '';
        foreach ($added as $name => $value) {
            $extra .= ' ' . $name . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';
        }

        return (string) preg_replace_callback('#\s*/?>$#', static fn(array $m): string => $extra . $m[0], $tag, 1);
    }

    /**
     * Varianti WebP (o nel formato originale se manca il WebP); l'originale si aggiunge solo quando è
     * più largo delle varianti e non esiste `large` (immagini piccole o caricate in precedenza).
     *
     * @param Image $image
     */
    private static function srcset(array $image): ?string
    {
        $candidates = [];
        foreach (['thumb', 'medium', 'large'] as $name) {
            $variant = $image['variants'][$name] ?? null;
            $url = $variant === null ? null : ($variant['urls']['webp'] ?? (array_values($variant['urls'])[0] ?? null));
            if ($variant !== null && $url !== null) {
                $candidates[$variant['width']] = $url;
            }
        }
        $original = $image['variants']['original'] ?? null;
        if ($original !== null && !isset($image['variants']['large']) && ($candidates === [] || $original['width'] > max(array_keys($candidates)))) {
            $url = array_values($original['urls'])[0] ?? null;
            if ($url !== null) {
                $candidates[$original['width']] = $url;
            }
        }
        if (\count($candidates) < 2) {
            return null;
        }
        $entries = [];
        foreach ($candidates as $width => $url) {
            // Relativi alla cartella di installazione, come src (la shell dichiara <base href>).
            $entries[] = ltrim($url, '/') . ' ' . $width . 'w';
        }

        return implode(', ', $entries);
    }

    private static function sizes(?int $width, string $class): string
    {
        // Immagini affiancate al testo: il CSS del sito le limita al 45% della colonna.
        if (preg_match('/\balign-(left|right)\b/', $class) === 1) {
            return '(min-width: 40rem) 20rem, 100vw';
        }
        // 704 px = 44rem: un'immagine mostrata più stretta della colonna non ne occupa tutta la larghezza.
        if ($width !== null && $width < 704) {
            return "(max-width: {$width}px) 100vw, {$width}px";
        }

        return '(max-width: ' . self::COLUMN . ') 100vw, ' . self::COLUMN;
    }

    private static function positive(?string $value): ?int
    {
        return $value !== null && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }
}
