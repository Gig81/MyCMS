<?php

declare(strict_types=1);

namespace MyCms\Application\Site;

use MyCms\Domain\Content\Access;
use MyCms\Domain\Media\Album;
use MyCms\Domain\Media\AlbumPhoto;
use MyCms\Domain\Media\Media;
use MyCms\Infrastructure\Persistence\AlbumRepository;
use MyCms\Infrastructure\Persistence\MediaRepository;

/**
 * Album per il sito (P8, P9): solo pubblicati; quelli riservati solo agli utenti autenticati.
 */
final readonly class PublicAlbums
{
    public function __construct(
        private AlbumRepository $albums,
        private MediaRepository $media,
    ) {}

    /**
     * Indice degli album con le copertine.
     *
     * @return array{0: list<Album>, 1: array<int, Media>}
     */
    public function index(bool $authenticated): array
    {
        $albums = $this->albums->published(!$authenticated);
        $covers = $this->media->findMany(array_values(array_filter(array_map(static fn(Album $a): ?int => $a->coverMediaId, $albums))));

        return [$albums, $covers];
    }

    /**
     * Album con le foto, oppure il motivo per cui non è visibile ("not-found", "login-required").
     *
     * @return array{0: ?Album, 1: list<AlbumPhoto>, 2: ?string}
     */
    public function find(?int $id, ?string $slug, bool $authenticated): array
    {
        $album = $id !== null ? $this->albums->find($id) : $this->albums->findBySlug((string) $slug);
        if ($album === null || !$album->isPublished) {
            return [null, [], 'not-found'];
        }
        if ($album->access === Access::Registered && !$authenticated) {
            return [null, [], 'login-required'];
        }

        return [$album, $this->albums->photos($album->id), null];
    }
}
