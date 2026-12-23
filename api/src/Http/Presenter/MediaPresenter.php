<?php

declare(strict_types=1);

namespace MyCms\Http\Presenter;

use MyCms\Application\Media\MediaImages;
use MyCms\Application\Site\ContentIndex;
use MyCms\Domain\Media\Album;
use MyCms\Domain\Media\AlbumPhoto;
use MyCms\Domain\Media\Media;
use MyCms\Domain\Media\MediaKind;
use MyCms\Infrastructure\Media\MediaStorage;
use MyCms\Infrastructure\Persistence\Dates;

/**
 * Rappresentazione JSON di media e album. Gli URL dei file sono relativi alla cartella di
 * installazione ("/media/2026/11/<uuid>/thumb.webp"), come gli altri URL delle API.
 */
final readonly class MediaPresenter
{
    public function __construct(
        private ContentIndex $index,
        private MediaImages $images,
    ) {}

    /**
     * Immagine per il sito: alt, dimensioni e varianti con gli URL (per srcset e <picture>).
     *
     * @return array{id: int, alt: string, width: int, height: int, variants: array<string, array{width: int, height: int, urls: array<string, string>}>}
     */
    public static function image(Media $media): array
    {
        $variants = [];
        foreach ($media->variants as $name => $variant) {
            $urls = [];
            foreach ($variant['files'] as $ext => $file) {
                $urls[$ext] = MediaStorage::URL_PREFIX . $media->storagePath . '/' . $file;
            }
            $variants[$name] = ['width' => $variant['width'], 'height' => $variant['height'], 'urls' => $urls];
        }

        return ['id' => $media->id, 'alt' => $media->alt, 'width' => $media->width, 'height' => $media->height, 'variants' => $variants];
    }

    /**
     * Elemento della media library (A9).
     *
     * @return array<string, mixed>
     */
    public static function media(Media $media): array
    {
        $kind = MediaKind::fromMime($media->mime);

        return self::image($media) + [
            'kind' => $kind->value,
            'original_name' => $media->originalName,
            'mime' => $media->mime,
            'bytes' => $media->bytes,
            'url' => self::originalUrl($media),
            'html_src' => ltrim(MediaStorage::URL_PREFIX, '/') . $media->storagePath . '/'
                . ($kind === MediaKind::Image ? self::bestFile($media, 'medium') : self::originalFile($media)),
            'usage_count' => $media->usageCount,
            'uploaded_by' => $media->uploadedBy,
            'created_at' => Dates::toApi($media->createdAt),
            'updated_at' => Dates::toApi($media->updatedAt),
        ];
    }

    /**
     * Album per l'indice e le voci di elenco, con la copertina.
     *
     * @param array<int, Media> $covers id => media
     * @return array<string, mixed>
     */
    public function albumSummary(Album $album, array $covers): array
    {
        $cover = $album->coverMediaId === null ? null : ($covers[$album->coverMediaId] ?? null);

        return [
            'id' => $album->id,
            'title' => $album->title,
            'slug' => $album->slug,
            'url' => $this->index->albumUrl($album->id, $album->slug),
            'event_date' => $album->eventDate,
            'access' => $album->access->value,
            'photo_count' => $album->photoCount ?? 0,
            'cover' => $cover === null ? null : self::image($cover),
        ];
    }

    /**
     * Album completo per il sito (P9).
     *
     * @param list<AlbumPhoto> $photos
     * @return array<string, mixed>
     */
    public function album(Album $album, array $photos): array
    {
        $covers = [];
        foreach ($photos as $photo) {
            $covers[$photo->media->id] = $photo->media;
        }

        return $this->albumSummary($album, $covers) + [
            'description_html' => $this->images->enrich($album->descriptionHtml),
            'photos' => array_map(self::photo(...), $photos),
        ];
    }

    /**
     * @param array<int, Media> $covers
     * @param list<AlbumPhoto>  $photos
     * @return array<string, mixed>
     */
    public function adminAlbum(Album $album, array $covers, ?array $photos = null): array
    {
        $data = $this->albumSummary($album, $covers) + [
            'description_html' => $album->descriptionHtml,
            'cover_media_id' => $album->coverMediaId,
            'is_published' => $album->isPublished,
            'ordering' => $album->ordering,
            'created_at' => Dates::toApi($album->createdAt),
            'updated_at' => Dates::toApi($album->updatedAt),
        ];
        if ($photos !== null) {
            $data['photos'] = array_map(static fn(AlbumPhoto $p): array => self::photo($p) + ['media' => self::media($p->media)], $photos);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function photo(AlbumPhoto $photo): array
    {
        return ['id' => $photo->id, 'media_id' => $photo->media->id, 'caption' => $photo->caption] + ['image' => self::image($photo->media)];
    }

    /** URL del file originale (per audio e video: il file caricato), relativo alla cartella di installazione. */
    public static function originalUrl(Media $media): string
    {
        return MediaStorage::URL_PREFIX . $media->storagePath . '/' . self::originalFile($media);
    }

    private static function originalFile(Media $media): string
    {
        return array_values($media->variants['original']['files'] ?? [])[0] ?? '';
    }

    /** File della variante (o della più vicina disponibile) nel formato originale, per l'editor HTML. */
    private static function bestFile(Media $media, string $preferred): string
    {
        foreach ([$preferred, 'original', 'thumb'] as $name) {
            $files = $media->variants[$name]['files'] ?? [];
            foreach ($files as $ext => $file) {
                if ($ext !== 'webp' || $media->mime === 'image/webp') {
                    return $file;
                }
            }
        }

        return '';
    }
}
