<?php

declare(strict_types=1);

namespace MyCms\Application\Auth;

/**
 * Sessione della richiesta corrente, gestita dall'applicazione (non da ext/session) e salvata su DB
 * da SessionMiddleware alla fine della richiesta.
 *
 * Una sessione nuova non viene salvata (né riceve un cookie) finché non contiene dati: i visitatori
 * anonimi non producono righe nella tabella `sessions`.
 */
final class Session
{
    private const CSRF_KEY = '_csrf';

    private bool $dirty = false;
    private bool $regenerated = false;
    private bool $destroyed = false;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        private ?string $storedId,
        private array $data,
        private ?int $userId,
        private readonly int $createdAt,
    ) {}

    /** Hash dell'id con cui la sessione è salvata nel DB, null se non è ancora stata salvata. */
    public function storedId(): ?string
    {
        return $this->storedId;
    }

    public function createdAt(): int
    {
        return $this->createdAt;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
        $this->dirty = true;
    }

    public function remove(string $key): void
    {
        if (\array_key_exists($key, $this->data)) {
            unset($this->data[$key]);
            $this->dirty = true;
        }
    }

    public function userId(): ?int
    {
        return $this->userId;
    }

    /** Login: nuovo id di sessione (contro la session fixation) e nuovo token CSRF. */
    public function login(int $userId): string
    {
        $this->userId = $userId;
        $this->regenerate();

        return $this->rotateCsrfToken();
    }

    /** Token CSRF della sessione (§9.1), creato al primo uso. */
    public function csrfToken(): string
    {
        $token = $this->data[self::CSRF_KEY] ?? null;

        return \is_string($token) && $token !== '' ? $token : $this->rotateCsrfToken();
    }

    public function hasValidCsrfToken(string $token): bool
    {
        $expected = $this->data[self::CSRF_KEY] ?? null;

        return \is_string($expected) && $expected !== '' && $token !== '' && hash_equals($expected, $token);
    }

    public function regenerate(): void
    {
        $this->regenerated = true;
        $this->dirty = true;
    }

    public function destroy(): void
    {
        $this->destroyed = true;
        $this->data = [];
        $this->userId = null;
    }

    public function isDirty(): bool
    {
        return $this->dirty;
    }

    public function isRegenerated(): bool
    {
        return $this->regenerated;
    }

    public function isDestroyed(): bool
    {
        return $this->destroyed;
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return $this->data;
    }

    private function rotateCsrfToken(): string
    {
        $token = bin2hex(random_bytes(32));
        $this->set(self::CSRF_KEY, $token);

        return $token;
    }
}
