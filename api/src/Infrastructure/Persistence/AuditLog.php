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
}
