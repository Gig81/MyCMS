<?php

declare(strict_types=1);

namespace MyCms\Http\Controller;

use LogicException;
use MyCms\Application\Auth\Session;
use MyCms\Application\Exception\ApiException;
use MyCms\Domain\User\User;
use MyCms\Http\Attr;
use Psr\Http\Message\ServerRequestInterface;

trait RequestHelpers
{
    private static function session(ServerRequestInterface $request): Session
    {
        $session = $request->getAttribute(Attr::SESSION);
        if (!$session instanceof Session) {
            throw new LogicException('SessionMiddleware non registrato.');
        }

        return $session;
    }

    private static function currentUser(ServerRequestInterface $request): ?User
    {
        $user = $request->getAttribute(Attr::USER);

        return $user instanceof User ? $user : null;
    }

    private static function requireUser(ServerRequestInterface $request): User
    {
        return self::currentUser($request) ?? throw ApiException::unauthorized();
    }

    private static function clientIp(ServerRequestInterface $request): string
    {
        $ip = $request->getAttribute(Attr::CLIENT_IP);

        return \is_string($ip) ? $ip : '';
    }

    /**
     * @param array<string, mixed> $args
     */
    private static function intArg(array $args, string $name): int
    {
        $value = $args[$name] ?? null;
        $id = \is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;

        return $id === false ? throw ApiException::notFound() : $id;
    }
}
