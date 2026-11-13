<?php

declare(strict_types=1);

namespace MyCms\Domain\Content;

/**
 * Normalizzazione dei path richiesti (già senza il prefisso di installazione) per redirect,
 * registro dei 404 e forma canonica (§8): decodificati, con slash iniziale, senza slash doppi
 * né finale, in minuscolo.
 */
final class RequestPath
{
    public static function normalize(string $path): string
    {
        $path = rawurldecode($path);
        $path = (string) preg_replace('#/{2,}#', '/', '/' . ltrim($path, '/'));
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return mb_strtolower($path);
    }

    /** "/moto/viaggi" → "moto/viaggi" (forma dei path salvati in categorie e menu). */
    public static function toContentPath(string $normalized): string
    {
        return trim($normalized, '/');
    }

    /**
     * Sorgente di un redirect: path normalizzato più l'eventuale query string con i parametri
     * ordinati per nome (P14), es. "/index.php?id=5&option=com_content".
     */
    public static function normalizeSource(string $source): string
    {
        $parts = explode('?', trim($source), 2);
        $path = self::normalize($parts[0]);
        $query = self::parseQuery($parts[1] ?? '');
        if ($query === []) {
            return $path;
        }
        ksort($query);

        return $path . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Parametri di una query string, con nomi in minuscolo. Solo valori scalari (gli array sono ignorati).
     *
     * @return array<string, string>
     */
    public static function parseQuery(string $query): array
    {
        $result = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $name = mb_strtolower(urldecode($name));
            if ($name === '' || str_contains($name, '[')) {
                continue;
            }
            $result[$name] = urldecode($value);
        }

        return $result;
    }
}
