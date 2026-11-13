<?php

declare(strict_types=1);

namespace MyCms\Http;

use Psr\Http\Message\ResponseInterface;

final class Json
{
    public static function respond(ResponseInterface $response, mixed $data, int $status = 200): ResponseInterface
    {
        $response->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
    }

    public static function noContent(ResponseInterface $response): ResponseInterface
    {
        return $response->withStatus(204);
    }

    /**
     * Risposta paginata: { data, meta: { page, per_page, total } } (§7).
     *
     * @param list<mixed> $items
     */
    public static function paginated(ResponseInterface $response, array $items, Pagination $pagination, int $total): ResponseInterface
    {
        return self::respond($response, [
            'data' => $items,
            'meta' => ['page' => $pagination->page, 'per_page' => $pagination->perPage, 'total' => $total],
        ]);
    }
}
