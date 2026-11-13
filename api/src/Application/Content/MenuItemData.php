<?php

declare(strict_types=1);

namespace MyCms\Application\Content;

use MyCms\Domain\Content\Access;
use MyCms\Domain\Content\MenuItemType;

final readonly class MenuItemData
{
    public function __construct(
        public string $title,
        /** Vuoto = generato dal titolo. Ignorato per home e link esterni. */
        public string $slug,
        public ?int $parentId,
        public MenuItemType $type,
        public ?int $targetId,
        public string $url,
        public bool $isPublished,
        public Access $access,
        public bool $showInNav,
    ) {}
}
