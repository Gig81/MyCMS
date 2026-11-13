<?php

declare(strict_types=1);

namespace MyCms\Domain\Content;

/**
 * Slug degli URL: minuscole ASCII, cifre e trattini singoli (es. "caffe-e-moto-2026").
 */
final class Slug
{
    public const MAX_LENGTH = 190;
    public const PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** Genera uno slug da un titolo: translittera gli accenti ("Città" → "citta") e toglie il resto. */
    public static function generate(string $text, int $maxLength = self::MAX_LENGTH): string
    {
        $text = self::transliterate($text);
        $text = strtolower($text);
        $text = (string) preg_replace('/[^a-z0-9]+/', '-', $text);
        $text = trim($text, '-');
        if (\strlen($text) > $maxLength) {
            $text = rtrim(substr($text, 0, $maxLength), '-');
        }

        return $text;
    }

    public static function isValid(string $slug, int $maxLength = self::MAX_LENGTH): bool
    {
        return $slug !== '' && \strlen($slug) <= $maxLength && preg_match(self::PATTERN, $slug) === 1;
    }

    /** Aggiunge "-2", "-3"... finché $exists restituisce false. */
    public static function unique(string $slug, callable $exists, int $maxLength = self::MAX_LENGTH): string
    {
        $candidate = $slug;
        for ($n = 2; $exists($candidate); ++$n) {
            $suffix = '-' . $n;
            $candidate = rtrim(substr($slug, 0, $maxLength - \strlen($suffix)), '-') . $suffix;
        }

        return $candidate;
    }

    private static function transliterate(string $text): string
    {
        if (\function_exists('transliterator_transliterate')) {
            $result = transliterator_transliterate('Any-Latin; Latin-ASCII', $text);
            if (\is_string($result)) {
                return $result;
            }
        }
        $result = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);

        return \is_string($result) ? $result : $text;
    }
}
