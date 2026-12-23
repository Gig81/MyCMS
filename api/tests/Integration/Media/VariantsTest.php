<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Media;

use MyCms\Application\Media\VariantBackfill;
use MyCms\Infrastructure\Maintenance;
use MyCms\Infrastructure\Media\MediaStorage;
use MyCms\Tests\Support\ContentTestCase;
use MyCms\Tests\Support\TestImages;
use PHPUnit\Framework\Attributes\Test;

/**
 * Variante large per le immagini oltre 1024 px, completamento a lotti (M4) e media/.htaccess (M6).
 */
final class VariantsTest extends ContentTestCase
{
    /** Carica un'immagine e le toglie la variante large, come quelle caricate con la regola precedente. */
    private function oldMedia(string $name): int
    {
        $media = $this->upload('/api/admin/media', TestImages::create('jpeg', 1696, 800, $name))->assertStatus(201);
        $id = self::int($media->get('id'));
        $path = (string) $this->db()->fetchValue('SELECT storage_path FROM media WHERE id = ?', [$id]);
        unlink($this->mediaPath() . "/{$path}/large.jpg");
        unlink($this->mediaPath() . "/{$path}/large.webp");
        $this->db()->execute("UPDATE media SET variants = JSON_REMOVE(variants, '$.large') WHERE id = ?", [$id]);

        return $id;
    }

    #[Test]
    public function largeLargaQuantoLOriginaleSenzaIngrandimenti(): void
    {
        $this->loginAsAdmin();
        $media = $this->upload('/api/admin/media', TestImages::create('jpeg', 1696, 800, 'slide.jpg'))->assertStatus(201);
        self::assertSame(1696, $media->get('variants.large.width'));
        self::assertSame(1024, $media->get('variants.medium.width'));

        $small = $this->upload('/api/admin/media', TestImages::create('jpeg', 1024, 600, 'piccola.jpg'))->assertStatus(201);
        self::assertNull($small->get('variants.medium'));
        self::assertNull($small->get('variants.large'));
    }

    #[Test]
    public function ilPannelloCompletaLeVariantiMancantiALotti(): void
    {
        $this->loginAsAdmin();
        $first = $this->oldMedia('uno.jpg');
        $second = $this->oldMedia('due.jpg');
        $broken = $this->oldMedia('rotta.jpg');
        $path = (string) $this->db()->fetchValue('SELECT storage_path FROM media WHERE id = ?', [$broken]);
        unlink($this->mediaPath() . "/{$path}/original.jpg");

        // Budget esaurito subito: almeno una immagine per richiesta.
        $service = $this->container()->get(VariantBackfill::class);
        \assert($service instanceof VariantBackfill);
        self::assertSame(['processed' => 1, 'remaining' => 2, 'failed' => 0], $service->run(null, 0.0));

        $response = $this->request('POST', '/api/admin/system/media-variants')->assertStatus(200);
        self::assertSame(['processed' => 1, 'remaining' => 0, 'failed' => 1], $response->json());
        foreach ([$first, $second] as $id) {
            $media = $this->request('GET', "/api/admin/media/{$id}")->assertStatus(200);
            self::assertSame(1696, $media->get('variants.large.width'));
            self::assertFileExists($this->mediaPath() . str_replace('/media', '', (string) $media->get('variants.large.urls.webp')));
        }
        self::assertSame(2, (int) $this->db()->fetchValue("SELECT COUNT(*) FROM audit_log WHERE action = 'variants' AND entity_type = 'media'"));
        self::assertSame(['processed' => 0, 'remaining' => 0, 'failed' => 1], $this->request('POST', '/api/admin/system/media-variants')->json());

        $this->logout();
        $this->fetchCsrfToken();
        $this->request('POST', '/api/admin/system/media-variants')->assertStatus(401);
    }

    #[Test]
    public function htaccessDeiMediaAggiornatoSoloSeDellApplicazione(): void
    {
        $this->loginAsAdmin();
        $this->upload('/api/admin/media', TestImages::create('jpeg', 100, 100, 'a.jpg'))->assertStatus(201);
        $file = $this->mediaPath() . '/.htaccess';
        self::assertStringContainsString('access plus 1 year', (string) file_get_contents($file));

        $maintenance = $this->container()->get(Maintenance::class);
        \assert($maintenance instanceof Maintenance);
        self::assertSame(0, $maintenance->run()['media_htaccess']);

        // Versione precedente (senza numero): riscritta.
        file_put_contents($file, "# Generato da MyCms (M6): nella cartella dei media non si esegue codice.\nExpiresDefault \"access plus 30 days\"\n");
        self::assertSame(1, $maintenance->run()['media_htaccess']);
        self::assertSame(MediaStorage::HTACCESS, file_get_contents($file));

        // Modificato a mano (senza intestazione): intatto.
        file_put_contents($file, "Require all granted\n");
        $this->request('POST', '/api/admin/system/migrate')->assertStatus(200);
        self::assertSame(0, $maintenance->run()['media_htaccess']);
        self::assertSame("Require all granted\n", file_get_contents($file));
        self::assertStringContainsString('versione ' . MediaStorage::HTACCESS_VERSION, MediaStorage::HTACCESS);
    }
}
