<?php

declare(strict_types=1);

namespace MyCms\Application\Site;

use MyCms\Application\Media\MediaImages;
use MyCms\Application\Settings\Settings;
use MyCms\Domain\Content\Access;
use MyCms\Domain\Content\BlockPosition;
use MyCms\Domain\Content\MenuItem;
use MyCms\Domain\Content\MenuItemType;
use MyCms\Domain\User\User;
use MyCms\Http\Presenter\MediaPresenter;
use MyCms\Http\Presenter\UserPresenter;
use MyCms\Infrastructure\Cache\ContentCache;
use MyCms\Infrastructure\Persistence\BlockRepository;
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
        private MediaRepository $media,
        private BlockRenderer $renderer,
        private MediaImages $images,
    ) {}

    /**
     * Slide della home con l'immagine (P3); quelle con un'immagine non più esistente sono omesse.
     *
     * In cache: le modifiche alle impostazioni e ai media la svuotano.
     *
     * @param array<mixed> $slides
     * @return list<array{media_id: int, title: string, link: string, image: array<string, mixed>}>
     */
    private function slides(array $slides): array
    {
        return $this->cache->remember('home-slides', fn(): array => $this->buildSlides($slides));
    }

    /**
     * @param array<mixed> $slides
     * @return list<array{media_id: int, title: string, link: string, image: array<string, mixed>}>
     */
    private function buildSlides(array $slides): array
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
            'footer_html' => $this->images->enrich(\is_string($values['site.footer_html']) ? $values['site.footer_html'] : ''),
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
     * Blocchi pubblicati per posizione. Righe e media citati restano nella cache dei contenuti
     * (svuotata da ogni modifica admin, comprese quelle della media library).
     *
     * @return array{sidebar: list<array<string, mixed>>, footer: list<array<string, mixed>>}
     */
    public function blocks(bool $authenticated): array
    {
        /** @var array{rows: list<array{id: int, title: string, show_title: bool, type: string, position: string, config: array<mixed>, content_html: string}>, media: array<int, array{kind: string, url: string, image: array<string, mixed>|null}>} $cached */
        $cached = $this->cache->remember('blocks', function (): array {
            $rows = [];
            foreach ($this->blocks->all() as $b) {
                if ($b->isPublished) {
                    $rows[] = [
                        'id' => $b->id, 'title' => $b->title, 'show_title' => $b->showTitle, 'type' => $b->type->value,
                        'position' => $b->position->value, 'config' => $b->config, 'content_html' => $b->contentHtml,
                    ];
                }
            }

            return ['rows' => $rows, 'media' => $this->renderer->mediaFor($rows)];
        });

        $result = ['sidebar' => [], 'footer' => []];
        foreach ([BlockPosition::Sidebar, BlockPosition::Footer] as $position) {
            $rows = array_values(array_filter($cached['rows'], static fn(array $r): bool => $r['position'] === $position->value));
            $result[$position->value] = $this->renderer->render($rows, $authenticated, $cached['media']);
        }

        return $result;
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
