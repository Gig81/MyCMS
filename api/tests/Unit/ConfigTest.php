<?php

declare(strict_types=1);

namespace MyCms\Tests\Unit;

use MyCms\Config;
use MyCms\EnvFileException;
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
    public function unEnvConUnErroreDiSintassiIndicaRigaENomeMaNonIlValore(): void
    {
        $dir = sys_get_temp_dir() . '/mycms-env-' . bin2hex(random_bytes(4));
        mkdir($dir . '/app', 0o777, true);
        file_put_contents($dir . '/.env', "# commento
APP_ENV=production

DB_PASSWORD='p\$ss w#rd'
MAIL_FROM_NAME=Nome Cognome
SETUP_TOKEN=abc
");

        try {
            Config::load($dir . '/app');
            self::fail('Attesa EnvFileException');
        } catch (EnvFileException $e) {
            self::assertStringContainsString('alla riga 5 (MAIL_FROM_NAME)', $e->getMessage());
            self::assertStringNotContainsString('Cognome', $e->getMessage());
        } finally {
            unlink($dir . '/.env');
            rmdir($dir . '/app');
            rmdir($dir);
        }
    }

    #[Test]
    public function appUrlSenzaSlashFinale(): void
    {
        self::assertSame('https://www.example.com/cms', Config::fromArray(['APP_URL' => 'https://www.example.com/cms/'], '/app')->appUrl());
    }
}
