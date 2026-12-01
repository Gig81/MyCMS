<?php

declare(strict_types=1);

namespace MyCms\Http;

use MyCms\Application\Content\ArticleData;
use MyCms\Application\Content\BlockData;
use MyCms\Application\Content\CategoryData;
use MyCms\Application\Content\MenuItemData;
use MyCms\Domain\Content\Access;
use MyCms\Domain\Content\ArticleStatus;
use MyCms\Domain\Content\BlockPosition;
use MyCms\Domain\Content\BlockType;
use MyCms\Domain\Content\MenuItemType;
use MyCms\Domain\Content\Slug;

/**
 * Lettura e validazione formale dei corpi JSON dei contenuti. Le regole di dominio (unicità, esistenza
 * delle entità collegate, path) sono nei servizi applicativi.
 */
final class ContentInput
{
    public static function category(Input $input): CategoryData
    {
        $data = new CategoryData(
            title: $input->string('title', max: 200),
            slug: self::slug($input, 'slug'),
            parentId: $input->id('parent_id'),
            descriptionHtml: $input->html('description_html'),
            access: self::access($input),
            isPublished: $input->bool('is_published', true),
            metaDescription: $input->string('meta_description', required: false, max: 300),
        );
        $input->validate();

        return $data;
    }

    public static function article(Input $input): ArticleData
    {
        $tags = $input->raw('tags') ?? [];
        $references = [];
        if (!\is_array($tags) || !array_is_list($tags) || \count($tags) > 50) {
            $input->error('tags', 'Deve essere una lista (al massimo 50 tag) di id o titoli.');
        } else {
            foreach ($tags as $tag) {
                if ((\is_int($tag) && $tag > 0) || (\is_string($tag) && trim($tag) !== '')) {
                    $references[] = $tag;
                } else {
                    $input->error('tags', 'Ogni tag deve essere un id o un titolo.');
                }
            }
        }
        $status = $input->enum('status', ArticleStatus::class, required: false) ?? ArticleStatus::Draft;
        $data = new ArticleData(
            title: $input->string('title', max: 255),
            slug: self::slug($input, 'slug'),
            categoryId: (int) $input->id('category_id', required: true),
            introHtml: $input->html('intro_html'),
            bodyHtml: $input->html('body_html'),
            status: $status,
            isFeatured: $input->bool('is_featured'),
            access: self::access($input),
            publishedAt: $input->dateTime('published_at'),
            metaDescription: $input->string('meta_description', required: false, max: 300),
            tags: $references,
            sidebar: $input->raw('sidebar'),
            hasSidebar: $input->has('sidebar'),
        );
        $input->validate();

        return $data;
    }

    public static function menuItem(Input $input): MenuItemData
    {
        $type = $input->enum('type', MenuItemType::class);
        $data = new MenuItemData(
            title: $input->string('title', max: 200),
            slug: self::slug($input, 'slug'),
            parentId: $input->id('parent_id'),
            type: $type ?? MenuItemType::Home,
            targetId: $input->id('target_id'),
            url: $input->string('external_url', required: $type === MenuItemType::ExternalUrl, max: 2048),
            isPublished: $input->bool('is_published', true),
            access: self::access($input),
            showInNav: $input->bool('show_in_nav', true),
            sidebar: $input->raw('sidebar'),
            hasSidebar: $input->has('sidebar'),
        );
        $input->validate();

        return $data;
    }

    public static function block(Input $input): BlockData
    {
        $config = $input->raw('config') ?? [];
        if (!\is_array($config) || (array_is_list($config) && $config !== [])) {
            $input->error('config', 'Deve essere un oggetto.');
            $config = [];
        }
        $normalized = [];
        foreach ($config as $key => $value) {
            $normalized[(string) $key] = $value;
        }
        $data = new BlockData(
            title: $input->string('title', max: 200),
            showTitle: $input->bool('show_title', true),
            type: $input->enum('type', BlockType::class) ?? BlockType::Html,
            position: $input->enum('position', BlockPosition::class, required: false) ?? BlockPosition::Sidebar,
            config: $normalized,
            contentHtml: $input->html('content_html'),
            isPublished: $input->bool('is_published', true),
            ordering: $input->int('ordering', null, 0, 100000),
        );
        $input->validate();

        return $data;
    }

    /**
     * Albero per i riordini in blocco: { items: [{ id, parent_id, ordering }] }.
     *
     * @return list<array{id: int, parent_id: ?int, ordering: int}>
     */
    public static function tree(Input $input): array
    {
        $items = $input->raw('items');
        if (!\is_array($items) || !array_is_list($items) || \count($items) > 5000) {
            $input->error('items', 'Deve essere una lista di { id, parent_id, ordering }.');
            $input->validate();

            return [];
        }
        $tree = [];
        $seen = [];
        foreach ($items as $index => $item) {
            $id = \is_array($item) ? ($item['id'] ?? null) : null;
            $parent = \is_array($item) ? ($item['parent_id'] ?? null) : null;
            $ordering = \is_array($item) ? ($item['ordering'] ?? $index) : null;
            if (!\is_int($id) || $id < 1 || ($parent !== null && (!\is_int($parent) || $parent < 1)) || !\is_int($ordering) || isset($seen[$id])) {
                $input->error('items', 'Elemento non valido alla posizione ' . ($index + 1) . '.');
                break;
            }
            $seen[$id] = true;
            $tree[] = ['id' => $id, 'parent_id' => $parent, 'ordering' => $ordering];
        }
        $input->validate();

        return $tree;
    }

    private static function slug(Input $input, string $field): string
    {
        $slug = $input->string($field, required: false, max: Slug::MAX_LENGTH);
        if ($slug !== '' && !Slug::isValid($slug)) {
            $input->error($field, 'Solo lettere minuscole, cifre e trattini (es. "il-mio-viaggio").');
        }

        return $slug;
    }

    private static function access(Input $input): Access
    {
        return $input->enum('access', Access::class, required: false) ?? Access::Public;
    }
}
