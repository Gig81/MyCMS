<?php

declare(strict_types=1);

namespace MyCms\Http\Controller\Admin;

use MyCms\Http\Controller\RequestHelpers;
use MyCms\Http\Json;
use MyCms\Http\Pagination;
use MyCms\Infrastructure\Persistence\AuditLog;
use MyCms\Infrastructure\Persistence\Dates;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * GET /api/admin/audit-log (A15): dal più recente, filtri entity_type, entity_id e user_id.
 */
final readonly class AuditLogController
{
    use RequestHelpers;

    public function __construct(private AuditLog $audit) {}

    public function index(Request $request, Response $response): Response
    {
        $pagination = Pagination::fromRequest($request, 50);
        $query = $request->getQueryParams();
        $filters = [];
        foreach (['entity_id', 'user_id'] as $name) {
            $value = filter_var($query[$name] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($value !== false) {
                $filters[$name] = $value;
            }
        }
        $type = self::queryString($request, 'entity_type', 50);
        if ($type !== '') {
            $filters['entity_type'] = $type;
        }
        [$rows, $total] = $this->audit->search($filters, $pagination->page, $pagination->perPage);

        return Json::paginated($response, array_map(static fn(array $r): array => [
            'id' => $r['id'],
            'user_id' => $r['user_id'],
            'username' => $r['username'],
            'action' => $r['action'],
            'entity_type' => $r['entity_type'],
            'entity_id' => $r['entity_id'],
            'created_at' => Dates::toApi($r['created_at']),
        ], $rows), $pagination, $total);
    }
}
