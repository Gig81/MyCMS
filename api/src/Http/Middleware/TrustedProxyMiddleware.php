<?php

declare(strict_types=1);

namespace MyCms\Http\Middleware;

use MyCms\Http\Attr;
use MyCms\Infrastructure\Logging\RequestContext;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Ricava IP reale e schema del client dietro il reverse proxy (§3).
 *
 * Gli header X-Forwarded-For/Proto valgono solo se REMOTE_ADDR è in TRUSTED_PROXIES; altrimenti
 * possono essere falsificati dal client e vengono ignorati. L'IP del client è il primo indirizzo,
 * partendo da destra, che non sia a sua volta un proxy fidato. X-Forwarded-Port e
 * X-Forwarded-Host non si usano: gli URL assoluti vengono da APP_URL.
 */
final readonly class TrustedProxyMiddleware implements MiddlewareInterface
{
    public function __construct(
        private TrustedProxies $proxies,
        private RequestContext $context,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $server = $request->getServerParams();
        $remote = \is_string($server['REMOTE_ADDR'] ?? null) ? $server['REMOTE_ADDR'] : '';
        $https = \in_array(strtolower(\is_string($server['HTTPS'] ?? null) ? $server['HTTPS'] : ''), ['on', '1'], true)
            || $request->getUri()->getScheme() === 'https';
        $clientIp = $remote;

        if ($remote !== '' && $this->proxies->contains($remote)) {
            $proto = strtolower(trim(explode(',', $request->getHeaderLine('X-Forwarded-Proto'))[0]));
            if ($proto === 'https' || $proto === 'http') {
                $https = $proto === 'https';
            }
            $clientIp = $this->clientFromForwardedFor($request->getHeaderLine('X-Forwarded-For')) ?? $remote;
        }

        $this->context->clientIp = $clientIp;
        if ($https && $request->getUri()->getScheme() !== 'https') {
            $request = $request->withUri($request->getUri()->withScheme('https')->withPort(null), true);
        }

        return $handler->handle($request
            ->withAttribute(Attr::CLIENT_IP, $clientIp)
            ->withAttribute(Attr::HTTPS, $https));
    }

    private function clientFromForwardedFor(string $header): ?string
    {
        $hops = array_reverse(array_map('trim', explode(',', $header)));
        foreach ($hops as $hop) {
            if (filter_var($hop, FILTER_VALIDATE_IP) === false) {
                return null;
            }
            if (!$this->proxies->contains($hop)) {
                return $hop;
            }
        }

        return null;
    }
}
