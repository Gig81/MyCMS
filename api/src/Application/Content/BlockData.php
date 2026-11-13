<?php

declare(strict_types=1);

namespace MyCms\Application\Content;

use MyCms\Domain\Content\BlockPosition;
use MyCms\Domain\Content\BlockType;

final readonly class BlockData
{
    /**
     * @param array<string, mixed> $config configurazione grezza, validata da BlockService secondo il tipo
     */
    public function __construct(
        public string $title,
        public bool $showTitle,
        public BlockType $type,
        public BlockPosition $position,
        public array $config,
        public string $contentHtml,
        public bool $isPublished,
        /** Null = in fondo alla posizione. */
        public ?int $ordering,
    ) {}
}
