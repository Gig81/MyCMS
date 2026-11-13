<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use MyCms\Domain\Clock;
use MyCms\Infrastructure\Database\Database;

/**
 * Registro delle modifiche a contenuti, utenti e impostazioni (A15).
 */
final readonly class AuditLog
{
    public function __construct(
        private Database $db,
        private Clock $clock,
    ) {}

    public function record(?int $userId, string $action, string $entityType, ?int $entityId = null): void
    {
        $this->db->insert('audit_log', [
            'user_id' => $userId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'created_at' => Dates::toDb($this->clock->now()),
        ]);
    }

    /**
     * Voci dal più recente, con lo username dell'autore.
     *
     * @param array{entity_type?: string, entity_id?: int, user_id?: int} $filters
     * @return array{0: list<array{id: int, user_id: ?int, username: ?string, action: string, entity_type: string, entity_id: ?int, created_at: \DateTimeImmutable}>, 1: int}
     */
    public function search(array $filters, int $page, int $perPage): array
    {
        $where = [];
        $params = [];
        foreach ($filters as $column => $value) {
            $where[] = "l.{$column} = :{$column}";
            $params[$column] = $value;
        }
        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $total = (int) $this->db->fetchValue("SELECT COUNT(*) FROM audit_log l {$whereSql}", $params);
        $rows = $this->db->fetchAll(
            "SELECT l.id, l.user_id, u.username, l.action, l.entity_type, l.entity_id, l.created_at
             FROM audit_log l LEFT JOIN users u ON u.id = l.user_id {$whereSql}
             ORDER BY l.created_at DESC, l.id DESC LIMIT :limit OFFSET :offset",
            $params + ['limit' => $perPage, 'offset' => ($page - 1) * $perPage],
        );

        return [array_map(static fn(array $row): array => [
            'id' => Row::int($row, 'id'),
            'user_id' => Row::nullableInt($row, 'user_id'),
            'username' => Row::nullableString($row, 'username'),
            'action' => Row::string($row, 'action'),
            'entity_type' => Row::string($row, 'entity_type'),
            'entity_id' => Row::nullableInt($row, 'entity_id'),
            'created_at' => Row::date($row, 'created_at'),
        ], $rows), $total];
    }
}
