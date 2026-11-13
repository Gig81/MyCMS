<?php

declare(strict_types=1);

namespace MyCms\Application\User;

use MyCms\Application\Exception\ApiException;
use MyCms\Application\Exception\ValidationException;
use MyCms\Domain\Clock;
use MyCms\Domain\User\PasswordPolicy;
use MyCms\Domain\User\Role;
use MyCms\Domain\User\User;
use MyCms\Infrastructure\Database\Database;
use MyCms\Infrastructure\Persistence\AuditLog;
use MyCms\Infrastructure\Persistence\SessionRepository;
use MyCms\Infrastructure\Persistence\UserRepository;
use MyCms\Infrastructure\Security\PasswordHasher;

/**
 * Gestione degli utenti (A12): un admin non può eliminare, bloccare o declassare se stesso, e deve
 * sempre restare almeno un admin attivo (non bloccato). Ogni modifica va in audit_log (A15).
 */
final readonly class UserService
{
    public function __construct(
        private UserRepository $users,
        private SessionRepository $sessions,
        private PasswordHasher $hasher,
        private PasswordPolicy $policy,
        private AuditLog $audit,
        private Database $db,
        private Clock $clock,
    ) {}

    public function create(UserData $data, ?int $actorId): User
    {
        $this->assertUnique($data, null);
        $this->assertPassword($data);

        $id = $this->db->transaction(function () use ($data, $actorId): int {
            $id = $this->users->insert([
                'username' => $data->username,
                'email' => $data->email,
                'display_name' => $data->displayName,
                'password_hash' => $this->hasher->hash($data->password),
                'role' => $data->role,
                'is_blocked' => $data->isBlocked,
                'must_change_password' => $data->mustChangePassword,
            ], $this->clock->now());
            $this->audit->record($actorId, 'create', 'user', $id);

            return $id;
        });

        return $this->users->find($id) ?? throw new \LogicException('Utente appena creato non trovato.');
    }

    public function update(int $id, UserData $data, User $actor): User
    {
        $user = $this->users->find($id) ?? throw ApiException::notFound('Utente non trovato.');
        $this->assertUnique($data, $id);
        if ($data->password !== '') {
            $this->assertPassword($data);
        }

        if ($user->id === $actor->id) {
            if ($data->role !== Role::Admin) {
                throw ApiException::conflict('self-demotion', 'Non puoi togliere a te stesso il ruolo di amministratore.');
            }
            if ($data->isBlocked) {
                throw ApiException::conflict('self-block', 'Non puoi bloccare il tuo account.');
            }
        }
        $staysActiveAdmin = $data->role === Role::Admin && !$data->isBlocked;
        if ($user->isActiveAdmin() && !$staysActiveAdmin && $this->users->countActiveAdmins($user->id) === 0) {
            throw ApiException::conflict('last-admin', 'Deve restare almeno un amministratore attivo.');
        }

        $changes = [
            'username' => $data->username,
            'email' => $data->email,
            'display_name' => $data->displayName,
            'role' => $data->role,
            'is_blocked' => $data->isBlocked,
            'must_change_password' => $data->mustChangePassword,
        ];
        if ($data->password !== '') {
            $changes['password_hash'] = $this->hasher->hash($data->password);
        }

        $this->db->transaction(function () use ($user, $changes, $data, $actor): void {
            $this->users->update($user->id, $changes, $this->clock->now());
            // Utente bloccato o password cambiata da un admin: le sue sessioni vanno chiuse.
            if ($data->isBlocked || ($data->password !== '' && $user->id !== $actor->id)) {
                $this->sessions->deleteForUser($user->id);
            }
            $this->audit->record($actor->id, 'update', 'user', $user->id);
        });

        return $this->users->find($user->id) ?? throw ApiException::notFound('Utente non trovato.');
    }

    public function delete(int $id, User $actor): void
    {
        $user = $this->users->find($id) ?? throw ApiException::notFound('Utente non trovato.');
        if ($user->id === $actor->id) {
            throw ApiException::conflict('self-delete', 'Non puoi eliminare il tuo account.');
        }
        if ($user->isActiveAdmin() && $this->users->countActiveAdmins($user->id) === 0) {
            throw ApiException::conflict('last-admin', 'Deve restare almeno un amministratore attivo.');
        }

        $this->db->transaction(function () use ($user, $actor): void {
            $this->users->delete($user->id);
            $this->audit->record($actor->id, 'delete', 'user', $user->id);
        });
    }

    private function assertUnique(UserData $data, ?int $exceptId): void
    {
        $errors = [];
        if ($this->users->usernameExists($data->username, $exceptId)) {
            $errors['username'] = 'Username già in uso.';
        }
        if ($this->users->emailExists($data->email, $exceptId)) {
            $errors['email'] = 'Email già in uso.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }

    private function assertPassword(UserData $data): void
    {
        $error = $this->policy->check($data->password, $data->username, $data->email);
        if ($error !== null) {
            throw ValidationException::field('password', $error);
        }
    }
}
