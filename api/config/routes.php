<?php

declare(strict_types=1);

use MyCms\Http\Action\HealthAction;
use MyCms\Http\Action\SpaFallbackAction;
use MyCms\Http\Controller\Admin\SystemController;
use MyCms\Http\Controller\Admin\UserController;
use MyCms\Http\Controller\AuthController;
use MyCms\Http\Controller\SetupController;
use MyCms\Http\Middleware\RequireAdminMiddleware;
use Psr\Container\ContainerInterface;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

/**
 * Rotte (§7). I path sono relativi alla cartella di installazione (BasePath).
 *
 * @param App<ContainerInterface> $app
 */
return static function (App $app): void {
    $app->get('/api/health', HealthAction::class);

    $app->group('/api/auth', function (RouteCollectorProxy $auth): void {
        $auth->get('/csrf', [AuthController::class, 'csrf']);
        $auth->post('/login', [AuthController::class, 'login']);
        $auth->post('/logout', [AuthController::class, 'logout']);
        $auth->get('/me', [AuthController::class, 'me']);
        $auth->put('/password', [AuthController::class, 'changePassword']);
        $auth->post('/password/forgot', [AuthController::class, 'forgotPassword']);
        $auth->post('/password/reset', [AuthController::class, 'resetPassword']);
    });

    $app->get('/api/setup', [SetupController::class, 'status']);
    $app->post('/api/setup', [SetupController::class, 'create']);

    $app->group('/api/admin', function (RouteCollectorProxy $admin): void {
        $admin->get('/users', [UserController::class, 'index']);
        $admin->post('/users', [UserController::class, 'create']);
        $admin->get('/users/{id:[0-9]+}', [UserController::class, 'show']);
        $admin->put('/users/{id:[0-9]+}', [UserController::class, 'update']);
        $admin->delete('/users/{id:[0-9]+}', [UserController::class, 'delete']);

        $admin->get('/system/migrations', [SystemController::class, 'migrations']);
        $admin->post('/system/migrate', [SystemController::class, 'migrate']);
    })->add(RequireAdminMiddleware::class);

    // Deve restare l'ultima rotta: ogni path non-API riceve la shell della SPA. Il lookahead esclude
    // /api, così un metodo qualsiasi su un path API inesistente risponde 404 e non 405.
    $app->get('/{path:(?!api(?:/|$)).*}', SpaFallbackAction::class);
};
