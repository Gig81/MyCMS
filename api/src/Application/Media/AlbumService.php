<?php

declare(strict_types=1);

namespace MyCms\Application\Media;

use MyCms\Application\Content\ContentChanges;
use MyCms\Application\Exception\ApiException;
use MyCms\Application\Exception\ValidationException;
use MyCms\Domain\Clock;
use MyCms\Domain\Content\MenuItemType;
use MyCms\Domain\Content\Slug;
use MyCms\Domain\Media\Album;
use MyCms\Domain\Media\MediaKind;
use MyCms\Infrastructure\Html\HtmlSanitizer;
use MyCms\Infrastructure\Persistence\AlbumRepository;
use MyCms\Infrastructure\Persistence\MediaRepository;
use MyCms\Infrastructure\Persistence\MenuItemRepository;

/**
 * Album fotografici (A10): CRUD, foto con ordine e didascalie, copertina. Eliminare un album non
 * elimina le immagini, che restano nella media library.
 */
final readonly class AlbumService
{
    public const MAX_PHOTOS = 1000;
    public const CAPTION_MAX = 500;

    public function __construct(
        private AlbumRepository $albums,
        private MediaRepository $media,
        private MenuItemRepository $menuItems,
        private HtmlSanitizer $sanitizer,
        private ContentChanges $changes,
        private Clock $clock,
    ) {}

    public function create(AlbumData $data, ?int $actorId): Album
    {
        $slug = $this->slug($data, null);
        $id = $this->changes->apply($actorId, 'create', 'album', fn(): int => $this->albums->insert($this->values($data, $slug) + [
            'ordering' => $data->ordering ?? $this->albums->nextOrdering(),
        ], $this->clock->now()));

        return $this->get($id);
    }

    public function update(int $id, AlbumData $data, ?int $actorId): Album
    {
        $album = $this->get($id);
        $values = $this->values($data, $this->slug($data, $album->id));
        if ($data->ordering !== null) {
            $values['ordering'] = $data->ordering;
        }
        $this->changes->apply($actorId, 'update', 'album', function () use ($album, $values): int {
            $this->albums->update($album->id, $values, $this->clock->now());

            return $album->id;
        });

        return $this->get($id);
    }

    public function delete(int $id, ?int $actorId): void
    {
        $album = $this->get($id);
        if ($this->menuItems->countTargeting([MenuItemType::Album], $album->id) > 0) {
            throw ApiException::conflict('in-use', 'L\'album è usato da una voce di menu.');
        }
        $this->changes->apply($actorId, 'delete', 'album', function () use ($album): int {
            $this->albums->delete($album->id);

            return $album->id;
        });
    }

    /**
     * Foto dell'album nell'ordine dato, con le didascalie, e copertina (A10). Le immagini non elencate
     * escono dall'album ma restano nella media library. La copertina deve essere una delle foto
     * (null = la prima).
     *
     * @param list<array{media_id: int, caption: string}> $photos
     */
    public function savePhotos(int $id, array $photos, ?int $coverMediaId, ?int $actorId): Album
    {
        $album = $this->get($id);
        if (\count($photos) > self::MAX_PHOTOS) {
            throw ValidationException::field('photos', 'Al massimo ' . self::MAX_PHOTOS . ' foto per album.');
        }
        $ids = array_column($photos, 'media_id');
        if (\count(array_unique($ids)) !== \count($ids)) {
            throw ValidationException::field('photos', 'La stessa immagine compare due volte.');
        }
        $found = $this->media->findMany($ids);
        if (\count($found) !== \count($ids)) {
            throw ValidationException::field('photos', 'Una o più immagini non esistono.');
        }
        foreach ($found as $item) {
            if (MediaKind::fromMime($item->mime) !== MediaKind::Image) {
                throw ValidationException::field('photos', 'Un album può contenere solo immagini.');
            }
        }
        if ($coverMediaId !== null && !\in_array($coverMediaId, $ids, true)) {
            throw ValidationException::field('cover_media_id', 'La copertina deve essere una delle foto dell\'album.');
        }
        $cover = $coverMediaId ?? ($ids[0] ?? null);

        $this->changes->apply($actorId, 'update_photos', 'album', function () use ($album, $photos, $cover): int {
            $now = $this->clock->now();
            $this->albums->replacePhotos($album->id, $photos, $now);
            $this->albums->update($album->id, ['cover_media_id' => $cover], $now);

            return $album->id;
        });

        return $this->get($id);
    }

    public function get(int $id): Album
    {
        return $this->albums->find($id) ?? throw ApiException::notFound('Album non trovato.');
    }

    /**
     * @return array<string, mixed>
     */
    private function values(AlbumData $data, string $slug): array
    {
        return [
            'title' => $data->title,
            'slug' => $slug,
            'description_html' => $this->sanitizer->purifyField('description_html', $data->descriptionHtml),
            'event_date' => $data->eventDate,
            'access' => $data->access->value,
            'is_published' => $data->isPublished,
        ];
    }

    private function slug(AlbumData $data, ?int $exceptId): string
    {
        if ($data->slug !== '') {
            if ($this->albums->slugExists($data->slug, $exceptId)) {
                throw ValidationException::field('slug', 'Esiste già un album con questo slug.');
            }

            return $data->slug;
        }
        $base = Slug::generate($data->title);

        return Slug::unique($base !== '' ? $base : 'album', fn(string $s): bool => $this->albums->slugExists($s, $exceptId));
    }
}
