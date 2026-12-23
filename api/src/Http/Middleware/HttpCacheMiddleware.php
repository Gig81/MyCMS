<?php

declare(strict_types=1);

namespace MyCms\Http\Middleware;

use MyCms\Http\Attr;
use MyCms\Http\BasePath;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Cache HTTP delle risposte dinamiche (§9.2):
 * - API pubbliche: `ETag` + `max-age=60`, pubblico per gli ospiti e privato per gli utenti
 *   autenticati (menu e contenuti cambiano con l'utente), con `Vary: Cookie`;
 * - shell HTML, sitemap e robots: `ETag`, mantenendo il loro Cache-Control (la shell resta `no-cache`:
 *   il browser rivalida a ogni visita e riceve 304 se nulla è cambiato);
 * - API admin, autenticazione, setup e token dei form: mai in cache (`no-store`, vedi SecurityHeaders).
 *
 * Un `If-None-Match` uguale all'ETag riceve 304 senza corpo. mod_deflate (e mod_brotli) aggiungono
 * "-gzip" o "-br" all'ETag delle risposte compresse: il suffisso si ignora nel confronto.
 */
final readonly class HttpCacheMiddleware implements MiddlewareInterface
{
    public const API_MAX_AGE = 60;

    private const NEVER = ['/api/admin', '/api/auth', '/api/setup', '/api/contact', '/admin', '/setup'];

    public function __construct(
        private BasePath $basePath,
        private ResponseFactoryInterface $responses,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        $method = $request->getMethod();
        if (($method !== 'GET' && $method !== 'HEAD') || $response->getStatusCode() !== 200) {
            return $response;
        }
        $path = $this->basePath->strip($request->getUri()->getPath());
        foreach (self::NEVER as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return $response;
            }
        }
        if (str_contains($response->getHeaderLine('Cache-Control'), 'no-store')) {
            return $response;
        }

        $authenticated = $request->getAttribute(Attr::USER) !== null;
        if (str_starts_with($path, '/api/') && !$response->hasHeader('Cache-Control')) {
            $response = $response
                ->withHeader('Cache-Control', ($authenticated ? 'private' : 'public') . ', max-age=' . self::API_MAX_AGE)
                ->withAddedHeader('Vary', 'Cookie');
        }

        $body = (string) $response->getBody();
        $etag = 'W/"' . substr(hash('sha256', $body), 0, 32) . '"';
        $response = $response->withHeader('ETag', $etag);

        if (self::matches($request->getHeaderLine('If-None-Match'), $etag)) {
            $notModified = $this->responses->createResponse(304);
            foreach (['ETag', 'Cache-Control', 'Vary', 'Content-Security-Policy', 'X-Robots-Tag'] as $header) {
                if ($response->hasHeader($header)) {
                    $notModified = $notModified->withHeader($header, $response->getHeader($header));
                }
            }

            return $notModified;
        }

        return $response;
    }

    private static function matches(string $ifNoneMatch, string $etag): bool
    {
        if ($ifNoneMatch === '') {
            return false;
        }
        foreach (explode(',', $ifNoneMatch) as $candidate) {
            $candidate = (string) preg_replace('/-(?:gzip|br)(?="?$)/', '', trim($candidate));
            if ($candidate === '*' || $candidate === $etag || 'W/' . $candidate === $etag) {
                return true;
            }
        }

        return false;
    }
}
