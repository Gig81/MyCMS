<?php

declare(strict_types=1);

namespace MyCms\Http\Middleware;

use MyCms\Application\Exception\ApiException;
use MyCms\Domain\User\User;
use MyCms\Http\Attr;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Protegge /api/admin/*: serve un utente con ruolo admin che abbia già cambiato la password
 * se gli era stato richiesto (A1).
 */
final class RequireAdminMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $user = $request->getAttribute(Attr::USER);
        if (!$user instanceof User) {
            throw ApiException::unauthorized();
        }
        if (!$user->isAdmin()) {
            throw ApiException::forbidden('forbidden', 'Serve il ruolo di amministratore.');
        }
        if ($user->mustChangePassword) {
            throw ApiException::forbidden('password-change-required', 'Devi cambiare la password prima di continuare.');
        }

        return $handler->handle($request);
    }
}
