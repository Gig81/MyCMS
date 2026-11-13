<?php

declare(strict_types=1);

namespace MyCms\Application\Content;

use MyCms\Domain\Content\Access;

final readonly class CategoryData
{
    public function __construct(
        public string $title,
        /** Vuoto = generato dal titolo. */
        public string $slug,
        public ?int $parentId,
        public string $descriptionHtml,
        public Access $access,
        public bool $isPublished,
        public string $metaDescription,
    ) {}
}
