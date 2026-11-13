<?php

declare(strict_types=1);

namespace MyCms\Domain\User;

use DateTimeImmutable;

final readonly class User
{
    public function __construct(
        public int $id,
        public string $username,
        public string $email,
        public string $displayName,
        public string $passwordHash,
        public Role $role,
        public bool $isBlocked,
        public bool $mustChangePassword,
        public ?DateTimeImmutable $lastLoginAt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    /** Admin in grado di accedere: conta per la regola "deve restare almeno un admin" (A12). */
    public function isActiveAdmin(): bool
    {
        return $this->isAdmin() && !$this->isBlocked;
    }
}
