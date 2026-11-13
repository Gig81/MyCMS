<?php

declare(strict_types=1);

namespace MyCms\Http\Action;

use MyCms\Http\BasePath;
use MyCms\Http\PublicPath;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpNotFoundException;

/**
 * Restituisce la shell della SPA (index.html della build di Vite) per ogni path non-API.
 *
 * La build usa asset relativi ("./assets/..."): qui diventano assoluti rispetto al prefisso
 * di installazione, e il prefisso viene passato alla SPA nel meta "mycms-base".
 *
 * Provvisorio (F0): in F4 sarà sostituito dallo ShellRenderer, che aggiunge redirect,
 * risoluzione del path, meta tag, contenuto in <noscript> e status 404/401.
 */
final readonly class SpaFallbackAction
{
    public function __construct(
        private PublicPath $publicPath,
        private BasePath $basePath,
    ) {}

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $path = $this->basePath->strip($request->getUri()->getPath());
        if ($path === '/api' || str_starts_with($path, '/api/')) {
            throw new HttpNotFoundException($request);
        }

        $indexFile = $this->publicPath->path . '/index.html';
        $html = is_file($indexFile) ? file_get_contents($indexFile) : false;
        if ($html === false) {
            $html = '<!doctype html><html lang="it"><head><meta charset="utf-8"><title>MyCms</title></head>'
                . '<body><p>Frontend non compilato: in sviluppo usa il dev server Vite (porta 5173) '
                . 'oppure esegui <code>npm run build</code> in <code>web/</code>.</p></body></html>';
        }

        $response->getBody()->write($this->localize($html));

        return $response
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-cache');
    }

    private function localize(string $html): string
    {
        $base = htmlspecialchars($this->basePath->value, ENT_QUOTES, 'UTF-8');
        $html = str_replace(['"./assets/', "'./assets/"], ['"' . $base . '/assets/', "'" . $base . '/assets/'], $html);
        // <base>: gli URL relativi dei contenuti HTML ("media/2026/...", "moto/viaggi") si risolvono
        // rispetto alla cartella di installazione, a qualunque profondità sia la pagina.
        $html = (string) preg_replace('/<head(\s[^>]*)?>/i', '$0<base href="' . $base . '/">', $html, 1);

        return str_replace('</head>', '<meta name="mycms-base" content="' . $base . '"></head>', $html);
    }
}
