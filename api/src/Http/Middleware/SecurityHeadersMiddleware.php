<?php

declare(strict_types=1);

namespace MyCms\Http\Middleware;

use MyCms\Http\Attr;
use MyCms\Http\BasePath;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Header di sicurezza e di cache (§9.1, §9.2). Sull'hosting manca mod_headers: tutti gli header
 * delle risposte dinamiche vengono impostati qui.
 *
 * La shell HTML imposta la propria CSP con le allowlist delle impostazioni (ShellAction); quella
 * qui sotto vale per le altre risposte HTML (errori, sitemap).
 */
final readonly class SecurityHeadersMiddleware implements MiddlewareInterface
{
    private const API_CSP = "default-src 'none'; frame-ancestors 'none'";
    private const HTML_CSP = "default-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";

    public function __construct(private BasePath $basePath) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        $path = $this->basePath->strip($request->getUri()->getPath());
        $isApi = $path === '/api' || str_starts_with($path, '/api/');

        $response = $response
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()')
            ->withHeader('Cross-Origin-Opener-Policy', 'same-origin');
        if (!$response->hasHeader('Content-Security-Policy')) {
            $response = $response->withHeader('Content-Security-Policy', $isApi ? self::API_CSP : self::HTML_CSP);
        }
        if ($request->getAttribute(Attr::HTTPS) === true) {
            // Senza includeSubDomains: il dominio ospita anche altri contenuti (§9.1).
            $response = $response->withHeader('Strict-Transport-Security', 'max-age=31536000');
        }
        if ($isApi) {
            $response = $response->withHeader('X-Robots-Tag', 'noindex');
            $private = str_starts_with($path, '/api/admin/') || str_starts_with($path, '/api/auth/') || str_starts_with($path, '/api/setup');
            if ($private || !$response->hasHeader('Cache-Control')) {
                $response = $response->withHeader('Cache-Control', 'no-store');
            }
        }

        return $response;
    }
}
