<?php

declare(strict_types=1);

namespace MyCms\Application\Site;

use MyCms\Application\Settings\Settings;
use MyCms\Domain\Content\Access;
use MyCms\Domain\Content\Block;
use MyCms\Domain\Content\BlockPosition;
use MyCms\Domain\Content\BlockType;
use MyCms\Domain\Content\MenuItem;
use MyCms\Domain\Content\MenuItemType;
use MyCms\Domain\User\User;
use MyCms\Http\Presenter\MediaPresenter;
use MyCms\Http\Presenter\UserPresenter;
use MyCms\Infrastructure\Cache\ContentCache;
use MyCms\Infrastructure\Persistence\BlockRepository;
use MyCms\Infrastructure\Persistence\Dates;
use MyCms\Infrastructure\Persistence\MediaRepository;

/**
 * Dati comuni a tutte le pagine del sito (GET /api/site): impostazioni pubbliche, menu di navigazione
 * e blocchi (P1, P2, P18), filtrati per l'utente corrente.
 */
final readonly class SiteData
{
    public function __construct(
        private Settings $settings,
        private ContentIndex $index,
        private ContentCache $cache,
        private BlockRepository $blocks,
        private PublicArticles $articles,
        private MediaRepository $media,
    ) {}

    /**
     * Slide della home con l'immagine (P3); quelle con un'immagine non più esistente sono omesse.
     *
     * @param array<mixed> $slides
     * @return list<array{media_id: int, title: string, link: string, image: array<string, mixed>}>
     */
    private function slides(array $slides): array
    {
        $ids = [];
        foreach ($slides as $slide) {
            if (\is_array($slide) && \is_int($slide['media_id'] ?? null)) {
                $ids[] = $slide['media_id'];
            }
        }
        $media = $this->media->findMany($ids);
        $result = [];
        foreach ($slides as $slide) {
            if (!\is_array($slide) || !\is_int($slide['media_id'] ?? null)) {
                continue;
            }
            $item = $media[$slide['media_id']] ?? null;
            if ($item !== null) {
                $result[] = [
                    'media_id' => $item->id,
                    'title' => \is_string($slide['title'] ?? null) ? $slide['title'] : '',
                    'link' => \is_string($slide['link'] ?? null) ? $slide['link'] : '',
                    'image' => MediaPresenter::image($item),
                ];
            }
        }

        return $result;
    }

    /**
     * Risposta di GET /api/site, inclusa anche nello stato iniziale della shell.
     *
     * @return array{settings: array<string, mixed>, menu: list<array<string, mixed>>, blocks: array{sidebar: list<array<string, mixed>>, footer: list<array<string, mixed>>}, user: array<string, mixed>|null}
     */
    public function payload(?User $user): array
    {
        return [
            'settings' => $this->settings(),
            'menu' => $this->menu($user !== null),
            'blocks' => $this->blocks($user !== null),
            'user' => $user === null ? null : UserPresenter::presentCurrent($user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $values = $this->settings->publicValues();

        return [
            'title' => $values['site.title'],
            'tagline' => $values['site.tagline'],
            'footer_html' => $values['site.footer_html'],
            'default_description' => $values['seo.default_description'],
            'home_slides' => $this->slides(\is_array($values['home.slides']) ? $values['home.slides'] : []),
            'social_links' => $values['social.links'],
        ];
    }

    /**
     * Albero del menu: voci pubblicate, visibili all'utente e con show_in_nav, fino a 3 livelli.
     *
     * @return list<array<string, mixed>>
     */
    public function menu(bool $authenticated): array
    {
        $children = [];
        foreach ($this->index->menuItems() as $item) {
            $children[$item->parentId ?? 0][] = $item;
        }

        return $this->menuLevel($children, 0, $authenticated, 1);
    }

    /**
     * Blocchi pubblicati per posizione.
     *
     * @return array{sidebar: list<array<string, mixed>>, footer: list<array<string, mixed>>}
     */
    public function blocks(bool $authenticated): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->cache->remember('blocks', fn(): array => array_map(
            static fn(Block $b): array => [
                'id' => $b->id, 'title' => $b->title, 'show_title' => $b->showTitle, 'type' => $b->type->value,
                'position' => $b->position->value, 'config' => $b->config, 'content_html' => $b->contentHtml,
                'is_published' => $b->isPublished,
            ],
            $this->blocks->all(),
        ));

        $result = ['sidebar' => [], 'footer' => []];
        foreach ($rows as $row) {
            if (!(bool) $row['is_published']) {
                continue;
            }
            $type = BlockType::from((string) $row['type']);
            $block = [
                'id' => $row['id'],
                'title' => $row['title'],
                'show_title' => $row['show_title'],
                'type' => $type->value,
            ];
            if ($type === BlockType::Html) {
                $block['content_html'] = $row['content_html'];
            } elseif ($type === BlockType::LatestArticles) {
                $block['articles'] = $this->latestArticles(\is_array($row['config']) ? $row['config'] : [], $authenticated);
            }
            $result[BlockPosition::from((string) $row['position'])->value][] = $block;
        }

        return $result;
    }

    /**
     * @param array<mixed> $config
     * @return list<array{id: int, title: string, url: string, published_at: ?string}>
     */
    private function latestArticles(array $config, bool $authenticated): array
    {
        $count = \is_int($config['count'] ?? null) ? $config['count'] : 5;
        $categoryIds = null;
        if (\is_array($config['category_ids'] ?? null) && $config['category_ids'] !== []) {
            $categoryIds = [];
            foreach ($config['category_ids'] as $id) {
                if (\is_int($id)) {
                    $categoryIds = [...$categoryIds, ...$this->index->visibleSubtree($id, $authenticated)];
                }
            }
            $categoryIds = array_values(array_unique($categoryIds));
        }
        // Gli ultimi per data: qui "in evidenza" non conta (vale per il blog di categoria, P4).
        [$articles] = $this->articles->list($categoryIds, $authenticated, 1, $count, featuredFirst: false);

        return array_map(fn($a): array => [
            'id' => $a->id,
            'title' => $a->title,
            'url' => $this->index->articleUrl($a->id, $a->slug, $a->categoryId),
            'published_at' => Dates::toApi($a->publishedAt),
        ], $articles);
    }

    /**
     * @param array<int, list<MenuItem>> $children
     * @return list<array<string, mixed>>
     */
    private function menuLevel(array $children, int $parentId, bool $authenticated, int $depth): array
    {
        $level = [];
        foreach ($children[$parentId] ?? [] as $item) {
            if (!$item->isPublished || !$item->showInNav || ($item->access === Access::Registered && !$authenticated)) {
                continue;
            }
            $level[] = [
                'id' => $item->id,
                'title' => $item->title,
                'type' => $item->type->value,
                'url' => $this->index->menuItemUrl($item),
                'external' => $item->type === MenuItemType::ExternalUrl,
                'children' => $depth < 3 ? $this->menuLevel($children, $item->id, $authenticated, $depth + 1) : [],
            ];
        }

        return $level;
    }
}
