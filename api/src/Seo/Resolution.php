<?php

declare(strict_types=1);

namespace MyCms\Seo;

/**
 * Esito della risoluzione di un path pubblico: contenuto, redirect o errore (404, 401, 410).
 * Lo usano GET /api/resolve e, da F4, lo ShellRenderer.
 */
final readonly class Resolution
{
    /**
     * @param array<string, mixed> $data
     * @param array{title: string, description: string, canonical: string, robots: string}|null $meta
     */
    private function __construct(
        public int $status,
        public ?string $type = null,
        public array $data = [],
        public ?array $meta = null,
        public ?string $location = null,
        public ?string $problem = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     * @param array{title: string, description: string, canonical: string, robots: string} $meta
     */
    public static function content(string $type, array $data, array $meta): self
    {
        return new self(200, $type, $data, $meta);
    }

    /** $location: path interno con slash iniziale (senza prefisso di installazione) o URL assoluto. */
    public static function redirect(string $location, int $status = 301): self
    {
        return new self($status, location: $location);
    }

    public static function notFound(): self
    {
        return new self(404, problem: 'not-found');
    }

    public static function loginRequired(): self
    {
        return new self(401, problem: 'login-required');
    }

    public static function gone(): self
    {
        return new self(410, problem: 'gone');
    }

    public static function denied(string $reason): self
    {
        return $reason === 'login-required' ? self::loginRequired() : self::notFound();
    }

    public function isRedirect(): bool
    {
        return $this->location !== null;
    }
}
