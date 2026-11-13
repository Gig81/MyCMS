<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Auth;

use MyCms\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class SessionTest extends IntegrationTestCase
{
    #[Test]
    public function unVisitatoreAnonimoNonCreaSessioni(): void
    {
        $this->request('GET', '/api/health')->assertStatus(200);
        $this->request('GET', '/moto/viaggi');

        self::assertSame([], $this->cookies);
        self::assertSame(0, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM sessions'));
    }

    #[Test]
    public function ilCookieHaGliAttributiDiSicurezza(): void
    {
        $response = $this->request('GET', '/api/auth/csrf');

        $cookie = $response->header('Set-Cookie');
        self::assertMatchesRegularExpression('/^mycms_sid=[a-f0-9]{64}; /', $cookie);
        self::assertStringContainsString('HttpOnly', $cookie);
        self::assertStringContainsString('SameSite=Lax', $cookie);
        self::assertStringContainsString('Path=/', $cookie);
        self::assertStringNotContainsString('Secure', $cookie, 'Richiesta HTTP diretta: niente Secure');
    }

    #[Test]
    public function dietroIlProxyHttpsIlCookieESecure(): void
    {
        $this->server = ['REMOTE_ADDR' => '127.0.0.2'];

        $response = $this->request('GET', '/api/auth/csrf', server: ['HTTP_X_FORWARDED_PROTO' => 'https', 'HTTP_X_FORWARDED_FOR' => '192.0.2.1']);

        self::assertStringContainsString('; Secure', $response->header('Set-Cookie'));
        self::assertSame('max-age=31536000', $response->header('Strict-Transport-Security'));
    }

    #[Test]
    public function xForwardedProtoDaUnClientNonFidatoNonRendeLaConnessioneHttps(): void
    {
        $response = $this->request('GET', '/api/auth/csrf', server: ['HTTP_X_FORWARDED_PROTO' => 'https']);

        self::assertStringNotContainsString('Secure', $response->header('Set-Cookie'));
        self::assertSame('', $response->header('Strict-Transport-Security'));
    }

    #[Test]
    public function inSottocartellaIlCookieValeSoloPerLaCartella(): void
    {
        $this->withBasePath('/Pubblica/CMS');

        $response = $this->request('GET', '/api/auth/csrf')->assertStatus(200);

        self::assertStringContainsString('Path=/Pubblica/CMS/', $response->header('Set-Cookie'));
    }

    #[Test]
    public function nelDbCeSoloLHashDelCookie(): void
    {
        $this->fetchCsrfToken();
        $cookie = $this->cookies['mycms_sid'];

        self::assertSame(0, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM sessions WHERE id = ?', [$cookie]));
        self::assertSame(1, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM sessions WHERE id = ?', [hash('sha256', $cookie)]));
    }

    #[Test]
    public function unIdDiSessioneSconosciutoNonVieneAdottato(): void
    {
        $this->cookies['mycms_sid'] = str_repeat('ab', 32);

        $response = $this->request('GET', '/api/auth/csrf');

        self::assertNotSame(str_repeat('ab', 32), $this->cookies['mycms_sid']);
        self::assertStringContainsString('mycms_sid=', $response->header('Set-Cookie'));
    }

    #[Test]
    public function laSessioneScadeDopoDueOreDiInattivita(): void
    {
        $this->createUser('mario');
        $this->login('mario')->assertStatus(200);

        $this->clock->advance(7199);
        $this->request('GET', '/api/auth/me')->assertStatus(200);
        $this->clock->advance(7199);
        $this->request('GET', '/api/auth/me')->assertStatus(200);

        $this->clock->advance(7200);
        $this->request('GET', '/api/auth/me')->assertProblem(401, 'unauthorized');
    }

    #[Test]
    public function laSessioneScadeComunqueDopoSetteGiorni(): void
    {
        $this->createUser('mario');
        $this->login('mario')->assertStatus(200);

        // Attività continua (ogni ora) per quasi 7 giorni.
        for ($elapsed = 0; $elapsed < 7 * 86400 - 3600; $elapsed += 3600) {
            $this->clock->advance(3600);
            $this->request('GET', '/api/auth/me')->assertStatus(200);
        }
        $this->clock->advance(3600);

        $this->request('GET', '/api/auth/me')->assertProblem(401, 'unauthorized');
    }
}
