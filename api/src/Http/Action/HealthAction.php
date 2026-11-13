<?php

declare(strict_types=1);

namespace MyCms\Http\Action;

use MyCms\Infrastructure\Database\ConnectionFactory;
use MyCms\Infrastructure\Database\DatabaseUnavailableException;
use PDOException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /api/health: 200 se l'applicazione risponde e il database (se configurato) è raggiungibile,
 * altrimenti 503.
 */
final readonly class HealthAction
{
    public function __construct(private ConnectionFactory $connections) {}

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $database = 'skipped';
        if ($this->connections->isConfigured()) {
            try {
                $this->connections->create()->query('SELECT 1');
                $database = 'ok';
            } catch (DatabaseUnavailableException|PDOException) {
                $database = 'error';
            }
        }

        $healthy = $database !== 'error';
        $response->getBody()->write(json_encode([
            'status' => $healthy ? 'ok' : 'error',
            'checks' => ['database' => $database],
        ], JSON_THROW_ON_ERROR));

        return $response
            ->withStatus($healthy ? 200 : 503)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store');
    }
}
