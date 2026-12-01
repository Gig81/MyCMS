<?php

declare(strict_types=1);

namespace MyCms\Http\Middleware;

use MyCms\Application\Auth\Session;
use MyCms\Application\Exception\ApiException;
use MyCms\Http\Attr;
use MyCms\Http\BasePath;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Ogni richiesta API con metodo non sicuro deve portare l'header X-CSRF-Token uguale al token
 * della sessione (§9.1). Il token si ottiene da GET /api/auth/csrf; il login lo ruota.
 */
final readonly class CsrfMiddleware implements MiddlewareInterface
{
    public const HEADER = 'X-CSRF-Token';
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];
    /**
     * Esenzioni: richieste autenticate da un segreto nel corpo, non dal cookie di sessione.
     * /api/setup deve funzionare anche su DB vuoto, quando la tabella sessions non esiste ancora.
     * /api/visits (P22) non agisce per conto di un utente: senza CSRF i visitatori anonimi non ricevono
     * una sessione; il controller conta solo le richieste dallo stesso sito.
     */
    private const EXEMPT_PATHS = ['/api/setup', '/api/visits'];

    public function __construct(private BasePath $basePath) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = $this->basePath->strip($request->getUri()->getPath());
        if (!\in_array($request->getMethod(), self::SAFE_METHODS, true) && str_starts_with($path, '/api/') && !\in_array($path, self::EXEMPT_PATHS, true)) {
            $session = $request->getAttribute(Attr::SESSION);
            if (!$session instanceof Session || !$session->hasValidCsrfToken($request->getHeaderLine(self::HEADER))) {
                throw ApiException::forbidden('csrf', 'Token CSRF mancante o non valido: ricarica la pagina e riprova.');
            }
        }

        return $handler->handle($request);
    }
}
