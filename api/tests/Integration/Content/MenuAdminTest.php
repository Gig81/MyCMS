<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Content;

use MyCms\Tests\Support\ContentTestCase;
use PHPUnit\Framework\Attributes\Test;

final class MenuAdminTest extends ContentTestCase
{
    #[Test]
    public function pathDelleVociDaSlugEGenitori(): void
    {
        $this->loginAsAdmin();
        $category = self::int($this->createCategory('Moto')['id']);
        $article = self::int($this->createArticle('Chi sono', $category)['id']);

        $home = $this->createMenuItem('Home', 'home', $article);
        $moto = $this->createMenuItem('Moto e viaggi', 'category_blog', $category);
        $chi = $this->createMenuItem('Chi sono', 'article', $article, ['parent_id' => $moto['id'], 'slug' => 'chi']);
        $esterno = $this->createMenuItem('GitHub', 'external_url', null, ['external_url' => 'https://github.com/esempio']);

        self::assertSame('', $home['path']);
        self::assertSame('/', $home['url']);
        self::assertSame('moto-e-viaggi', $moto['path']);
        self::assertSame('moto-e-viaggi/chi', $chi['path']);
        self::assertNull($esterno['path']);
        self::assertSame('https://github.com/esempio', $esterno['url']);

        // Cambio di slug del genitore: il path del figlio segue.
        $this->request('PUT', '/api/admin/menu-items/' . $moto['id'], ['title' => 'Moto', 'type' => 'category_blog', 'target_id' => $category, 'slug' => 'moto'])
            ->assertStatus(200);
        self::assertSame('moto/chi', $this->request('GET', '/api/admin/menu-items/' . $chi['id'])->get('path'));
    }

    #[Test]
    public function regoleDiValidazione(): void
    {
        $this->loginAsAdmin();
        $category = self::int($this->createCategory('Moto')['id']);
        $this->createMenuItem('Home', 'home');

        $errorField = fn(array $body): string => (string) array_key_first((array) $this->request('POST', '/api/admin/menu-items', $body)->assertProblem(422, 'validation')->get('errors'));

        self::assertSame('type', $errorField(['title' => 'Seconda home', 'type' => 'home']));
        self::assertSame('target_id', $errorField(['title' => 'Senza destinazione', 'type' => 'category_blog']));
        self::assertSame('target_id', $errorField(['title' => 'Inesistente', 'type' => 'article', 'target_id' => 999]));
        self::assertSame('slug', $errorField(['title' => 'Riservato', 'type' => 'category_blog', 'target_id' => $category, 'slug' => 'articolo']));
        self::assertSame('external_url', $errorField(['title' => 'Link', 'type' => 'external_url']));
        self::assertSame('url', $errorField(['title' => 'Link', 'type' => 'external_url', 'external_url' => 'javascript:alert(1)']));
        self::assertSame('type', $errorField(['title' => 'X', 'type' => 'sconosciuto']));

        $this->createMenuItem('Moto', 'category_blog', $category);
        self::assertSame('slug', $errorField(['title' => 'Moto', 'type' => 'category_list', 'target_id' => $category]));
    }

    #[Test]
    public function massimoTreLivelli(): void
    {
        $this->loginAsAdmin();
        $one = $this->createMenuItem('Uno', 'contact');
        $two = $this->createMenuItem('Due', 'album_index', null, ['parent_id' => $one['id']]);
        $three = $this->createMenuItem('Tre', 'external_url', null, ['parent_id' => $two['id'], 'external_url' => 'https://example.org']);

        $this->request('POST', '/api/admin/menu-items', ['title' => 'Quattro', 'type' => 'contact', 'parent_id' => $three['id']])
            ->assertProblem(422, 'validation');
        self::assertSame(3, $this->db()->fetchValue('SELECT COUNT(*) FROM menu_items'));
    }

    #[Test]
    public function riordinoESpostamentoInBlocco(): void
    {
        $this->loginAsAdmin();
        $a = self::int($this->createMenuItem('A', 'contact')['id']);
        $b = self::int($this->createMenuItem('B', 'album_index')['id']);
        $c = self::int($this->createMenuItem('C', 'external_url', null, ['external_url' => 'https://example.org'])['id']);

        $tree = $this->request('PUT', '/api/admin/menu-items/tree', ['items' => [
            ['id' => $b, 'parent_id' => null, 'ordering' => 0],
            ['id' => $a, 'parent_id' => $b, 'ordering' => 0],
            ['id' => $c, 'parent_id' => null, 'ordering' => 1],
        ]])->assertStatus(200);

        self::assertSame([['b', 0], ['c', 1], ['b/a', 0]], array_map(
            static fn(array $i): array => [$i['path'] ?? 'c', $i['ordering']],
            (array) $tree->get('data'),
        ));

        $this->request('DELETE', "/api/admin/menu-items/{$b}")->assertProblem(409, 'menu-has-children');
        $this->request('DELETE', "/api/admin/menu-items/{$a}")->assertStatus(204);
        $this->request('DELETE', "/api/admin/menu-items/{$b}")->assertStatus(204);
    }
}
