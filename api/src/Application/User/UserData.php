<?php

declare(strict_types=1);

namespace MyCms\Application\User;

use MyCms\Domain\User\Role;

/**
 * Dati di un utente in creazione o modifica. La password è facoltativa in modifica
 * (stringa vuota = invariata).
 */
final readonly class UserData
{
    public function __construct(
        public string $username,
        public string $email,
        public string $displayName,
        public Role $role,
        public bool $isBlocked,
        public bool $mustChangePassword,
        public string $password,
    ) {}

    public function withRole(Role $role): self
    {
        return new self($this->username, $this->email, $this->displayName, $role, $this->isBlocked, $this->mustChangePassword, $this->password);
    }
}
