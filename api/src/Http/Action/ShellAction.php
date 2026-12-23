<?php

declare(strict_types=1);

namespace MyCms\Http\Action;

use MyCms\Application\Settings\Settings;
use MyCms\Application\Site\SiteData;
use MyCms\Config;
use MyCms\Domain\User\User;
use MyCms\Http\Attr;
use MyCms\Http\BasePath;
use MyCms\Http\PublicPath;
use MyCms\Infrastructure\Database\Migrator;
use MyCms\Seo\NoIndex;
use MyCms\Seo\NoscriptContent;
use MyCms\Seo\PathResolver;
use MyCms\Seo\ShellDocument;
use MyCms\Seo\SlidePreload;
use MyCms\Seo\SocialImage;
use MyCms\Seo\StructuredData;
use PDOException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpNotFoundException;

/**
 * ShellRenderer (§4, §9.3): risponde a ogni path non-API con l'index.html della SPA, arricchito
 * lato server così che il SEO non dipenda da JavaScript.
 *
 * - redirect configurati e forme non canoniche → 301/302 con Location relativa all'host (lo schema
 *   https del proxy viene conservato dal browser);
 * - contenuto → 200 con title, meta, canonical, Open Graph, <noscript> e stato iniziale;
 * - non trovato → 404, contenuto riservato a un ospite → 401, pagina rimossa → 410, sempre con la shell
 *   (la SPA mostra la pagina di errore o il form di login);
 * - /admin e /setup → shell senza risoluzione, noindex;
 * - database ancora vuoto (prima installazione) → /setup funziona senza leggere il DB, ogni altra
 *   pagina rimanda lì con un 302.
 *
 * Stato iniziale (`<script id="__INITIAL__">`): { path, status, site, page } dove page è
 * { type, data, meta } oppure { problem }.
 */
final readonly class ShellAction
{
    public function __construct(
        private PathResolver $resolver,
        private SiteData $site,
        private Settings $settings,
        private Config $config,
        private PublicPath $publicPath,
        private BasePath $basePath,
        private Migrator $migrator,
        private SocialImage $socialImage,
        private StructuredData $structuredData,
    ) {}

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $requestPath = $request->getUri()->getPath();
        $path = $this->basePath->strip($requestPath);
        if ($path === '/api' || str_starts_with($path, '/api/')) {
            throw new HttpNotFoundException($request);
        }
        // Installazione in sottocartella richiesta senza slash finale: "/cms" → "/cms/" (§8). Location
        // relativa all'host, così il redirect non perde lo schema https del proxy.
        if ($this->basePath->value !== '' && $requestPath === $this->basePath->value) {
            return $response->withStatus(301)->withHeader('Location', $this->basePath->value . '/' . self::queryString($request));
        }

        $user = $request->getAttribute(Attr::USER);
        $user = $user instanceof User ? $user : null;
        try {
            $site = $this->site->payload($user);
        } catch (PDOException $e) {
            if (!$this->migrator->isInstalled()) {
                return $this->notInstalled($request, $response, $path);
            }
            // Aggiornamento a metà (nuovo zip, migrazioni da applicare): il pannello deve aprirsi lo
            // stesso, perché è da lì che si applicano. Il resto del sito risponde 503 (ProblemErrorHandler).
            if ($this->isAdminPath($path) && $this->migrator->hasPending()) {
                return $this->adminWithPendingMigrations($path, $response, $user);
            }

            throw $e;
        }
        $siteName = (string) ($site['settings']['title'] ?? 'MyCms');

        if ($this->isAdminPath($path) || $path === '/setup') {
            $title = $path === '/setup' ? 'Configurazione iniziale' : 'Amministrazione';

            return $this->shell($response, 200, $path, $site, ['type' => 'app', 'app' => $path === '/setup' ? 'setup' : 'admin'], [
                'title' => "{$title} · {$siteName}", 'description' => '', 'canonical' => null, 'robots' => 'noindex',
                'image' => null, 'type' => 'website', 'siteName' => $siteName,
            ], '', $user);
        }

        $query = [];
        foreach ($request->getQueryParams() as $name => $value) {
            if (\is_string($value)) {
                $query[(string) $name] = $value;
            }
        }
        $referer = $request->getHeaderLine('Referer');
        $resolution = $this->resolver->resolve($path, $query, $user !== null, $referer !== '' ? $referer : null);

        if ($resolution->isRedirect()) {
            $location = (string) $resolution->location;
            if (!preg_match('#^https?://#i', $location)) {
                $location = $this->basePath->value . $location;
            }

            return $response->withStatus($resolution->status)->withHeader('Location', $location)->withHeader('Cache-Control', 'no-cache');
        }

        if ($resolution->problem !== null) {
            [$title, $text] = match ($resolution->problem) {
                'login-required' => ['Accesso riservato', 'Questo contenuto è riservato agli utenti registrati: accedi per continuare.'],
                'gone' => ['Pagina rimossa', 'Questa pagina non è più disponibile.'],
                default => ['Pagina non trovata', 'La pagina richiesta non esiste o è stata spostata.'],
            };

            return $this->shell($response, $resolution->status, $path, $site, ['problem' => $resolution->problem], [
                'title' => "{$title} · {$siteName}", 'description' => '', 'canonical' => null, 'robots' => 'noindex',
                'image' => null, 'type' => 'website', 'siteName' => $siteName,
            ], (new NoscriptContent($this->basePath->value))->render($site, null, [], $title) . '<p>' . ShellDocument::e($text) . '</p>', $user);
        }

        $meta = $resolution->meta ?? ['title' => '', 'description' => '', 'canonical' => $path, 'robots' => 'index'];
        $pageTitle = $meta['title'] !== '' && $meta['title'] !== $siteName ? "{$meta['title']} · {$siteName}" : $siteName;
        $robots = $meta['robots'] === 'noindex' || $this->noindexPath($path) ? 'noindex' : 'index';

        /** @var array<string, mixed> $settings */
        $settings = $site['settings'];
        $image = $this->socialImage->select($resolution->data, $settings, $meta['title'] !== '' ? $meta['title'] : $siteName);
        $article = $resolution->type === 'article' && \is_array($resolution->data['article'] ?? null) ? $resolution->data['article'] : null;
        if ($article !== null && (($article['as_page'] ?? false) === true || $robots === 'noindex')) {
            $article = null; // pagina di servizio o riservata: niente date
        }

        return $this->shell($response, 200, $path, $site, [
            'type' => $resolution->type,
            'data' => $resolution->data === [] ? new \stdClass() : $resolution->data,
            'meta' => $meta,
            'sidebar' => $resolution->sidebar,
            'visit' => $resolution->visit,
        ], [
            'title' => $pageTitle,
            'description' => $meta['description'],
            'canonical' => $this->absolute($meta['canonical']),
            'robots' => $robots,
            'image' => $image,
            'type' => $resolution->type === 'article' ? 'article' : 'website',
            'siteName' => $siteName,
            'published' => $article['published_at'] ?? null,
            'modified' => $article['updated_at'] ?? null,
            'jsonLd' => $robots === 'noindex' ? [] : $this->structuredData->build((string) $resolution->type, $resolution->data, $meta, $siteName, $image['url'] ?? null),
            'preload' => $resolution->type === 'home' ? SlidePreload::fromSettings($settings, $this->basePath->value, self::hasSidebar($site, $resolution->sidebar)) : null,
        ], (new NoscriptContent($this->basePath->value))->render($site, $resolution->type, $resolution->data, $meta['title'] !== '' ? $meta['title'] : $siteName), $user);
    }

    /**
     * Stessa regola del sito (web/src/site/components/Layout.tsx).
     *
     * @param array<string, mixed>      $site
     * @param array<string, mixed>|null $page colonna destra della pagina (P21)
     */
    private static function hasSidebar(array $site, ?array $page): bool
    {
        $global = \is_array($site['blocks'] ?? null) ? (array) ($site['blocks']['sidebar'] ?? []) : [];
        if (($page['show_visits'] ?? true) === false) {
            $global = array_filter($global, static fn(mixed $b): bool => !\is_array($b) || ($b['type'] ?? null) !== 'visit_counter');
        }
        if ($page === null) {
            return $global !== [];
        }

        return ($page['blocks'] ?? []) !== [] || (($page['mode'] ?? '') !== 'replace' && $global !== []);
    }

    private function isAdminPath(string $path): bool
    {
        return $path === '/admin' || str_starts_with($path, '/admin/');
    }

    /** Dati minimi del sito per la shell quando il database non si può leggere (prima installazione, aggiornamento). */
    private const MINIMAL_SITE = [
        'settings' => [
            'title' => 'MyCms', 'tagline' => '', 'footer_html' => '', 'default_description' => '',
            'home_slides' => [], 'social_links' => [],
        ],
        'menu' => [],
        'blocks' => [],
        'user' => null,
    ];

    /** Pannello con migrazioni in sospeso: shell senza menu e blocchi, che usano lo schema nuovo. */
    private function adminWithPendingMigrations(string $path, ResponseInterface $response, ?User $user): ResponseInterface
    {
        return $this->shell($response, 200, $path, self::MINIMAL_SITE, ['type' => 'app', 'app' => 'admin'], [
            'title' => 'Amministrazione · MyCms', 'description' => '', 'canonical' => null, 'robots' => 'noindex',
            'image' => null, 'type' => 'website', 'siteName' => 'MyCms',
        ], '', $user, false);
    }

    /** Prima installazione: niente tabelle, quindi niente impostazioni, menu o sessioni da leggere. */
    private function notInstalled(ServerRequestInterface $request, ResponseInterface $response, string $path): ResponseInterface
    {
        if ($path !== '/setup') {
            return $response->withStatus(302)
                ->withHeader('Location', $this->basePath->value . '/setup')
                ->withHeader('Cache-Control', 'no-store');
        }

        return $this->shell($response, 200, $path, self::MINIMAL_SITE, ['type' => 'app', 'app' => 'setup'], [
            'title' => 'Configurazione iniziale · MyCms', 'description' => '', 'canonical' => null, 'robots' => 'noindex',
            'image' => null, 'type' => 'website', 'siteName' => 'MyCms',
        ], '', null, false);
    }

    /**
     * @param array<string, mixed> $site
     * @param array<string, mixed> $page
     * @param array{title: string, description: string, canonical: ?string, robots: string, image: ?array{url: string, width: int, height: int, alt: string}, type: string, siteName: string, published?: ?string, modified?: ?string, jsonLd?: list<array<string, mixed>>, preload?: ?array{srcset: string, sizes: string}} $meta
     */
    private function shell(ResponseInterface $response, int $status, string $path, array $site, array $page, array $meta, string $noscript, ?User $user, bool $installed = true): ResponseInterface
    {
        $html = ShellDocument::render($this->template(), $this->basePath->value, $meta, $noscript, [
            'path' => $path,
            'status' => $status,
            'site' => $site,
            'page' => $page,
        ]);
        $response->getBody()->write($html);
        $response = $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', $user === null ? 'no-cache' : 'private, no-cache')
            ->withHeader('Content-Security-Policy', $this->contentSecurityPolicy($installed));
        if ($meta['robots'] === 'noindex') {
            $response = $response->withHeader('X-Robots-Tag', 'noindex');
        }

        return $response;
    }

    /** CSP della shell (§9.1): iframe, immagini, audio e video esterni solo dalle allowlist delle impostazioni. */
    private function contentSecurityPolicy(bool $withAllowlists = true): string
    {
        $https = static fn(array $hosts): string => implode('', array_map(static fn(string $h): string => ' https://' . $h, $hosts));
        $images = $withAllowlists ? $this->settings->stringList('content.image_hosts') : [];
        $frames = $withAllowlists ? $this->settings->stringList('content.iframe_hosts') : [];
        $media = $withAllowlists ? $this->settings->stringList('content.media_hosts') : [];

        return "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:" . $https($images)
            . "; media-src 'self'" . $https($media)
            . "; frame-src 'self'" . $https($frames)
            . "; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";
    }

    private function noindexPath(string $path): bool
    {
        foreach (NoIndex::PAGES as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        return false;
    }

    /** URL assoluto da un path dell'applicazione (APP_URL contiene già il prefisso). */
    private function absolute(string $path): string
    {
        return $this->config->appUrl() . ($path === '/' ? '/' : $path);
    }

    private function template(): string
    {
        $file = $this->publicPath->path . '/index.html';
        $html = is_file($file) ? file_get_contents($file) : false;

        return \is_string($html) ? $html : '<!doctype html><html lang="it"><head><meta charset="utf-8"><title>MyCms</title></head>'
            . '<body><div id="root"></div><p>Frontend non compilato: in sviluppo usa il dev server Vite (porta 5173) '
            . 'oppure esegui <code>npm run build</code> in <code>web/</code>.</p></body></html>';
    }

    private static function queryString(ServerRequestInterface $request): string
    {
        $query = $request->getUri()->getQuery();

        return $query === '' ? '' : '?' . $query;
    }
}
