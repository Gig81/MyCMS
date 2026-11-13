<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Site;

use MyCms\Tests\Support\ContentTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * API pubbliche (§7): /api/site, articoli, visite, categorie, tag e ricerca.
 */
final class PublicApiTest extends ContentTestCase
{
    #[Test]
    public function siteConMenuEBlocchiFiltratiPerUtente(): void
    {
        $this->loginAsAdmin();
        $moto = self::int($this->createCategory('Moto')['id']);
        $this->createArticle('Primo', $moto);
        $this->clock->advance(60);
        $this->createArticle('Secondo', $moto, ['published_at' => $this->clock->now()->modify('-1 minute')->format('Y-m-d\TH:i:s\Z')]);
        $this->createArticle('Riservato', $moto, ['access' => 'registered']);
        $this->request('PUT', '/api/admin/settings', ['site.title' => 'Il mio sito', 'contact.recipient_email' => 'io@example.com'])->assertStatus(200);

        $blog = $this->createMenuItem('Moto', 'category_blog', $moto);
        $this->createMenuItem('Alpi', 'external_url', null, ['parent_id' => $blog['id'], 'external_url' => 'https://example.org']);
        $this->createMenuItem('Area soci', 'contact', null, ['access' => 'registered']);
        $this->createMenuItem('Nascosta', 'album_index', null, ['is_published' => false]);
        $this->createMenuItem('Fuori menu', 'album_index', null, ['show_in_nav' => false, 'slug' => 'album-nascosti']);
        $this->request('POST', '/api/admin/blocks', ['title' => 'Ultimi', 'type' => 'latest_articles', 'config' => ['count' => 5]])->assertStatus(201);
        $this->request('POST', '/api/admin/blocks', ['title' => 'Info', 'type' => 'html', 'position' => 'footer', 'content_html' => '<p>Ciao</p>'])->assertStatus(201);
        $this->request('POST', '/api/admin/blocks', ['title' => 'Bozza', 'type' => 'login', 'is_published' => false])->assertStatus(201);
        $this->asGuest();

        $site = $this->request('GET', '/api/site')->assertStatus(200);
        self::assertSame('Il mio sito', $site->get('settings.title'));
        self::assertArrayNotHasKey('recipient_email', (array) $site->get('settings'));
        self::assertStringNotContainsString('io@example.com', (string) $site->response->getBody());
        self::assertNull($site->get('user'));
        self::assertSame(['Moto'], array_column((array) $site->get('menu'), 'title'));
        self::assertSame('/moto', $site->get('menu.0.url'));
        self::assertSame([['id' => $site->get('menu.0.children.0.id'), 'title' => 'Alpi', 'type' => 'external_url', 'url' => 'https://example.org', 'external' => true, 'children' => []]], $site->get('menu.0.children'));
        self::assertSame(['Secondo', 'Primo'], array_column((array) $site->get('blocks.sidebar.0.articles'), 'title'));
        self::assertSame('/moto/secondo', $site->get('blocks.sidebar.0.articles.0.url'));
        self::assertSame('<p>Ciao</p>', $site->get('blocks.footer.0.content_html'));
        self::assertCount(1, (array) $site->get('blocks.sidebar'));

        $this->createUser('mario');
        $this->login('mario')->assertStatus(200);
        $member = $this->request('GET', '/api/site')->assertStatus(200);
        self::assertSame(['Moto', 'Area soci'], array_column((array) $member->get('menu'), 'title'));
        self::assertSame('mario', $member->get('user.username'));
        self::assertSame(['Secondo', 'Riservato', 'Primo'], array_column((array) $member->get('blocks.sidebar.0.articles'), 'title'));
    }

    #[Test]
    public function elencoArticoliConFiltri(): void
    {
        $this->loginAsAdmin();
        $moto = self::int($this->createCategory('Moto')['id']);
        $alpi = self::int($this->createCategory('Alpi', $moto)['id']);
        $radio = self::int($this->createCategory('Radio')['id']);
        $this->createArticle('Uno', $moto, ['tags' => ['Lago']]);
        $this->clock->advance(60);
        $this->createArticle('Due', $alpi, ['is_featured' => true]);
        $this->clock->advance(60);
        $this->createArticle('Tre', $radio, ['tags' => ['Lago']]);
        $this->createArticle('Bozza', $radio, ['status' => 'draft']);
        $this->asGuest();

        $titles = fn(string $query): array => array_column((array) $this->request('GET', '/api/articles' . $query)->assertStatus(200)->get('data'), 'title');
        // In evidenza in cima, poi per data di pubblicazione decrescente (P4).
        self::assertSame(['Due', 'Tre', 'Uno'], $titles(''));
        self::assertSame(['Due', 'Uno'], $titles("?category={$moto}"));
        self::assertSame(['Tre', 'Uno'], $titles('?tag=lago'));
        self::assertSame(['Due'], $titles('?featured=1'));
        self::assertSame(['Tre'], $titles('?per_page=1&page=2'));
        $this->request('GET', '/api/articles?tag=nessuno')->assertProblem(404, 'not-found');
        $this->request('GET', '/api/articles?category=999')->assertProblem(404, 'not-found');
    }

    #[Test]
    public function articoloEVisiteUnaVoltaPerSessione(): void
    {
        $this->loginAsAdmin();
        $moto = self::int($this->createCategory('Moto')['id']);
        $id = self::int($this->createArticle('Uno', $moto)['id']);
        $draft = self::int($this->createArticle('Bozza', $moto, ['status' => 'draft'])['id']);
        $this->asGuest();

        $article = $this->request('GET', "/api/articles/{$id}")->assertStatus(200);
        self::assertSame('<p>Corpo di Uno.</p>', $article->get('body_html'));
        $this->request('GET', "/api/articles/{$draft}")->assertProblem(404, 'not-found');

        $this->request('POST', "/api/articles/{$id}/hit")->assertProblem(403, 'csrf');
        $this->fetchCsrfToken();
        $hits = [];
        for ($i = 0; $i < 2; ++$i) {
            $hits[] = $this->request('POST', "/api/articles/{$id}/hit")->assertStatus(200)->get('hits');
        }
        self::assertSame([1, 1], $hits);

        $this->asGuest();
        $this->fetchCsrfToken();
        self::assertSame(2, $this->request('POST', "/api/articles/{$id}/hit")->assertStatus(200)->get('hits'));
        $this->request('POST', "/api/articles/{$draft}/hit")->assertProblem(404, 'not-found');
    }

    #[Test]
    public function categorieETag(): void
    {
        $this->loginAsAdmin();
        $moto = self::int($this->createCategory('Moto', null, ['description_html' => '<p>Le mie moto</p>'])['id']);
        $this->createCategory('Alpi', $moto);
        $this->createCategory('Bozze', $moto, ['is_published' => false]);
        $this->createArticle('Uno', $moto, ['tags' => ['Lago di Garda']]);
        $this->asGuest();

        $category = $this->request('GET', "/api/categories/{$moto}")->assertStatus(200);
        self::assertSame('<p>Le mie moto</p>', $category->get('description_html'));
        self::assertSame(['Alpi'], array_column((array) $category->get('children'), 'title'));
        self::assertArrayNotHasKey('is_published', $category->json());

        self::assertSame('/tag/lago-di-garda', $this->request('GET', '/api/tags/lago-di-garda')->assertStatus(200)->get('url'));
        $this->request('GET', '/api/tags/nessuno')->assertProblem(404, 'not-found');
        $this->request('GET', '/api/categories/999')->assertProblem(404, 'not-found');
    }

    #[Test]
    public function ricercaFullTextConEstratto(): void
    {
        $this->loginAsAdmin();
        $moto = self::int($this->createCategory('Moto')['id']);
        $this->createArticle('Passo dello Stelvio', $moto, ['body_html' => '<p>' . str_repeat('Curve e tornanti. ', 30) . 'In cima il <b>rifugio</b> era chiuso.</p>']);
        $this->createArticle('Giro del lago', $moto);
        $this->createArticle('Rifugio riservato', $moto, ['access' => 'registered']);
        $this->createArticle('Rifugio in bozza', $moto, ['status' => 'draft']);
        $this->asGuest();

        $results = $this->request('GET', '/api/search?q=rifugio')->assertStatus(200);
        self::assertSame(['Passo dello Stelvio'], array_column((array) $results->get('data'), 'title'));
        self::assertStringContainsString('il rifugio era chiuso.', (string) $results->get('data.0.excerpt'));

        self::assertSame(0, $this->request('GET', '/api/search?q=ri')->get('meta.total')); // parole sotto i 3 caratteri
        self::assertSame(1, $this->request('GET', '/api/search?q=rifug')->get('meta.total'));
        self::assertSame(0, $this->request('GET', '/api/search?q=%2B%2B%2B')->get('meta.total'));
        self::assertSame(0, $this->request('GET', '/api/search?q=')->get('meta.total'));

        $this->createUser('mario');
        $this->login('mario')->assertStatus(200);
        self::assertSame(2, $this->request('GET', '/api/search?q=rifugio')->get('meta.total'));
    }
}
