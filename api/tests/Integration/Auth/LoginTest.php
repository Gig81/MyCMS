<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Auth;

use MyCms\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class LoginTest extends IntegrationTestCase
{
    #[Test]
    public function loginRiuscitoRestituisceUtenteENuovoTokenCsrf(): void
    {
        $this->createUser('mario');
        $csrfBefore = $this->fetchCsrfToken();
        $cookieBefore = $this->cookies['mycms_sid'] ?? null;

        $response = $this->request('POST', '/api/auth/login', ['username' => 'mario', 'password' => self::PASSWORD]);

        $response->assertStatus(200);
        self::assertSame('mario', $response->get('user.username'));
        self::assertSame('registered', $response->get('user.role'));
        self::assertArrayNotHasKey('password_hash', (array) $response->get('user'));
        self::assertNotSame($csrfBefore, $response->get('csrf_token'), 'Il login deve ruotare il token CSRF');
        self::assertNotNull($cookieBefore);
        self::assertNotSame($cookieBefore, $this->cookies['mycms_sid'] ?? null, 'Il login deve rigenerare l\'id di sessione');
        self::assertSame(0, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM sessions WHERE id = SHA2(?, 256)', [$cookieBefore]));

        $this->request('GET', '/api/auth/me')->assertStatus(200);
        self::assertNotNull($this->db()->fetchValue("SELECT last_login_at FROM users WHERE username = 'mario'"));
    }

    #[Test]
    public function siPuoAccedereAncheConLEmail(): void
    {
        $this->createUser('mario', ['email' => 'mario.rossi@example.com']);

        $this->login('Mario.Rossi@Example.com')->assertStatus(200);
    }

    #[Test]
    public function passwordErrataEUtenteInesistenteDannoLoStessoErrore(): void
    {
        $this->createUser('mario');

        $wrong = $this->login('mario', 'password-sbagliata-123')->assertProblem(401, 'invalid-credentials');
        $missing = $this->login('nessuno', 'password-sbagliata-123')->assertProblem(401, 'invalid-credentials');

        self::assertSame($wrong->get('detail'), $missing->get('detail'));
        self::assertSame(2, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM login_attempts WHERE success = 0'));
    }

    #[Test]
    public function unUtenteBloccatoNonAccede(): void
    {
        $this->createUser('mario', ['is_blocked' => true]);

        $this->login('mario')->assertProblem(403, 'account-blocked');
        $this->request('GET', '/api/auth/me')->assertProblem(401, 'unauthorized');
    }

    #[Test]
    public function seLUtenteVieneBloccatoLaSessioneSiChiude(): void
    {
        $user = $this->createUser('mario');
        $this->login('mario')->assertStatus(200);

        $this->db()->execute('UPDATE users SET is_blocked = 1 WHERE id = ?', [$user->id]);

        $this->request('GET', '/api/auth/me')->assertProblem(401, 'unauthorized');
        self::assertSame(0, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM sessions'));
    }

    #[Test]
    public function logoutChiudeLaSessione(): void
    {
        $this->createUser('mario');
        $this->login('mario')->assertStatus(200);

        $this->request('POST', '/api/auth/logout')->assertStatus(204);

        self::assertArrayNotHasKey('mycms_sid', $this->cookies);
        self::assertSame(0, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM sessions'));
        $this->request('GET', '/api/auth/me')->assertProblem(401, 'unauthorized');
    }

    #[Test]
    public function datiMancantiDanno422ConGliErroriPerCampo(): void
    {
        $this->fetchCsrfToken();

        $response = $this->request('POST', '/api/auth/login', ['username' => ''])->assertProblem(422, 'validation');

        self::assertSame(['username', 'password'], array_keys((array) $response->get('errors')));
    }

    #[Test]
    public function cambioPasswordChiudeLeAltreSessioniEAzzeraLObbligo(): void
    {
        $this->createUser('mario', ['must_change_password' => true]);
        $this->login('mario')->assertStatus(200);
        $otherDevice = $this->cookies;
        $this->logout(); // secondo dispositivo: cookie jar vuoto
        $this->login('mario')->assertStatus(200);
        self::assertSame(2, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM sessions'));

        $this->request('PUT', '/api/auth/password', ['current_password' => self::PASSWORD, 'new_password' => 'Nuova-password-molto-sicura'])
            ->assertStatus(200);

        self::assertSame(1, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM sessions'));
        self::assertSame(0, (int) $this->db()->fetchValue("SELECT must_change_password FROM users WHERE username = 'mario'"));
        $this->request('GET', '/api/auth/me')->assertStatus(200);

        $this->cookies = $otherDevice;
        $this->request('GET', '/api/auth/me')->assertProblem(401, 'unauthorized');
    }

    #[Test]
    public function cambioPasswordVerificaLaPasswordAttualeELaPolitica(): void
    {
        $this->createUser('mario');
        $this->login('mario')->assertStatus(200);

        $this->request('PUT', '/api/auth/password', ['current_password' => 'sbagliata-sbagliata', 'new_password' => 'Nuova-password-molto-sicura'])
            ->assertProblem(422, 'validation');
        $short = $this->request('PUT', '/api/auth/password', ['current_password' => self::PASSWORD, 'new_password' => 'corta'])
            ->assertProblem(422, 'validation');
        self::assertStringContainsString('12 caratteri', (string) $short->get('errors.new_password'));
        $common = $this->request('PUT', '/api/auth/password', ['current_password' => self::PASSWORD, 'new_password' => 'qwertyuiopasdfghjkl'])
            ->assertProblem(422, 'validation');
        self::assertStringContainsString('comune', (string) $common->get('errors.new_password'));
    }
}
