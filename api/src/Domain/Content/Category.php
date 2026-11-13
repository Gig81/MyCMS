<?php

declare(strict_types=1);

namespace MyCms\Domain\Content;

use DateTimeImmutable;

final readonly class Category
{
    public function __construct(
        public int $id,
        public ?int $parentId,
        public string $title,
        public string $slug,
        /** Path materializzato, es. "moto/viaggi" (§8: /categoria/<path>). */
        public string $path,
        public string $descriptionHtml,
        public Access $access,
        public bool $isPublished,
        public int $ordering,
        public string $metaDescription,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}
}
