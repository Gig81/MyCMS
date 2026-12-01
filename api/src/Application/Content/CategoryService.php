<?php

declare(strict_types=1);

namespace MyCms\Application\Content;

use MyCms\Application\Exception\ApiException;
use MyCms\Application\Exception\ValidationException;
use MyCms\Domain\Clock;
use MyCms\Domain\Content\Category;
use MyCms\Domain\Content\ContentPath;
use MyCms\Domain\Content\MenuItemType;
use MyCms\Domain\Content\Slug;
use MyCms\Infrastructure\Database\Database;
use MyCms\Infrastructure\Html\HtmlSanitizer;
use MyCms\Infrastructure\Persistence\CategoryRepository;
use MyCms\Infrastructure\Persistence\MenuItemRepository;

/**
 * Categorie ad albero (A6). Il path materializzato ("genitore/figlio") viene ricalcolato insieme a
 * quello dei discendenti a ogni spostamento o cambio di slug. L'eliminazione è bloccata se la categoria
 * contiene articoli o sottocategorie, o se una voce di menu la usa.
 */
final readonly class CategoryService
{
    public function __construct(
        private CategoryRepository $categories,
        private MenuItemRepository $menuItems,
        private HtmlSanitizer $sanitizer,
        private ContentChanges $changes,
        private Database $db,
        private Clock $clock,
    ) {}

    public function create(CategoryData $data, ?int $actorId): Category
    {
        $parent = $this->parent($data->parentId);
        $slug = $this->slug($data, $parent?->id, null);
        $path = $this->path($parent, $slug);

        $id = $this->changes->apply($actorId, 'create', 'category', fn(): int => $this->categories->insert([
            'parent_id' => $parent?->id,
            'title' => $data->title,
            'slug' => $slug,
            'path' => $path,
            'description_html' => $this->sanitizer->purifyField('description_html', $data->descriptionHtml),
            'access' => $data->access->value,
            'is_published' => $data->isPublished,
            'ordering' => $this->categories->nextOrdering($parent?->id),
            'meta_description' => $data->metaDescription,
        ], $this->clock->now()));

        return $this->get($id);
    }

    public function update(int $id, CategoryData $data, ?int $actorId): Category
    {
        $category = $this->get($id);
        $parent = $this->parent($data->parentId);
        if ($parent !== null && ($parent->id === $category->id || str_starts_with($parent->path . '/', $category->path . '/'))) {
            throw ValidationException::field('parent_id', 'Una categoria non può stare dentro se stessa o un suo discendente.');
        }
        $slug = $this->slug($data, $parent?->id, $category->id);
        $path = $this->path($parent, $slug);

        $values = [
            'parent_id' => $parent?->id,
            'title' => $data->title,
            'slug' => $slug,
            'path' => $path,
            'description_html' => $this->sanitizer->purifyField('description_html', $data->descriptionHtml),
            'access' => $data->access->value,
            'is_published' => $data->isPublished,
            'meta_description' => $data->metaDescription,
        ];
        if ($parent?->id !== $category->parentId) {
            $values['ordering'] = $this->categories->nextOrdering($parent?->id);
        }

        $this->changes->apply($actorId, 'update', 'category', function () use ($category, $values, $path): int {
            $this->categories->update($category->id, $values, $this->clock->now());
            if ($path !== $category->path) {
                $this->categories->replacePathPrefix($category->path, $path);
            }

            return $category->id;
        });

        return $this->get($id);
    }

    public function delete(int $id, ?int $actorId): void
    {
        $category = $this->get($id);
        if ($this->categories->countChildren($id) > 0) {
            throw ApiException::conflict('category-has-children', 'La categoria contiene sottocategorie: spostale o eliminale prima.');
        }
        if ($this->categories->countArticles($id) > 0) {
            throw ApiException::conflict('category-not-empty', 'La categoria contiene articoli (anche nel cestino): spostali o eliminali prima.');
        }
        if ($this->menuItems->countTargeting([MenuItemType::CategoryBlog, MenuItemType::CategoryList], $id) > 0) {
            throw ApiException::conflict('in-use', 'La categoria è usata da una voce di menu.');
        }

        $this->changes->apply($actorId, 'delete', 'category', function () use ($category): int {
            $this->categories->delete($category->id);

            return $category->id;
        });
    }

    /**
     * Riordino e spostamento in blocco (PUT /api/admin/categories/tree). $items deve contenere
     * tutte le categorie, ognuna con genitore e posizione tra i fratelli.
     *
     * @param list<array{id: int, parent_id: ?int, ordering: int}> $items
     */
    public function saveTree(array $items, ?int $actorId): void
    {
        $existing = [];
        foreach ($this->categories->all() as $category) {
            $existing[$category->id] = $category;
        }
        $parents = [];
        $ordering = [];
        foreach ($items as $item) {
            $parents[$item['id']] = $item['parent_id'];
            $ordering[$item['id']] = $item['ordering'];
        }
        if (array_diff_key($existing, $parents) !== [] || array_diff_key($parents, $existing) !== []) {
            throw ValidationException::field('items', 'L\'albero deve contenere tutte e sole le categorie esistenti.');
        }

        $paths = TreePaths::compute($parents, static fn(int $id, string $parentPath): string => ContentPath::join($parentPath, $existing[$id]->slug));
        $siblings = [];
        foreach ($paths as $id => $path) {
            if (mb_strlen((string) $path) > ContentPath::MAX_LENGTH) {
                throw ValidationException::field('items', "Il path di \"{$existing[$id]->title}\" supera i " . ContentPath::MAX_LENGTH . ' caratteri.');
            }
            $key = ($parents[$id] ?? 0) . '/' . $existing[$id]->slug;
            if (isset($siblings[$key])) {
                throw ValidationException::field('items', "Due categorie con lo slug \"{$existing[$id]->slug}\" nello stesso livello.");
            }
            $siblings[$key] = true;
        }

        $this->changes->apply($actorId, 'reorder', 'category', function () use ($existing, $parents, $ordering, $paths): int {
            $now = $this->clock->now();
            // Due passaggi per non violare gli indici univoci (path, genitore+slug) con stati intermedi.
            foreach (array_keys($existing) as $id) {
                $this->db->execute('UPDATE categories SET parent_id = NULL, path = ? WHERE id = ?', ['~' . $id, $id]);
            }
            foreach (array_keys($existing) as $id) {
                $this->categories->update($id, ['parent_id' => $parents[$id], 'path' => $paths[$id], 'ordering' => $ordering[$id]], $now);
            }

            return 0;
        });
    }

    public function get(int $id): Category
    {
        return $this->categories->find($id) ?? throw ApiException::notFound('Categoria non trovata.');
    }

    private function parent(?int $parentId): ?Category
    {
        if ($parentId === null) {
            return null;
        }

        return $this->categories->find($parentId) ?? throw ValidationException::field('parent_id', 'Categoria genitore inesistente.');
    }

    private function slug(CategoryData $data, ?int $parentId, ?int $exceptId): string
    {
        if ($data->slug !== '') {
            if ($this->categories->slugExists($parentId, $data->slug, $exceptId)) {
                throw ValidationException::field('slug', 'Esiste già una categoria con questo slug allo stesso livello.');
            }

            return $data->slug;
        }
        $base = Slug::generate($data->title);

        return Slug::unique($base !== '' ? $base : 'categoria', fn(string $s): bool => $this->categories->slugExists($parentId, $s, $exceptId));
    }

    private function path(?Category $parent, string $slug): string
    {
        $path = ContentPath::join($parent->path ?? '', $slug);
        if (mb_strlen($path) > ContentPath::MAX_LENGTH) {
            throw ValidationException::field('slug', 'Il path della categoria supera i ' . ContentPath::MAX_LENGTH . ' caratteri.');
        }

        return $path;
    }
}
