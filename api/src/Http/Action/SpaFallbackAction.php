<?php

declare(strict_types=1);

namespace MyCms\Http\Action;

use MyCms\Http\PublicPath;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpNotFoundException;

/**
 * Restituisce la shell della SPA (index.html della build di Vite) per ogni path non-API.
 *
 * Provvisorio (F0): in F4 sarà sostituito dallo ShellRenderer, che aggiunge redirect,
 * risoluzione del path, meta tag, contenuto in <noscript> e status 404/401.
 */
final readonly class SpaFallbackAction
{
    public function __construct(private PublicPath $publicPath) {}

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        if ($path === '/api' || str_starts_with($path, '/api/')) {
            throw new HttpNotFoundException($request);
        }

        $indexFile = $this->publicPath->path . '/index.html';
        $html = is_file($indexFile) ? file_get_contents($indexFile) : false;
        if ($html === false) {
            $html = '<!doctype html><html lang="it"><meta charset="utf-8"><title>MyCms</title>'
                . '<p>Frontend non compilato: in sviluppo usa il dev server Vite (porta 5173) '
                . 'oppure esegui <code>npm run build</code> in <code>web/</code>.</p></html>';
        }

        $response->getBody()->write($html);

        return $response
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-cache');
    }
}
