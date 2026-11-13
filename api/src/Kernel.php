<?php

declare(strict_types=1);

namespace MyCms;

use MyCms\Http\BasePath;
use MyCms\Http\Error\ProblemErrorHandler;
use MyCms\Http\Middleware\AuthenticationMiddleware;
use MyCms\Http\Middleware\CsrfMiddleware;
use MyCms\Http\Middleware\HttpCacheMiddleware;
use MyCms\Http\Middleware\MaintenanceMiddleware;
use MyCms\Http\Middleware\SecurityHeadersMiddleware;
use MyCms\Http\Middleware\TrustedProxyMiddleware;
use MyCms\Http\PublicPath;
use MyCms\Http\Session\SessionMiddleware;
use Psr\Container\ContainerInterface;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Middleware\ErrorMiddleware;

/**
 * Costruisce l'applicazione Slim: container, middleware e rotte.
 *
 * Ordine dei middleware, dall'esterno verso l'interno:
 *   errori (rete di sicurezza) → trusted proxy → header di sicurezza (deve vedere lo schema HTTPS
 *   rilevato dal proxy, per HSTS) → manutenzione → sessione →
 *   errori (problem+json, così la sessione viene salvata anche sulle risposte di errore) →
 *   autenticazione → cache HTTP (ETag, 304) → routing → CSRF → parsing del corpo → rotta.
 */
final class Kernel
{
    /**
     * @param array<string, mixed> $overrides definizioni del container da sostituire (test)
     * @return App<ContainerInterface>
     */
    public static function create(Config $config, string $publicPath, ?BasePath $basePath = null, array $overrides = []): App
    {
        $basePath ??= BasePath::fromString('');
        $container = ContainerFactory::create($config, $basePath, [PublicPath::class => new PublicPath($publicPath)] + $overrides);

        $app = AppFactory::createFromContainer($container);
        $app->setBasePath($basePath->value);

        // Slim esegue per primo l'ultimo middleware aggiunto: qui si parte dal più interno.
        $app->addBodyParsingMiddleware();
        $app->add(CsrfMiddleware::class);
        $app->addRoutingMiddleware();
        // Dopo l'autenticazione: la cache delle API pubbliche dipende dall'utente.
        $app->add(HttpCacheMiddleware::class);
        $app->add(AuthenticationMiddleware::class);
        $app->add(self::errorMiddleware($app, $config));
        $app->add(SessionMiddleware::class);
        $app->add(MaintenanceMiddleware::class);
        $app->add(SecurityHeadersMiddleware::class);
        $app->add(TrustedProxyMiddleware::class);
        $app->add(self::errorMiddleware($app, $config));

        /** @var callable(App<ContainerInterface>): void $routes */
        $routes = require $config->appRoot . '/config/routes.php';
        $routes($app);

        return $app;
    }

    /**
     * @param App<ContainerInterface> $app
     */
    private static function errorMiddleware(App $app, Config $config): ErrorMiddleware
    {
        $middleware = new ErrorMiddleware(
            $app->getCallableResolver(),
            $app->getResponseFactory(),
            !$config->isProduction(),
            false,
            false,
        );
        $handler = $app->getContainer()->get(ProblemErrorHandler::class);
        if ($handler instanceof ProblemErrorHandler) {
            $middleware->setDefaultErrorHandler($handler);
        }

        return $middleware;
    }
}
