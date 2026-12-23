<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use DateTimeImmutable;
use MyCms\Infrastructure\Database\Database;

final readonly class LoginAttemptRepository
{
    public function __construct(private Database $db) {}

    public function record(string $ip, string $username, bool $success, DateTimeImmutable $at): void
    {
        $this->db->insert('login_attempts', [
            'ip' => $ip,
            'username' => mb_substr($username, 0, 190),
            'attempted_at' => Dates::toDb($at),
            'success' => $success,
        ]);
    }

    /**
     * Tentativi falliti per IP+username dopo $since e dopo l'ultimo accesso riuscito della stessa coppia.
     *
     * @return list<DateTimeImmutable> istanti dei tentativi, dal più vecchio
     */
    public function failuresForPair(string $ip, string $username, DateTimeImmutable $since): array
    {
        return $this->times(
            'SELECT attempted_at FROM login_attempts
             WHERE ip = :ip AND username = :username AND success = 0 AND attempted_at > :since
               AND attempted_at > COALESCE((SELECT MAX(s.attempted_at) FROM login_attempts s
                                            WHERE s.ip = :ip2 AND s.username = :username2 AND s.success = 1), :epoch)
             ORDER BY attempted_at',
            ['ip' => $ip, 'username' => $username, 'since' => Dates::toDb($since), 'ip2' => $ip, 'username2' => $username, 'epoch' => '1970-01-01 00:00:00'],
        );
    }

    /**
     * @return list<DateTimeImmutable> istanti dei tentativi falliti dall'IP dopo $since, dal più vecchio
     */
    public function failuresForIp(string $ip, DateTimeImmutable $since): array
    {
        return $this->times(
            'SELECT attempted_at FROM login_attempts WHERE ip = ? AND success = 0 AND attempted_at > ? ORDER BY attempted_at',
            [$ip, Dates::toDb($since)],
        );
    }

    /**
     * Istanti delle righe "riuscite" di un nome riservato (es. richieste di recupero password).
     *
     * @return list<DateTimeImmutable> dal più vecchio
     */
    public function successesFor(string $ip, string $username, DateTimeImmutable $since): array
    {
        return $this->times(
            'SELECT attempted_at FROM login_attempts WHERE ip = ? AND username = ? AND success = 1 AND attempted_at > ? ORDER BY attempted_at',
            [$ip, $username, Dates::toDb($since)],
        );
    }

    public function deleteOlderThan(DateTimeImmutable $before): int
    {
        return $this->db->execute('DELETE FROM login_attempts WHERE attempted_at < ?', [Dates::toDb($before)]);
    }

    /**
     * @param array<string|int, mixed> $params
     * @return list<DateTimeImmutable>
     */
    private function times(string $sql, array $params): array
    {
        $times = [];
        foreach ($this->db->fetchAll($sql, $params) as $row) {
            $time = Dates::fromDb($row['attempted_at']);
            if ($time !== null) {
                $times[] = $time;
            }
        }

        return $times;
    }
}
