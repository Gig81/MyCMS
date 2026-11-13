<?php

declare(strict_types=1);

namespace MyCms\Application\Content;

use MyCms\Infrastructure\Cache\ContentCache;
use MyCms\Infrastructure\Database\Database;
use MyCms\Infrastructure\Persistence\AuditLog;

/**
 * Esegue una modifica admin ai contenuti in transazione, la registra in audit_log (A15) e poi
 * svuota la cache dei contenuti (§9.2). La cache si svuota dopo il commit: una richiesta concorrente
 * non può rimettere in cache i dati vecchi.
 */
final readonly class ContentChanges
{
    public function __construct(
        private Database $db,
        private AuditLog $audit,
        private ContentCache $cache,
    ) {}

    /**
     * @param callable(): int $write esegue la modifica e restituisce l'id dell'entità
     */
    public function apply(?int $actorId, string $action, string $entityType, callable $write): int
    {
        $id = $this->db->transaction(function () use ($write, $actorId, $action, $entityType): int {
            $id = $write();
            $this->audit->record($actorId, $action, $entityType, $id > 0 ? $id : null);

            return $id;
        });
        $this->cache->clear();

        return $id;
    }
}
