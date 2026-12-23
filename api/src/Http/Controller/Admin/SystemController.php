<?php

declare(strict_types=1);

namespace MyCms\Http\Controller\Admin;

use MyCms\Application\Media\VariantBackfill;
use MyCms\Http\Controller\RequestHelpers;
use MyCms\Http\Json;
use MyCms\Infrastructure\Database\Migrator;
use MyCms\Infrastructure\Media\MediaStorage;
use MyCms\Infrastructure\Persistence\AuditLog;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * /api/admin/system/*: migrazioni senza SSH (S3) e completamento delle varianti delle immagini (M4).
 */
final readonly class SystemController
{
    use RequestHelpers;

    public function __construct(
        private Migrator $migrator,
        private AuditLog $audit,
        private MediaStorage $media,
        private VariantBackfill $variants,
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

        $this->media->refreshHtaccess();

        return Json::respond($response, ['applied' => $applied, 'migrations' => $this->migrator->status()]);
    }

    /** POST /api/admin/system/media-variants: un lotto di varianti mancanti; da ripetere finché remaining > 0. */
    public function mediaVariants(Request $request, Response $response): Response
    {
        return Json::respond($response, $this->variants->run(self::requireUser($request)->id));
    }
}
