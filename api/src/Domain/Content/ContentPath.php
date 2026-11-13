<?php

declare(strict_types=1);

namespace MyCms\Domain\Content;

/**
 * Path dei contenuti, relativi alla cartella di installazione e salvati senza slash iniziale né
 * finale (es. "moto/viaggi"; la home è ""). Le forme canoniche sono in minuscolo (§8).
 */
final class ContentPath
{
    public const MAX_LENGTH = 512;

    /**
     * Primi segmenti riservati alle forme fisse di §8 e ai file dell'applicazione: un path di menu o
     * di categoria non può iniziare con uno di questi.
     */
    public const RESERVED = [
        'api', 'admin', 'assets', 'media', 'setup', 'articolo', 'categoria', 'tag', 'album',
        'cerca', 'accedi', 'contatti', 'index.php', 'index.html', 'sitemap.xml', 'robots.txt', 'favicon.ico',
    ];

    public static function join(string $parent, string $slug): string
    {
        if ($parent === '' || $slug === '') {
            return $parent . $slug;
        }

        return $parent . '/' . $slug;
    }

    public static function isReserved(string $path): bool
    {
        $first = explode('/', $path, 2)[0];

        return \in_array($first, self::RESERVED, true);
    }

    /**
     * Prefissi di un path, dal più lungo al più corto: "a/b/c" → ["a/b/c", "a/b", "a"].
     *
     * @return list<string>
     */
    public static function prefixes(string $path): array
    {
        if ($path === '') {
            return [];
        }
        $segments = explode('/', $path);
        $prefixes = [];
        for ($i = \count($segments); $i > 0; --$i) {
            $prefixes[] = implode('/', \array_slice($segments, 0, $i));
        }

        return $prefixes;
    }

    /** Parte di $path dopo $prefix ("a/b/c", "a" → "b/c"), oppure null se $prefix non è un prefisso. */
    public static function relative(string $path, string $prefix): ?string
    {
        if ($prefix === '') {
            return $path;
        }
        if ($path === $prefix) {
            return '';
        }

        return str_starts_with($path, $prefix . '/') ? substr($path, \strlen($prefix) + 1) : null;
    }
}
