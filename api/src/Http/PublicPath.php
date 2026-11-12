<?php

declare(strict_types=1);

namespace MyCms\Http;

/**
 * Cartella pubblica (docroot) da cui viene servito index.php: contiene index.html e assets/.
 */
final readonly class PublicPath
{
    public function __construct(public string $path) {}
}
