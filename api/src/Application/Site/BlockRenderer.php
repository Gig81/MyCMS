<?php

declare(strict_types=1);

namespace MyCms\Application\Site;

use MyCms\Application\Content\ContentSidebar;
use MyCms\Application\Media\MediaImages;
use MyCms\Domain\Clock;
use MyCms\Domain\Content\BlockType;
use MyCms\Domain\Media\Media;
use MyCms\Domain\Media\MediaKind;
use MyCms\Http\Presenter\MediaPresenter;
use MyCms\Infrastructure\Cache\ContentCache;
use MyCms\Infrastructure\Persistence\Dates;
use MyCms\Infrastructure\Persistence\MediaRepository;

/**
 * Rappresentazione pubblica (schema PublicBlock) dei blocchi globali e dei widget della colonna destra
 * di un contenuto (A11, A18, P21). I media citati per id si leggono con una sola query; un media che
 * non esiste più (o non è del tipo giusto) fa sparire il blocco invece di dare errore.
 *
 * @phpstan-type BlockRow array{id: int, title: string, show_title: bool, type: string, config: array<mixed>, content_html: string}
 */
final readonly class BlockRenderer
{
    /** Scadenza della cache del blocco "ultimi articoli", in secondi. */
    public const LATEST_TTL = 300;

    public function __construct(
        private MediaRepository $media,
        private PublicArticles $articles,
        private ContentIndex $index,
        private MediaImages $images,
        private ContentCache $cache,
        private Clock $clock,
    ) {}

    /**
     * Media citati dai blocchi, già nella forma pubblica: id => { kind, url, image }.
     * Il risultato è serializzabile (lo mette in cache SiteData).
     *
     * @param list<BlockRow> $rows
     * @return array<int, array{kind: string, url: string, image: array<string, mixed>|null}>
     */
    public function mediaFor(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $config = [];
            foreach ($row['config'] as $key => $value) {
                $config[(string) $key] = $value;
            }
            $ids = [...$ids, ...ContentSidebar::mediaIdsOf($config)];
        }
        $result = [];
        foreach ($this->media->findMany(array_values(array_unique($ids))) as $id => $item) {
            $result[$id] = self::presentMedia($item);
        }

        return $result;
    }

    /**
     * @return array{kind: string, url: string, image: array<string, mixed>|null}
     */
    public static function presentMedia(Media $media): array
    {
        $kind = MediaKind::fromMime($media->mime);

        return [
            'kind' => $kind->value,
            'url' => MediaPresenter::originalUrl($media),
            'image' => $kind === MediaKind::Image ? MediaPresenter::image($media) : null,
        ];
    }

    /**
     * @param list<BlockRow>                                                           $rows
     * @param array<int, array{kind: string, url: string, image: array<string, mixed>|null}>|null $media null = letti qui
     * @return list<array<string, mixed>>
     */
    public function render(array $rows, bool $authenticated, ?array $media = null): array
    {
        $media ??= $this->mediaFor($rows);
        $result = [];
        foreach ($rows as $row) {
            $block = $this->renderOne($row, $authenticated, $media);
            if ($block !== null) {
                $result[] = $block;
            }
        }

        return $result;
    }

    /**
     * @param BlockRow                                                                  $row
     * @param array<int, array{kind: string, url: string, image: array<string, mixed>|null}> $media
     * @return array<string, mixed>|null
     */
    private function renderOne(array $row, bool $authenticated, array $media): ?array
    {
        $type = BlockType::tryFrom($row['type']);
        if ($type === null) {
            return null;
        }
        $config = $row['config'];
        $block = ['id' => $row['id'], 'title' => $row['title'], 'show_title' => $row['show_title'], 'type' => $type->value];
        $image = static function (mixed $id) use ($media): ?array {
            $item = \is_int($id) ? ($media[$id] ?? null) : null;

            return $item !== null && $item['kind'] === 'image' ? $item['image'] : null;
        };
        $text = static fn(string $key): string => \is_string($config[$key] ?? null) ? $config[$key] : '';

        switch ($type) {
            case BlockType::Html:
                $block['content_html'] = $this->images->enrich($row['content_html']);
                break;
            case BlockType::LatestArticles:
                $block['articles'] = $this->latestArticles($config, $authenticated);
                break;
            case BlockType::Iframe:
                if ($text('url') === '') {
                    return null;
                }
                $block['iframe'] = ['url' => $text('url'), 'height' => \is_int($config['height'] ?? null) ? $config['height'] : 360];
                break;
            case BlockType::Audio:
            case BlockType::Video:
                $kind = $type === BlockType::Audio ? 'audio' : 'video';
                $url = $text('url');
                if (\is_int($config['media_id'] ?? null)) {
                    $item = $media[$config['media_id']] ?? null;
                    if ($item === null || $item['kind'] !== $kind) {
                        return null;
                    }
                    $url = $item['url'];
                }
                if ($url === '') {
                    return null;
                }
                $poster = $type === BlockType::Video ? $image($config['poster_media_id'] ?? null) : null;
                $block['media'] = ['url' => $url, 'poster' => $poster === null ? null : self::posterUrl($poster)];
                $block['caption'] = $text('caption');
                break;
            case BlockType::Image:
                $picture = $image($config['media_id'] ?? null);
                if ($picture === null) {
                    return null;
                }
                $block['image'] = $picture;
                $block['caption'] = $text('caption');
                $block['link'] = $text('link');
                break;
            case BlockType::Gallery:
                $images = [];
                foreach (\is_array($config['media_ids'] ?? null) ? $config['media_ids'] : [] as $id) {
                    $picture = $image($id);
                    if ($picture !== null) {
                        $images[] = $picture;
                    }
                }
                if ($images === []) {
                    return null;
                }
                $block['images'] = $images;
                break;
            case BlockType::VisitCounter:
                $block['visits'] = [
                    'show_page' => ($config['show_page'] ?? true) !== false,
                    'show_total' => ($config['show_total'] ?? true) !== false,
                    'show_countries' => ($config['show_countries'] ?? true) !== false,
                ];
                break;
            case BlockType::Login:
            case BlockType::SocialLinks:
                break;
        }

        return $block;
    }

    /**
     * @param array<string, mixed> $image
     */
    private static function posterUrl(array $image): ?string
    {
        $variants = \is_array($image['variants'] ?? null) ? $image['variants'] : [];
        foreach (['medium', 'original', 'thumb'] as $name) {
            $urls = \is_array($variants[$name]['urls'] ?? null) ? $variants[$name]['urls'] : [];
            foreach ($urls as $ext => $url) {
                if ($ext !== 'webp' && \is_string($url)) {
                    return $url;
                }
            }
        }

        return null;
    }

    /**
     * In cache per LATEST_TTL secondi (o fino alla prossima pubblicazione programmata), distinta tra
     * ospiti e registrati; ogni modifica admin la svuota (§9.2).
     *
     * @param array<mixed> $config
     * @return list<array{id: int, title: string, url: string, published_at: ?string}>
     */
    private function latestArticles(array $config, bool $authenticated): array
    {
        $count = \is_int($config['count'] ?? null) ? $config['count'] : 5;
        $filter = \is_array($config['category_ids'] ?? null) ? $config['category_ids'] : [];
        $key = 'latest-' . ($authenticated ? 'user' : 'guest') . '-' . md5((string) json_encode([$count, $filter]));

        return $this->cache->rememberUntil($key, $this->clock->now(), function () use ($count, $filter, $authenticated): array {
            $categoryIds = null;
            if ($filter !== []) {
                $categoryIds = [];
                foreach ($filter as $id) {
                    if (\is_int($id)) {
                        $categoryIds = [...$categoryIds, ...$this->index->visibleSubtree($id, $authenticated)];
                    }
                }
                $categoryIds = array_values(array_unique($categoryIds));
            }
            // Gli ultimi per data: qui "in evidenza" non conta (vale per il blog di categoria, P4).
            [$articles, $expires] = $this->articles->latest($categoryIds, $authenticated, $count, self::LATEST_TTL);

            return [array_map(fn($a): array => [
                'id' => $a->id,
                'title' => $a->title,
                'url' => $this->index->articleUrl($a->id, $a->slug, $a->categoryId),
                'published_at' => Dates::toApi($a->publishedAt),
            ], $articles), $expires];
        });
    }
}
