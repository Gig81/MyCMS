<?php

declare(strict_types=1);

namespace MyCms\Domain\Media;

use DateTimeImmutable;

/**
 * Immagine della media library. `variants` descrive i file generati:
 * nome variante (original, thumb, medium, large) => { width, height, files: { estensione => file } }.
 *
 * @phpstan-type Variant array{width: int, height: int, files: array<string, string>}
 */
final readonly class Media
{
    /**
     * @param array<string, Variant> $variants
     */
    public function __construct(
        public int $id,
        /** Cartella relativa a media/, es. "2026/11/<uuid>". */
        public string $storagePath,
        public string $originalName,
        public string $mime,
        public int $width,
        public int $height,
        public int $bytes,
        public array $variants,
        public string $alt,
        public ?int $uploadedBy,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        /** Numero di utilizzi (solo negli elenchi admin). */
        public ?int $usageCount = null,
    ) {}
}
