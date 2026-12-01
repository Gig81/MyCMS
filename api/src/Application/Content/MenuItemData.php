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
        /** Colonna destra (P21) grezza, validata da ContentSidebar. */
        public mixed $sidebar = null,
        /** False se il campo `sidebar` manca dalla richiesta: si conserva quella salvata. */
        public bool $hasSidebar = false,
    ) {}
}
