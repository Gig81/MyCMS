<?php

declare(strict_types=1);

namespace MyCms\Domain\Content;

final readonly class Tag
{
    public function __construct(
        public int $id,
        public string $title,
        public string $slug,
        /** Numero di articoli collegati (solo negli elenchi admin; altrimenti null). */
        public ?int $articleCount = null,
    ) {}
}
