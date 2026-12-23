<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration;

use MyCms\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Cache HTTP (§9.2) e header di sicurezza (§9.1).
 */
final class HttpCacheTest extends IntegrationTestCase
{
    #[Test]
    public function apiPubblicheConEtagE304(): void
    {
        $first = $this->request('GET', '/api/site')->assertStatus(200);
        self::assertSame('public, max-age=60', $first->header('Cache-Control'));
        self::assertSame('Cookie', $first->header('Vary'));
        $etag = $first->header('ETag');
        self::assertMatchesRegularExpression('#^W/"[a-f0-9]{32}"$#', $etag);

        $again = $this->request('GET', '/api/site', null, ['If-None-Match' => $etag]);
        self::assertSame(304, $again->status());
        self::assertSame('', (string) $again->response->getBody());
        self::assertSame($etag, $again->header('ETag'));

        self::assertSame(200, $this->request('GET', '/api/site', null, ['If-None-Match' => 'W/"diverso"'])->status());
    }

    #[Test]
    public function etagModificatoDallaCompressioneDiApache(): void
    {
        $etag = $this->request('GET', '/api/site')->header('ETag');
        $tag = substr($etag, 3, -1);

        foreach (["W/\"{$tag}-gzip\"", "W/\"{$tag}-br\"", "\"{$tag}-gzip\"", "W/\"altro-gzip\", W/\"{$tag}-gzip\"", '*'] as $value) {
            self::assertSame(304, $this->request('GET', '/api/site', null, ['If-None-Match' => $value])->status(), $value);
        }
        self::assertSame(200, $this->request('GET', '/api/site', null, ['If-None-Match' => "W/\"{$tag}-zip\""])->status());
    }

    #[Test]
    public function perGliUtentiAutenticatiLaCacheEPrivata(): void
    {
        $this->createUser('mario');
        $this->login('mario')->assertStatus(200);

        self::assertSame('private, max-age=60', $this->request('GET', '/api/site')->header('Cache-Control'));
    }

    #[Test]
    public function apiPrivateEErroriMaiInCache(): void
    {
        $this->loginAsAdmin();
        $admin = $this->request('GET', '/api/admin/users')->assertStatus(200);
        self::assertSame('no-store', $admin->header('Cache-Control'));
        self::assertSame('', $admin->header('ETag'));

        self::assertSame('no-store', $this->request('GET', '/api/auth/me')->header('Cache-Control'));
        self::assertSame('', $this->request('GET', '/api/resolve?path=/non-esiste')->header('ETag'));
    }

    #[Test]
    public function headerDiSicurezzaSuApiEPagine(): void
    {
        foreach (['/api/health', '/una-pagina'] as $path) {
            $response = $this->request('GET', $path);
            self::assertSame('nosniff', $response->header('X-Content-Type-Options'), $path);
            self::assertSame('DENY', $response->header('X-Frame-Options'), $path);
            self::assertSame('strict-origin-when-cross-origin', $response->header('Referrer-Policy'), $path);
            self::assertStringContainsString('camera=()', $response->header('Permissions-Policy'), $path);
            self::assertSame('same-origin', $response->header('Cross-Origin-Opener-Policy'), $path);
            self::assertStringContainsString("frame-ancestors 'none'", $response->header('Content-Security-Policy'), $path);
        }
    }
}
