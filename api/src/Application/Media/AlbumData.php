<?php

declare(strict_types=1);

namespace MyCms\Application\Media;

use MyCms\Domain\Content\Access;

final readonly class AlbumData
{
    public function __construct(
        public string $title,
        /** Vuoto = generato dal titolo. */
        public string $slug,
        public string $descriptionHtml,
        public ?string $eventDate,
        public Access $access,
        public bool $isPublished,
        /** Null = in fondo all'indice (creazione) o invariato (modifica). */
        public ?int $ordering,
    ) {}
}
