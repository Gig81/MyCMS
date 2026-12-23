<?php

declare(strict_types=1);

namespace MyCms\Seo;

/**
 * Precaricamento della prima slide della home (§9.2): è l'immagine più grande della pagina e la SPA la
 * richiede solo dopo aver eseguito JavaScript. `imagesrcset` e `imagesizes` devono coincidere con quelli
 * dello slideshow (web/src/site/components/Slideshow.tsx e Picture.tsx), altrimenti si scarica due volte.
 */
final class SlidePreload
{
    public const SIZES_WITH_SIDEBAR = '(min-width: 74rem) 49.5rem, (min-width: 62rem) calc(100vw - 24.5rem), calc(100vw - 2.5rem)';
    public const SIZES_FULL = '(min-width: 74rem) 71.5rem, calc(100vw - 2.5rem)';

    /**
     * @param array<string, mixed> $settings   impostazioni pubbliche
     * @param bool                 $hasSidebar la pagina ha la colonna destra (slideshow più stretto)
     * @return array{srcset: string, sizes: string}|null
     */
    public static function fromSettings(array $settings, string $basePath, bool $hasSidebar): ?array
    {
        $slides = \is_array($settings['home_slides'] ?? null) ? $settings['home_slides'] : [];
        $first = reset($slides);
        $variants = \is_array($first) ? ($first['image']['variants'] ?? null) : null;
        if (!\is_array($variants)) {
            return null;
        }
        $entries = [];
        foreach (['thumb', 'medium', 'large'] as $name) {
            $url = $variants[$name]['urls']['webp'] ?? null;
            if (\is_string($url)) {
                $entries[] = $basePath . $url . ' ' . (int) $variants[$name]['width'] . 'w';
            }
        }

        return $entries === [] ? null : ['srcset' => implode(', ', $entries), 'sizes' => $hasSidebar ? self::SIZES_WITH_SIDEBAR : self::SIZES_FULL];
    }
}
