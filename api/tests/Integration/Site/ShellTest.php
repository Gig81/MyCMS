<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Site;

use MyCms\Tests\Support\ContentTestCase;
use MyCms\Tests\Support\TestImages;
use MyCms\Tests\Support\TestResponse;
use PHPUnit\Framework\Attributes\Test;

/**
 * ShellRenderer (§4, §9.3): redirect, meta, noscript, stato iniziale e status 404/401/410;
 * sitemap.xml e robots.txt.
 */
final class ShellTest extends ContentTestCase
{
    private const TEMPLATE = '<!doctype html><html lang="it"><head><meta charset="UTF-8"><title>MyCms</title>'
        . '<script type="module" src="./assets/index-abc.js"></script></head><body><div id="root"></div></body></html>';

    private string $indexFile;

    protected function setUp(): void
    {
        parent::setUp();
        // La cartella pubblica dei test è la cartella temporanea (IntegrationTestCase::app()).
        $this->indexFile = sys_get_temp_dir() . '/index.html';
        file_put_contents($this->indexFile, self::TEMPLATE);
    }

    protected function tearDown(): void
    {
        @unlink($this->indexFile);
        parent::tearDown();
    }

    /**
     * @return array{article: int, category: int}
     */
    private function seedSite(): array
    {
        $this->loginAsAdmin();
        $this->request('PUT', '/api/admin/settings', ['site.title' => 'Il mio sito', 'seo.default_description' => 'Descrizione del sito'])->assertStatus(200);
        $category = self::int($this->createCategory('Moto')['id']);
        $media = $this->upload('/api/admin/media', TestImages::create('jpeg', 1600, 1000, 'copertina.jpg'))->assertStatus(201);
        $article = self::int($this->createArticle('Passo dello Stelvio', $category, [
            'meta_description' => 'Salita & tornanti',
            'body_html' => '<p>Testo <img src="' . $media->get('html_src') . '" alt="Foto"></p>',
        ])['id']);
        $this->createArticle('Riservato', $category, ['access' => 'registered']);
        $this->createMenuItem('Moto', 'category_blog', $category);
        $this->asGuest();

        return ['article' => $article, 'category' => $category];
    }

    /**
     * @return array<string, mixed>
     */
    private static function initialState(TestResponse $response): array
    {
        preg_match('#<script id="__INITIAL__" type="application/json">(.*?)</script>#s', (string) $response->response->getBody(), $m);
        $state = json_decode($m[1] ?? '', true);
        self::assertIsArray($state);

        /** @var array<string, mixed> $state */
        return $state;
    }

    #[Test]
    public function articoloConMetaNoscriptEStatoIniziale(): void
    {
        $this->seedSite();
        $response = $this->request('GET', '/moto/passo-dello-stelvio')->assertStatus(200);
        $html = (string) $response->response->getBody();

        self::assertSame('text/html; charset=utf-8', $response->header('Content-Type'));
        self::assertStringContainsString('<title>Passo dello Stelvio · Il mio sito</title>', $html);
        self::assertStringContainsString('<meta name="description" content="Salita &amp; tornanti">', $html);
        self::assertStringContainsString('<link rel="canonical" href="https://www.example.com/cms/moto/passo-dello-stelvio">', $html);
        self::assertStringContainsString('<meta property="og:type" content="article">', $html);
        self::assertMatchesRegularExpression('#<meta property="og:image" content="https://www\.example\.com/cms/media/\d{4}/\d{2}/[a-f0-9-]+/medium\.jpg">#', $html);
        self::assertStringContainsString('<noscript><header><p><a href="/">Il mio sito</a></p><nav><ul><li><a href="/moto">Moto</a></li></ul></nav></header><main><h1>Passo dello Stelvio</h1>', $html);
        self::assertStringContainsString('src="/assets/index-abc.js"', $html);
        self::assertSame('', $response->header('X-Robots-Tag'));
        self::assertStringContainsString("frame-src 'self' https://www.youtube-nocookie.com", $response->header('Content-Security-Policy'));

        $state = self::initialState($response);
        self::assertSame('/moto/passo-dello-stelvio', $state['path']);
        self::assertSame(200, $state['status']);
        self::assertSame('article', $state['page']['type']);
        self::assertSame('Passo dello Stelvio', $state['page']['data']['article']['title']);
        self::assertSame('Il mio sito', $state['site']['settings']['title']);
        self::assertNull($state['site']['user']);
    }

    #[Test]
    public function redirectConLocationRelativaAllHost(): void
    {
        $ids = $this->seedSite();

        $old = $this->request('GET', '/articolo/' . $ids['article']);
        self::assertSame(301, $old->status());
        self::assertSame('/moto/passo-dello-stelvio', $old->header('Location'));

        self::assertSame('/moto?page=2', $this->request('GET', '/Moto/?page=2')->header('Location'));

        $this->loginAsAdmin('admin2');
        $this->request('POST', '/api/admin/redirects', ['source_path' => '/vecchio', 'target_path' => 'https://altro.example/x', 'status_code' => 302])->assertStatus(201);
        $this->request('POST', '/api/admin/redirects', ['source_path' => '/rimossa', 'status_code' => 410])->assertStatus(201);
        $this->asGuest();
        $external = $this->request('GET', '/vecchio');
        self::assertSame(302, $external->status());
        self::assertSame('https://altro.example/x', $external->header('Location'));
        self::assertSame(410, $this->request('GET', '/rimossa')->status());
    }

    #[Test]
    public function inSottocartella(): void
    {
        $this->seedSite();
        $this->withBasePath('/cms');

        // La home senza slash finale (DirectorySlash è disattivato nell'.htaccess).
        $home = $this->request('GET', '');
        self::assertSame(301, $home->status());
        self::assertSame('/cms/', $home->header('Location'));

        self::assertSame('/cms/moto', $this->request('GET', '/Moto')->header('Location'));
        $html = (string) $this->request('GET', '/moto')->assertStatus(200)->response->getBody();
        self::assertStringContainsString('<base href="/cms/">', $html);
        self::assertStringContainsString('src="/cms/assets/index-abc.js"', $html);
        self::assertStringContainsString('<a href="/cms/moto">Moto</a>', $html);
    }

    #[Test]
    public function erroriConLaShellEStatusCorretti(): void
    {
        $this->seedSite();

        $missing = $this->request('GET', '/non-esiste')->assertStatus(404);
        self::assertStringContainsString('<title>Pagina non trovata · Il mio sito</title>', (string) $missing->response->getBody());
        self::assertSame('noindex', $missing->header('X-Robots-Tag'));
        self::assertSame(['problem' => 'not-found'], self::initialState($missing)['page']);
        self::assertSame(1, $this->db()->fetchValue("SELECT hits FROM not_found_log WHERE path = '/non-esiste'"));

        $reserved = $this->request('GET', '/moto/riservato')->assertStatus(401);
        self::assertSame(['problem' => 'login-required'], self::initialState($reserved)['page']);
        self::assertStringNotContainsString('Corpo di Riservato', (string) $reserved->response->getBody());

        $this->createUser('mario');
        $this->login('mario')->assertStatus(200);
        $member = $this->request('GET', '/moto/riservato')->assertStatus(200);
        self::assertSame('noindex', $member->header('X-Robots-Tag'));
        self::assertSame('private, no-cache', $member->header('Cache-Control'));
        self::assertSame('mario', self::initialState($member)['site']['user']['username']);
    }

    #[Test]
    public function pagineDellApplicazioneNoindex(): void
    {
        $this->seedSite();
        foreach (['/admin', '/admin/articoli/5', '/setup'] as $path) {
            $response = $this->request('GET', $path)->assertStatus(200);
            self::assertSame('noindex', $response->header('X-Robots-Tag'), $path);
            self::assertSame('app', self::initialState($response)['page']['type'], $path);
        }
        self::assertSame('noindex', $this->request('GET', '/accedi')->assertStatus(200)->header('X-Robots-Tag'));
        self::assertSame('noindex', $this->request('GET', '/cerca?q=moto')->assertStatus(200)->header('X-Robots-Tag'));
        self::assertSame(404, $this->request('GET', '/api/non-esiste')->status());
    }

    #[Test]
    public function sitemapERobots(): void
    {
        $ids = $this->seedSite();
        $this->loginAsAdmin('admin2');
        $album = $this->request('POST', '/api/admin/albums', ['title' => 'Mare'])->assertStatus(201);
        $this->request('POST', '/api/admin/albums', ['title' => 'Privato', 'access' => 'registered'])->assertStatus(201);
        $this->createCategory('Bozze', null, ['is_published' => false]);
        $this->asGuest();

        $sitemap = $this->request('GET', '/sitemap.xml')->assertStatus(200);
        self::assertSame('application/xml; charset=utf-8', $sitemap->header('Content-Type'));
        $xml = simplexml_load_string((string) $sitemap->response->getBody());
        self::assertNotFalse($xml);
        $urls = [];
        foreach ($xml->url as $url) {
            $urls[] = (string) $url->loc;
        }
        $base = 'https://www.example.com/cms';
        self::assertSame([
            "{$base}/",
            "{$base}/moto",
            "{$base}/moto/passo-dello-stelvio",
            "{$base}/album",
            "{$base}/album/mare",
        ], $urls);
        self::assertStringContainsString('<lastmod>', (string) $sitemap->response->getBody());
        unset($ids, $album);

        $robots = (string) $this->request('GET', '/robots.txt')->assertStatus(200)->response->getBody();
        self::assertStringContainsString("Disallow: /cms/admin\n", $robots);
        self::assertStringContainsString("Disallow: /cms/cerca\n", $robots);
        self::assertStringContainsString('Sitemap: https://www.example.com/cms/sitemap.xml', $robots);
    }
}
