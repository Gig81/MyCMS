<?php

declare(strict_types=1);

namespace MyCms\Tests\Unit\Html;

use MyCms\Application\Exception\ValidationException;
use MyCms\Application\Settings\Settings;
use MyCms\Config;
use MyCms\Infrastructure\Cache\ContentCache;
use MyCms\Infrastructure\Database\ConnectionFactory;
use MyCms\Infrastructure\Database\Database;
use MyCms\Infrastructure\Html\HtmlSanitizer;
use MyCms\Infrastructure\Persistence\SettingsRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Sanitizzazione dei campo *_html (§9.1). Le allowlist sono passate esplicitamente: il DB non serve.
 */
final class HtmlSanitizerTest extends TestCase
{
    private const IFRAME_HOSTS = ['www.youtube-nocookie.com', 'player.vimeo.com'];
    private const IMAGE_HOSTS = ['images.example.org'];
    private const MEDIA_HOSTS = ['audio.example.org'];

    private HtmlSanitizer $sanitizer;

    protected function setUp(): void
    {
        $config = Config::fromArray([
            'APP_URL' => 'https://www.example.com/cms',
            'STORAGE_PATH' => sys_get_temp_dir() . '/mycms-unit-storage',
        ], '/app');
        $settings = new Settings(new SettingsRepository(new Database(new ConnectionFactory($config))), new ContentCache($config));
        $this->sanitizer = new HtmlSanitizer($settings, $config);
    }

    private function purify(string $html): string
    {
        return $this->sanitizer->purify($html, self::IFRAME_HOSTS, self::IMAGE_HOSTS, self::MEDIA_HOSTS);
    }

    /**
     * Payload XSS: nessuno deve lasciare script, gestori di eventi, URL javascript:/data:/vbscript:,
     * stili, form, oggetti incorporati o iframe non ammessi.
     *
     * @return iterable<string, array{string}>
     */
    public static function xssPayloads(): iterable
    {
        yield 'script' => ['<p>ciao</p><script>alert(1)</script>'];
        yield 'script maiuscolo' => ['<SCRIPT SRC=//evil.example/x.js></SCRIPT>'];
        yield 'img onerror' => ['<img src="x.jpg" onerror="alert(1)" alt="">'];
        yield 'img src javascript' => ['<img src="javascript:alert(1)" alt="">'];
        yield 'img data uri' => ['<img src="data:image/svg+xml;base64,PHN2ZyBvbmxvYWQ9YWxlcnQoMSk+" alt="">'];
        yield 'svg onload' => ['<svg onload="alert(1)"><circle r="1"/></svg>'];
        yield 'link javascript' => ['<a href="javascript:alert(1)">x</a>'];
        yield 'link javascript con entità' => ['<a href="jav&#x09;ascript:alert(1)">x</a>'];
        yield 'link javascript con tab' => ["<a href=\"java\tscript:alert(1)\">x</a>"];
        yield 'link vbscript' => ['<a href="vbscript:msgbox(1)">x</a>'];
        yield 'link data' => ['<a href="data:text/html,<script>alert(1)</script>">x</a>'];
        yield 'onclick' => ['<p onclick="alert(1)">clic</p>'];
        yield 'onmouseover senza virgolette' => ['<b onmouseover=alert(1)>x</b>'];
        yield 'style expression' => ['<p style="width: expression(alert(1))">x</p>'];
        yield 'style url javascript' => ['<p style="background:url(javascript:alert(1))">x</p>'];
        yield 'iframe javascript' => ['<iframe src="javascript:alert(1)"></iframe>'];
        yield 'iframe host non ammesso' => ['<iframe src="https://evil.example/embed"></iframe>'];
        yield 'iframe http su host ammesso' => ['<iframe src="http://www.youtube-nocookie.com/embed/x"></iframe>'];
        yield 'iframe host simile' => ['<iframe src="https://www.youtube-nocookie.com.evil.example/embed/x"></iframe>'];
        yield 'iframe srcdoc' => ['<iframe srcdoc="<script>alert(1)</script>" src="https://player.vimeo.com/video/1"></iframe>'];
        yield 'object' => ['<object data="https://evil.example/x.swf"></object>'];
        yield 'embed' => ['<embed src="https://evil.example/x.swf">'];
        yield 'form' => ['<form action="https://evil.example"><input name="password"><button>Invia</button></form>'];
        yield 'meta refresh' => ['<meta http-equiv="refresh" content="0;url=javascript:alert(1)">'];
        yield 'base href' => ['<base href="https://evil.example/">'];
        yield 'style tag' => ['<style>body{background:url("javascript:alert(1)")}</style>'];
        yield 'math mxss' => ['<math><mtext><table><mglyph><style><img src=x onerror=alert(1)></style></mglyph></table></mtext></math>'];
        yield 'commento condizionale' => ['<!--[if gte IE 4]><script>alert(1)</script><![endif]-->'];
        yield 'attributo spezzato' => ['<img src="x" alt="a"onerror="alert(1)">'];
        yield 'immagine esterna non ammessa' => ['<img src="https://tracker.example/pixel.gif" alt="">'];
        yield 'immagine esterna http' => ['<img src="http://images.example.org/foto.jpg" alt="">'];
        yield 'formaction' => ['<button formaction="javascript:alert(1)">x</button>'];
        yield 'details ontoggle' => ['<details open ontoggle="alert(1)"><summary>x</summary></details>'];
        yield 'audio da host non ammesso' => ['<audio src="https://evil.example/a.mp3" controls></audio>'];
        yield 'audio http' => ['<audio src="http://audio.example.org/a.mp3" controls></audio>'];
        yield 'video con onplay' => ['<video src="media/2026/11/x/original.mp4" onplay="alert(1)" controls></video>'];
        yield 'video poster esterno' => ['<video src="media/2026/11/x/original.mp4" poster="https://tracker.example/p.jpg"></video>'];
        yield 'target non ammesso' => ['<a href="https://example.org" target="_parent">x</a>'];
    }

    #[Test]
    #[DataProvider('xssPayloads')]
    public function rimuoveIPayloadXss(string $payload): void
    {
        $clean = mb_strtolower($this->purify($payload));

        foreach (['<script', 'javascript:', 'vbscript:', 'data:', 'onerror', 'onload', 'onclick', 'onmouseover', 'ontoggle',
            'style=', '<style', 'expression(', '<object', '<embed', '<form', '<input', '<meta', '<base', '<svg', 'srcdoc',
            'evil.example', 'tracker.example', 'http://images', 'http://www.youtube', 'formaction', '_parent', '<math', 'onplay', 'http://audio'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $clean, "Payload: {$payload}");
        }
    }

    #[Test]
    public function conservaIlContenutoDellEditor(): void
    {
        $html = '<h2>Titolo</h2><p><strong>Grassetto</strong>, <em>corsivo</em> e <a href="https://example.org" target="_blank">link</a>.</p>'
            . '<ul><li>uno</li></ul><ol start="3"><li>tre</li></ol><blockquote><p>citazione</p></blockquote>'
            . '<table><thead><tr><th scope="col">A</th></tr></thead><tbody><tr><td colspan="2">1</td></tr></tbody></table>'
            . '<figure class="align-right"><img src="media/2026/11/abc/medium.jpg" alt="Una foto" width="800" height="600" loading="lazy"><figcaption>Didascalia</figcaption></figure>'
            . '<hr><p><img src="https://images.example.org/foto.jpg" alt="Esterna"></p>'
            . '<iframe src="https://www.youtube-nocookie.com/embed/abc" width="560" height="315" title="Video" allowfullscreen></iframe>';

        $clean = $this->purify($html);

        foreach (['<h2>Titolo</h2>', '<strong>Grassetto</strong>', '<em>corsivo</em>', 'href="https://example.org"', 'target="_blank"',
            'rel="noreferrer noopener"', '<ol start="3">', '<blockquote>', '<th scope="col">A</th>', '<td colspan="2">1</td>',
            '<figure class="align-right">', 'src="media/2026/11/abc/medium.jpg"', 'loading="lazy"', '<figcaption>Didascalia</figcaption>',
            'src="https://images.example.org/foto.jpg"', 'src="https://www.youtube-nocookie.com/embed/abc"', 'allowfullscreen', '<hr />'] as $expected) {
            self::assertStringContainsString($expected, $clean);
        }
    }

    #[Test]
    public function conservaAudioEVideo(): void
    {
        $clean = $this->purify('<audio src="media/2026/12/abc/original.mp3" controls="controls" preload="metadata" loop></audio>'
            . '<audio src="https://audio.example.org/brano.ogg" controls></audio>'
            . '<video src="media/2026/12/abc/original.mp4" controls poster="media/2026/12/def/medium.jpg" width="640" height="360"></video>');

        foreach (['<audio src="media/2026/12/abc/original.mp3"', 'preload="metadata"', 'loop="loop"', '</audio>',
            'src="https://audio.example.org/brano.ogg"', '<video src="media/2026/12/abc/original.mp4"', 'poster="media/2026/12/def/medium.jpg"', '</video>'] as $expected) {
            self::assertStringContainsString($expected, $clean);
        }
    }

    #[Test]
    public function audioDaHostNonAmmessoDaUnErroreParlante(): void
    {
        try {
            $this->sanitizer->purifyField('body_html', '<audio src="https://evil.example/a.mp3"></audio>', [], [], self::MEDIA_HOSTS);
            self::fail('Attesa ValidationException');
        } catch (ValidationException $e) {
            self::assertStringContainsString('evil.example', $e->errors['body_html']);
            self::assertStringContainsString('Impostazioni', $e->errors['body_html']);
        }
        self::assertNull(HtmlSanitizer::mediaUrlError('media/2026/12/abc/original.mp3', []));
        self::assertNull(HtmlSanitizer::mediaUrlError('https://AUDIO.example.org/x.mp3', self::MEDIA_HOSTS));
        self::assertNotNull(HtmlSanitizer::mediaUrlError('http://audio.example.org/x.mp3', self::MEDIA_HOSTS));
        self::assertNotNull(HtmlSanitizer::mediaUrlError('//evil.example/x.mp3', self::MEDIA_HOSTS));
    }

    #[Test]
    public function classiNonAmmesseVengonoTolte(): void
    {
        self::assertSame('<p class="align-center">x</p>', $this->purify('<p class="align-center evil-overlay">x</p>'));
    }

    #[Test]
    public function senzaHostAmmessiNessunIframe(): void
    {
        self::assertSame('', $this->sanitizer->purify('<iframe src="https://www.youtube-nocookie.com/embed/abc"></iframe>', [], [], []));
    }

    #[Test]
    public function ancheLeImmaginiDelSitoSonoAmmesse(): void
    {
        self::assertStringContainsString(
            'src="https://www.example.com/cms/media/x.jpg"',
            $this->purify('<img src="https://www.example.com/cms/media/x.jpg" alt="x">'),
        );
    }

    #[Test]
    public function htmlVuotoRestaVuoto(): void
    {
        self::assertSame('', $this->purify('   '));
    }
}
