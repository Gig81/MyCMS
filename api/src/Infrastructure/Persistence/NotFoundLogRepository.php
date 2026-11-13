<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use DateTimeImmutable;
use MyCms\Infrastructure\Database\Database;

/**
 * Registro dei 404 (P13): un contatore per path normalizzato, con l'ultimo referer.
 */
final readonly class NotFoundLogRepository
{
    public const SORTS = ['hits' => 'hits', 'last_seen_at' => 'last_seen_at', 'path' => 'path'];
    private const MAX_PATH = 512;

    public function __construct(private Database $db) {}

    public function record(string $path, ?string $referer, DateTimeImmutable $now): void
    {
        $this->db->execute(
            'INSERT INTO not_found_log (path, referer, hits, first_seen_at, last_seen_at) VALUES (:p, :r, 1, :t1, :t2) AS new
             ON DUPLICATE KEY UPDATE hits = not_found_log.hits + 1, last_seen_at = new.last_seen_at,
             referer = COALESCE(new.referer, not_found_log.referer)',
            [
                'p' => mb_substr($path, 0, self::MAX_PATH),
                'r' => $referer === null || $referer === '' ? null : mb_substr($referer, 0, 2048),
                't1' => Dates::toDb($now),
                't2' => Dates::toDb($now),
            ],
        );
    }

    public function deleteByPath(string $path): void
    {
        $this->db->execute('DELETE FROM not_found_log WHERE path = ?', [$path]);
    }

    /**
     * @return array{0: list<array{id: int, path: string, referer: ?string, hits: int, first_seen_at: DateTimeImmutable, last_seen_at: DateTimeImmutable}>, 1: int}
     */
    public function search(string $query, string $sort, bool $descending, int $page, int $perPage): array
    {
        $where = '';
        $params = [];
        if ($query !== '') {
            $where = 'WHERE path LIKE :q1';
            $params['q1'] = '%' . addcslashes(mb_strtolower($query), '%_\\') . '%';
        }
        $column = self::SORTS[$sort] ?? 'last_seen_at';
        $direction = $descending ? 'DESC' : 'ASC';
        $total = (int) $this->db->fetchValue("SELECT COUNT(*) FROM not_found_log {$where}", $params);
        $rows = $this->db->fetchAll(
            "SELECT id, path, referer, hits, first_seen_at, last_seen_at FROM not_found_log {$where}
             ORDER BY {$column} {$direction}, id DESC LIMIT :limit OFFSET :offset",
            $params + ['limit' => $perPage, 'offset' => ($page - 1) * $perPage],
        );

        return [array_map(static fn(array $row): array => [
            'id' => Row::int($row, 'id'),
            'path' => Row::string($row, 'path'),
            'referer' => Row::nullableString($row, 'referer'),
            'hits' => Row::int($row, 'hits'),
            'first_seen_at' => Row::date($row, 'first_seen_at'),
            'last_seen_at' => Row::date($row, 'last_seen_at'),
        ], $rows), $total];
    }
}
