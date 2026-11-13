<?php

declare(strict_types=1);

namespace MyCms\Http;

use MyCms\Application\User\UserData;
use MyCms\Domain\User\Role;

/**
 * Lettura dei dati utente dal corpo JSON (formato dei campi; unicità e regole di dominio sono
 * nel servizio applicativo).
 */
final class UserInput
{
    public static function read(Input $input, bool $passwordRequired, Role $defaultRole = Role::Registered, bool $defaultMustChange = false): UserData
    {
        $username = mb_strtolower($input->string('username', max: 50, min: 3));
        if ($username !== '' && !$input->hasError('username') && preg_match('/^[a-z0-9][a-z0-9._-]*$/', $username) !== 1) {
            $input->error('username', 'Solo lettere minuscole, cifre, punto, trattino e underscore; deve iniziare con una lettera o una cifra.');
        }
        $email = $input->email('email');
        $displayName = $input->string('display_name', required: false, max: 100);
        $role = $input->has('role') ? $input->enum('role', Role::class) : $defaultRole;
        $isBlocked = $input->bool('is_blocked');
        $mustChange = $input->bool('must_change_password', $defaultMustChange);
        $password = $input->password('password', $passwordRequired);
        $input->validate();

        return new UserData(
            username: $username,
            email: $email,
            displayName: $displayName !== '' ? $displayName : $username,
            role: $role ?? $defaultRole,
            isBlocked: $isBlocked,
            mustChangePassword: $mustChange,
            password: $password,
        );
    }
}
