<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Content;

use MyCms\Tests\Support\ContentTestCase;
use MyCms\Tests\Support\TestImages;
use PHPUnit\Framework\Attributes\Test;

/**
 * Audio e video nella media library (M7), nuovi tipi di blocco (A18), colonna destra per contenuto
 * (P21, A19) e allowlist content.media_hosts con errori espliciti.
 */
final class WidgetsTest extends ContentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    /** WAV PCM minimale (fileinfo lo riconosce come audio/x-wav). */
    private static function wav(string $name): string
    {
        $samples = str_repeat("\x00\x00", 800);
        $data = 'RIFF' . pack('V', 36 + \strlen($samples)) . 'WAVE'
            . 'fmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
            . 'data' . pack('V', \strlen($samples)) . $samples;

        return TestImages::text($data, $name);
    }

    private function uploadWav(): int
    {
        $media = $this->upload('/api/admin/media', self::wav('brano.wav'))->assertStatus(201);
        self::assertSame(['audio', 'audio/wav', 0], [$media->get('kind'), $media->get('mime'), $media->get('width')]);
        self::assertMatchesRegularExpression('#^/media/\d{4}/\d{2}/[a-f0-9-]{36}/original\.wav$#', (string) $media->get('url'));
        self::assertStringEndsWith('/original.wav', (string) $media->get('html_src'));

        return self::int($media->get('id'));
    }

    private function uploadImage(): int
    {
        return self::int($this->upload('/api/admin/media', TestImages::create('jpeg', 300, 200, 'foto.jpg'), null, ['alt' => 'Una foto'])->assertStatus(201)->get('id'));
    }

    #[Test]
    public function caricamentoDiAudioEFiltroPerTipo(): void
    {
        $audio = $this->uploadWav();
        $image = $this->uploadImage();

        self::assertSame([$audio], array_column((array) $this->request('GET', '/api/admin/media?kind=audio')->assertStatus(200)->get('data'), 'id'));
        self::assertSame([$image], array_column((array) $this->request('GET', '/api/admin/media?kind=image')->assertStatus(200)->get('data'), 'id'));

        // Estensione incoerente e audio negli album sono rifiutati.
        $this->upload('/api/admin/media', self::wav('brano.mp3'))->assertProblem(422, 'validation');
        $album = self::int($this->request('POST', '/api/admin/albums', ['title' => 'Gita'])->assertStatus(201)->get('id'));
        $this->upload('/api/admin/media', self::wav('altro.wav'), null, ['album_id' => (string) $album])->assertProblem(422, 'validation');
        $this->request('PUT', "/api/admin/albums/{$album}/photos", ['photos' => [['media_id' => $audio, 'caption' => '']]])->assertProblem(422, 'validation');
    }

    #[Test]
    public function audioEsternoSoloDaHostAmmessi(): void
    {
        $block = ['title' => 'Radio', 'type' => 'audio', 'config' => ['url' => 'https://audio.example.org/brano.mp3']];
        $error = $this->request('POST', '/api/admin/blocks', $block)->assertProblem(422, 'validation');
        self::assertStringContainsString('audio.example.org', (string) $error->get('errors')['config.url']);
        self::assertStringContainsString('Impostazioni', (string) $error->get('errors')['config.url']);

        $this->request('PUT', '/api/admin/settings', ['content.media_hosts' => ['audio.example.org']])->assertStatus(200);
        $created = $this->request('POST', '/api/admin/blocks', $block)->assertStatus(201);
        self::assertSame('https://audio.example.org/brano.mp3', $created->get('config.url'));

        $this->asGuest();
        $public = $this->request('GET', '/api/site')->assertStatus(200)->get('blocks.sidebar.0');
        self::assertSame(['type' => 'audio', 'media' => ['url' => 'https://audio.example.org/brano.mp3', 'poster' => null], 'caption' => ''], array_intersect_key((array) $public, ['type' => 1, 'media' => 1, 'caption' => 1]));
        $csp = $this->request('GET', '/')->header('Content-Security-Policy');
        self::assertStringContainsString("media-src 'self' https://audio.example.org", $csp);
    }

    #[Test]
    public function nuoviTipiDiBlocco(): void
    {
        $audio = $this->uploadWav();
        $image = $this->uploadImage();

        $this->request('POST', '/api/admin/blocks', ['title' => 'Mappa', 'type' => 'iframe', 'config' => ['url' => 'https://evil.example/x']])
            ->assertProblem(422, 'validation');
        $this->request('POST', '/api/admin/blocks', ['title' => 'Mappa', 'type' => 'iframe', 'config' => ['url' => 'https://www.openstreetmap.org/export/embed.html', 'height' => 250]])
            ->assertStatus(201);
        $this->request('POST', '/api/admin/blocks', ['title' => 'Brano', 'type' => 'audio', 'config' => ['media_id' => $image]])
            ->assertProblem(422, 'validation');
        $this->request('POST', '/api/admin/blocks', ['title' => 'Brano', 'type' => 'audio', 'config' => ['media_id' => $audio, 'url' => 'https://x.example/a.mp3']])
            ->assertProblem(422, 'validation');
        $this->request('POST', '/api/admin/blocks', ['title' => 'Brano', 'type' => 'audio', 'config' => ['media_id' => $audio, 'caption' => 'Sigla']])->assertStatus(201);
        $this->request('POST', '/api/admin/blocks', ['title' => 'Foto', 'type' => 'image', 'config' => ['media_id' => $image, 'link' => '/moto']])->assertStatus(201);
        $this->request('POST', '/api/admin/blocks', ['title' => 'Galleria', 'type' => 'gallery', 'config' => ['media_ids' => [$image, $audio]]])
            ->assertProblem(422, 'validation');
        $this->request('POST', '/api/admin/blocks', ['title' => 'Galleria', 'type' => 'gallery', 'config' => ['media_ids' => [$image]]])->assertStatus(201);
        $this->request('POST', '/api/admin/blocks', ['title' => 'Visite', 'type' => 'visit_counter', 'show_title' => false, 'config' => ['show_countries' => false]])->assertStatus(201);

        // I media usati dai blocchi non si possono eliminare.
        $this->request('DELETE', "/api/admin/media/{$audio}")->assertProblem(409, 'in-use');

        $this->asGuest();
        $blocks = (array) $this->request('GET', '/api/site')->assertStatus(200)->get('blocks.sidebar');
        self::assertSame(['iframe', 'audio', 'image', 'gallery', 'visit_counter'], array_column($blocks, 'type'));
        self::assertSame(['url' => 'https://www.openstreetmap.org/export/embed.html', 'height' => 250], $blocks[0]['iframe']);
        self::assertStringEndsWith('/original.wav', $blocks[1]['media']['url']);
        self::assertSame('Sigla', $blocks[1]['caption']);
        self::assertSame(['Una foto', '/moto'], [$blocks[2]['image']['alt'], $blocks[2]['link']]);
        self::assertCount(1, $blocks[3]['images']);
        self::assertSame(['show_page' => true, 'show_total' => true, 'show_countries' => false], $blocks[4]['visits']);
    }

    #[Test]
    public function colonnaDestraDiArticoloEPagina(): void
    {
        $image = $this->uploadImage();
        $moto = self::int($this->createCategory('Moto')['id']);
        $sidebar = [
            'mode' => 'replace',
            'show_visits' => false,
            'blocks' => [
                ['type' => 'html', 'title' => 'Nota', 'content_html' => '<p>Ciao<script>x</script></p>'],
                ['type' => 'image', 'title' => '', 'config' => ['media_id' => $image, 'caption' => 'Lago']],
            ],
        ];
        $article = $this->createArticle('Giro del lago', $moto, ['sidebar' => $sidebar]);
        $id = self::int($article['id']);
        self::assertSame('replace', $article['sidebar']['mode']);
        self::assertSame('<p>Ciao</p>', $article['sidebar']['blocks'][0]['content_html']);
        self::assertFalse($article['sidebar']['blocks'][1]['show_title']);
        $this->request('DELETE', "/api/admin/media/{$image}")->assertProblem(409, 'in-use');

        // Un PUT senza "sidebar" la conserva; null la riporta al default.
        $kept = $this->request('PUT', "/api/admin/articles/{$id}", ['title' => 'Giro del lago', 'category_id' => $moto, 'status' => 'published'])->assertStatus(200);
        self::assertCount(2, (array) $kept->get('sidebar.blocks'));

        $this->createMenuItem('Moto', 'category_blog', $moto, ['sidebar' => ['blocks' => [['type' => 'html', 'title' => 'Sezione', 'content_html' => '<p>Moto</p>']]]]);
        $errors = $this->request('POST', '/api/admin/menu-items', ['title' => 'X', 'type' => 'contact', 'sidebar' => ['blocks' => [['type' => 'iframe', 'title' => 'Mappa', 'config' => ['url' => 'https://evil.example/']]]]])
            ->assertProblem(422, 'validation')->get('errors');
        self::assertArrayHasKey('sidebar.blocks.0.config.url', (array) $errors);

        $this->asGuest();
        $page = $this->resolve('/moto/giro-del-lago')->assertStatus(200);
        self::assertSame(['replace', false], [$page->get('sidebar.mode'), $page->get('sidebar.show_visits')]);
        self::assertSame([-1, -2], array_column((array) $page->get('sidebar.blocks'), 'id'));
        self::assertSame('Lago', $page->get('sidebar.blocks.1.caption'));
        $category = $this->resolve('/moto')->assertStatus(200);
        self::assertSame(['append', '<p>Moto</p>'], [$category->get('sidebar.mode'), $category->get('sidebar.blocks.0.content_html')]);
        // La shell porta gli stessi dati nello stato iniziale.
        $shell = (string) $this->request('GET', '/moto/giro-del-lago')->response->getBody();
        self::assertStringContainsString('"mode":"replace"', $shell);

        $this->login('admin');
        $reset = $this->request('PUT', "/api/admin/articles/{$id}", ['title' => 'Giro del lago', 'category_id' => $moto, 'status' => 'published', 'sidebar' => null])->assertStatus(200);
        self::assertSame(['mode' => 'append', 'show_visits' => true, 'blocks' => []], $reset->get('sidebar'));
        $this->request('DELETE', "/api/admin/media/{$image}")->assertStatus(204);
    }

    #[Test]
    public function audioNelTestoDegliArticoli(): void
    {
        $audio = $this->uploadWav();
        $src = (string) $this->request('GET', "/api/admin/media/{$audio}")->get('html_src');
        $moto = self::int($this->createCategory('Moto')['id']);

        $article = $this->createArticle('Con audio', $moto, ['body_html' => "<audio src=\"{$src}\" controls></audio>"]);
        self::assertStringContainsString("<audio src=\"{$src}\" controls=\"controls\"></audio>", (string) $article['body_html']);
        $this->request('DELETE', "/api/admin/media/{$audio}")->assertProblem(409, 'in-use');

        $error = $this->request('POST', '/api/admin/articles', [
            'title' => 'Esterno', 'category_id' => $moto, 'body_html' => '<audio src="https://radio.example.net/live.mp3"></audio>',
        ])->assertProblem(422, 'validation');
        self::assertStringContainsString('radio.example.net', (string) $error->get('errors')['body_html']);
    }
}
