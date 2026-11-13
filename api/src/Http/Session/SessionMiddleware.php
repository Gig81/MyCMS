<?php

declare(strict_types=1);

namespace MyCms\Http\Session;

use DateTimeImmutable;
use MyCms\Application\Auth\Session;
use MyCms\Config;
use MyCms\Domain\Clock;
use MyCms\Http\Attr;
use MyCms\Http\BasePath;
use MyCms\Infrastructure\Persistence\SessionRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Carica la sessione dal cookie e la salva su DB a fine richiesta (§9.1):
 * - cookie HttpOnly, SameSite=Lax, Secure se il client usa HTTPS, path = cartella di installazione;
 * - scadenza per inattività di 2 ore e assoluta di 7 giorni;
 * - id sconosciuti o scaduti non vengono mai riusati (equivalente di use_strict_mode=1);
 * - nel DB c'è solo l'hash del valore del cookie.
 */
final readonly class SessionMiddleware implements MiddlewareInterface
{
    public const IDLE_TIMEOUT = 2 * 3600;
    public const ABSOLUTE_TIMEOUT = 7 * 86400;
    /** Aggiorna last_activity al più una volta al minuto, per non scrivere a ogni richiesta. */
    private const TOUCH_INTERVAL = 60;
    private const CREATED_KEY = '_created';

    public function __construct(
        private SessionRepository $sessions,
        private Clock $clock,
        private Config $config,
        private BasePath $basePath,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $now = $this->clock->now();
        $cookieName = $this->cookieName();
        $cookie = $request->getCookieParams()[$cookieName] ?? null;
        $hadCookie = \is_string($cookie);

        [$session, $lastActivity] = $this->load(\is_string($cookie) ? $cookie : '', $now);

        $response = $handler->handle($request->withAttribute(Attr::SESSION, $session));

        $secure = $request->getAttribute(Attr::HTTPS) === true;
        $ip = (string) $request->getAttribute(Attr::CLIENT_IP, '');
        $userAgent = $request->getHeaderLine('User-Agent');
        $oldId = $session->storedId();

        if ($session->isDestroyed()) {
            if ($oldId !== null) {
                $this->sessions->delete($oldId);
            }

            return $hadCookie ? $response->withAddedHeader('Set-Cookie', $this->cookie('', $secure, expire: true)) : $response;
        }

        if ($oldId === null || $session->isRegenerated()) {
            if (!$session->isDirty()) {
                // Sessione nuova e vuota: nessun salvataggio. Se il cookie era scaduto, lo si cancella.
                return $hadCookie ? $response->withAddedHeader('Set-Cookie', $this->cookie('', $secure, expire: true)) : $response;
            }
            if ($oldId !== null) {
                $this->sessions->delete($oldId);
            }
            $token = bin2hex(random_bytes(32));
            $this->sessions->save(self::hash($token), $this->encode($session), $session->userId(), $ip, $userAgent, $now);

            return $response->withAddedHeader('Set-Cookie', $this->cookie($token, $secure));
        }

        if ($session->isDirty() || $lastActivity === null || $now->getTimestamp() - $lastActivity->getTimestamp() >= self::TOUCH_INTERVAL) {
            $this->sessions->save($oldId, $this->encode($session), $session->userId(), $ip, $userAgent, $now);
        }

        return $response;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * @return array{0: Session, 1: DateTimeImmutable|null}
     */
    private function load(string $token, DateTimeImmutable $now): array
    {
        if (preg_match('/^[a-f0-9]{64}$/', $token) === 1) {
            $id = self::hash($token);
            $row = $this->sessions->find($id);
            if ($row !== null) {
                $data = json_decode($row['data'], true);
                $data = \is_array($data) ? $data : [];
                $created = \is_int($data[self::CREATED_KEY] ?? null) ? $data[self::CREATED_KEY] : 0;
                $idle = $now->getTimestamp() - $row['last_activity']->getTimestamp();
                if ($idle < self::IDLE_TIMEOUT && $now->getTimestamp() - $created < self::ABSOLUTE_TIMEOUT) {
                    /** @var array<string, mixed> $data */
                    return [new Session($id, $data, $row['user_id'], $created), $row['last_activity']];
                }
                $this->sessions->delete($id);
            }
        }

        $created = $now->getTimestamp();

        return [new Session(null, [self::CREATED_KEY => $created], null, $created), null];
    }

    private function encode(Session $session): string
    {
        return json_encode([self::CREATED_KEY => $session->createdAt()] + $session->data(), JSON_THROW_ON_ERROR);
    }

    private function cookieName(): string
    {
        $name = $this->config->get('SESSION_NAME', 'mycms_sid');

        return preg_match('/^[A-Za-z0-9_]{1,64}$/', $name) === 1 ? $name : 'mycms_sid';
    }

    private function cookie(string $value, bool $secure, bool $expire = false): string
    {
        $parts = [
            $this->cookieName() . '=' . $value,
            'Path=' . ($this->basePath->value === '' ? '/' : $this->basePath->value . '/'),
            'HttpOnly',
            'SameSite=Lax',
        ];
        if ($secure) {
            $parts[] = 'Secure';
        }
        if ($expire) {
            $parts[] = 'Max-Age=0';
            $parts[] = 'Expires=Thu, 01 Jan 1970 00:00:00 GMT';
        }

        return implode('; ', $parts);
    }
}
