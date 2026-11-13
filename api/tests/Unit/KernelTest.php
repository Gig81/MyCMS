<?php

declare(strict_types=1);

namespace MyCms\Tests\Unit;

use MyCms\Config;
use MyCms\Http\BasePath;
use MyCms\Kernel;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;

final class KernelTest extends TestCase
{
    private string $publicDir;

    protected function setUp(): void
    {
        $this->publicDir = sys_get_temp_dir() . '/mycms-public-' . bin2hex(random_bytes(4));
        mkdir($this->publicDir);
    }

    protected function tearDown(): void
    {
        @unlink($this->publicDir . '/index.html');
        @rmdir($this->publicDir);
    }

    #[Test]
    public function healthRispondeOkSenzaDatabaseConfigurato(): void
    {
        $response = $this->handle('/api/health');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame(
            ['status' => 'ok', 'checks' => ['database' => 'skipped']],
            json_decode((string) $response->getBody(), true),
        );
    }

    #[Test]
    public function healthRisponde503SeIlDatabaseNonERaggiungibile(): void
    {
        $response = $this->handle('/api/health', [
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => '1',
            'DB_NAME' => 'inesistente',
        ]);

        self::assertSame(503, $response->getStatusCode());
        self::assertSame(
            ['status' => 'error', 'checks' => ['database' => 'error']],
            json_decode((string) $response->getBody(), true),
        );
    }

    #[Test]
    public function unaRottaApiInesistenteRisponde404(): void
    {
        self::assertSame(404, $this->handle('/api/inesistente')->getStatusCode());
    }

    #[Test]
    public function inSottocartellaLeRotteRispondonoSottoIlPrefisso(): void
    {
        $response = $this->handle('/Cartella/Cms/api/health', basePath: '/Cartella/Cms');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(404, $this->handle('/Cartella/Cms/api/inesistente', basePath: '/Cartella/Cms')->getStatusCode());
    }

    /**
     * @param array<string, string> $env
     */
    private function handle(string $path, array $env = [], string $basePath = ''): ResponseInterface
    {
        $config = Config::fromArray(['APP_ENV' => 'test'] + $env, \dirname(__DIR__, 2));
        $app = Kernel::create($config, $this->publicDir, BasePath::fromString($basePath));

        return $app->handle((new ServerRequestFactory())->createServerRequest('GET', $path));
    }
}
