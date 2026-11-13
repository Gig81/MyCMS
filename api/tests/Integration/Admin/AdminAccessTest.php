<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Admin;

use MyCms\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class AdminAccessTest extends IntegrationTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function adminEndpoints(): iterable
    {
        yield 'elenco utenti' => ['GET', '/api/admin/users'];
        yield 'dettaglio utente' => ['GET', '/api/admin/users/1'];
        yield 'stato migrazioni' => ['GET', '/api/admin/system/migrations'];
        yield 'migrazioni' => ['POST', '/api/admin/system/migrate'];
    }

    #[Test]
    #[DataProvider('adminEndpoints')]
    public function unOspiteRiceve401(string $method, string $path): void
    {
        $this->fetchCsrfToken();

        $this->request($method, $path)->assertProblem(401, 'unauthorized');
    }

    #[Test]
    #[DataProvider('adminEndpoints')]
    public function unUtenteRegistratoRiceve403(string $method, string $path): void
    {
        $this->createUser('mario');
        $this->login('mario')->assertStatus(200);

        $this->request($method, $path)->assertProblem(403, 'forbidden');
    }

    #[Test]
    #[DataProvider('adminEndpoints')]
    public function unAdminCheDeveCambiareLaPasswordRiceve403(string $method, string $path): void
    {
        $this->createAdmin('admin', ['must_change_password' => true]);
        $this->login('admin')->assertStatus(200);

        $this->request($method, $path)->assertProblem(403, 'password-change-required');

        $this->request('PUT', '/api/auth/password', ['current_password' => self::PASSWORD, 'new_password' => 'Nuova-password-admin-123'])
            ->assertStatus(200);
        self::assertNotSame(403, $this->request($method, $path)->status());
    }

    #[Test]
    public function unAdminAccede(): void
    {
        $this->loginAsAdmin();

        $this->request('GET', '/api/admin/users')->assertStatus(200);
    }

    #[Test]
    public function leRisposteAdminNonVannoInCache(): void
    {
        $this->loginAsAdmin();

        self::assertSame('no-store', $this->request('GET', '/api/admin/users')->header('Cache-Control'));
        self::assertSame('no-store', $this->request('GET', '/api/auth/me')->header('Cache-Control'));
    }
}
