<?php

declare(strict_types=1);

namespace MyCms\Seo;

/**
 * Esito della risoluzione di un path pubblico: contenuto, redirect o errore (404, 401, 410).
 * Lo usano GET /api/resolve e lo ShellRenderer.
 */
final readonly class Resolution
{
    /**
     * @param array<string, mixed> $data
     * @param array{title: string, description: string, canonical: string, robots: string}|null $meta
     * @param array<mixed>|null    $storedSidebar colonna destra salvata del contenuto o della voce di menu (P21)
     * @param array<string, mixed>|null $sidebar colonna destra nella forma pubblica (PageSidebar)
     */
    private function __construct(
        public int $status,
        public ?string $type = null,
        public array $data = [],
        public ?array $meta = null,
        public ?string $location = null,
        public ?string $problem = null,
        /** Soggetto del contatore visite (P22), null per le pagine che non si contano. */
        public ?string $subject = null,
        public ?array $storedSidebar = null,
        public ?array $sidebar = null,
        /** Token per POST /api/visits. */
        public ?string $visit = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     * @param array{title: string, description: string, canonical: string, robots: string} $meta
     * @param array<mixed>|null    $storedSidebar
     */
    public static function content(string $type, array $data, array $meta, ?string $subject = null, ?array $storedSidebar = null): self
    {
        return new self(200, $type, $data, $meta, subject: $subject, storedSidebar: $storedSidebar);
    }

    /**
     * @param array<string, mixed>|null $sidebar
     */
    public function withPageExtras(?array $sidebar, ?string $visit): self
    {
        return new self($this->status, $this->type, $this->data, $this->meta, $this->location, $this->problem, $this->subject, $this->storedSidebar, $sidebar, $visit);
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
