<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use MyCms\Infrastructure\Database\Database;

/**
 * Lettura minima degli album per il resolver (F2). La gestione completa, con foto e copertine,
 * arriva con la media library (F3).
 *
 * @phpstan-type AlbumRow array{id: int, title: string, slug: string, description_html: string, event_date: ?string, access: string, is_published: bool}
 */
final readonly class AlbumRepository
{
    private const COLUMNS = 'id, title, slug, description_html, event_date, access, is_published';

    public function __construct(private Database $db) {}

    /**
     * @return AlbumRow|null
     */
    public function find(int $id): ?array
    {
        $row = $this->db->fetch('SELECT ' . self::COLUMNS . ' FROM albums WHERE id = ?', [$id]);

        return $row === null ? null : self::map($row);
    }

    /**
     * @return AlbumRow|null
     */
    public function findBySlug(string $slug): ?array
    {
        $row = $this->db->fetch('SELECT ' . self::COLUMNS . ' FROM albums WHERE slug = ?', [$slug]);

        return $row === null ? null : self::map($row);
    }

    /**
     * Album pubblicati, nell'ordine dell'indice (P8).
     *
     * @return list<AlbumRow>
     */
    public function published(bool $publicOnly): array
    {
        $where = 'is_published = 1' . ($publicOnly ? " AND access = 'public'" : '');

        return array_map(self::map(...), $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . " FROM albums WHERE {$where} ORDER BY ordering, event_date DESC, id DESC",
        ));
    }

    /**
     * @param array<string, mixed> $row
     * @return AlbumRow
     */
    private static function map(array $row): array
    {
        return [
            'id' => Row::int($row, 'id'),
            'title' => Row::string($row, 'title'),
            'slug' => Row::string($row, 'slug'),
            'description_html' => Row::string($row, 'description_html'),
            'event_date' => Row::nullableString($row, 'event_date'),
            'access' => Row::string($row, 'access'),
            'is_published' => Row::bool($row, 'is_published'),
        ];
    }
}
