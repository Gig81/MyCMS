<?php

declare(strict_types=1);

namespace MyCms\Http\Middleware;

use MyCms\Config;
use MyCms\Infrastructure\Maintenance;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Lancia la manutenzione oraria dopo aver gestito la richiesta (niente cron sull'hosting, §3).
 * Disattivata nei test, che la eseguono esplicitamente.
 */
final readonly class MaintenanceMiddleware implements MiddlewareInterface
{
    public function __construct(
        private Maintenance $maintenance,
        private Config $config,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        if (!$this->config->isTest()) {
            $this->maintenance->runIfDue();
        }

        return $response;
    }
}
