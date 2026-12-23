<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Auth;

use MyCms\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class PasswordResetTest extends IntegrationTestCase
{
    private const NEW_PASSWORD = 'Password-nuova-di-zecca!';

    #[Test]
    public function richiestaInviaUnLinkConTokenSalvatoSoloComeHash(): void
    {
        $this->createUser('mario');
        $this->fetchCsrfToken();

        $this->request('POST', '/api/auth/password/forgot', ['email' => 'mario@example.com'])->assertStatus(202);

        self::assertCount(1, $this->mailer->sent);
        $email = $this->mailer->sent[0];
        self::assertSame('mario@example.com', $email->to);
        self::assertStringStartsWith('[MyCms]', $email->subject);
        $token = $this->tokenFrom($email->textBody);
        self::assertStringContainsString('https://www.example.com/cms/accedi/reimposta?token=' . $token, $email->textBody);
        self::assertSame(0, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM password_resets WHERE token_hash = ?', [$token]));
        self::assertSame(1, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM password_resets WHERE token_hash = ?', [hash('sha256', $token)]));
    }

    #[Test]
    public function unEmailSconosciutaRiceveLaStessaRispostaMaNessunMessaggio(): void
    {
        $this->fetchCsrfToken();

        $response = $this->request('POST', '/api/auth/password/forgot', ['email' => 'nessuno@example.com'])->assertStatus(202);

        self::assertSame([], $this->mailer->sent);
        self::assertIsString($response->get('message'));
    }

    #[Test]
    public function ilResetCambiaLaPasswordEChiudeLeSessioni(): void
    {
        $this->createUser('mario');
        $this->login('mario')->assertStatus(200);
        $token = $this->requestToken('mario@example.com');

        $this->request('POST', '/api/auth/password/reset', ['token' => $token, 'password' => self::NEW_PASSWORD])->assertStatus(204);

        self::assertSame(0, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM sessions WHERE user_id IS NOT NULL'));
        $this->logout();
        $this->login('mario')->assertStatus(401);
        $this->login('mario', self::NEW_PASSWORD)->assertStatus(200);
    }

    #[Test]
    public function ilTokenEMonouso(): void
    {
        $this->createUser('mario');
        $token = $this->requestToken('mario@example.com');
        $this->request('POST', '/api/auth/password/reset', ['token' => $token, 'password' => self::NEW_PASSWORD])->assertStatus(204);

        $this->request('POST', '/api/auth/password/reset', ['token' => $token, 'password' => 'Unaltra-password-sicura'])
            ->assertProblem(422, 'validation');
    }

    #[Test]
    public function ilTokenScadeDopoUnOra(): void
    {
        $this->createUser('mario');
        $token = $this->requestToken('mario@example.com');

        $this->clock->advance(3601);

        $response = $this->request('POST', '/api/auth/password/reset', ['token' => $token, 'password' => self::NEW_PASSWORD])
            ->assertProblem(422, 'validation');
        self::assertStringContainsString('scaduto', (string) $response->get('errors.token'));
    }

    #[Test]
    public function unNuovoResetInvalidaGliAltriToken(): void
    {
        $this->createUser('mario');
        $first = $this->requestToken('mario@example.com');
        $second = $this->requestToken('mario@example.com');

        $this->request('POST', '/api/auth/password/reset', ['token' => $second, 'password' => self::NEW_PASSWORD])->assertStatus(204);

        $this->request('POST', '/api/auth/password/reset', ['token' => $first, 'password' => 'Unaltra-password-sicura'])
            ->assertProblem(422, 'validation');
    }

    #[Test]
    public function laNuovaPasswordDeveRispettareLaPolitica(): void
    {
        $this->createUser('mario');
        $token = $this->requestToken('mario@example.com');

        $this->request('POST', '/api/auth/password/reset', ['token' => $token, 'password' => 'corta'])->assertProblem(422, 'validation');
        // Il token non è stato consumato da un tentativo non valido.
        $this->request('POST', '/api/auth/password/reset', ['token' => $token, 'password' => self::NEW_PASSWORD])->assertStatus(204);
    }

    #[Test]
    public function oltreTreRichiesteInSospesoNonSiInvianoAltreEmail(): void
    {
        $this->createUser('mario');
        for ($i = 0; $i < 5; $i++) {
            $this->requestToken('mario@example.com', expectEmail: $i < 3);
        }

        self::assertCount(3, $this->mailer->sent);
    }

    #[Test]
    public function unErroreDelMailerNonVieneRivelato(): void
    {
        $this->createUser('mario');
        $this->mailer->fail = true;
        $this->fetchCsrfToken();

        $this->request('POST', '/api/auth/password/forgot', ['email' => 'mario@example.com'])->assertStatus(202);

        self::assertTrue($this->logs->hasErrorThatContains('reset della password non inviata'));
    }

    #[Test]
    public function leRichiesteSonoLimitatePerIpSenzaContareTraILoginFalliti(): void
    {
        $this->createUser('mario');
        $this->fetchCsrfToken();
        for ($i = 0; $i < 5; $i++) {
            $this->request('POST', '/api/auth/password/forgot', ['email' => 'nessuno@example.com'])->assertStatus(202);
        }

        $limited = $this->request('POST', '/api/auth/password/forgot', ['email' => 'mario@example.com'])->assertProblem(429, 'too-many-requests');
        self::assertSame('900', $limited->header('Retry-After'));
        self::assertSame([], $this->mailer->sent);
        self::assertSame(0, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM login_attempts WHERE success = 0'));

        $this->clock->advance(901);
        $this->request('POST', '/api/auth/password/forgot', ['email' => 'mario@example.com'])->assertStatus(202);
        self::assertCount(1, $this->mailer->sent);
    }

    #[Test]
    public function ilTempoDiRispostaEUniforme(): void
    {
        $this->createUser('mario');
        $this->fetchCsrfToken();

        $this->request('POST', '/api/auth/password/forgot', ['email' => 'mario@example.com'])->assertStatus(202);
        $this->request('POST', '/api/auth/password/forgot', ['email' => 'nessuno@example.com'])->assertStatus(202);

        // Il clock è fermo: in entrambi i casi si attende la durata minima intera.
        self::assertSame([1.5, 1.5], $this->sleeper->sleeps);
    }

    private function requestToken(string $email, bool $expectEmail = true): string
    {
        if ($this->csrfToken === null) {
            $this->fetchCsrfToken();
        }
        $before = \count($this->mailer->sent);
        $this->request('POST', '/api/auth/password/forgot', ['email' => $email])->assertStatus(202);
        if (!$expectEmail) {
            self::assertCount($before, $this->mailer->sent);

            return '';
        }
        self::assertCount($before + 1, $this->mailer->sent);

        return $this->tokenFrom($this->mailer->sent[$before]->textBody);
    }

    private function tokenFrom(string $body): string
    {
        self::assertSame(1, preg_match('/token=([a-f0-9]{64})/', $body, $m));

        return $m[1] ?? '';
    }
}
