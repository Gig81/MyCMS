<?php

declare(strict_types=1);

namespace MyCms\Application\Auth;

use MyCms\Application\Exception\ApiException;
use MyCms\Application\Exception\ValidationException;
use MyCms\Domain\Clock;
use MyCms\Domain\User\PasswordPolicy;
use MyCms\Domain\User\User;
use MyCms\Infrastructure\Persistence\AuditLog;
use MyCms\Infrastructure\Persistence\SessionRepository;
use MyCms\Infrastructure\Persistence\UserRepository;
use MyCms\Infrastructure\Security\PasswordHasher;
use Psr\Log\LoggerInterface;

/**
 * Login, logout e cambio password (P11, A1, §9.1).
 */
final readonly class AuthService
{
    public function __construct(
        private UserRepository $users,
        private SessionRepository $sessions,
        private PasswordHasher $hasher,
        private PasswordPolicy $policy,
        private LoginRateLimiter $rateLimiter,
        private AuditLog $audit,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return array{user: User, csrf_token: string}
     */
    public function login(string $login, string $password, string $ip, Session $session): array
    {
        $login = mb_strtolower(trim($login));
        $this->rateLimiter->check($ip, $login);

        $user = $this->users->findByLogin($login);
        if ($user === null) {
            $this->hasher->verifyDummy($password);
        }
        if ($user === null || !$this->hasher->verify($password, $user->passwordHash)) {
            $this->rateLimiter->record($ip, $login, false);
            $this->logger->notice('Login fallito', ['login' => $login]);

            throw new ApiException(401, 'invalid-credentials', 'Accesso non riuscito', 'Username o password non corretti.');
        }
        if ($user->isBlocked) {
            $this->rateLimiter->record($ip, $login, false);

            throw ApiException::forbidden('account-blocked', 'L\'account è bloccato.');
        }

        $this->rateLimiter->record($ip, $login, true);
        $now = $this->clock->now();
        $this->users->touchLastLogin($user->id, $now);
        if ($this->hasher->needsRehash($user->passwordHash)) {
            $this->users->update($user->id, ['password_hash' => $this->hasher->hash($password)], $now);
        }
        $csrf = $session->login($user->id);
        $this->logger->info('Login riuscito', ['user_id' => $user->id]);

        return ['user' => $this->users->find($user->id) ?? $user, 'csrf_token' => $csrf];
    }

    public function logout(Session $session): void
    {
        $session->destroy();
    }

    /**
     * Cambio della propria password: chiude le altre sessioni dell'utente e rigenera quella corrente.
     *
     * @return string nuovo token CSRF
     */
    public function changePassword(User $user, string $current, string $new, Session $session): string
    {
        if (!$this->hasher->verify($current, $user->passwordHash)) {
            throw ValidationException::field('current_password', 'Password attuale non corretta.');
        }
        $error = $this->policy->check($new, $user->username, $user->email);
        if ($error !== null) {
            throw ValidationException::field('new_password', $error);
        }
        if ($this->hasher->verify($new, $user->passwordHash)) {
            throw ValidationException::field('new_password', 'La nuova password deve essere diversa da quella attuale.');
        }

        $this->users->update($user->id, [
            'password_hash' => $this->hasher->hash($new),
            'must_change_password' => false,
        ], $this->clock->now());
        $this->sessions->deleteForUser($user->id, $session->storedId());
        $this->audit->record($user->id, 'password_change', 'user', $user->id);

        return $session->login($user->id);
    }
}
