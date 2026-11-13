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
     * Parametro ?sort=campo (crescente) o ?sort=-campo (decrescente), limitato ai campi ammessi.
     *
     * @param array<string, string> $allowed campo => colonna
     * @return array{0: string, 1: bool} campo e ordine decrescente
     */
    private static function sort(ServerRequestInterface $request, array $allowed, string $default): array
    {
        $value = $request->getQueryParams()['sort'] ?? $default;
        $value = \is_string($value) ? $value : $default;
        $field = ltrim($value, '-');
        if (!isset($allowed[$field])) {
            $value = $default;
            $field = ltrim($default, '-');
        }

        return [$field, str_starts_with($value, '-')];
    }

    /** Parametro booleano della query string ("1"/"true" e "0"/"false"); null se assente. */
    private static function queryBool(ServerRequestInterface $request, string $name): ?bool
    {
        $value = $request->getQueryParams()[$name] ?? null;

        return match ($value) {
            '1', 'true' => true,
            '0', 'false' => false,
            default => null,
        };
    }

    /** Parametro di testo della query string, ripulito e troncato. */
    private static function queryString(ServerRequestInterface $request, string $name, int $max = 200): string
    {
        $value = $request->getQueryParams()[$name] ?? '';

        return \is_string($value) ? mb_substr(trim($value), 0, $max) : '';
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
