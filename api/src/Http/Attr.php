<?php

declare(strict_types=1);

namespace MyCms\Http;

/**
 * Nomi degli attributi della richiesta PSR-7 impostati dai middleware.
 */
final class Attr
{
    /** IP reale del client (string), ricavato dal Trusted Proxy. */
    public const CLIENT_IP = 'mycms.client_ip';
    /** true se il client usa HTTPS (anche dietro il reverse proxy). */
    public const HTTPS = 'mycms.https';
    /** Sessione corrente (Http\Session\Session). */
    public const SESSION = 'mycms.session';
    /** Utente autenticato (Domain\User\User) o null. */
    public const USER = 'mycms.user';
}
