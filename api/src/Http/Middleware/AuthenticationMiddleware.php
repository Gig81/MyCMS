<?php

declare(strict_types=1);

namespace MyCms\Http\Middleware;

use MyCms\Application\Auth\Session;
use MyCms\Http\Attr;
use MyCms\Infrastructure\Logging\RequestContext;
use MyCms\Infrastructure\Persistence\UserRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Carica l'utente della sessione. Se nel frattempo è stato eliminato o bloccato, la sessione
 * viene chiusa.
 */
final readonly class AuthenticationMiddleware implements MiddlewareInterface
{
    public function __construct(
        private UserRepository $users,
        private RequestContext $context,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $session = $request->getAttribute(Attr::SESSION);
        $user = null;
        if ($session instanceof Session && $session->userId() !== null) {
            $user = $this->users->find($session->userId());
            if ($user === null || $user->isBlocked) {
                $session->destroy();
                $user = null;
            }
        }
        $this->context->userId = $user?->id;

        return $handler->handle($request->withAttribute(Attr::USER, $user));
    }
}
