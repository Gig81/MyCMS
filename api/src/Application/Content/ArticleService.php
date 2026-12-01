<?php

declare(strict_types=1);

namespace MyCms\Application\Content;

use MyCms\Application\Exception\ApiException;
use MyCms\Application\Exception\ValidationException;
use MyCms\Application\Media\MediaUsageTracker;
use MyCms\Domain\Clock;
use MyCms\Domain\Content\Article;
use MyCms\Domain\Content\ArticleStatus;
use MyCms\Domain\Content\MenuItemType;
use MyCms\Domain\Content\Slug;
use MyCms\Infrastructure\Html\HtmlSanitizer;
use MyCms\Infrastructure\Persistence\ArticleRepository;
use MyCms\Infrastructure\Persistence\CategoryRepository;
use MyCms\Infrastructure\Persistence\Dates;
use MyCms\Infrastructure\Persistence\MenuItemRepository;
use MyCms\Infrastructure\Persistence\TagRepository;

/**
 * Articoli (A3, A5): creazione, modifica, duplicazione, cestino, ripristino ed eliminazione definitiva.
 * `intro_html` e `body_html` passano dal sanitizer a ogni salvataggio (§9.1).
 */
final readonly class ArticleService
{
    public function __construct(
        private ArticleRepository $articles,
        private CategoryRepository $categories,
        private TagRepository $tags,
        private TagService $tagService,
        private MenuItemRepository $menuItems,
        private HtmlSanitizer $sanitizer,
        private ContentChanges $changes,
        private MediaUsageTracker $usage,
        private ContentSidebar $sidebar,
        private Clock $clock,
    ) {}

    public function create(ArticleData $data, ?int $actorId): Article
    {
        $this->assertCategory($data->categoryId);
        $slug = $this->slug($data, null);

        $id = $this->changes->apply($actorId, 'create', 'article', function () use ($data, $slug, $actorId): int {
            $values = $this->values($data, $slug);
            [$values, $sidebarHtml, $sidebarMedia] = $this->withSidebar($values, $data, null);
            $id = $this->articles->insert($values + ['author_id' => $actorId, 'hits' => 0], $this->clock->now());
            $this->tags->syncArticle($id, $this->tagService->resolveReferences($data->tags));
            $this->usage->sync('article', $id, $values['intro_html'] . $values['body_html'] . $sidebarHtml, $sidebarMedia);

            return $id;
        });

        return $this->get($id);
    }

    public function update(int $id, ArticleData $data, ?int $actorId): Article
    {
        $article = $this->get($id);
        $this->assertCategory($data->categoryId);
        $slug = $this->slug($data, $article->id);

        $this->changes->apply($actorId, 'update', 'article', function () use ($article, $data, $slug): int {
            $values = $this->values($data, $slug, $article);
            [$values, $sidebarHtml, $sidebarMedia] = $this->withSidebar($values, $data, $article);
            $this->articles->update($article->id, $values, $this->clock->now());
            $this->tags->syncArticle($article->id, $this->tagService->resolveReferences($data->tags));
            $this->usage->sync('article', $article->id, $values['intro_html'] . $values['body_html'] . $sidebarHtml, $sidebarMedia);

            return $article->id;
        });

        return $this->get($id);
    }

    /** Copia come bozza, con titolo "(copia)", slug libero, stessi tag e nessuna visita. */
    public function duplicate(int $id, ?int $actorId): Article
    {
        $article = $this->get($id);
        $title = mb_substr($article->title . ' (copia)', 0, 255);
        $slug = Slug::unique(Slug::generate($title) ?: 'articolo', fn(string $s): bool => $this->articles->slugExists($article->categoryId, $s));

        $newId = $this->changes->apply($actorId, 'duplicate', 'article', function () use ($article, $title, $slug, $actorId): int {
            $newId = $this->articles->insert([
                'category_id' => $article->categoryId,
                'title' => $title,
                'slug' => $slug,
                'intro_html' => $article->introHtml,
                'body_html' => $article->bodyHtml,
                'status' => ArticleStatus::Draft->value,
                'is_featured' => false,
                'access' => $article->access->value,
                'author_id' => $actorId,
                'published_at' => null,
                'hits' => 0,
                'meta_description' => $article->metaDescription,
                'sidebar' => $article->sidebar === null ? null : json_encode($article->sidebar, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ], $this->clock->now());
            $this->tags->syncArticle($newId, array_map(static fn($t): int => $t->id, $article->tags));
            $usage = ContentSidebar::usageOf($article->sidebar);
            $this->usage->sync('article', $newId, $article->introHtml . $article->bodyHtml . $usage['html'], $usage['media_ids']);

            return $newId;
        });

        return $this->get($newId);
    }

    public function trash(int $id, ?int $actorId): Article
    {
        return $this->setStatus($this->get($id), ArticleStatus::Trashed, 'trash', $actorId);
    }

    /** Dal cestino torna in bozza: va ripubblicato esplicitamente. */
    public function restore(int $id, ?int $actorId): Article
    {
        $article = $this->get($id);
        if ($article->status !== ArticleStatus::Trashed) {
            throw ApiException::conflict('not-trashed', 'L\'articolo non è nel cestino.');
        }

        return $this->setStatus($article, ArticleStatus::Draft, 'restore', $actorId);
    }

    /** Eliminazione definitiva: solo dal cestino e se nessuna voce di menu punta all'articolo. */
    public function delete(int $id, ?int $actorId): void
    {
        $article = $this->get($id);
        if ($article->status !== ArticleStatus::Trashed) {
            throw ApiException::conflict('not-trashed', 'Si possono eliminare definitivamente solo gli articoli nel cestino.');
        }
        if ($this->menuItems->countTargeting([MenuItemType::Article, MenuItemType::Home], $article->id) > 0) {
            throw ApiException::conflict('in-use', 'L\'articolo è usato da una voce di menu.');
        }
        $this->changes->apply($actorId, 'delete', 'article', function () use ($article): int {
            $this->articles->delete($article->id);
            $this->usage->clear('article', $article->id);

            return $article->id;
        });
    }

    public function get(int $id): Article
    {
        $article = $this->articles->find($id) ?? throw ApiException::notFound('Articolo non trovato.');

        return $article->withTags($this->tags->forArticles([$article->id])[$article->id] ?? []);
    }

    private function setStatus(Article $article, ArticleStatus $status, string $action, ?int $actorId): Article
    {
        $this->changes->apply($actorId, $action, 'article', function () use ($article, $status): int {
            $this->articles->update($article->id, ['status' => $status->value], $this->clock->now());

            return $article->id;
        });

        return $this->get($article->id);
    }

    /**
     * @return array{intro_html: string, body_html: string}&array<string, mixed>
     */
    private function values(ArticleData $data, string $slug, ?Article $current = null): array
    {
        $publishedAt = $data->publishedAt;
        if ($publishedAt === null && $data->status === ArticleStatus::Published) {
            $publishedAt = $current->publishedAt ?? $this->clock->now();
        }

        return [
            'category_id' => $data->categoryId,
            'title' => $data->title,
            'slug' => $slug,
            'intro_html' => $this->sanitizer->purifyField('intro_html', $data->introHtml),
            'body_html' => $this->sanitizer->purifyField('body_html', $data->bodyHtml),
            'status' => $data->status->value,
            'is_featured' => $data->isFeatured,
            'access' => $data->access->value,
            'published_at' => $publishedAt === null ? null : Dates::toDb($publishedAt),
            'meta_description' => $data->metaDescription,
        ];
    }

    /**
     * Colonna destra (P21): validata se presente nella richiesta, altrimenti resta quella salvata.
     *
     * @param array<string, mixed> $values
     * @return array{0: array<string, mixed>, 1: string, 2: list<int>}
     */
    private function withSidebar(array $values, ArticleData $data, ?Article $current): array
    {
        if (!$data->hasSidebar) {
            $usage = ContentSidebar::usageOf($current?->sidebar);

            return [$values, $usage['html'], $usage['media_ids']];
        }
        $sidebar = $this->sidebar->normalize($data->sidebar);
        $values['sidebar'] = $sidebar['json'];

        return [$values, $sidebar['html'], $sidebar['media_ids']];
    }

    private function assertCategory(int $categoryId): void
    {
        if ($this->categories->find($categoryId) === null) {
            throw ValidationException::field('category_id', 'Categoria inesistente.');
        }
    }

    private function slug(ArticleData $data, ?int $exceptId): string
    {
        if ($data->slug !== '') {
            if ($this->articles->slugExists($data->categoryId, $data->slug, $exceptId)) {
                throw ValidationException::field('slug', 'Esiste già un articolo con questo slug nella categoria.');
            }

            return $data->slug;
        }
        $base = Slug::generate($data->title);

        return Slug::unique($base !== '' ? $base : 'articolo', fn(string $s): bool => $this->articles->slugExists($data->categoryId, $s, $exceptId));
    }
}
