<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use DateTimeImmutable;
use MyCms\Domain\User\Role;
use MyCms\Domain\User\User;
use MyCms\Infrastructure\Database\Database;

final readonly class UserRepository
{
    private const COLUMNS = 'id, username, email, display_name, password_hash, role, is_blocked, must_change_password, last_login_at, created_at, updated_at';

    /** Ordinamenti ammessi nell'elenco admin: parametro → colonna. */
    public const SORTS = [
        'username' => 'username',
        'email' => 'email',
        'created_at' => 'created_at',
        'last_login_at' => 'last_login_at',
    ];

    public function __construct(private Database $db) {}

    public function find(int $id): ?User
    {
        return $this->hydrate($this->db->fetch('SELECT ' . self::COLUMNS . ' FROM users WHERE id = ?', [$id]));
    }

    /** Cerca per username o, se contiene "@", per email (confronto case-insensitive). */
    public function findByLogin(string $login): ?User
    {
        $column = str_contains($login, '@') ? 'email' : 'username';

        return $this->hydrate($this->db->fetch(
            'SELECT ' . self::COLUMNS . " FROM users WHERE {$column} = ?",
            [mb_strtolower($login)],
        ));
    }

    public function findByEmail(string $email): ?User
    {
        return $this->hydrate($this->db->fetch('SELECT ' . self::COLUMNS . ' FROM users WHERE email = ?', [mb_strtolower($email)]));
    }

    public function usernameExists(string $username, ?int $exceptId = null): bool
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM users WHERE username = ? AND id <> ?', [$username, $exceptId ?? 0]) > 0;
    }

    public function emailExists(string $email, ?int $exceptId = null): bool
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?', [$email, $exceptId ?? 0]) > 0;
    }

    public function adminExists(): bool
    {
        return (int) $this->db->fetchValue("SELECT COUNT(*) FROM users WHERE role = 'admin'") > 0;
    }

    public function countActiveAdmins(?int $exceptId = null): int
    {
        return (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_blocked = 0 AND id <> ?",
            [$exceptId ?? 0],
        );
    }

    /**
     * @param array{username: string, email: string, display_name: string, password_hash: string, role: Role, is_blocked?: bool, must_change_password?: bool} $data
     */
    public function insert(array $data, DateTimeImmutable $now): int
    {
        return $this->db->insert('users', [
            'username' => $data['username'],
            'email' => $data['email'],
            'display_name' => $data['display_name'],
            'password_hash' => $data['password_hash'],
            'role' => $data['role']->value,
            'is_blocked' => $data['is_blocked'] ?? false,
            'must_change_password' => $data['must_change_password'] ?? false,
            'created_at' => Dates::toDb($now),
            'updated_at' => Dates::toDb($now),
        ]);
    }

    /**
     * @param array<string, string|bool|Role|null> $changes colonna => valore
     */
    public function update(int $id, array $changes, DateTimeImmutable $now): void
    {
        $values = [];
        foreach ($changes as $column => $value) {
            $values[$column] = $value instanceof Role ? $value->value : $value;
        }
        $values['updated_at'] = Dates::toDb($now);
        $this->db->update('users', $id, $values);
    }

    public function touchLastLogin(int $id, DateTimeImmutable $now): void
    {
        $this->db->execute('UPDATE users SET last_login_at = ? WHERE id = ?', [Dates::toDb($now), $id]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM users WHERE id = ?', [$id]);
    }

    /**
     * @return array{0: list<User>, 1: int} utenti della pagina e totale
     */
    public function search(string $query, ?Role $role, string $sort, bool $descending, int $page, int $perPage): array
    {
        $where = [];
        $params = [];
        if ($query !== '') {
            // Con i prepared statement nativi un segnaposto con nome non si può ripetere.
            $where[] = '(username LIKE :q1 OR email LIKE :q2 OR display_name LIKE :q3)';
            $like = '%' . addcslashes($query, '%_\\') . '%';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like];
        }
        if ($role !== null) {
            $where[] = 'role = :role';
            $params['role'] = $role->value;
        }
        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $column = self::SORTS[$sort] ?? 'username';
        $direction = $descending ? 'DESC' : 'ASC';

        $total = (int) $this->db->fetchValue("SELECT COUNT(*) FROM users {$whereSql}", $params);
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . " FROM users {$whereSql} ORDER BY {$column} {$direction}, id ASC LIMIT :limit OFFSET :offset",
            $params + ['limit' => $perPage, 'offset' => ($page - 1) * $perPage],
        );

        return [array_values(array_filter(array_map($this->hydrate(...), $rows))), $total];
    }

    /**
     * @param array<string, mixed>|null $row
     */
    private function hydrate(?array $row): ?User
    {
        if ($row === null) {
            return null;
        }

        return new User(
            id: (int) $row['id'],
            username: (string) $row['username'],
            email: (string) $row['email'],
            displayName: (string) $row['display_name'],
            passwordHash: (string) $row['password_hash'],
            role: Role::from((string) $row['role']),
            isBlocked: (bool) $row['is_blocked'],
            mustChangePassword: (bool) $row['must_change_password'],
            lastLoginAt: Dates::fromDb($row['last_login_at']),
            createdAt: Dates::fromDb($row['created_at']) ?? new DateTimeImmutable('@0'),
            updatedAt: Dates::fromDb($row['updated_at']) ?? new DateTimeImmutable('@0'),
        );
    }
}
