<?php

declare(strict_types=1);

namespace MyCms\Domain\Media;

use DateTimeImmutable;
use MyCms\Domain\Content\Access;

final readonly class Album
{
    public function __construct(
        public int $id,
        public string $title,
        public string $slug,
        public string $descriptionHtml,
        /** Data dell'evento, "YYYY-MM-DD". */
        public ?string $eventDate,
        public ?int $coverMediaId,
        public Access $access,
        public bool $isPublished,
        public int $ordering,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        /** Numero di foto (solo negli elenchi). */
        public ?int $photoCount = null,
    ) {}
}
