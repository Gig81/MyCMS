<?php

declare(strict_types=1);

namespace MyCms\Domain\Content;

final readonly class MenuItem
{
    public function __construct(
        public int $id,
        public ?int $parentId,
        public string $title,
        public string $slug,
        /** Path della voce ("" per la home, null per i link esterni). */
        public ?string $path,
        public MenuItemType $type,
        public ?int $targetId,
        public ?string $url,
        public bool $isPublished,
        public Access $access,
        public int $ordering,
        public bool $showInNav,
        /**
         * Colonna destra personalizzata (P21), JSON decodificato; null = default.
         *
         * @var array<mixed>|null
         */
        public ?array $sidebar = null,
    ) {}
}
