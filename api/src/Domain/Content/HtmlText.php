<?php

declare(strict_types=1);

namespace MyCms\Domain\Content;

/**
 * Testo semplice di un frammento HTML (descrizioni per la shell, estratti della ricerca).
 */
final class HtmlText
{
    public static function plain(string $html): string
    {
        // Lo spazio prima di "<" evita che due blocchi adiacenti fondano le parole.
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }
}
