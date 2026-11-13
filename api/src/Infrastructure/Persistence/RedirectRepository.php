<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use DateTimeImmutable;
use MyCms\Domain\Content\Redirect;
use MyCms\Infrastructure\Database\Database;

final readonly class RedirectRepository
{
    private const COLUMNS = 'id, source_path, target_path, status_code, hits, last_hit_at, created_at, updated_at';

    public function __construct(private Database $db) {}

    public function find(int $id): ?Redirect
    {
        $row = $this->db->fetch('SELECT ' . self::COLUMNS . ' FROM redirects WHERE id = ?', [$id]);

        return $row === null ? null : self::hydrate($row);
    }

    public function findBySource(string $source): ?Redirect
    {
        $row = $this->db->fetch('SELECT ' . self::COLUMNS . ' FROM redirects WHERE source_path = ?', [$source]);

        return $row === null ? null : self::hydrate($row);
    }

    /**
     * Regole che possono corrispondere a un path: quella esatta e quelle con query string sullo stesso path.
     *
     * @return list<Redirect>
     */
    public function candidates(string $path): array
    {
        return array_map(self::hydrate(...), $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM redirects WHERE source_path = ? OR source_path LIKE ?',
            [$path, addcslashes($path, '%_\\') . '?%'],
        ));
    }

    /**
     * @return array{0: list<Redirect>, 1: int}
     */
    public function search(string $query, int $page, int $perPage): array
    {
        $where = '';
        $params = [];
        if ($query !== '') {
            $where = 'WHERE source_path LIKE :q1 OR target_path LIKE :q2';
            $like = '%' . addcslashes(mb_strtolower($query), '%_\\') . '%';
            $params = ['q1' => $like, 'q2' => $like];
        }
        $total = (int) $this->db->fetchValue("SELECT COUNT(*) FROM redirects {$where}", $params);
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . " FROM redirects {$where} ORDER BY source_path, id LIMIT :limit OFFSET :offset",
            $params + ['limit' => $perPage, 'offset' => ($page - 1) * $perPage],
        );

        return [array_map(self::hydrate(...), $rows), $total];
    }

    public function insert(string $source, string $target, int $status, DateTimeImmutable $now): int
    {
        return $this->db->insert('redirects', [
            'source_path' => $source,
            'target_path' => $target,
            'status_code' => $status,
            'hits' => 0,
            'created_at' => Dates::toDb($now),
            'updated_at' => Dates::toDb($now),
        ]);
    }

    public function update(int $id, string $source, string $target, int $status, DateTimeImmutable $now): void
    {
        $this->db->update('redirects', $id, [
            'source_path' => $source,
            'target_path' => $target,
            'status_code' => $status,
            'updated_at' => Dates::toDb($now),
        ]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM redirects WHERE id = ?', [$id]);
    }

    public function hit(int $id, DateTimeImmutable $now): void
    {
        $this->db->execute('UPDATE redirects SET hits = hits + 1, last_hit_at = ? WHERE id = ?', [Dates::toDb($now), $id]);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function hydrate(array $row): Redirect
    {
        return new Redirect(
            id: Row::int($row, 'id'),
            sourcePath: Row::string($row, 'source_path'),
            targetPath: Row::string($row, 'target_path'),
            statusCode: Row::int($row, 'status_code'),
            hits: Row::int($row, 'hits'),
            lastHitAt: Row::nullableDate($row, 'last_hit_at'),
            createdAt: Row::date($row, 'created_at'),
            updatedAt: Row::date($row, 'updated_at'),
        );
    }
}
