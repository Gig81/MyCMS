<?php

declare(strict_types=1);

namespace MyCms\Domain\Content;

use DateTimeImmutable;

final readonly class Redirect
{
    public function __construct(
        public int $id,
        /** Path di origine con slash iniziale, eventualmente con query string (P14). */
        public string $sourcePath,
        /** Path interno con slash iniziale o URL assoluto; vuoto per il 410. */
        public string $targetPath,
        public int $statusCode,
        public int $hits,
        public ?DateTimeImmutable $lastHitAt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}
}
