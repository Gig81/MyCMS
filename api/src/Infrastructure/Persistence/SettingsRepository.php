<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use DateTimeImmutable;
use MyCms\Infrastructure\Database\Database;

/**
 * Tabella `settings`: una riga per chiave, valore in JSON.
 */
final readonly class SettingsRepository
{
    public function __construct(private Database $db) {}

    /**
     * @return array<string, mixed> chiave => valore decodificato
     */
    public function all(): array
    {
        $values = [];
        foreach ($this->db->fetchAll('SELECT `key`, value FROM settings') as $row) {
            $values[(string) $row['key']] = json_decode((string) $row['value'], true);
        }

        return $values;
    }

    public function save(string $key, mixed $value, DateTimeImmutable $now): void
    {
        $this->db->execute(
            'INSERT INTO settings (`key`, value, updated_at) VALUES (:k, :v, :t) AS new
             ON DUPLICATE KEY UPDATE value = new.value, updated_at = new.updated_at',
            ['k' => $key, 'v' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 't' => Dates::toDb($now)],
        );
    }
}
