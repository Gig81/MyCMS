<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Auth;

use MyCms\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class CsrfTest extends IntegrationTestCase
{
    #[Test]
    public function ilLoginSenzaTokenVieneRifiutato(): void
    {
        $this->createUser('mario');

        $this->request('POST', '/api/auth/login', ['username' => 'mario', 'password' => self::PASSWORD])
            ->assertProblem(403, 'csrf');
    }

    #[Test]
    public function unTokenSbagliatoVieneRifiutato(): void
    {
        $this->createUser('mario');
        $this->fetchCsrfToken();

        $this->request('POST', '/api/auth/login', ['username' => 'mario', 'password' => self::PASSWORD], ['X-CSRF-Token' => str_repeat('a', 64)])
            ->assertProblem(403, 'csrf');
    }

    #[Test]
    public function ilTokenDiUnAltraSessioneNonVale(): void
    {
        $this->createUser('mario');
        $foreignToken = $this->fetchCsrfToken();
        $this->logout();
        $this->fetchCsrfToken();

        $this->request('POST', '/api/auth/login', ['username' => 'mario', 'password' => self::PASSWORD], ['X-CSRF-Token' => $foreignToken])
            ->assertProblem(403, 'csrf');
    }

    #[Test]
    public function ogniMetodoNonGetDelleApiRichiedeIlToken(): void
    {
        $this->loginAsAdmin();
        $valid = (string) $this->csrfToken;
        $this->csrfToken = null;

        $this->request('POST', '/api/admin/users', ['username' => 'nuovo'])->assertProblem(403, 'csrf');
        $this->request('PUT', '/api/admin/users/1', ['username' => 'x'])->assertProblem(403, 'csrf');
        $this->request('DELETE', '/api/admin/users/1')->assertProblem(403, 'csrf');
        $this->request('POST', '/api/auth/logout')->assertProblem(403, 'csrf');

        $this->request('GET', '/api/admin/users')->assertStatus(200);
        $this->request('POST', '/api/auth/logout', headers: ['X-CSRF-Token' => $valid])->assertStatus(204);
    }

    #[Test]
    public function ilTokenRestaStabileNellaSessione(): void
    {
        $first = $this->fetchCsrfToken();

        self::assertSame($first, $this->fetchCsrfToken());
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $first);
    }
}
