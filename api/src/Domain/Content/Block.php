<?php

declare(strict_types=1);

namespace MyCms\Domain\Content;

use DateTimeImmutable;

final readonly class Block
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        public int $id,
        public string $title,
        public bool $showTitle,
        public BlockType $type,
        public BlockPosition $position,
        public array $config,
        public string $contentHtml,
        public bool $isPublished,
        public int $ordering,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}
}
