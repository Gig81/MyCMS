<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Media;

use MyCms\Tests\Support\ContentTestCase;
use MyCms\Tests\Support\TestImages;
use PHPUnit\Framework\Attributes\Test;

/**
 * Media library (A9, M1–M6).
 */
final class MediaLibraryTest extends ContentTestCase
{
    /**
     * @param array<string, string> $fields
     * @return array<string, mixed>
     */
    private function uploadOk(string $file, ?string $clientName = null, array $fields = []): array
    {
        return $this->upload('/api/admin/media', $file, $clientName, $fields)->assertStatus(201)->json();
    }

    /**
     * @param array<string, mixed> $media
     */
    private function filePath(array $media, string $variant, string $ext): string
    {
        $url = $media['variants'][$variant]['urls'][$ext] ?? null;
        self::assertIsString($url, "Variante {$variant}.{$ext} mancante");

        return $this->mediaPath() . substr($url, \strlen('/media'));
    }

    #[Test]
    public function jpegConExifRicodificatoRuotatoESenzaMetadati(): void
    {
        $admin = $this->loginAsAdmin();
        $source = TestImages::jpegWithExif(1600, 1200, 'telefono.jpg');
        self::assertStringContainsString('Exif', (string) file_get_contents($source));

        $media = $this->uploadOk($source, 'Foto del Passo.JPG', ['alt' => 'Il passo innevato']);

        self::assertSame('image/jpeg', $media['mime']);
        self::assertSame('Foto del Passo.JPG', $media['original_name']);
        self::assertSame('Il passo innevato', $media['alt']);
        // Orientamento 6: i pixel vengono ruotati e larghezza e altezza si scambiano.
        self::assertSame([1200, 1600], [$media['width'], $media['height']]);
        self::assertSame(['original', 'thumb', 'medium', 'large'], array_keys($media['variants']));
        self::assertSame(['width' => 300, 'height' => 400], array_intersect_key($media['variants']['thumb'], ['width' => 1, 'height' => 1]));
        self::assertSame([768, 1024], [$media['variants']['medium']['width'], $media['variants']['medium']['height']]);
        // large è larga quanto l'originale (1600 px di lato lungo): nessun ingrandimento.
        self::assertSame([1200, 1600], [$media['variants']['large']['width'], $media['variants']['large']['height']]);
        self::assertMatchesRegularExpression('#^/media/\d{4}/\d{2}/[a-f0-9-]{36}/original\.jpg$#', $media['url']);
        self::assertMatchesRegularExpression('#^media/\d{4}/\d{2}/[a-f0-9-]{36}/medium\.jpg$#', $media['html_src']);

        foreach (['thumb', 'medium'] as $variant) {
            foreach (['jpg', 'webp'] as $ext) {
                $file = $this->filePath($media, $variant, $ext);
                self::assertFileExists($file);
                $size = getimagesize($file);
                self::assertNotFalse($size);
                self::assertSame([$media['variants'][$variant]['width'], $media['variants'][$variant]['height']], [$size[0], $size[1]]);
            }
        }
        foreach (glob(\dirname($this->filePath($media, 'original', 'jpg')) . '/*') ?: [] as $file) {
            $bytes = (string) file_get_contents($file);
            self::assertStringNotContainsString('Exif', $bytes, basename($file));
            self::assertStringNotContainsString("N\0\0\0", substr($bytes, 0, 200), basename($file));
        }
        // Il segno rosso in alto a sinistra, dopo la rotazione oraria, è in alto a destra.
        $rotated = imagecreatefromjpeg($this->filePath($media, 'thumb', 'jpg'));
        self::assertNotFalse($rotated);
        $rgb = imagecolorat($rotated, 295, 5);
        self::assertGreaterThan(200, ($rgb >> 16) & 0xFF);
        self::assertLessThan(80, $rgb & 0xFF);

        self::assertSame(
            ['uploaded_by' => $admin->id, 'storage_path' => substr(\dirname($media['url']), \strlen('/media/'))],
            $this->db()->fetch('SELECT uploaded_by, storage_path FROM media WHERE id = ?', [$media['id']]),
        );
        self::assertSame('upload', $this->db()->fetchValue("SELECT action FROM audit_log WHERE entity_type = 'media'"));
        self::assertFileExists($this->mediaPath() . '/.htaccess');
        self::assertStringContainsString('Require all denied', (string) file_get_contents($this->mediaPath() . '/.htaccess'));
    }

    #[Test]
    public function formatiAmmessiConVariantiNelFormatoOriginaleEWebp(): void
    {
        $this->loginAsAdmin();

        $png = $this->uploadOk(TestImages::create('png', 2500, 1000, 'trasparente.png', alpha: true));
        self::assertSame('image/png', $png['mime']);
        self::assertSame(['original', 'thumb', 'medium', 'large'], array_keys($png['variants']));
        self::assertSame(['png', 'webp'], array_keys($png['variants']['large']['urls']));
        self::assertSame([2048, 819], [$png['variants']['large']['width'], $png['variants']['large']['height']]);
        $thumb = imagecreatefrompng($this->filePath($png, 'thumb', 'png'));
        self::assertNotFalse($thumb);
        self::assertGreaterThan(0, (imagecolorat($thumb, 399, 159) >> 24) & 0x7F, 'Trasparenza persa');

        $gif = $this->uploadOk(TestImages::create('gif', 300, 200, 'piccola.gif'));
        self::assertSame(['original', 'thumb'], array_keys($gif['variants']));
        self::assertSame(['gif', 'webp'], array_keys($gif['variants']['thumb']['urls']));

        $webp = $this->uploadOk(TestImages::create('webp', 1200, 800, 'foto.webp'));
        self::assertSame(['webp'], array_keys($webp['variants']['medium']['urls']));
        self::assertStringEndsWith('/medium.webp', $webp['html_src']);
    }

    #[Test]
    public function fileNonValidiRifiutati(): void
    {
        $this->loginAsAdmin();
        $jpeg = TestImages::create('jpeg', 200, 100, 'vera.jpg');
        $cases = [
            'testo con estensione jpg' => [TestImages::text('non sono una immagine', 'finta.jpg'), null],
            'estensione incoerente' => [$jpeg, 'foto.png'],
            'svg' => [TestImages::text('<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>', 'disegno.svg'), null],
            'script php' => [TestImages::text('<?php echo "ciao";', 'shell.php'), null],
            'php con estensione jpg' => [TestImages::text('<?php echo "ciao";', 'shell.php.jpg'), null],
            'troppo grande' => [TestImages::create('png', 3000, 2600, 'enorme.png'), null],
            'vuoto' => [TestImages::text('', 'vuoto.jpg'), null],
            'jpeg troncato' => [TestImages::text(substr((string) file_get_contents($jpeg), 0, 300), 'troncato.jpg'), null],
        ];
        foreach ($cases as $label => [$file, $name]) {
            $response = $this->upload('/api/admin/media', $file, $name);
            self::assertSame(422, $response->status(), "{$label}: " . $response->response->getBody());
            self::assertArrayHasKey('file', (array) $response->get('errors'), $label);
        }
        $this->upload('/api/admin/media', $jpeg, null, [], UPLOAD_ERR_INI_SIZE)->assertProblem(422, 'validation');
        $this->upload('/api/admin/media', $jpeg, null, ['album_id' => '999'])->assertProblem(422, 'validation');

        self::assertSame(0, $this->db()->fetchValue('SELECT COUNT(*) FROM media'));
        // Nessuna cartella orfana lasciata dagli upload rifiutati.
        self::assertSame([], glob($this->mediaPath() . '/*/*/*') ?: []);
    }

    #[Test]
    public function unaGifConCodiceInCodaVieneRipulita(): void
    {
        $this->loginAsAdmin();
        $gif = TestImages::create('gif', 120, 80, 'poliglotta.gif');
        file_put_contents($gif, '<?php system($_GET["c"]); ?>', FILE_APPEND);

        $media = $this->uploadOk($gif);

        foreach (glob(\dirname($this->filePath($media, 'original', 'gif')) . '/*') ?: [] as $file) {
            self::assertStringNotContainsString('<?php', (string) file_get_contents($file));
        }
    }

    #[Test]
    public function elencoAltEdEliminazioneBloccataSeInUso(): void
    {
        $this->loginAsAdmin();
        $first = $this->uploadOk(TestImages::create('jpeg', 800, 600, 'lago.jpg'), 'lago.jpg');
        $this->clock->advance(60);
        $second = $this->uploadOk(TestImages::create('jpeg', 800, 600, 'monte.jpg'), 'monte.jpg', ['alt' => 'Il monte']);

        $list = $this->request('GET', '/api/admin/media')->assertStatus(200);
        self::assertSame([$second['id'], $first['id']], array_column((array) $list->get('data'), 'id'));
        self::assertSame([$first['id']], array_column((array) $this->request('GET', '/api/admin/media?q=lago')->get('data'), 'id'));

        $updated = $this->request('PUT', '/api/admin/media/' . $first['id'], ['alt' => 'Il lago al tramonto'])->assertStatus(200);
        self::assertSame('Il lago al tramonto', $updated->get('alt'));

        // Immagine nel corpo di un articolo: in uso, non eliminabile.
        $category = self::int($this->createCategory('Moto')['id']);
        $article = $this->createArticle('Con foto', $category, ['body_html' => '<p><img src="' . $first['html_src'] . '" alt="Lago"></p>']);
        $detail = $this->request('GET', '/api/admin/media/' . $first['id'])->assertStatus(200);
        self::assertSame([['entity_type' => 'article', 'entity_id' => $article['id'], 'title' => 'Con foto']], $detail->get('usages'));
        self::assertSame([$second['id']], array_column((array) $this->request('GET', '/api/admin/media?unused=1')->get('data'), 'id'));
        $this->request('DELETE', '/api/admin/media/' . $first['id'])->assertProblem(409, 'in-use');

        // Nelle slide della home e in un blocco.
        $this->request('PUT', '/api/admin/settings', ['home.slides' => [['media_id' => $second['id'], 'title' => 'Monte', 'link' => '']]])->assertStatus(200);
        $this->request('DELETE', '/api/admin/media/' . $second['id'])->assertProblem(409, 'in-use');
        $this->request('PUT', '/api/admin/settings', ['home.slides' => [['media_id' => 99999, 'title' => 'X', 'link' => '']]])->assertProblem(422, 'validation');
        $this->request('PUT', '/api/admin/settings', ['home.slides' => []])->assertStatus(200);

        // Tolta dall'articolo, si può eliminare: spariscono anche i file.
        $this->request('PUT', '/api/admin/articles/' . $article['id'], ['title' => 'Con foto', 'category_id' => $category, 'body_html' => '<p>Senza</p>'])->assertStatus(200);
        $dir = \dirname($this->filePath($first, 'original', 'jpg'));
        $this->request('DELETE', '/api/admin/media/' . $first['id'])->assertStatus(204);
        self::assertDirectoryDoesNotExist($dir);
        $this->request('DELETE', '/api/admin/media/' . $second['id'])->assertStatus(204);
    }

    #[Test]
    public function soloGliAdminCaricano(): void
    {
        $file = TestImages::create('jpeg', 100, 100, 'x.jpg');
        $this->fetchCsrfToken();
        $this->upload('/api/admin/media', $file)->assertProblem(401, 'unauthorized');
        $this->createUser('mario');
        $this->login('mario')->assertStatus(200);
        $this->upload('/api/admin/media', $file)->assertProblem(403, 'forbidden');
        $this->logout();
        $this->loginAsAdmin();
        $this->upload('/api/admin/media', $file, null, [], UPLOAD_ERR_OK);
        $token = $this->csrfToken;
        $this->csrfToken = null;
        $this->upload('/api/admin/media', $file)->assertProblem(403, 'csrf');
        $this->csrfToken = $token;
    }
}
