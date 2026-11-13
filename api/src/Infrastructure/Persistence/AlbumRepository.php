<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use DateTimeImmutable;
use MyCms\Domain\Content\Access;
use MyCms\Domain\Media\Album;
use MyCms\Domain\Media\AlbumPhoto;
use MyCms\Infrastructure\Database\Database;

/**
 * Tabelle `albums` e `album_photos` (P8, P9, A10).
 */
final readonly class AlbumRepository
{
    private const COLUMNS = 'al.id, al.title, al.slug, al.description_html, al.event_date, al.cover_media_id, al.access, al.is_published, al.ordering, al.created_at, al.updated_at';
    private const PHOTO_COUNT = '(SELECT COUNT(*) FROM album_photos p WHERE p.album_id = al.id) AS photo_count';
    private const ORDER = 'ORDER BY al.ordering, al.event_date IS NULL, al.event_date DESC, al.id DESC';

    public function __construct(private Database $db) {}

    public function find(int $id): ?Album
    {
        $row = $this->db->fetch('SELECT ' . self::COLUMNS . ', ' . self::PHOTO_COUNT . ' FROM albums al WHERE al.id = ?', [$id]);

        return $row === null ? null : self::hydrate($row);
    }

    public function findBySlug(string $slug): ?Album
    {
        $row = $this->db->fetch('SELECT ' . self::COLUMNS . ', ' . self::PHOTO_COUNT . ' FROM albums al WHERE al.slug = ?', [$slug]);

        return $row === null ? null : self::hydrate($row);
    }

    public function slugExists(string $slug, ?int $exceptId = null): bool
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM albums WHERE slug = ? AND id <> ?', [$slug, $exceptId ?? 0]) > 0;
    }

    /**
     * Tutti gli album (admin) nell'ordine dell'indice, con il numero di foto.
     *
     * @return list<Album>
     */
    public function all(): array
    {
        return array_map(self::hydrate(...), $this->db->fetchAll('SELECT ' . self::COLUMNS . ', ' . self::PHOTO_COUNT . ' FROM albums al ' . self::ORDER));
    }

    /**
     * Album pubblicati per l'indice del sito (P8).
     *
     * @return list<Album>
     */
    public function published(bool $publicOnly): array
    {
        $where = 'al.is_published = 1' . ($publicOnly ? " AND al.access = 'public'" : '');

        return array_map(self::hydrate(...), $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ', ' . self::PHOTO_COUNT . " FROM albums al WHERE {$where} " . self::ORDER,
        ));
    }

    /**
     * Foto di un album in ordine, con il media.
     *
     * @return list<AlbumPhoto>
     */
    public function photos(int $albumId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT p.id AS photo_id, p.album_id, p.caption, p.ordering AS photo_ordering,
                m.id, m.storage_path, m.original_name, m.mime, m.width, m.height, m.bytes, m.variants, m.alt, m.uploaded_by, m.created_at, m.updated_at
             FROM album_photos p JOIN media m ON m.id = p.media_id
             WHERE p.album_id = ? ORDER BY p.ordering, p.id',
            [$albumId],
        );

        return array_map(static fn(array $row): AlbumPhoto => new AlbumPhoto(
            id: Row::int($row, 'photo_id'),
            albumId: Row::int($row, 'album_id'),
            caption: Row::string($row, 'caption'),
            ordering: Row::int($row, 'photo_ordering'),
            media: MediaRepository::hydrate($row),
        ), $rows);
    }

    public function nextOrdering(): int
    {
        return (int) $this->db->fetchValue('SELECT COALESCE(MAX(ordering), -1) + 1 FROM albums');
    }

    /**
     * @param array<string, mixed> $values
     */
    public function insert(array $values, DateTimeImmutable $now): int
    {
        return $this->db->insert('albums', $values + ['created_at' => Dates::toDb($now), 'updated_at' => Dates::toDb($now)]);
    }

    /**
     * @param array<string, mixed> $values
     */
    public function update(int $id, array $values, DateTimeImmutable $now): void
    {
        $this->db->update('albums', $id, $values + ['updated_at' => Dates::toDb($now)]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM albums WHERE id = ?', [$id]);
    }

    /** Aggiunge una foto in fondo all'album (se non c'è già); la prima foto diventa la copertina. */
    public function appendPhoto(int $albumId, int $mediaId, DateTimeImmutable $now): void
    {
        // Due upload in parallelo nello stesso album (M2) andrebbero in deadlock sul calcolo di
        // MAX(ordering): il lock sulla riga dell'album li mette in fila (va chiamata in transazione).
        $this->db->fetchValue('SELECT id FROM albums WHERE id = ? FOR UPDATE', [$albumId]);
        $this->db->execute(
            'INSERT IGNORE INTO album_photos (album_id, media_id, caption, ordering, created_at, updated_at)
             SELECT :a1, :m1, \'\', COALESCE(MAX(ordering), -1) + 1, :t1, :t2 FROM album_photos WHERE album_id = :a2',
            ['a1' => $albumId, 'm1' => $mediaId, 't1' => Dates::toDb($now), 't2' => Dates::toDb($now), 'a2' => $albumId],
        );
        $this->db->execute('UPDATE albums SET cover_media_id = ? WHERE id = ? AND cover_media_id IS NULL', [$mediaId, $albumId]);
    }

    /**
     * Sostituisce le foto dell'album con quelle indicate, nell'ordine dato.
     *
     * @param list<array{media_id: int, caption: string}> $photos
     */
    public function replacePhotos(int $albumId, array $photos, DateTimeImmutable $now): void
    {
        $this->db->execute('DELETE FROM album_photos WHERE album_id = ?', [$albumId]);
        foreach ($photos as $ordering => $photo) {
            $this->db->insert('album_photos', [
                'album_id' => $albumId,
                'media_id' => $photo['media_id'],
                'caption' => $photo['caption'],
                'ordering' => $ordering,
                'created_at' => Dates::toDb($now),
                'updated_at' => Dates::toDb($now),
            ]);
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function hydrate(array $row): Album
    {
        return new Album(
            id: Row::int($row, 'id'),
            title: Row::string($row, 'title'),
            slug: Row::string($row, 'slug'),
            descriptionHtml: Row::string($row, 'description_html'),
            eventDate: Row::nullableString($row, 'event_date'),
            coverMediaId: Row::nullableInt($row, 'cover_media_id'),
            access: Access::from(Row::string($row, 'access')),
            isPublished: Row::bool($row, 'is_published'),
            ordering: Row::int($row, 'ordering'),
            createdAt: Row::date($row, 'created_at'),
            updatedAt: Row::date($row, 'updated_at'),
            photoCount: Row::nullableInt($row, 'photo_count'),
        );
    }
}
