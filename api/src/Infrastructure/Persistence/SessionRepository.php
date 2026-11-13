<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use DateTimeImmutable;
use MyCms\Infrastructure\Database\Database;

/**
 * Sessioni su DB (§3, §9.1). L'id è l'hash SHA-256 del valore del cookie: chi legge il DB
 * non può impersonare gli utenti.
 */
final readonly class SessionRepository
{
    public function __construct(private Database $db) {}

    /**
     * @return array{data: string, user_id: int|null, last_activity: DateTimeImmutable}|null
     */
    public function find(string $id): ?array
    {
        $row = $this->db->fetch('SELECT data, user_id, last_activity FROM sessions WHERE id = ?', [$id]);
        $lastActivity = $row === null ? null : Dates::fromDb($row['last_activity']);
        if ($row === null || $lastActivity === null) {
            return null;
        }

        return [
            'data' => (string) $row['data'],
            'user_id' => $row['user_id'] === null ? null : (int) $row['user_id'],
            'last_activity' => $lastActivity,
        ];
    }

    public function save(string $id, string $data, ?int $userId, string $ip, string $userAgent, DateTimeImmutable $now): void
    {
        $this->db->execute(
            'INSERT INTO sessions (id, user_id, data, ip, user_agent, last_activity) VALUES (:id, :user_id, :data, :ip, :ua, :at)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), data = VALUES(data), ip = VALUES(ip),
                                     user_agent = VALUES(user_agent), last_activity = VALUES(last_activity)',
            ['id' => $id, 'user_id' => $userId, 'data' => $data, 'ip' => $ip, 'ua' => mb_substr($userAgent, 0, 255), 'at' => Dates::toDb($now)],
        );
    }

    public function delete(string $id): void
    {
        $this->db->execute('DELETE FROM sessions WHERE id = ?', [$id]);
    }

    /** Chiude le sessioni di un utente (password cambiata, utente bloccato), tranne quella indicata. */
    public function deleteForUser(int $userId, ?string $exceptId = null): void
    {
        $this->db->execute('DELETE FROM sessions WHERE user_id = ? AND id <> ?', [$userId, $exceptId ?? '']);
    }

    public function deleteInactiveSince(DateTimeImmutable $before): int
    {
        return $this->db->execute('DELETE FROM sessions WHERE last_activity < ?', [Dates::toDb($before)]);
    }
}
