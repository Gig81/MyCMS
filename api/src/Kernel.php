<?php

declare(strict_types=1);

namespace MyCms;

use DI\ContainerBuilder;
use MyCms\Http\BasePath;
use MyCms\Http\PublicPath;
use Psr\Container\ContainerInterface;
use Slim\App;
use Slim\Factory\AppFactory;

/**
 * Costruisce l'applicazione Slim: container, middleware e rotte.
 */
final class Kernel
{
    /**
     * @return App<ContainerInterface>
     */
    public static function create(Config $config, string $publicPath, ?BasePath $basePath = null): App
    {
        $basePath ??= BasePath::fromString('');

        $builder = new ContainerBuilder();
        $builder->addDefinitions([
            Config::class => $config,
            PublicPath::class => new PublicPath($publicPath),
            BasePath::class => $basePath,
        ]);
        $builder->addDefinitions($config->appRoot . '/config/container.php');

        /** @var ContainerInterface $container */
        $container = $builder->build();
        $app = AppFactory::createFromContainer($container);
        $app->setBasePath($basePath->value);

        $app->addRoutingMiddleware();
        $app->addBodyParsingMiddleware();
        // Provvisorio: in F1 arrivano gli errori problem+json e il logging con Monolog.
        $logErrors = $config->env() !== 'test';
        $app->addErrorMiddleware(!$config->isProduction(), $logErrors, $logErrors);

        /** @var callable(App<ContainerInterface>): void $routes */
        $routes = require $config->appRoot . '/config/routes.php';
        $routes($app);

        return $app;
    }
}
