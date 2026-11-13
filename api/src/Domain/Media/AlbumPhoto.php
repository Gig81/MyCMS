<?php

declare(strict_types=1);

namespace MyCms\Domain\Media;

final readonly class AlbumPhoto
{
    public function __construct(
        public int $id,
        public int $albumId,
        public string $caption,
        public int $ordering,
        public Media $media,
    ) {}
}
