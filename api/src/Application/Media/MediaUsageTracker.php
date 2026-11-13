<?php

declare(strict_types=1);

namespace MyCms\Application\Media;

use MyCms\Infrastructure\Persistence\MediaRepository;

/**
 * Aggiorna `media_usage` quando cambia un contenuto che può contenere immagini della media library:
 * articoli (intro e corpo), blocchi html, impostazioni (campi html e slide della home). Le immagini si
 * riconoscono dall'URL "media/YYYY/MM/<uuid>/..." negli attributi src.
 *
 * Da chiamare dentro la transazione della modifica.
 */
final readonly class MediaUsageTracker
{
    public const SETTINGS_ENTITY_ID = 0;

    public function __construct(private MediaRepository $media) {}

    /**
     * @param list<int> $extraMediaIds media usati per id (es. slide della home)
     */
    public function sync(string $entityType, int $entityId, string $html, array $extraMediaIds = []): void
    {
        $ids = [...$this->media->idsByStoragePath(self::storagePaths($html)), ...$extraMediaIds];
        $this->media->replaceUsages($entityType, $entityId, array_values(array_unique($ids)));
    }

    public function clear(string $entityType, int $entityId): void
    {
        $this->media->replaceUsages($entityType, $entityId, []);
    }

    /**
     * Cartelle dei media citati in un frammento HTML.
     *
     * @return list<string>
     */
    public static function storagePaths(string $html): array
    {
        preg_match_all('#media/(\d{4}/\d{2}/[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12})/#', $html, $matches);

        return array_values(array_unique($matches[1]));
    }
}
