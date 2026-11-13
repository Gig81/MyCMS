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
    public function conIlDatabaseIrraggiungibileLePagineSpieganoCosaControllare(): void
    {
        $unreachable = ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1', 'DB_NAME' => 'inesistente', 'DB_PASSWORD' => 'segreta-di-prova'];
        foreach (['/setup' => $unreachable, '/' => $unreachable, '/admin' => []] as $path => $env) {
            $response = $this->handle($path, $env);
            $body = (string) $response->getBody();

            self::assertSame(503, $response->getStatusCode(), $path);
            self::assertStringContainsString('Database non raggiungibile', $body, $path);
            self::assertStringContainsString('DB_HOST, DB_PORT, DB_NAME, DB_USER e DB_PASSWORD', $body, $path);
            self::assertStringNotContainsString('segreta-di-prova', $body, $path);
            self::assertStringNotContainsString('SQLSTATE', $body, $path);
        }

        $api = $this->handle('/api/site', $unreachable);
        self::assertSame(503, $api->getStatusCode());
        self::assertSame('urn:mycms:problem:database-unavailable', json_decode((string) $api->getBody(), true)['type'] ?? null);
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
