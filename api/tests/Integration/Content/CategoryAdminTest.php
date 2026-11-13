<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Content;

use MyCms\Tests\Support\ContentTestCase;
use PHPUnit\Framework\Attributes\Test;

final class CategoryAdminTest extends ContentTestCase
{
    #[Test]
    public function creaCategorieAdAlberoConPathMaterializzato(): void
    {
        $admin = $this->loginAsAdmin();

        $moto = $this->createCategory('Moto & Viaggi', null, ['description_html' => '<p>Ciao<script>alert(1)</script></p>']);
        $sub = $this->createCategory('Città d\'arte', self::int($moto['id']));

        self::assertSame('moto-viaggi', $moto['slug']);
        self::assertSame('moto-viaggi', $moto['path']);
        self::assertSame('<p>Ciao</p>', $moto['description_html']);
        self::assertSame('/categoria/moto-viaggi', $moto['url']);
        self::assertSame('moto-viaggi/citta-d-arte', $sub['path']);
        self::assertSame(['user_id' => $admin->id, 'action' => 'create', 'entity_type' => 'category'], $this->db()->fetch(
            'SELECT user_id, action, entity_type FROM audit_log ORDER BY id LIMIT 1',
        ));

        $list = $this->request('GET', '/api/admin/categories')->assertStatus(200);
        self::assertSame(['moto-viaggi', 'moto-viaggi/citta-d-arte'], array_column((array) $list->get('data'), 'path'));
    }

    #[Test]
    public function slugDuplicatiAlloStessoLivello(): void
    {
        $this->loginAsAdmin();
        $first = $this->createCategory('Viaggi');
        $second = $this->createCategory('Viaggi');
        self::assertSame('viaggi-2', $second['slug']);

        $this->request('POST', '/api/admin/categories', ['title' => 'Altro', 'slug' => 'viaggi'])->assertProblem(422, 'validation');
        $this->request('POST', '/api/admin/categories', ['title' => 'Altro', 'slug' => 'Non Valido'])->assertProblem(422, 'validation');
        $this->request('POST', '/api/admin/categories', ['title' => 'Figlia', 'parent_id' => 999])->assertProblem(422, 'validation');

        // Lo stesso slug sotto un altro genitore è ammesso.
        $child = $this->createCategory('Viaggi', self::int($first['id']));
        self::assertSame('viaggi/viaggi', $child['path']);
    }

    #[Test]
    public function spostamentoERinominaRicalcolanoIDiscendenti(): void
    {
        $this->loginAsAdmin();
        $a = $this->createCategory('A');
        $b = $this->createCategory('B', self::int($a['id']));
        $c = $this->createCategory('C', self::int($b['id']));
        $other = $this->createCategory('Altro');

        $this->request('PUT', '/api/admin/categories/' . $b['id'], ['title' => 'B', 'slug' => 'bi', 'parent_id' => $other['id']])
            ->assertStatus(200);

        self::assertSame('altro/bi/c', $this->request('GET', '/api/admin/categories/' . $c['id'])->get('path'));

        // Non può finire dentro un suo discendente.
        $this->request('PUT', '/api/admin/categories/' . $other['id'], ['title' => 'Altro', 'parent_id' => $c['id']])
            ->assertProblem(422, 'validation');
    }

    #[Test]
    public function riordinoInBloccoDellAlbero(): void
    {
        $this->loginAsAdmin();
        $a = self::int($this->createCategory('A')['id']);
        $b = self::int($this->createCategory('B')['id']);
        $c = self::int($this->createCategory('C', $a)['id']);

        $tree = $this->request('PUT', '/api/admin/categories/tree', ['items' => [
            ['id' => $b, 'parent_id' => null, 'ordering' => 0],
            ['id' => $a, 'parent_id' => $b, 'ordering' => 0],
            ['id' => $c, 'parent_id' => null, 'ordering' => 1],
        ]])->assertStatus(200);

        self::assertSame(['b', 'c', 'b/a'], array_column((array) $tree->get('data'), 'path'));

        $this->request('PUT', '/api/admin/categories/tree', ['items' => [
            ['id' => $a, 'parent_id' => $b, 'ordering' => 0],
            ['id' => $b, 'parent_id' => $a, 'ordering' => 0],
            ['id' => $c, 'parent_id' => null, 'ordering' => 1],
        ]])->assertProblem(422, 'validation');
        $this->request('PUT', '/api/admin/categories/tree', ['items' => [['id' => $a, 'parent_id' => null, 'ordering' => 0]]])
            ->assertProblem(422, 'validation');
    }

    #[Test]
    public function eliminazioneBloccataSeLaCategoriaEInUso(): void
    {
        $this->loginAsAdmin();
        $parent = self::int($this->createCategory('Padre')['id']);
        $child = self::int($this->createCategory('Figlia', $parent)['id']);
        $article = $this->createArticle('Articolo', $child);

        $this->request('DELETE', "/api/admin/categories/{$parent}")->assertProblem(409, 'category-has-children');
        $this->request('DELETE', "/api/admin/categories/{$child}")->assertProblem(409, 'category-not-empty');

        $this->request('DELETE', '/api/admin/articles/' . $article['id'])->assertStatus(200);
        $this->request('DELETE', '/api/admin/articles/' . $article['id'] . '?permanent=1')->assertStatus(204);
        $this->createMenuItem('Blog', 'category_blog', $child);
        $this->request('DELETE', "/api/admin/categories/{$child}")->assertProblem(409, 'in-use');
    }

    #[Test]
    public function registroDelleModifiche(): void
    {
        $admin = $this->loginAsAdmin();
        $id = self::int($this->createCategory('Moto')['id']);
        $this->clock->advance(60);
        $this->request('PUT', "/api/admin/categories/{$id}", ['title' => 'Moto e viaggi'])->assertStatus(200);
        $this->request('POST', '/api/admin/tags', ['title' => 'Lago'])->assertStatus(201);

        $log = $this->request('GET', '/api/admin/audit-log?entity_type=category')->assertStatus(200);
        self::assertSame(2, $log->get('meta.total'));
        self::assertSame(['update', 'create'], array_column((array) $log->get('data'), 'action'));
        self::assertSame('admin', $log->get('data.0.username'));
        self::assertSame($id, $log->get('data.0.entity_id'));
        self::assertSame(1, $this->request('GET', "/api/admin/audit-log?entity_type=tag&user_id={$admin->id}")->get('meta.total'));
    }

    #[Test]
    public function soloGliAdminGestisconoLeCategorie(): void
    {
        $this->request('GET', '/api/admin/categories')->assertProblem(401, 'unauthorized');
        $this->createUser('mario');
        $this->login('mario')->assertStatus(200);
        $this->request('POST', '/api/admin/categories', ['title' => 'X'])->assertProblem(403, 'forbidden');
    }
}
