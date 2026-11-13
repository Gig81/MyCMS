<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Auth;

use MyCms\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class RateLimitTest extends IntegrationTestCase
{
    #[Test]
    public function dopoCinqueErroriPerIpEUsernameIlLoginEBloccatoAncheConLaPasswordGiusta(): void
    {
        $this->createUser('mario');
        for ($i = 0; $i < 5; $i++) {
            $this->login('mario', 'password-sbagliata-123')->assertProblem(401, 'invalid-credentials');
        }

        $blocked = $this->login('mario')->assertProblem(429, 'too-many-requests');

        self::assertSame('900', $blocked->header('Retry-After'));
        self::assertSame(900, $blocked->get('retry_after'));
    }

    #[Test]
    public function ilBloccoScadeDopoQuindiciMinuti(): void
    {
        $this->createUser('mario');
        for ($i = 0; $i < 5; $i++) {
            $this->login('mario', 'password-sbagliata-123');
            $this->clock->advance(60);
        }
        // Il primo errore è di 5 minuti fa: si torna sotto il limite fra 10 minuti.
        self::assertSame('600', $this->login('mario')->assertStatus(429)->header('Retry-After'));

        $this->clock->advance(600);

        $this->login('mario')->assertStatus(200);
    }

    #[Test]
    public function unAccessoRiuscitoAzzeraIlConteggioDellaCoppia(): void
    {
        $this->createUser('mario');
        for ($i = 0; $i < 4; $i++) {
            $this->login('mario', 'password-sbagliata-123');
        }
        $this->login('mario')->assertStatus(200);
        $this->logout();

        for ($i = 0; $i < 4; $i++) {
            $this->login('mario', 'password-sbagliata-123')->assertStatus(401);
        }
        $this->login('mario')->assertStatus(200);
    }

    #[Test]
    public function dopoVentiErroriDallaStessoIpSonoBloccatiTuttiGliUsername(): void
    {
        $this->createUser('mario');
        for ($i = 0; $i < 20; $i++) {
            $this->login("utente{$i}", 'password-sbagliata-123')->assertStatus(401);
        }

        $this->login('mario')->assertProblem(429, 'too-many-requests');

        // Un altro IP non è coinvolto.
        $this->server['REMOTE_ADDR'] = '198.51.100.7';
        $this->login('mario')->assertStatus(200);
    }

    #[Test]
    public function dietroIlProxyFidatoContaLIpRealeDelClient(): void
    {
        $this->createUser('mario');
        $this->server = ['REMOTE_ADDR' => '127.0.0.2'];
        $client = ['HTTP_X_FORWARDED_FOR' => '192.0.2.50'];

        $this->request('GET', '/api/auth/csrf', server: $client);
        for ($i = 0; $i < 5; $i++) {
            $this->request('POST', '/api/auth/login', ['username' => 'mario', 'password' => 'password-sbagliata-123'], server: $client)
                ->assertStatus(401);
        }

        self::assertSame(['192.0.2.50'], array_values(array_unique(array_map(
            static fn(array $row): string => (string) $row['ip'],
            $this->db()->fetchAll('SELECT ip FROM login_attempts'),
        ))));
        $this->request('POST', '/api/auth/login', ['username' => 'mario', 'password' => self::PASSWORD], server: $client)
            ->assertStatus(429);

        // Un altro client dietro lo stesso proxy non è bloccato.
        $this->request('POST', '/api/auth/login', ['username' => 'mario', 'password' => self::PASSWORD], server: ['HTTP_X_FORWARDED_FOR' => '192.0.2.51'])
            ->assertStatus(200);
    }

    #[Test]
    public function xForwardedForDaUnClientNonFidatoVieneIgnorato(): void
    {
        $this->createUser('mario');
        // Il client cambia X-Forwarded-For a ogni tentativo per aggirare il limite: non funziona.
        for ($i = 0; $i < 5; $i++) {
            $this->login('mario', 'password-sbagliata-123');
            $this->server['HTTP_X_FORWARDED_FOR'] = "192.0.2.{$i}";
        }

        $this->login('mario')->assertStatus(429);
        self::assertSame(5, (int) $this->db()->fetchValue("SELECT COUNT(*) FROM login_attempts WHERE ip = '203.0.113.10'"));
    }
}
