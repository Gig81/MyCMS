<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Logging;

/**
 * Dati della richiesta corrente aggiunti a ogni riga di log: trace_id (riportato anche negli
 * errori 5xx), IP reale del client e utente autenticato.
 */
final class RequestContext
{
    public readonly string $traceId;
    public string $clientIp = '';
    public ?int $userId = null;

    public function __construct()
    {
        $this->traceId = bin2hex(random_bytes(8));
    }
}
