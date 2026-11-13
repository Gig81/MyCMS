<?php

declare(strict_types=1);

namespace MyCms\Application\Exception;

use RuntimeException;

/**
 * Errore previsto, restituito al client come application/problem+json (RFC 9457).
 *
 * `type` diventa "urn:mycms:problem:<type>"; `extra` aggiunge membri di estensione
 * (es. "errors" per la validazione).
 */
class ApiException extends RuntimeException
{
    /**
     * @param array<string, mixed>  $extra
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly string $type,
        public readonly string $title,
        public readonly string $detail = '',
        public readonly array $extra = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($detail !== '' ? $detail : $title, $status);
    }

    public static function notFound(string $detail = ''): self
    {
        return new self(404, 'not-found', 'Risorsa non trovata', $detail);
    }

    public static function unauthorized(string $detail = 'Accesso richiesto.'): self
    {
        return new self(401, 'unauthorized', 'Autenticazione richiesta', $detail);
    }

    /** Contenuto riservato agli utenti registrati, richiesto da un visitatore anonimo (P11). */
    public static function loginRequired(): self
    {
        return new self(401, 'login-required', 'Accesso richiesto', 'Il contenuto è riservato agli utenti registrati.');
    }

    public static function forbidden(string $type = 'forbidden', string $detail = ''): self
    {
        return new self(403, $type, 'Accesso negato', $detail);
    }

    public static function conflict(string $type, string $detail): self
    {
        return new self(409, $type, 'Operazione non consentita', $detail);
    }

    public static function tooManyRequests(int $retryAfter, string $detail): self
    {
        return new self(429, 'too-many-requests', 'Troppi tentativi', $detail, ['retry_after' => $retryAfter], ['Retry-After' => (string) $retryAfter]);
    }
}
