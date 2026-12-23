<?php

declare(strict_types=1);

namespace MyCms\Seo;

/**
 * Pagine dell'applicazione che i motori di ricerca non devono indicizzare (§9.3): la shell le marca
 * noindex e robots.txt le esclude.
 */
final class NoIndex
{
    public const PAGES = ['/admin', '/setup', '/accedi', '/cerca'];
}
