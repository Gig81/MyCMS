<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use DateTimeImmutable;
use MyCms\Infrastructure\Database\Database;

/**
 * Token di reset della password: nel DB c'è solo l'hash SHA-256 del token (§9.1).
 */
final readonly class PasswordResetRepository
{
    public function __construct(private Database $db) {}

    public function create(int $userId, string $tokenHash, DateTimeImmutable $expiresAt, DateTimeImmutable $now): void
    {
        $this->db->insert('password_resets', [
            'user_id' => $userId,
            'token_hash' => $tokenHash,
            'expires_at' => Dates::toDb($expiresAt),
            'created_at' => Dates::toDb($now),
        ]);
    }

    public function countPending(int $userId, DateTimeImmutable $now): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND used_at IS NULL AND expires_at > ?',
            [$userId, Dates::toDb($now)],
        );
    }

    /**
     * @return array{id: int, user_id: int}|null il token se esiste, non è usato e non è scaduto
     */
    public function findValid(string $tokenHash, DateTimeImmutable $now): ?array
    {
        $row = $this->db->fetch(
            'SELECT id, user_id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?',
            [$tokenHash, Dates::toDb($now)],
        );

        return $row === null ? null : ['id' => (int) $row['id'], 'user_id' => (int) $row['user_id']];
    }

    /**
     * Segna come usato il token indicato. Restituisce false se un'altra richiesta l'ha già usato.
     */
    public function markUsed(int $id, DateTimeImmutable $now): bool
    {
        return $this->db->execute('UPDATE password_resets SET used_at = ? WHERE id = ? AND used_at IS NULL', [Dates::toDb($now), $id]) === 1;
    }

    /** Invalida gli altri token ancora validi dell'utente. */
    public function invalidateForUser(int $userId, DateTimeImmutable $now): void
    {
        $this->db->execute('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL', [Dates::toDb($now), $userId]);
    }

    public function deleteExpired(DateTimeImmutable $before): int
    {
        return $this->db->execute(
            'DELETE FROM password_resets WHERE expires_at < :before OR (used_at IS NOT NULL AND used_at < :before2)',
            ['before' => Dates::toDb($before), 'before2' => Dates::toDb($before)],
        );
    }
}
