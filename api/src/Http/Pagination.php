<?php

declare(strict_types=1);

namespace MyCms\Http;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Parametri ?page=&per_page= (§7), con limiti per evitare pagine enormi.
 */
final readonly class Pagination
{
    public const MAX_PER_PAGE = 100;

    private function __construct(
        public int $page,
        public int $perPage,
    ) {}

    public static function fromRequest(ServerRequestInterface $request, int $defaultPerPage = 20): self
    {
        $query = $request->getQueryParams();
        $page = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $perPage = filter_var($query['per_page'] ?? $defaultPerPage, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_PER_PAGE]]);

        return new self($page === false ? 1 : $page, $perPage === false ? $defaultPerPage : $perPage);
    }
}
