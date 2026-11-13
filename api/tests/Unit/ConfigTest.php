<?php

declare(strict_types=1);

namespace MyCms\Tests\Unit;

use MyCms\Config;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ConfigTest extends TestCase
{
    #[Test]
    public function storagePathDiDefaultEAccantoAdAppEAEnv(): void
    {
        self::assertSame('/srv/mycms/storage', Config::fromArray([], '/srv/mycms/app')->storagePath());
        self::assertSame('/data/storage', Config::fromArray(['STORAGE_PATH' => '/data/storage/'], '/srv/mycms/app')->storagePath());
    }

    #[Test]
    public function unoStoragePathRelativoVieneIgnorato(): void
    {
        // Es. un commento finito nel valore: "STORAGE_PATH=   # assoluto" passato da Docker Compose.
        $config = Config::fromArray(['STORAGE_PATH' => '# assoluto; default ../storage'], '/srv/mycms/app');

        self::assertSame('/srv/mycms/storage', $config->storagePath());
    }

    #[Test]
    public function appKeyAccettaIlPrefissoBase64(): void
    {
        $key = random_bytes(32);

        self::assertSame($key, Config::fromArray(['APP_KEY' => 'base64:' . base64_encode($key)], '/app')->appKey());
        self::assertSame($key, Config::fromArray(['APP_KEY' => base64_encode($key)], '/app')->appKey());
    }

    #[Test]
    public function appKeyNonValidaLanciaUnErroreChiaro(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('key:generate');

        Config::fromArray(['APP_KEY' => base64_encode('troppo corta')], '/app')->appKey();
    }

    #[Test]
    public function appUrlSenzaSlashFinale(): void
    {
        self::assertSame('https://www.example.com/cms', Config::fromArray(['APP_URL' => 'https://www.example.com/cms/'], '/app')->appUrl());
    }
}
