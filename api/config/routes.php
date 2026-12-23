<?php

declare(strict_types=1);

use MyCms\Http\Action\HealthAction;
use MyCms\Http\Action\SeoFilesAction;
use MyCms\Http\Action\ShellAction;
use MyCms\Http\Controller\Admin\AlbumController;
use MyCms\Http\Controller\Admin\ArticleController;
use MyCms\Http\Controller\Admin\AuditLogController;
use MyCms\Http\Controller\Admin\BlockController;
use MyCms\Http\Controller\Admin\CategoryController;
use MyCms\Http\Controller\Admin\ContactMessageController;
use MyCms\Http\Controller\Admin\MediaController;
use MyCms\Http\Controller\Admin\MenuItemController;
use MyCms\Http\Controller\Admin\RedirectController;
use MyCms\Http\Controller\Admin\SettingsController;
use MyCms\Http\Controller\Admin\SystemController;
use MyCms\Http\Controller\Admin\TagController;
use MyCms\Http\Controller\Admin\UserController;
use MyCms\Http\Controller\Admin\VisitAdminController;
use MyCms\Http\Controller\AuthController;
use MyCms\Http\Controller\ContactController;
use MyCms\Http\Controller\PublicContentController;
use MyCms\Http\Controller\SetupController;
use MyCms\Http\Controller\SiteController;
use MyCms\Http\Controller\VisitController;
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
    $id = '{id:[0-9]+}';

    $app->get('/api/health', HealthAction::class);

    // Sito pubblico
    $app->get('/api/site', [SiteController::class, 'site']);
    $app->get('/api/resolve', [SiteController::class, 'resolve']);
    $app->get('/api/articles', [PublicContentController::class, 'articles']);
    $app->get("/api/articles/{$id}", [PublicContentController::class, 'article']);
    $app->get("/api/categories/{$id}", [PublicContentController::class, 'category']);
    $app->get('/api/tags/{slug:[a-z0-9-]+}', [PublicContentController::class, 'tag']);
    $app->get('/api/search', [PublicContentController::class, 'search']);
    $app->get('/api/contact/form-token', [ContactController::class, 'formToken']);
    $app->post('/api/contact', [ContactController::class, 'submit']);
    $app->get('/api/albums', [PublicContentController::class, 'albums']);
    $app->get('/api/albums/{slug:[a-z0-9-]+}', [PublicContentController::class, 'album']);
    $app->get('/api/visits', [VisitController::class, 'summary']);
    $app->post('/api/visits', [VisitController::class, 'record']);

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

    $app->group('/api/admin', function (RouteCollectorProxy $admin) use ($id): void {
        // CRUD standard: GET/POST sulla collezione, GET/PUT/DELETE sul singolo elemento.
        $resources = [
            'users' => UserController::class,
            'articles' => ArticleController::class,
            'categories' => CategoryController::class,
            'tags' => TagController::class,
            'menu-items' => MenuItemController::class,
            'blocks' => BlockController::class,
            'redirects' => RedirectController::class,
            'media' => MediaController::class,
            'albums' => AlbumController::class,
        ];
        foreach ($resources as $name => $controller) {
            $admin->get("/{$name}", [$controller, 'index']);
            $admin->post("/{$name}", [$controller, 'create']);
            $admin->get("/{$name}/{$id}", [$controller, 'show']);
            $admin->put("/{$name}/{$id}", [$controller, 'update']);
            $admin->delete("/{$name}/{$id}", [$controller, 'delete']);
        }

        $admin->post("/articles/{$id}/restore", [ArticleController::class, 'restore']);
        $admin->post("/articles/{$id}/duplicate", [ArticleController::class, 'duplicate']);
        $admin->put('/categories/tree', [CategoryController::class, 'tree']);
        $admin->put('/menu-items/tree', [MenuItemController::class, 'tree']);
        $admin->post("/tags/{$id}/merge", [TagController::class, 'merge']);
        $admin->post('/redirects/import', [RedirectController::class, 'import']);
        $admin->put("/albums/{$id}/photos", [AlbumController::class, 'photos']);
        $admin->get('/not-found', [RedirectController::class, 'notFound']);
        $admin->get('/settings', [SettingsController::class, 'show']);
        $admin->put('/settings', [SettingsController::class, 'update']);
        $admin->get('/audit-log', [AuditLogController::class, 'index']);
        $admin->get('/contact-messages', [ContactMessageController::class, 'index']);
        $admin->get("/contact-messages/{$id}", [ContactMessageController::class, 'show']);
        $admin->put("/contact-messages/{$id}", [ContactMessageController::class, 'update']);
        $admin->delete("/contact-messages/{$id}", [ContactMessageController::class, 'delete']);
        $admin->post("/contact-messages/{$id}/resend", [ContactMessageController::class, 'resend']);

        $admin->get('/visits', [VisitAdminController::class, 'index']);
        $admin->post('/visits/reset', [VisitAdminController::class, 'reset']);

        $admin->get('/system/migrations', [SystemController::class, 'migrations']);
        $admin->post('/system/migrate', [SystemController::class, 'migrate']);
        $admin->post('/system/media-variants', [SystemController::class, 'mediaVariants']);
    })->add(RequireAdminMiddleware::class);

    // Deve restare l'ultima rotta: ogni path non-API riceve la shell della SPA. Il lookahead esclude
    // /api, così un metodo qualsiasi su un path API inesistente risponde 404 e non 405.
    $app->get('/sitemap.xml', [SeoFilesAction::class, 'sitemap']);
    $app->get('/robots.txt', [SeoFilesAction::class, 'robots']);
    $app->get('/{path:(?!api(?:/|$)).*}', ShellAction::class);
    // Sottocartella senza slash finale ("/cms"): dopo aver tolto il prefisso il path è vuoto.
    $app->get('', ShellAction::class);
};
