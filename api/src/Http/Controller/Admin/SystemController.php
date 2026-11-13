<?php

declare(strict_types=1);

namespace MyCms\Http\Controller\Admin;

use MyCms\Http\Controller\RequestHelpers;
use MyCms\Http\Json;
use MyCms\Infrastructure\Database\Migrator;
use MyCms\Infrastructure\Persistence\AuditLog;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * /api/admin/system/*: migrazioni senza SSH (S3).
 */
final readonly class SystemController
{
    use RequestHelpers;

    public function __construct(
        private Migrator $migrator,
        private AuditLog $audit,
    ) {}

    public function migrations(Request $request, Response $response): Response
    {
        return Json::respond($response, ['migrations' => $this->migrator->status()]);
    }

    public function migrate(Request $request, Response $response): Response
    {
        $applied = $this->migrator->migrate();
        if ($applied !== []) {
            $this->audit->record(self::requireUser($request)->id, 'migrate', 'system');
        }

        return Json::respond($response, ['applied' => $applied, 'migrations' => $this->migrator->status()]);
    }
}
