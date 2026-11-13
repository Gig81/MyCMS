<?php

declare(strict_types=1);

namespace MyCms\Http\Presenter;

use MyCms\Domain\User\User;
use MyCms\Infrastructure\Persistence\Dates;

/**
 * Rappresentazione JSON di un utente (schema User di openapi.yaml). Mai l'hash della password.
 */
final class UserPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function present(User $user): array
    {
        return [
            'id' => $user->id,
            'username' => $user->username,
            'email' => $user->email,
            'display_name' => $user->displayName,
            'role' => $user->role->value,
            'is_blocked' => $user->isBlocked,
            'must_change_password' => $user->mustChangePassword,
            'last_login_at' => Dates::toApi($user->lastLoginAt),
            'created_at' => Dates::toApi($user->createdAt),
            'updated_at' => Dates::toApi($user->updatedAt),
        ];
    }

    /**
     * Versione ridotta per il sito pubblico e /api/auth/me: niente stato amministrativo.
     *
     * @return array<string, mixed>
     */
    public static function presentCurrent(User $user): array
    {
        return [
            'id' => $user->id,
            'username' => $user->username,
            'email' => $user->email,
            'display_name' => $user->displayName,
            'role' => $user->role->value,
            'must_change_password' => $user->mustChangePassword,
        ];
    }
}
