<?php

declare(strict_types=1);

namespace MyCms\Http\Controller;

use MyCms\Application\Exception\ApiException;
use MyCms\Application\Site\SiteData;
use MyCms\Http\Json;
use MyCms\Http\Presenter\UserPresenter;
use MyCms\Seo\PathResolver;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * GET /api/site e GET /api/resolve (§7).
 */
final readonly class SiteController
{
    use RequestHelpers;

    public function __construct(
        private SiteData $site,
        private PathResolver $resolver,
    ) {}

    /** Impostazioni pubbliche, menu, blocchi e utente corrente. */
    public function site(Request $request, Response $response): Response
    {
        $user = self::currentUser($request);

        return Json::respond($response, [
            'settings' => $this->site->settings(),
            'menu' => $this->site->menu($user !== null),
            'blocks' => $this->site->blocks($user !== null),
            'user' => $user === null ? null : UserPresenter::presentCurrent($user),
        ]);
    }

    /**
     * GET /api/resolve?path=/moto/viaggi&page=2: gli altri parametri sono quelli della pagina.
     * Risposte: { type, data, meta }, { redirect: { location, status } }, oppure problem+json 404/401/410.
     */
    public function resolve(Request $request, Response $response): Response
    {
        $params = $request->getQueryParams();
        $path = $params['path'] ?? null;
        if (!\is_string($path) || $path === '' || !str_starts_with($path, '/') || \strlen($path) > 2048) {
            throw ApiException::notFound('Parametro path mancante o non valido.');
        }
        unset($params['path']);
        $query = [];
        foreach ($params as $name => $value) {
            if (\is_string($value)) {
                $query[(string) $name] = $value;
            }
        }

        $resolution = $this->resolver->resolve($path, $query, self::currentUser($request) !== null);
        if ($resolution->isRedirect()) {
            return Json::respond($response, ['redirect' => ['location' => $resolution->location, 'status' => $resolution->status]]);
        }

        return match ($resolution->problem) {
            null => Json::respond($response, [
                'type' => $resolution->type,
                'data' => $resolution->data === [] ? new \stdClass() : $resolution->data,
                'meta' => $resolution->meta,
            ]),
            'login-required' => throw ApiException::loginRequired(),
            'gone' => throw new ApiException(410, 'gone', 'Contenuto rimosso', 'Il contenuto non è più disponibile.'),
            default => throw ApiException::notFound('Pagina non trovata.'),
        };
    }
}
