<?php

declare(strict_types=1);

namespace MyCms\Tests\Unit\Http;

use MyCms\Http\BasePath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BasePathTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function scriptNames(): iterable
    {
        yield 'radice' => ['/index.php', ''];
        yield 'sottocartella' => ['/Pubblica/CMS/index.php', '/Pubblica/CMS'];
        yield 'separatore Windows' => ['\\index.php', ''];
        yield 'vuoto' => ['', ''];
    }

    #[Test]
    #[DataProvider('scriptNames')]
    public function siRicavaDallaPosizioneDiIndexPhp(string $scriptName, string $expected): void
    {
        self::assertSame($expected, BasePath::fromScriptName($scriptName)->value);
    }

    #[Test]
    public function stripTogliIlPrefissoSoloSeCompleto(): void
    {
        $base = BasePath::fromString('/Pubblica/CMS');

        self::assertSame('/moto/viaggi', $base->strip('/Pubblica/CMS/moto/viaggi'));
        self::assertSame('/', $base->strip('/Pubblica/CMS'));
        self::assertSame('/', $base->strip('/Pubblica/CMS/'));
        self::assertSame('/Pubblica/CMSaltro', $base->strip('/Pubblica/CMSaltro'));
    }

    #[Test]
    public function prefixAggiungeIlPrefisso(): void
    {
        self::assertSame('/Pubblica/CMS/api/health', BasePath::fromString('/Pubblica/CMS/')->prefix('/api/health'));
        self::assertSame('/api/health', BasePath::fromString('')->prefix('api/health'));
    }
}
