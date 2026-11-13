<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration;

use MyCms\Infrastructure\Database\Migrator;
use MyCms\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class SetupTest extends IntegrationTestCase
{
    private const TOKEN = 'token-di-setup-di-prova-123';

    /** @var array<string, string> */
    private const ADMIN = [
        'setup_token' => self::TOKEN,
        'username' => 'luigi',
        'email' => 'luigi@example.com',
        'password' => 'Password-del-primo-admin',
    ];

    #[Test]
    public function senzaSetupTokenIlSetupNonEsiste(): void
    {
        $this->request('GET', '/api/setup')->assertStatus(404);
        $this->request('POST', '/api/setup', self::ADMIN)->assertStatus(404);
    }

    #[Test]
    public function unSetupTokenTroppoCortoNonAttivaIlSetup(): void
    {
        $this->withConfig(['SETUP_TOKEN' => 'corto']);

        $this->request('GET', '/api/setup')->assertStatus(404);
    }

    #[Test]
    public function creaIlPrimoAdminUnaVoltaSola(): void
    {
        $this->withConfig(['SETUP_TOKEN' => self::TOKEN]);
        $this->request('GET', '/api/setup')->assertStatus(200);

        $response = $this->request('POST', '/api/setup', self::ADMIN)->assertStatus(201);

        self::assertSame('admin', $response->get('user.role'));
        self::assertFalse($response->get('user.must_change_password'));
        $this->login('luigi', 'Password-del-primo-admin')->assertStatus(200);

        // Monouso: dopo la creazione risponde 404 per sempre, anche con il token ancora in .env.
        $this->logout();
        $this->request('GET', '/api/setup')->assertStatus(404);
        $this->request('POST', '/api/setup', ['username' => 'altro', 'email' => 'altro@example.com'] + self::ADMIN)->assertStatus(404);
        self::assertSame(1, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM users'));
    }

    #[Test]
    public function tokenSbagliatoRifiutatoConRateLimit(): void
    {
        $this->withConfig(['SETUP_TOKEN' => self::TOKEN]);

        for ($i = 0; $i < 5; $i++) {
            $this->request('POST', '/api/setup', ['setup_token' => 'token-sbagliato-di-prova'] + self::ADMIN)
                ->assertProblem(403, 'invalid-setup-token');
        }

        $this->request('POST', '/api/setup', self::ADMIN)->assertProblem(429, 'too-many-requests');
        self::assertSame(0, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM users'));
    }

    #[Test]
    public function laPasswordDeveRispettareLaPolitica(): void
    {
        $this->withConfig(['SETUP_TOKEN' => self::TOKEN]);

        $this->request('POST', '/api/setup', ['password' => 'corta'] + self::ADMIN)->assertProblem(422, 'validation');
    }

    #[Test]
    public function suUnDatabaseVuotoApplicaLeMigrazioniPrimaDiCreareLAdmin(): void
    {
        $this->withConfig(['SETUP_TOKEN' => self::TOKEN]);
        $this->dropAllTables();
        $migrator = $this->container()->get(Migrator::class);
        \assert($migrator instanceof Migrator);
        self::assertFalse($migrator->isInstalled());

        $this->request('GET', '/api/setup')->assertStatus(200);
        // Token sbagliato su DB vuoto: rifiutato e nessuna tabella creata.
        $this->request('POST', '/api/setup', ['setup_token' => 'token-sbagliato-di-prova'] + self::ADMIN)->assertStatus(403);
        self::assertFalse($migrator->isInstalled());

        $this->request('POST', '/api/setup', self::ADMIN)->assertStatus(201);

        self::assertTrue($migrator->isInstalled());
        self::assertSame(1, (int) $this->db()->fetchValue("SELECT COUNT(*) FROM users WHERE role = 'admin'"));
    }

    #[Test]
    public function suUnDatabaseVuotoLaPaginaDiSetupFunzionaEIlRestoCiRimanda(): void
    {
        $this->withConfig(['SETUP_TOKEN' => self::TOKEN]);
        $this->dropAllTables();

        $setup = $this->request('GET', '/setup')->assertStatus(200);
        self::assertStringContainsString('Configurazione iniziale', (string) $setup->response->getBody());
        self::assertStringContainsString('"app":"setup"', (string) $setup->response->getBody());

        foreach (['/', '/admin', '/una-pagina'] as $path) {
            $response = $this->request('GET', $path)->assertStatus(302);
            self::assertSame('/setup', $response->header('Location'));
        }
    }

    private function dropAllTables(): void
    {
        $pdo = $this->db()->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (self::tableNames($pdo) as $table) {
            $pdo->exec('DROP TABLE `' . $table . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}
