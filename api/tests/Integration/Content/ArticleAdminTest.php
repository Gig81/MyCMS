<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Content;

use MyCms\Tests\Support\ContentTestCase;
use PHPUnit\Framework\Attributes\Test;

final class ArticleAdminTest extends ContentTestCase
{
    #[Test]
    public function creaUnArticoloConTagSanitizzazioneESlug(): void
    {
        $admin = $this->loginAsAdmin();
        $category = self::int($this->createCategory('Moto')['id']);
        $existing = self::int($this->request('POST', '/api/admin/tags', ['title' => 'Viaggi'])->assertStatus(201)->get('id'));

        $article = $this->request('POST', '/api/admin/articles', [
            'title' => 'Il mio primo giro',
            'category_id' => $category,
            'intro_html' => '<p onclick="x()">Intro</p><script>alert(1)</script>',
            'body_html' => '<p>Corpo <a href="javascript:alert(1)">link</a></p>',
            'status' => 'published',
            'tags' => [$existing, 'Alpi', 'alpi', 'Nuovo tag'],
            'meta_description' => 'Descrizione',
        ])->assertStatus(201);

        self::assertSame('il-mio-primo-giro', $article->get('slug'));
        self::assertSame('<p>Intro</p>', $article->get('intro_html'));
        self::assertSame('<p>Corpo <a>link</a></p>', $article->get('body_html'));
        self::assertSame($admin->id, $article->get('author_id'));
        self::assertSame($this->clock->now()->format('Y-m-d\TH:i:s\Z'), $article->get('published_at'));
        self::assertSame(['alpi', 'nuovo-tag', 'viaggi'], array_column((array) $article->get('tags'), 'slug'));
        self::assertSame('/articolo/' . $article->get('id') . '-il-mio-primo-giro', $article->get('url'));

        $again = $this->createArticle('Il mio primo giro', $category);
        self::assertSame('il-mio-primo-giro-2', $again['slug']);
        $this->request('POST', '/api/admin/articles', ['title' => 'X', 'category_id' => $category, 'slug' => 'il-mio-primo-giro'])
            ->assertProblem(422, 'validation');
    }

    #[Test]
    public function validazioneDeiCampi(): void
    {
        $this->loginAsAdmin();
        $response = $this->request('POST', '/api/admin/articles', [
            'title' => '',
            'category_id' => 999,
            'status' => 'archiviato',
            'access' => 'tutti',
            'published_at' => 'ieri',
            'tags' => 'non-una-lista',
        ])->assertProblem(422, 'validation');

        self::assertEqualsCanonicalizing(['title', 'status', 'access', 'published_at', 'tags'], array_keys((array) $response->get('errors')));

        $this->request('POST', '/api/admin/articles', ['title' => 'X', 'category_id' => 999])
            ->assertProblem(422, 'validation');
    }

    #[Test]
    public function cestinoRipristinoEdEliminazioneDefinitiva(): void
    {
        $this->loginAsAdmin();
        $category = self::int($this->createCategory('Moto')['id']);
        $id = self::int($this->createArticle('Da cestinare', $category)['id']);

        $this->request('DELETE', "/api/admin/articles/{$id}?permanent=1")->assertProblem(409, 'not-trashed');
        self::assertSame('trashed', $this->request('DELETE', "/api/admin/articles/{$id}")->assertStatus(200)->get('status'));
        self::assertSame(0, $this->request('GET', '/api/admin/articles')->get('meta.total'));
        self::assertSame(1, $this->request('GET', '/api/admin/articles?status=trashed')->get('meta.total'));

        self::assertSame('draft', $this->request('POST', "/api/admin/articles/{$id}/restore")->assertStatus(200)->get('status'));
        $this->request('POST', "/api/admin/articles/{$id}/restore")->assertProblem(409, 'not-trashed');

        $this->request('DELETE', "/api/admin/articles/{$id}")->assertStatus(200);
        $this->request('DELETE', "/api/admin/articles/{$id}?permanent=1")->assertStatus(204);
        $this->request('GET', "/api/admin/articles/{$id}")->assertProblem(404, 'not-found');

        self::assertSame(
            ['create', 'trash', 'restore', 'trash', 'delete'],
            array_column($this->db()->fetchAll("SELECT action FROM audit_log WHERE entity_type = 'article' ORDER BY id"), 'action'),
        );
    }

    #[Test]
    public function duplicaComeBozza(): void
    {
        $this->loginAsAdmin();
        $category = self::int($this->createCategory('Moto')['id']);
        $original = $this->createArticle('Originale', $category, ['tags' => ['Uno', 'Due'], 'is_featured' => true]);
        $this->db()->execute('UPDATE articles SET hits = 10 WHERE id = ?', [$original['id']]);

        $copy = $this->request('POST', '/api/admin/articles/' . $original['id'] . '/duplicate')->assertStatus(201);

        self::assertSame('Originale (copia)', $copy->get('title'));
        self::assertSame('originale-copia', $copy->get('slug'));
        self::assertSame('draft', $copy->get('status'));
        self::assertNull($copy->get('published_at'));
        self::assertSame(0, $copy->get('hits'));
        self::assertFalse($copy->get('is_featured'));
        self::assertSame(['due', 'uno'], array_column((array) $copy->get('tags'), 'slug'));
        self::assertSame($original['body_html'], $copy->get('body_html'));
    }

    #[Test]
    public function elencoConFiltriEOrdinamento(): void
    {
        $this->loginAsAdmin();
        $moto = self::int($this->createCategory('Moto')['id']);
        $radio = self::int($this->createCategory('Radio')['id']);
        $this->createArticle('Alfa', $moto, ['tags' => ['Alpi']]);
        $this->clock->advance(60);
        $this->createArticle('Beta', $radio, ['status' => 'draft']);
        $this->clock->advance(60);
        $this->createArticle('Gamma', $moto, ['is_featured' => true]);

        $all = $this->request('GET', '/api/admin/articles')->assertStatus(200);
        self::assertSame(['Gamma', 'Beta', 'Alfa'], array_column((array) $all->get('data'), 'title'));
        self::assertArrayNotHasKey('body_html', ((array) $all->get('data'))[0]);

        $titles = fn(string $query): array => array_column((array) $this->request('GET', '/api/admin/articles?' . $query)->assertStatus(200)->get('data'), 'title');
        self::assertSame(['Alfa', 'Gamma'], $titles("category_id={$moto}&sort=title"));
        self::assertSame(['Beta'], $titles('status=draft'));
        self::assertSame(['Gamma'], $titles('featured=1'));
        self::assertSame(['Beta'], $titles('q=bet'));
        $tag = self::int($this->request('GET', '/api/admin/tags?q=alpi')->get('data.0.id'));
        self::assertSame(['Alfa'], $titles("tag_id={$tag}"));
        $this->request('GET', '/api/admin/articles?status=boh')->assertProblem(422, 'validation');
    }

    #[Test]
    public function tagUnioneEProtezioni(): void
    {
        $this->loginAsAdmin();
        $category = self::int($this->createCategory('Moto')['id']);
        $article = $this->createArticle('Articolo', $category, ['tags' => ['Montagna', 'Monti']]);
        $tags = (array) $this->request('GET', '/api/admin/tags')->assertStatus(200)->get('data');
        [$montagna, $monti] = array_column($tags, 'id');
        self::assertSame([1, 1], array_column($tags, 'article_count'));

        $this->request('POST', '/api/admin/tags', ['title' => 'Montagna'])->assertProblem(422, 'validation');
        $merged = $this->request('POST', "/api/admin/tags/{$monti}/merge", ['target_id' => $montagna])->assertStatus(200);
        self::assertSame(1, $merged->get('article_count'));
        $this->request('GET', "/api/admin/tags/{$monti}")->assertProblem(404, 'not-found');
        self::assertSame(['montagna'], array_column((array) $this->request('GET', '/api/admin/articles/' . $article['id'])->get('tags'), 'slug'));

        $this->request('POST', "/api/admin/tags/{$montagna}/merge", ['target_id' => $montagna])->assertProblem(422, 'validation');
        $this->createMenuItem('Montagna', 'tag', self::int($montagna));
        $this->request('DELETE', "/api/admin/tags/{$montagna}")->assertProblem(409, 'in-use');

        $renamed = $this->request('PUT', "/api/admin/tags/{$montagna}", ['title' => 'Alta montagna', 'slug' => 'alta-montagna'])->assertStatus(200);
        self::assertSame('alta-montagna', $renamed->get('slug'));
    }
}
