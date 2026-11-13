<?php

declare(strict_types=1);

namespace MyCms\Domain\User;

/**
 * Regole delle password (§9.1): almeno 12 caratteri, non in una lista di password comuni,
 * non uguale a username o email.
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 12;
    public const MAX_LENGTH = 256;

    /** @var array<string, true>|null */
    private ?array $common = null;

    public function __construct(private readonly string $commonPasswordsFile) {}

    /**
     * @return string|null messaggio di errore, oppure null se la password va bene
     */
    public function check(string $password, string $username = '', string $email = ''): ?string
    {
        $length = mb_strlen($password);
        if ($length < self::MIN_LENGTH) {
            return \sprintf('La password deve avere almeno %d caratteri.', self::MIN_LENGTH);
        }
        if ($length > self::MAX_LENGTH) {
            return \sprintf('La password può avere al massimo %d caratteri.', self::MAX_LENGTH);
        }
        $normalized = mb_strtolower($password);
        if (isset($this->commonPasswords()[$normalized])) {
            return 'Questa password è troppo comune: scegline un\'altra.';
        }
        foreach ([$username, $email] as $identity) {
            if ($identity !== '' && $normalized === mb_strtolower($identity)) {
                return 'La password non può coincidere con username o email.';
            }
        }

        return null;
    }

    /**
     * @return array<string, true>
     */
    private function commonPasswords(): array
    {
        if ($this->common === null) {
            $lines = is_file($this->commonPasswordsFile)
                ? file($this->commonPasswordsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)
                : false;
            $this->common = array_fill_keys($lines === false ? [] : $lines, true);
        }

        return $this->common;
    }
}
