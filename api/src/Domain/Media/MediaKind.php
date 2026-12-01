<?php

declare(strict_types=1);

namespace MyCms\Domain\Media;

/** Tipo di un elemento della media library, ricavato dal MIME salvato (M7). */
enum MediaKind: string
{
    case Image = 'image';
    case Audio = 'audio';
    case Video = 'video';

    public static function fromMime(string $mime): self
    {
        return match (true) {
            str_starts_with($mime, 'audio/') => self::Audio,
            str_starts_with($mime, 'video/') => self::Video,
            default => self::Image,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Image => 'immagine',
            self::Audio => 'file audio',
            self::Video => 'video',
        };
    }
}
