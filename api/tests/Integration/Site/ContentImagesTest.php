<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Site;

use MyCms\Application\Site\BlockRenderer;
use MyCms\Tests\Support\ContentTestCase;
use MyCms\Tests\Support\TestImages;
use PHPUnit\Framework\Attributes\Test;

/**
 * Immagini nei campi HTML (§9.2): width, height, srcset, sizes e alt aggiunti in uscita; `as_page` per
 * gli articoli usati come pagine (P6); cache di "ultimi articoli" e slide.
 */
final class ContentImagesTest extends ContentTestCase
{
    #[Test]
    public function leImmaginiDeiContenutiHannoDimensioniSrcsetEAlt(): void
    {
        $this->loginAsAdmin();
        $category = self::int($this->createCategory('Moto', null, ['description_html' => '<p>Testo</p>'])['id']);
        $media = $this->upload('/api/admin/media', TestImages::create('jpeg', 1600, 1000, 'passo.jpg'), null, ['alt' => 'Il "passo"'])->assertStatus(201);
        $src = (string) $media->get('html_src');
        $stored = '<p><img src="' . $src . '" alt=""></p>';
        $article = self::int($this->createArticle('Stelvio', $category, ['body_html' => $stored])['id']);
        $this->request('PUT', '/api/admin/settings', ['contact.intro_html' => '<p><img src="' . $src . '" width="200"></p>'])->assertStatus(200);
        // Il pannello riceve l'HTML come salvato.
        self::assertStringNotContainsString('srcset', (string) $this->request('GET', "/api/admin/articles/{$article}")->get('body_html'));
        $this->asGuest();

        $html = (string) $this->resolve('/articolo/' . $article . '-stelvio')->assertStatus(200)->get('data.article.body_html');
        $folder = \dirname($src);
        self::assertStringContainsString('width="1024" height="640"', $html);
        self::assertStringContainsString("srcset=\"{$folder}/thumb.webp 400w, {$folder}/medium.webp 1024w, {$folder}/large.webp 1600w\"", $html);
        self::assertStringContainsString('sizes="(max-width: 44rem) 100vw, 44rem"', $html);
        self::assertStringContainsString('alt="Il &quot;passo&quot;"', $html);
        self::assertSame(1, substr_count($html, 'alt='));

        // Larghezza scelta nell'editor: l'altezza segue le proporzioni.
        $contact = (string) $this->resolve('/contatti')->assertStatus(200)->get('data.intro_html');
        self::assertStringContainsString('width="200"', $contact);
        self::assertStringContainsString('height="125"', $contact);
        self::assertStringContainsString('sizes="(max-width: 200px) 100vw, 200px"', $contact);

        // A cache calda nessuna query in più (§9.2).
        $before = $this->db()->queryCount();
        $this->resolve('/articolo/' . $article . '-stelvio')->assertStatus(200);
        self::assertLessThanOrEqual(3, $this->db()->queryCount() - $before);

        // La modifica dell'alt svuota la mappa dei media.
        $this->logout();
        $this->loginAsAdmin('admin2');
        $this->request('PUT', '/api/admin/media/' . $media->get('id'), ['alt' => 'Nuovo'])->assertStatus(200);
        self::assertStringContainsString('alt="Nuovo"', (string) $this->resolve('/articolo/' . $article . '-stelvio')->get('data.article.body_html'));
    }

    #[Test]
    public function asPageSoloPerGliArticoliRaggiuntiDaUnaVoceDiMenu(): void
    {
        $this->loginAsAdmin();
        $category = self::int($this->createCategory('Pagine')['id']);
        $home = self::int($this->createArticle('Benvenuto', $category)['id']);
        $about = self::int($this->createArticle('Chi sono', $category)['id']);
        $news = self::int($this->createArticle('Notizia', $category)['id']);
        $this->createMenuItem('Home', 'home', $home);
        $this->createMenuItem('Chi sono', 'article', $about);
        $this->asGuest();

        self::assertTrue($this->resolve('/')->assertStatus(200)->get('data.article.as_page'));
        self::assertTrue($this->resolve('/chi-sono')->assertStatus(200)->get('data.article.as_page'));
        self::assertFalse($this->resolve("/articolo/{$news}-notizia")->assertStatus(200)->get('data.article.as_page'));
    }

    #[Test]
    public function ultimiArticoliInCacheFinoAllaProssimaPubblicazione(): void
    {
        $this->loginAsAdmin();
        $category = self::int($this->createCategory('Moto')['id']);
        $this->createArticle('Primo', $category);
        $this->createArticle('Programmato', $category, ['published_at' => $this->clock->now()->modify('+360 seconds')->format('Y-m-d\TH:i:s\Z')]);
        $this->request('POST', '/api/admin/blocks', ['title' => 'Ultimi', 'type' => 'latest_articles', 'position' => 'sidebar', 'config' => ['count' => 5]])->assertStatus(201);
        $this->asGuest();

        $titles = fn(): array => array_column((array) $this->request('GET', '/api/site')->assertStatus(200)->get('blocks.sidebar.0.articles'), 'title');
        $count = function () use ($titles): int {
            $before = $this->db()->queryCount();
            $titles();

            return $this->db()->queryCount() - $before;
        };

        $titles(); // riempie anche le cache di impostazioni, menu, categorie e blocchi
        $this->clock->advance(BlockRenderer::LATEST_TTL + 1);
        $cold = $count();
        $warm = $count();
        self::assertSame(2, $cold - $warm, 'A cache fredda: articoli e prossima pubblicazione, senza COUNT e tag');
        self::assertSame(['Primo'], $titles());

        // Scade alla pubblicazione programmata, prima del TTL.
        $this->clock->advance(60);
        self::assertSame(['Programmato', 'Primo'], $titles());

        // Ogni modifica admin svuota la cache.
        $this->loginAsAdmin('admin2');
        $this->createArticle('Terzo', $category);
        self::assertContains('Terzo', $titles());
    }

    #[Test]
    public function slideDellaHomeInCache(): void
    {
        $this->loginAsAdmin();
        $media = $this->upload('/api/admin/media', TestImages::create('jpeg', 1600, 900, 'slide.jpg'))->assertStatus(201);
        $this->request('PUT', '/api/admin/settings', ['home.slides' => [['media_id' => $media->get('id'), 'title' => 'Uno', 'link' => '']]])->assertStatus(200);
        $this->asGuest();

        $this->request('GET', '/api/site')->assertStatus(200);
        $before = $this->db()->queryCount();
        self::assertSame('Uno', $this->request('GET', '/api/site')->get('settings.home_slides.0.title'));
        $warm = $this->db()->queryCount() - $before;
        self::assertLessThanOrEqual(1, $warm);
    }
}
