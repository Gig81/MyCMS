<?php

declare(strict_types=1);

namespace MyCms\Tests\Unit\Domain;

use MyCms\Domain\User\PasswordPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PasswordPolicyTest extends TestCase
{
    private PasswordPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new PasswordPolicy(\dirname(__DIR__, 3) . '/resources/common-passwords.txt');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rejected(): iterable
    {
        yield 'troppo corta' => ['Corta-11chr', '12 caratteri'];
        yield 'comune' => ['qwertyuiopasdfghjkl', 'comune'];
        yield 'comune con maiuscole' => ['QwertyUiopAsdfGhjkl', 'comune'];
        yield 'uguale allo username' => ['mario.rossi.1980', 'username'];
        yield 'troppo lunga' => [str_repeat('a', 257), 'al massimo'];
    }

    #[Test]
    #[DataProvider('rejected')]
    public function rifiutaLePasswordDeboli(string $password, string $expected): void
    {
        self::assertStringContainsString($expected, (string) $this->policy->check($password, 'mario.rossi.1980', 'mario@example.com'));
    }

    #[Test]
    public function accettaUnaPasswordLungaENonComune(): void
    {
        self::assertNull($this->policy->check('cavallo batteria graffetta corretta'));
        self::assertNull($this->policy->check('àèìòù-12-caratteri'), 'La lunghezza si conta in caratteri, non in byte');
    }
}
