<?php

declare(strict_types=1);

namespace MyCms\Tests\Unit\Seo;

use MyCms\Seo\ShellDocument;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ShellDocumentTest extends TestCase
{
    private const TEMPLATE = '<!doctype html><html lang="it"><head><meta charset="UTF-8"><title>MyCms</title>'
        . '<script type="module" src="./assets/index-abc.js"></script><link rel="stylesheet" href="./assets/index-abc.css"></head>'
        . '<body><div id="root"></div></body></html>';

    /**
     * @return array{title: string, description: string, canonical: ?string, robots: string, image: ?array{url: string, width: int, height: int, alt: string}, type: string, siteName: string}
     */
    private static function meta(
        string $title = 'Passo dello Stelvio · Il mio sito',
        ?string $canonical = 'https://www.example.com/cms/moto/stelvio',
        ?string $image = 'https://www.example.com/cms/media/x/large.jpg',
        string $robots = 'index',
    ): array {
        return [
            'title' => $title,
            'description' => 'Una salita "storica" & panoramica',
            'canonical' => $canonical,
            'robots' => $robots,
            'image' => $image === null ? null : ['url' => $image, 'width' => 1200, 'height' => 800, 'alt' => 'Foto'],
            'type' => 'article',
            'siteName' => 'Il mio sito',
        ];
    }

    #[Test]
    public function assetSottoIlPrefissoBaseEMeta(): void
    {
        $html = ShellDocument::render(self::TEMPLATE, '/Cartella/Cms', self::meta(), '<p>Testo</p>', ['path' => '/moto/stelvio']);

        self::assertStringContainsString('src="/Cartella/Cms/assets/index-abc.js"', $html);
        self::assertStringContainsString('href="/Cartella/Cms/assets/index-abc.css"', $html);
        self::assertStringContainsString('<head><base href="/Cartella/Cms/">', $html);
        self::assertStringContainsString('<meta name="mycms-base" content="/Cartella/Cms">', $html);
        self::assertStringContainsString('<title>Passo dello Stelvio · Il mio sito</title>', $html);
        self::assertStringContainsString('<meta name="description" content="Una salita &quot;storica&quot; &amp; panoramica">', $html);
        self::assertStringContainsString('<link rel="canonical" href="https://www.example.com/cms/moto/stelvio">', $html);
        self::assertStringContainsString('<meta property="og:type" content="article">', $html);
        self::assertStringContainsString('<meta property="og:image" content="https://www.example.com/cms/media/x/large.jpg">', $html);
        self::assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);
        self::assertStringContainsString('<meta name="robots" content="index, follow">', $html);
        self::assertStringContainsString('<div id="root"></div><noscript><p>Testo</p></noscript><script id="__INITIAL__" type="application/json">', $html);
    }

    #[Test]
    public function allaRadiceIlPrefissoEVuoto(): void
    {
        $html = ShellDocument::render(self::TEMPLATE, '', self::meta(canonical: null, image: null, robots: 'noindex'), '', []);

        self::assertStringContainsString('src="/assets/index-abc.js"', $html);
        self::assertStringContainsString('<base href="/">', $html);
        self::assertStringContainsString('<meta name="mycms-base" content="">', $html);
        self::assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $html);
        self::assertStringNotContainsString('rel="canonical"', $html);
        self::assertStringContainsString('<meta name="twitter:card" content="summary">', $html);
    }

    #[Test]
    public function loStatoInizialeNonPuoChiudereLoScript(): void
    {
        $html = ShellDocument::render(self::TEMPLATE, '', self::meta(title: 'Prezzo $1 \\1'), '', [
            'evil' => '</script><script>alert(1)</script>',
            'amp' => "a & b 'c'",
        ]);

        self::assertStringNotContainsString('</script><script>alert(1)', $html);
        self::assertStringContainsString('\u003C/script\u003E', $html);
        self::assertStringContainsString('<title>Prezzo $1 \\1</title>', $html);
        preg_match('#<script id="__INITIAL__" type="application/json">(.*?)</script>#s', $html, $m);
        self::assertSame(['evil' => '</script><script>alert(1)</script>', 'amp' => "a & b 'c'"], json_decode($m[1] ?? '', true));
    }
}
