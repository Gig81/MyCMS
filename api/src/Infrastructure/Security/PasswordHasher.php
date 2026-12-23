<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Security;

/**
 * password_hash() con Argon2id se disponibile, altrimenti bcrypt (§9.1).
 * In ambiente di test usa parametri minimi per non rallentare la suite.
 */
final class PasswordHasher
{
    private ?string $dummyHash = null;

    /**
     * @param array<string, int> $options
     */
    private function __construct(
        private readonly string $algorithm,
        private readonly array $options,
    ) {}

    public static function forEnvironment(string $env): self
    {
        $fast = $env === 'test';
        if (\defined('PASSWORD_ARGON2ID')) {
            return new self(PASSWORD_ARGON2ID, $fast ? ['memory_cost' => 1024, 'time_cost' => 1, 'threads' => 1] : []);
        }

        return new self(PASSWORD_BCRYPT, $fast ? ['cost' => 4] : ['cost' => 12]);
    }

    public function hash(string $password): string
    {
        return password_hash($password, $this->algorithm, $this->options);
    }

    public function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, $this->algorithm, $this->options);
    }

    /**
     * Verifica a vuoto con lo stesso costo di una vera: un utente inesistente non risponde più in
     * fretta di uno esistente (niente enumerazione degli utenti per tempi di risposta).
     * Il risultato è sempre false in pratica (l'hash è di una stringa casuale): si restituisce solo
     * perché la chiamata non risulti priva di effetto.
     */
    public function verifyDummy(string $password): bool
    {
        $this->dummyHash ??= $this->hash(bin2hex(random_bytes(16)));

        return password_verify($password, $this->dummyHash);
    }
}
