<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Admin;

use MyCms\Domain\User\Role;
use MyCms\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class UserAdminTest extends IntegrationTestCase
{
    #[Test]
    public function creaUnUtenteCheDeveCambiareLaPasswordEScriveLAudit(): void
    {
        $admin = $this->loginAsAdmin();

        $response = $this->request('POST', '/api/admin/users', [
            'username' => 'Mario',
            'email' => 'Mario@Example.com',
            'password' => 'Password-iniziale-di-mario',
        ])->assertStatus(201);

        self::assertSame('mario', $response->get('username'));
        self::assertSame('mario@example.com', $response->get('email'));
        self::assertSame('mario', $response->get('display_name'));
        self::assertSame('registered', $response->get('role'));
        self::assertTrue($response->get('must_change_password'));
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', (string) $response->get('created_at'));
        self::assertSame(
            ['user_id' => $admin->id, 'action' => 'create', 'entity_type' => 'user', 'entity_id' => $response->get('id')],
            $this->db()->fetch('SELECT user_id, action, entity_type, entity_id FROM audit_log'),
        );
    }

    #[Test]
    public function rifiutaDuplicatiEDatiNonValidi(): void
    {
        $this->loginAsAdmin();
        $this->createUser('mario');

        $duplicate = $this->request('POST', '/api/admin/users', [
            'username' => 'mario', 'email' => 'mario@example.com', 'password' => 'Password-iniziale-di-mario',
        ])->assertProblem(422, 'validation');
        self::assertSame(['username', 'email'], array_keys((array) $duplicate->get('errors')));

        $invalid = $this->request('POST', '/api/admin/users', [
            'username' => 'no spazi!', 'email' => 'non-una-email', 'role' => 'superuser', 'password' => 'corta',
        ])->assertProblem(422, 'validation');
        self::assertSame(['username', 'email', 'role'], array_keys((array) $invalid->get('errors')));

        $this->request('POST', '/api/admin/users', ['username' => "a\r\nb", 'email' => 'x@example.com', 'password' => 'Password-iniziale-di-mario'])
            ->assertProblem(422, 'validation');
    }

    #[Test]
    public function elencoPaginatoConFiltriEOrdinamento(): void
    {
        $this->loginAsAdmin();
        foreach (['carla', 'bruno', 'anna', 'dario'] as $name) {
            $this->createUser($name);
        }

        $page = $this->request('GET', '/api/admin/users?per_page=2&page=2&sort=-username')->assertStatus(200);
        self::assertSame(['page' => 2, 'per_page' => 2, 'total' => 5], $page->get('meta'));
        self::assertSame(['bruno', 'anna'], array_column((array) $page->get('data'), 'username'));

        $admins = $this->request('GET', '/api/admin/users?role=admin')->assertStatus(200);
        self::assertSame(['admin'], array_column((array) $admins->get('data'), 'username'));

        $search = $this->request('GET', '/api/admin/users?q=ar')->assertStatus(200);
        self::assertSame(['carla', 'dario'], array_column((array) $search->get('data'), 'username'));

        // I caratteri jolly di LIKE vengono cercati alla lettera.
        self::assertSame(0, $this->request('GET', '/api/admin/users?q=' . rawurlencode('%'))->get('meta.total'));
    }

    #[Test]
    public function modificaBloccaEChiudeLeSessioniDellUtente(): void
    {
        $this->loginAsAdmin();
        $mario = $this->createUser('mario');
        $this->db()->execute("INSERT INTO sessions (id, user_id, data, last_activity) VALUES ('s1', ?, '{}', ?)", [$mario->id, '2026-11-12 10:00:00']);

        $response = $this->request('PUT', "/api/admin/users/{$mario->id}", [
            'username' => 'mario', 'email' => 'mario@example.com', 'display_name' => 'Mario Rossi', 'role' => 'registered', 'is_blocked' => true,
        ])->assertStatus(200);

        self::assertTrue($response->get('is_blocked'));
        self::assertSame('Mario Rossi', $response->get('display_name'));
        self::assertSame(0, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM sessions WHERE user_id = ?', [$mario->id]));
    }

    #[Test]
    public function laPasswordInModificaEFacoltativa(): void
    {
        $this->loginAsAdmin();
        $mario = $this->createUser('mario');
        $hash = $this->db()->fetchValue('SELECT password_hash FROM users WHERE id = ?', [$mario->id]);

        $this->request('PUT', "/api/admin/users/{$mario->id}", ['username' => 'mario', 'email' => 'mario@example.com', 'role' => 'registered'])
            ->assertStatus(200);
        self::assertSame($hash, $this->db()->fetchValue('SELECT password_hash FROM users WHERE id = ?', [$mario->id]));

        $this->request('PUT', "/api/admin/users/{$mario->id}", ['username' => 'mario', 'email' => 'mario@example.com', 'role' => 'registered', 'password' => 'Nuova-password-di-mario'])
            ->assertStatus(200);
        $this->logout();
        $this->login('mario', 'Nuova-password-di-mario')->assertStatus(200);
    }

    #[Test]
    public function unAdminNonPuoDeclassareBloccareOEliminareSeStesso(): void
    {
        $admin = $this->loginAsAdmin();
        $this->createAdmin('altro');
        $self = ['username' => 'admin', 'email' => 'admin@example.com'];

        $this->request('PUT', "/api/admin/users/{$admin->id}", $self + ['role' => 'registered'])->assertProblem(409, 'self-demotion');
        $this->request('PUT', "/api/admin/users/{$admin->id}", $self + ['role' => 'admin', 'is_blocked' => true])->assertProblem(409, 'self-block');
        $this->request('DELETE', "/api/admin/users/{$admin->id}")->assertProblem(409, 'self-delete');

        $this->request('PUT', "/api/admin/users/{$admin->id}", $self + ['role' => 'admin', 'display_name' => 'Capo'])->assertStatus(200);
    }

    #[Test]
    public function siPuoDeclassareOBloccareUnAltroAdminPercheResteLAdminCorrente(): void
    {
        $this->createAdmin('vecchio');
        $this->loginAsAdmin();
        $old = $this->db()->fetchValue("SELECT id FROM users WHERE username = 'vecchio'");

        $this->request('PUT', "/api/admin/users/{$old}", ['username' => 'vecchio', 'email' => 'vecchio@example.com', 'role' => 'registered'])
            ->assertStatus(200);
        $this->request('PUT', "/api/admin/users/{$old}", ['username' => 'vecchio', 'email' => 'vecchio@example.com', 'role' => 'admin', 'is_blocked' => true])
            ->assertStatus(200);

        // Resta un solo admin attivo: quello corrente, che non può né declassarsi né bloccarsi
        // (la regola "almeno un admin attivo" è garantita anche dal controllo nel servizio).
        self::assertSame(1, (int) $this->db()->fetchValue("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_blocked = 0"));
    }

    #[Test]
    public function unAdminBloccatoSiPuoEliminare(): void
    {
        $this->loginAsAdmin();
        $other = $this->createAdmin('altro', ['is_blocked' => true]);
        self::assertSame(Role::Admin, $other->role);

        $this->request('DELETE', "/api/admin/users/{$other->id}")->assertStatus(204);
        $this->request('GET', "/api/admin/users/{$other->id}")->assertStatus(404);
    }

    #[Test]
    public function eliminaUnUtente(): void
    {
        $this->loginAsAdmin();
        $mario = $this->createUser('mario');

        $this->request('DELETE', "/api/admin/users/{$mario->id}")->assertStatus(204);

        $this->request('GET', "/api/admin/users/{$mario->id}")->assertProblem(404, 'not-found');
        self::assertSame('delete', $this->db()->fetchValue('SELECT action FROM audit_log ORDER BY id DESC LIMIT 1'));
    }
}
