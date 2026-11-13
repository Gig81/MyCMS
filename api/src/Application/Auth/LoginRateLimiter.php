<?php

declare(strict_types=1);

namespace MyCms\Application\Auth;

use DateTimeImmutable;
use MyCms\Application\Exception\ApiException;
use MyCms\Domain\Clock;
use MyCms\Infrastructure\Persistence\LoginAttemptRepository;

/**
 * Rate limit del login (§9.1), basato su login_attempts: al massimo 5 tentativi falliti ogni
 * 15 minuti per IP+username e 20 per IP. Un accesso riuscito azzera il conteggio della coppia.
 * L'IP è quello reale ricavato dal Trusted Proxy.
 */
final readonly class LoginRateLimiter
{
    public const WINDOW = 15 * 60;
    public const MAX_PER_PAIR = 5;
    public const MAX_PER_IP = 20;

    public function __construct(
        private LoginAttemptRepository $attempts,
        private Clock $clock,
    ) {}

    /**
     * @throws ApiException 429 con Retry-After se il limite è superato
     */
    public function check(string $ip, string $username): void
    {
        $now = $this->clock->now();
        $since = $now->modify('-' . self::WINDOW . ' seconds');

        $retryAfter = max(
            $this->retryAfter($this->attempts->failuresForPair($ip, $username, $since), self::MAX_PER_PAIR, $now),
            $this->retryAfter($this->attempts->failuresForIp($ip, $since), self::MAX_PER_IP, $now),
        );
        if ($retryAfter > 0) {
            throw ApiException::tooManyRequests(
                $retryAfter,
                \sprintf('Troppi tentativi di accesso. Riprova tra %d minuti.', (int) ceil($retryAfter / 60)),
            );
        }
    }

    public function record(string $ip, string $username, bool $success): void
    {
        $this->attempts->record($ip, $username, $success, $this->clock->now());
    }

    /**
     * @param list<DateTimeImmutable> $failures dal più vecchio
     * @return int secondi da attendere (0 se il limite non è raggiunto)
     */
    private function retryAfter(array $failures, int $max, DateTimeImmutable $now): int
    {
        $count = \count($failures);
        if ($count < $max) {
            return 0;
        }
        // Si torna sotto il limite quando esce dalla finestra il tentativo che lo ha fatto raggiungere.
        $oldestRelevant = $failures[$count - $max];

        return max(1, $oldestRelevant->getTimestamp() + self::WINDOW - $now->getTimestamp());
    }
}
