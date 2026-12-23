<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Site;

use MyCms\Tests\Support\ContentTestCase;
use MyCms\Tests\Support\TestImages;
use PHPUnit\Framework\Attributes\Test;

/**
 * Meta della shell (§9.3): immagine social, date, dati strutturati, precaricamento e sitemap.
 */
final class SeoMetaTest extends ContentTestCase
{
    private const TEMPLATE = '<!doctype html><html lang="it"><head><meta charset="UTF-8"><title>MyCms</title></head><body><div id="root"></div></body></html>';

    protected function setUp(): void
    {
        parent::setUp();
        file_put_contents(sys_get_temp_dir() . '/index.html', self::TEMPLATE);
    }

    protected function tearDown(): void
    {
        @unlink(sys_get_temp_dir() . '/index.html');
        parent::tearDown();
    }

    private function html(string $path): string
    {
        return (string) $this->request('GET', $path)->assertStatus(200)->response->getBody();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function jsonLd(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

        return array_map(static function (string $json): array {
            $data = json_decode($json, true);
            self::assertIsArray($data);

            /** @var array<string, mixed> $data */
            return $data;
        }, $m[1]);
    }

    #[Test]
    public function immagineSocialDateEDatiStrutturati(): void
    {
        $this->loginAsAdmin();
        $this->request('PUT', '/api/admin/settings', ['site.title' => 'Sito'])->assertStatus(200);
        $category = self::int($this->createCategory('Moto')['id']);
        $icon = $this->upload('/api/admin/media', TestImages::create('jpeg', 96, 96, 'icona.jpg'))->assertStatus(201);
        $slide = $this->upload('/api/admin/media', TestImages::create('jpeg', 1696, 600, 'slide.jpg'), null, ['alt' => 'Panorama'])->assertStatus(201);
        $body = '<p><img src="' . $icon->get('html_src') . '"></p>';
        $home = self::int($this->createArticle('Benvenuto', $category, ['body_html' => $body])['id']);
        $this->createArticle('Stelvio </script>', $category, ['body_html' => $body, 'slug' => 'stelvio']);
        $this->createArticle('Segreto', $category, ['access' => 'registered']);
        $this->createMenuItem('Home', 'home', $home);
        $this->createMenuItem('Moto', 'category_blog', $category);

        // Senza immagini adatte: twitter:card summary.
        $this->asGuest();
        $html = $this->html('/moto/stelvio');
        self::assertStringContainsString('<meta name="twitter:card" content="summary">', $html);
        self::assertStringNotContainsString('og:image', $html);

        $this->loginAsAdmin('admin2');
        $this->request('PUT', '/api/admin/settings', ['home.slides' => [['media_id' => $slide->get('id'), 'title' => '', 'link' => '']]])->assertStatus(200);
        $this->asGuest();

        $html = $this->html('/moto/stelvio');
        self::assertMatchesRegularExpression('#<meta property="og:image" content="https://www\.example\.com/cms/media/[^"]+/large\.jpg">#', $html);
        self::assertStringContainsString('<meta property="og:image:width" content="1696">', $html);
        self::assertStringContainsString('<meta property="og:image:height" content="600">', $html);
        self::assertStringContainsString('<meta property="og:image:alt" content="Panorama">', $html);
        self::assertStringContainsString('<meta property="article:published_time" content="2026-11-12T09:00:00Z">', $html);
        self::assertStringContainsString('<meta property="article:modified_time" content="', $html);
        self::assertStringNotContainsString('rel="preload"', $html);
        [$article, $breadcrumbs] = self::jsonLd($html);
        self::assertSame('Article', $article['@type']);
        self::assertSame('Stelvio </script>', $article['headline']);
        self::assertSame('https://www.example.com/cms/moto/stelvio', $article['mainEntityOfPage']);
        self::assertSame('2026-11-12T09:00:00Z', $article['datePublished']);
        self::assertSame(['Sito', 'Moto', 'Stelvio </script>'], array_column((array) $breadcrumbs['itemListElement'], 'name'));

        // Home: WebSite e precaricamento della prima slide, niente Article.
        $html = $this->html('/');
        self::assertMatchesRegularExpression('#<link rel="preload" as="image" type="image/webp" imagesrcset="/media/[^ ]+/thumb\.webp 400w, /media/[^ ]+/medium\.webp 1024w, /media/[^ ]+/large\.webp 1696w" imagesizes="\(min-width: 74rem\) 71\.5rem, calc\(100vw - 2\.5rem\)" fetchpriority="high">#', $html);
        self::assertStringNotContainsString('article:published_time', $html);
        $data = self::jsonLd($html);
        self::assertCount(1, $data);
        self::assertSame('WebSite', $data[0]['@type']);
        self::assertSame('https://www.example.com/cms/cerca?q={search_term_string}', $data[0]['potentialAction']['target']['urlTemplate']);

        // Contenuti riservati: niente dati strutturati né date.
        $this->createUser('mario');
        $this->login('mario')->assertStatus(200);
        $html = $this->html('/moto/segreto');
        self::assertSame([], self::jsonLd($html));
        self::assertStringNotContainsString('article:published_time', $html);
    }

    #[Test]
    public function ilPrecaricamentoSegueLaLarghezzaDelloSlideshowConLaColonnaDestra(): void
    {
        $this->loginAsAdmin();
        $slide = $this->upload('/api/admin/media', TestImages::create('jpeg', 1696, 600, 'slide.jpg'))->assertStatus(201);
        $this->request('PUT', '/api/admin/settings', ['home.slides' => [['media_id' => $slide->get('id'), 'title' => '', 'link' => '']]])->assertStatus(200);
        $this->request('POST', '/api/admin/blocks', ['title' => 'Testo', 'type' => 'html', 'position' => 'sidebar', 'content_html' => '<p>Ciao</p>'])->assertStatus(201);
        $this->asGuest();

        self::assertStringContainsString(
            'imagesizes="(min-width: 74rem) 49.5rem, (min-width: 62rem) calc(100vw - 24.5rem), calc(100vw - 2.5rem)"',
            $this->html('/'),
        );

        // La voce home sostituisce la colonna destra con una vuota: slideshow a tutta larghezza.
        $this->loginAsAdmin('admin2');
        $this->createMenuItem('Home', 'home', null, ['sidebar' => ['mode' => 'replace', 'show_visits' => true, 'blocks' => []]]);
        $this->asGuest();
        self::assertStringContainsString('imagesizes="(min-width: 74rem) 71.5rem, calc(100vw - 2.5rem)"', $this->html('/'));
    }

    #[Test]
    public function sitemapConLastmodDegliArticoliESenzaCategorieFuoriMenu(): void
    {
        $this->loginAsAdmin();
        $category = self::int($this->createCategory('Moto')['id']);
        $sub = self::int($this->createCategory('Alpi', $category)['id']);
        $pages = self::int($this->createCategory('Pagine statiche')['id']);
        $this->createMenuItem('Moto', 'category_blog', $category);
        $about = self::int($this->createArticle('Chi sono', $pages)['id']);
        $this->createMenuItem('Chi sono', 'article', $about);
        $this->clock->advance(86400);
        $this->logout(); // la sessione è scaduta per inattività
        $this->loginAsAdmin('admin2');
        $this->createArticle('Stelvio', $sub);
        $this->asGuest();

        $xml = simplexml_load_string((string) $this->request('GET', '/sitemap.xml')->assertStatus(200)->response->getBody());
        self::assertNotFalse($xml);
        $entries = [];
        foreach ($xml->url as $url) {
            $entries[(string) $url->loc] = (string) $url->lastmod;
        }
        $base = 'https://www.example.com/cms';
        self::assertArrayNotHasKey("{$base}/categoria/pagine-statiche", $entries);
        self::assertArrayHasKey("{$base}/chi-sono", $entries);
        self::assertStringStartsWith('2026-11-13', $entries["{$base}/moto"]);
        self::assertStringStartsWith('2026-11-13', $entries["{$base}/moto/alpi"]);
    }
}
