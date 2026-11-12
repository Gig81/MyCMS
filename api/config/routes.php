<?php

declare(strict_types=1);

use MyCms\Http\Action\HealthAction;
use MyCms\Http\Action\SpaFallbackAction;
use Psr\Container\ContainerInterface;
use Slim\App;

/**
 * @param App<ContainerInterface> $app
 */
return static function (App $app): void {
    $app->get('/api/health', HealthAction::class);

    // Deve restare l'ultima rotta: ogni path non-API riceve la shell della SPA.
    $app->get('/{path:.*}', SpaFallbackAction::class);
};
