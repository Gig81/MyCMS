<?php

declare(strict_types=1);

namespace MyCms\Http\Presenter;

use MyCms\Application\Content\ContentSidebar;
use MyCms\Application\Media\MediaImages;
use MyCms\Application\Site\ContentIndex;
use MyCms\Domain\Content\Article;
use MyCms\Domain\Content\Block;
use MyCms\Domain\Content\Category;
use MyCms\Domain\Content\MenuItem;
use MyCms\Domain\Content\Redirect;
use MyCms\Domain\Content\Tag;
use MyCms\Domain\Visit\VisitSubject;
use MyCms\Infrastructure\Persistence\Dates;

/**
 * Rappresentazione JSON dei contenuti (schemi di openapi.yaml). Gli URL sono relativi alla cartella
 * di installazione e canonici (ContentIndex).
 */
final readonly class ContentPresenter
{
    public function __construct(
        private ContentIndex $index,
        private MediaImages $images,
    ) {}

    /**
     * Articolo negli elenchi del sito (senza corpo).
     *
     * @return array<string, mixed>
     */
    public function articleSummary(Article $article): array
    {
        $category = $this->index->category($article->categoryId);

        return [
            'id' => $article->id,
            'title' => $article->title,
            'slug' => $article->slug,
            'url' => $this->index->articleUrl($article->id, $article->slug, $article->categoryId),
            'intro_html' => $this->images->enrich($article->introHtml),
            'has_more' => $article->hasBody,
            'published_at' => Dates::toApi($article->publishedAt),
            'is_featured' => $article->isFeatured,
            'access' => $article->access->value,
            'hits' => $article->hits,
            'author' => $article->authorName,
            'category' => $category === null ? null : $this->categoryRef($category),
            'tags' => array_map($this->tagRef(...), $article->tags),
        ];
    }

    /**
     * Articolo completo per la pagina pubblica.
     *
     * @return array<string, mixed>
     */
    public function article(Article $article): array
    {
        return $this->articleSummary($article) + [
            'body_html' => $this->images->enrich($article->bodyHtml),
            'meta_description' => $article->metaDescription,
            'updated_at' => Dates::toApi($article->updatedAt),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function adminArticle(Article $article, bool $withBody = true): array
    {
        $data = [
            'id' => $article->id,
            'category_id' => $article->categoryId,
            'title' => $article->title,
            'slug' => $article->slug,
            'url' => $this->index->articleUrl($article->id, $article->slug, $article->categoryId),
            'intro_html' => $article->introHtml,
            'status' => $article->status->value,
            'is_featured' => $article->isFeatured,
            'access' => $article->access->value,
            'author_id' => $article->authorId,
            'author' => $article->authorName,
            'published_at' => Dates::toApi($article->publishedAt),
            'hits' => $article->hits,
            'meta_description' => $article->metaDescription,
            'tags' => array_map(static fn(Tag $t): array => ['id' => $t->id, 'title' => $t->title, 'slug' => $t->slug], $article->tags),
            'created_at' => Dates::toApi($article->createdAt),
            'updated_at' => Dates::toApi($article->updatedAt),
        ];
        if ($withBody) {
            $data['body_html'] = $article->bodyHtml;
            $data['sidebar'] = self::adminSidebar($article->sidebar);
        }

        return $data;
    }

    /**
     * @return array{id: int, title: string, url: string}
     */
    public function categoryRef(Category $category): array
    {
        return ['id' => $category->id, 'title' => $category->title, 'url' => $this->index->categoryUrl($category->id)];
    }

    /**
     * @return array<string, mixed>
     */
    public function category(Category $category): array
    {
        $data = $this->categoryData($category);
        $data['description_html'] = $this->images->enrich($category->descriptionHtml);

        return $data;
    }

    /**
     * Dati della categoria con l'HTML come salvato (per il pannello).
     *
     * @return array<string, mixed>
     */
    private function categoryData(Category $category): array
    {
        return $this->categoryRef($category) + [
            'slug' => $category->slug,
            'path' => $category->path,
            'parent_id' => $category->parentId,
            'description_html' => $category->descriptionHtml,
            'access' => $category->access->value,
            'meta_description' => $category->metaDescription,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function adminCategory(Category $category): array
    {
        return $this->categoryData($category) + [
            'is_published' => $category->isPublished,
            'ordering' => $category->ordering,
            'created_at' => Dates::toApi($category->createdAt),
            'updated_at' => Dates::toApi($category->updatedAt),
        ];
    }

    /**
     * @return array{id: int, title: string, slug: string, url: string}
     */
    public function tagRef(Tag $tag): array
    {
        return ['id' => $tag->id, 'title' => $tag->title, 'slug' => $tag->slug, 'url' => $this->index->tagUrl($tag->id, $tag->slug)];
    }

    /**
     * @return array<string, mixed>
     */
    public function adminTag(Tag $tag): array
    {
        return $this->tagRef($tag) + ['article_count' => $tag->articleCount];
    }

    /**
     * @return array<string, mixed>
     */
    public function adminMenuItem(MenuItem $item): array
    {
        return [
            'id' => $item->id,
            'parent_id' => $item->parentId,
            'title' => $item->title,
            'slug' => $item->slug,
            'path' => $item->path,
            'url' => $this->index->menuItemUrl($item),
            'type' => $item->type->value,
            'target_id' => $item->targetId,
            'external_url' => $item->url,
            'is_published' => $item->isPublished,
            'access' => $item->access->value,
            'ordering' => $item->ordering,
            'show_in_nav' => $item->showInNav,
            'sidebar' => self::adminSidebar($item->sidebar),
            'visit_subject' => VisitSubject::forMenuItem($item),
        ];
    }

    /**
     * Colonna destra personalizzata nella forma completa (P21, A19).
     *
     * @param array<mixed>|null $stored
     * @return array<string, mixed>
     */
    public static function adminSidebar(?array $stored): array
    {
        $sidebar = ContentSidebar::fromStored($stored);
        $sidebar['blocks'] = array_map(static fn(array $b): array => ['config' => (object) $b['config']] + $b, $sidebar['blocks']);

        return $sidebar;
    }

    /**
     * @return array<string, mixed>
     */
    public function adminBlock(Block $block): array
    {
        return [
            'id' => $block->id,
            'title' => $block->title,
            'show_title' => $block->showTitle,
            'type' => $block->type->value,
            'position' => $block->position->value,
            'config' => (object) $block->config,
            'content_html' => $block->contentHtml,
            'is_published' => $block->isPublished,
            'ordering' => $block->ordering,
            'created_at' => Dates::toApi($block->createdAt),
            'updated_at' => Dates::toApi($block->updatedAt),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function redirect(Redirect $redirect): array
    {
        return [
            'id' => $redirect->id,
            'source_path' => $redirect->sourcePath,
            'target_path' => $redirect->targetPath,
            'status_code' => $redirect->statusCode,
            'hits' => $redirect->hits,
            'last_hit_at' => Dates::toApi($redirect->lastHitAt),
            'created_at' => Dates::toApi($redirect->createdAt),
            'updated_at' => Dates::toApi($redirect->updatedAt),
        ];
    }
}
