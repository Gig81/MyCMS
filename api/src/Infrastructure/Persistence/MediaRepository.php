<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use DateTimeImmutable;
use MyCms\Domain\Media\Media;
use MyCms\Domain\Media\MediaKind;
use MyCms\Infrastructure\Database\Database;

/**
 * Tabelle `media` e `media_usage`.
 *
 * Gli utilizzi di un media sono di due tipi: righe di `media_usage` (immagini nei campi HTML di
 * articoli, blocchi e impostazioni, slide della home) e riferimenti diretti degli album (foto e copertina).
 */
final readonly class MediaRepository
{
    private const COLUMNS = 'm.id, m.storage_path, m.original_name, m.mime, m.width, m.height, m.bytes, m.variants, m.alt, m.uploaded_by, m.created_at, m.updated_at';
    private const USAGE_COUNT = '((SELECT COUNT(*) FROM media_usage u WHERE u.media_id = m.id)
        + (SELECT COUNT(*) FROM album_photos p WHERE p.media_id = m.id)
        + (SELECT COUNT(*) FROM albums a WHERE a.cover_media_id = m.id)) AS usage_count';

    public function __construct(private Database $db) {}

    public function find(int $id): ?Media
    {
        $row = $this->db->fetch('SELECT ' . self::COLUMNS . ' FROM media m WHERE m.id = ?', [$id]);

        return $row === null ? null : self::hydrate($row);
    }

    /**
     * @param list<int> $ids
     * @return array<int, Media> id => media
     */
    public function findMany(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $result = [];
        foreach ($this->db->fetchAll('SELECT ' . self::COLUMNS . ' FROM media m WHERE m.id IN (' . Row::placeholders($ids) . ')', $ids) as $row) {
            $media = self::hydrate($row);
            $result[$media->id] = $media;
        }

        return $result;
    }

    /**
     * Tutte le immagini della libreria, dalla più vecchia.
     *
     * @return list<Media>
     */
    public function images(): array
    {
        return array_map(
            self::hydrate(...),
            $this->db->fetchAll('SELECT ' . self::COLUMNS . " FROM media m WHERE m.mime LIKE 'image/%' ORDER BY m.id"),
        );
    }

    /**
     * @param array<string, array{width: int, height: int, files: array<string, string>}> $variants
     */
    public function updateVariants(int $id, array $variants, DateTimeImmutable $now): void
    {
        $this->db->update('media', $id, ['variants' => json_encode($variants, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), 'updated_at' => Dates::toDb($now)]);
    }

    /**
     * Id dei media con le cartelle indicate (per riconoscere le immagini nei contenuti HTML).
     *
     * @param list<string> $storagePaths
     * @return list<int>
     */
    public function idsByStoragePath(array $storagePaths): array
    {
        if ($storagePaths === []) {
            return [];
        }

        return array_map(
            static fn(array $row): int => Row::int($row, 'id'),
            $this->db->fetchAll('SELECT id FROM media WHERE storage_path IN (' . Row::placeholders($storagePaths) . ')', $storagePaths),
        );
    }

    /**
     * Elenco della media library (A9), dal più recente, con il numero di utilizzi.
     *
     * @return array{0: list<Media>, 1: int}
     */
    public function search(string $query, bool $unusedOnly, int $page, int $perPage, ?MediaKind $kind = null): array
    {
        $where = [];
        $params = [];
        if ($kind !== null) {
            $where[] = 'm.mime LIKE :kind';
            $params['kind'] = $kind->value . '/%';
        }
        if ($query !== '') {
            $where[] = '(m.original_name LIKE :q1 OR m.alt LIKE :q2)';
            $like = '%' . addcslashes($query, '%_\\') . '%';
            $params += ['q1' => $like, 'q2' => $like];
        }
        if ($unusedOnly) {
            $where[] = 'NOT EXISTS (SELECT 1 FROM media_usage u WHERE u.media_id = m.id)
                AND NOT EXISTS (SELECT 1 FROM album_photos p WHERE p.media_id = m.id)
                AND NOT EXISTS (SELECT 1 FROM albums a WHERE a.cover_media_id = m.id)';
        }
        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $total = (int) $this->db->fetchValue("SELECT COUNT(*) FROM media m {$whereSql}", $params);
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ', ' . self::USAGE_COUNT . " FROM media m {$whereSql} ORDER BY m.created_at DESC, m.id DESC LIMIT :limit OFFSET :offset",
            $params + ['limit' => $perPage, 'offset' => ($page - 1) * $perPage],
        );

        return [array_map(self::hydrate(...), $rows), $total];
    }

    /**
     * @param array<string, mixed> $values
     */
    public function insert(array $values, DateTimeImmutable $now): int
    {
        return $this->db->insert('media', $values + ['created_at' => Dates::toDb($now), 'updated_at' => Dates::toDb($now)]);
    }

    public function updateAlt(int $id, string $alt, DateTimeImmutable $now): void
    {
        $this->db->update('media', $id, ['alt' => $alt, 'updated_at' => Dates::toDb($now)]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM media WHERE id = ?', [$id]);
    }

    /**
     * Utilizzi di un media, con il titolo dell'entità quando esiste (dettaglio della media library).
     *
     * @return list<array{entity_type: string, entity_id: int, title: string}>
     */
    public function usages(int $mediaId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT u.entity_type, u.entity_id, COALESCE(a.title, b.title, mi.title, '') AS title
             FROM media_usage u
             LEFT JOIN articles a ON u.entity_type = 'article' AND a.id = u.entity_id
             LEFT JOIN blocks b ON u.entity_type = 'block' AND b.id = u.entity_id
             LEFT JOIN menu_items mi ON u.entity_type = 'menu_item' AND mi.id = u.entity_id
             WHERE u.media_id = :m1
             UNION ALL
             SELECT 'album', al.id, al.title FROM album_photos p JOIN albums al ON al.id = p.album_id WHERE p.media_id = :m2
             UNION ALL
             SELECT 'album_cover', al.id, al.title FROM albums al WHERE al.cover_media_id = :m3
             ORDER BY 1, 2",
            ['m1' => $mediaId, 'm2' => $mediaId, 'm3' => $mediaId],
        );

        return array_map(static fn(array $row): array => [
            'entity_type' => Row::string($row, 'entity_type'),
            'entity_id' => Row::int($row, 'entity_id'),
            'title' => Row::string($row, 'title'),
        ], $rows);
    }

    public function isUsed(int $mediaId): bool
    {
        return $this->usages($mediaId) !== [];
    }

    /**
     * Sostituisce gli utilizzi di un'entità (es. le immagini nel testo di un articolo).
     *
     * @param list<int> $mediaIds
     */
    public function replaceUsages(string $entityType, int $entityId, array $mediaIds): void
    {
        $this->db->execute('DELETE FROM media_usage WHERE entity_type = ? AND entity_id = ?', [$entityType, $entityId]);
        foreach (array_unique($mediaIds) as $mediaId) {
            $this->db->execute('INSERT INTO media_usage (media_id, entity_type, entity_id) VALUES (?, ?, ?)', [$mediaId, $entityType, $entityId]);
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function hydrate(array $row): Media
    {
        $decoded = json_decode(Row::string($row, 'variants') ?: '{}', true);
        $variants = [];
        foreach (\is_array($decoded) ? $decoded : [] as $name => $variant) {
            if (!\is_array($variant) || !\is_array($variant['files'] ?? null)) {
                continue;
            }
            $files = [];
            foreach ($variant['files'] as $ext => $file) {
                $files[(string) $ext] = (string) $file;
            }
            $variants[(string) $name] = ['width' => (int) ($variant['width'] ?? 0), 'height' => (int) ($variant['height'] ?? 0), 'files' => $files];
        }
        // MySQL riordina le chiavi delle colonne JSON: si torna all'ordine dalla più piccola.
        $order = ['original' => 0, 'thumb' => 1, 'medium' => 2, 'large' => 3];
        uksort($variants, static fn(string $a, string $b): int => ($order[$a] ?? 9) <=> ($order[$b] ?? 9));

        return new Media(
            id: Row::int($row, 'id'),
            storagePath: Row::string($row, 'storage_path'),
            originalName: Row::string($row, 'original_name'),
            mime: Row::string($row, 'mime'),
            width: Row::int($row, 'width'),
            height: Row::int($row, 'height'),
            bytes: Row::int($row, 'bytes'),
            variants: $variants,
            alt: Row::string($row, 'alt'),
            uploadedBy: Row::nullableInt($row, 'uploaded_by'),
            createdAt: Row::date($row, 'created_at'),
            updatedAt: Row::date($row, 'updated_at'),
            usageCount: Row::nullableInt($row, 'usage_count'),
        );
    }
}
