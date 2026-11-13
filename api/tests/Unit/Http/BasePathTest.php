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
        yield 'sottocartella' => ['/Cartella/Cms/index.php', '/Cartella/Cms'];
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
        $base = BasePath::fromString('/Cartella/Cms');

        self::assertSame('/moto/viaggi', $base->strip('/Cartella/Cms/moto/viaggi'));
        self::assertSame('/', $base->strip('/Cartella/Cms'));
        self::assertSame('/', $base->strip('/Cartella/Cms/'));
        self::assertSame('/Cartella/Cmsaltro', $base->strip('/Cartella/Cmsaltro'));
    }

    #[Test]
    public function prefixAggiungeIlPrefisso(): void
    {
        self::assertSame('/Cartella/Cms/api/health', BasePath::fromString('/Cartella/Cms/')->prefix('/api/health'));
        self::assertSame('/api/health', BasePath::fromString('')->prefix('api/health'));
    }
}
