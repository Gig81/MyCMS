<?php

declare(strict_types=1);

namespace MyCms\Seo;

/**
 * Costruisce l'HTML della shell a partire dall'index.html della build di Vite (§4, §9.3):
 * asset assoluti sotto il prefisso, <base>, title e meta (description, robots, canonical, Open Graph,
 * Twitter Card), contenuto in <noscript> e stato iniziale in <script id="__INITIAL__">.
 */
final class ShellDocument
{
    /**
     * @param array{title: string, description: string, canonical: ?string, robots: string, image: ?string, type: string, siteName: string} $meta
     *        canonical e image sono URL assoluti
     * @param array<string, mixed> $initial stato iniziale della SPA
     */
    public static function render(string $template, string $basePath, array $meta, string $noscript, array $initial): string
    {
        $base = self::e($basePath);
        $html = str_replace(['"./assets/', "'./assets/"], ['"' . $base . '/assets/', "'" . $base . '/assets/'], $template);

        $head = '<base href="' . $base . '/">';
        $tags = '<meta name="mycms-base" content="' . $base . '">'
            . '<meta name="description" content="' . self::e($meta['description']) . '">'
            . '<meta name="robots" content="' . self::e($meta['robots'] === 'noindex' ? 'noindex, nofollow' : 'index, follow') . '">'
            . '<meta property="og:site_name" content="' . self::e($meta['siteName']) . '">'
            . '<meta property="og:locale" content="it_IT">'
            . '<meta property="og:type" content="' . self::e($meta['type']) . '">'
            . '<meta property="og:title" content="' . self::e($meta['title']) . '">'
            . '<meta property="og:description" content="' . self::e($meta['description']) . '">'
            . '<meta name="twitter:card" content="' . ($meta['image'] !== null ? 'summary_large_image' : 'summary') . '">';
        if ($meta['canonical'] !== null) {
            $tags .= '<link rel="canonical" href="' . self::e($meta['canonical']) . '">'
                . '<meta property="og:url" content="' . self::e($meta['canonical']) . '">';
        }
        if ($meta['image'] !== null) {
            $tags .= '<meta property="og:image" content="' . self::e($meta['image']) . '">';
        }

        $html = (string) preg_replace_callback('/<head(\s[^>]*)?>/i', static fn(array $m): string => $m[0] . $head, $html, 1);
        $html = (string) preg_replace_callback('#<title>.*?</title>#is', static fn(): string => '<title>' . self::e($meta['title']) . '</title>', $html, 1);
        $html = str_replace('</head>', $tags . '</head>', $html);

        $state = json_encode($initial, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $body = '<noscript>' . $noscript . '</noscript><script id="__INITIAL__" type="application/json">' . $state . '</script>';

        return (string) preg_replace_callback('#<div id="root"></div>#', static fn(): string => '<div id="root"></div>' . $body, $html, 1);
    }

    public static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
