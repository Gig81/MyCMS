<?php

declare(strict_types=1);

namespace MyCms\Application\Content;

use MyCms\Application\Exception\ValidationException;
use MyCms\Application\Media\MediaService;
use MyCms\Application\Settings\Settings;
use MyCms\Domain\Content\BlockType;
use MyCms\Domain\Media\MediaKind;
use MyCms\Infrastructure\Database\Database;
use MyCms\Infrastructure\Html\HtmlSanitizer;
use MyCms\Infrastructure\Persistence\Row;

/**
 * Validazione della configurazione di un blocco (A11, A18) o di un widget della colonna destra di un
 * contenuto (P21), secondo il tipo:
 * - `html`: nessuna configurazione, contenuto in `content_html` (sanitizzato);
 * - `latest_articles`: `count` (1–20, default 5) e `category_ids` (vuoto = tutte le categorie);
 * - `login`, `social_links`: nessuna configurazione;
 * - `iframe`: `url` https verso `content.iframe_hosts`, `height` in px (100–1200, default 360);
 * - `audio`: `media_id` (audio della media library) oppure `url` https verso `content.media_hosts`, `caption`;
 * - `video`: come audio (video della media library), più `poster_media_id` (immagine) facoltativo;
 * - `image`: `media_id` (immagine), `caption`, `link` (path interno "/..." o URL http(s), vuoto = nessuno);
 * - `gallery`: `media_ids` (1–30 immagini, in ordine);
 * - `visit_counter`: `show_page`, `show_total`, `show_countries` (default tutti true).
 *
 * Gli errori sono riferiti al campo con il prefisso indicato (es. "config.url" o "sidebar.blocks.2.config.url").
 */
final readonly class BlockConfigNormalizer
{
    public const DEFAULT_COUNT = 5;
    public const MAX_COUNT = 20;
    public const MAX_GALLERY = 30;
    public const DEFAULT_IFRAME_HEIGHT = 360;

    public function __construct(
        private MediaService $media,
        private Settings $settings,
        private HtmlSanitizer $sanitizer,
        private Database $db,
    ) {}

    /**
     * @param array<string, mixed> $config configurazione grezza
     * @return array{config: array<string, mixed>, content_html: string, media_ids: list<int>}
     *
     * @throws ValidationException
     */
    public function normalize(BlockType $type, array $config, string $contentHtml, string $prefix = ''): array
    {
        $field = static fn(string $name): string => $prefix . $name;
        $mediaIds = [];
        $html = '';
        $normalized = [];
        switch ($type) {
            case BlockType::Html:
                $html = $this->sanitizer->purifyField($field('content_html'), $contentHtml);
                break;
            case BlockType::LatestArticles:
                $normalized = $this->latestArticles($config, $field);
                break;
            case BlockType::Iframe:
                $url = self::text($config, 'url', $field('config.url'), 2048);
                $error = $url === '' ? 'Indicare l\'indirizzo dell\'iframe.' : HtmlSanitizer::iframeUrlError($url, $this->settings->stringList('content.iframe_hosts'));
                if ($error !== null) {
                    throw ValidationException::field($field('config.url'), $error);
                }
                $height = $config['height'] ?? self::DEFAULT_IFRAME_HEIGHT;
                if (!\is_int($height) || $height < 100 || $height > 1200) {
                    throw ValidationException::field($field('config.height'), 'Altezza in pixel tra 100 e 1200.');
                }
                $normalized = ['url' => $url, 'height' => $height];
                break;
            case BlockType::Audio:
            case BlockType::Video:
                $kind = $type === BlockType::Audio ? MediaKind::Audio : MediaKind::Video;
                [$mediaId, $url] = $this->source($config, $kind, $field);
                $normalized = ['media_id' => $mediaId, 'url' => $url, 'caption' => self::text($config, 'caption', $field('config.caption'), 300)];
                if ($mediaId !== null) {
                    $mediaIds[] = $mediaId;
                }
                if ($type === BlockType::Video) {
                    $poster = self::optionalId($config, 'poster_media_id', $field('config.poster_media_id'));
                    if ($poster !== null) {
                        $this->media->requireKind($poster, MediaKind::Image, $field('config.poster_media_id'));
                        $mediaIds[] = $poster;
                    }
                    $normalized['poster_media_id'] = $poster;
                }
                break;
            case BlockType::Image:
                $mediaId = self::optionalId($config, 'media_id', $field('config.media_id'))
                    ?? throw ValidationException::field($field('config.media_id'), 'Scegli un\'immagine dalla media library.');
                $this->media->requireKind($mediaId, MediaKind::Image, $field('config.media_id'));
                $link = self::text($config, 'link', $field('config.link'), 2048);
                if ($link !== '' && !str_starts_with($link, '/') && preg_match('#^https?://#i', $link) !== 1) {
                    throw ValidationException::field($field('config.link'), 'Il link deve essere un path che inizia con "/" o un URL http(s).');
                }
                $normalized = ['media_id' => $mediaId, 'caption' => self::text($config, 'caption', $field('config.caption'), 300), 'link' => $link];
                $mediaIds[] = $mediaId;
                break;
            case BlockType::Gallery:
                $ids = $config['media_ids'] ?? [];
                if (!\is_array($ids) || !array_is_list($ids) || $ids === [] || \count($ids) > self::MAX_GALLERY
                    || array_filter($ids, static fn($id): bool => !\is_int($id) || $id < 1) !== []) {
                    throw ValidationException::field($field('config.media_ids'), 'Scegli da 1 a ' . self::MAX_GALLERY . ' immagini.');
                }
                /** @var list<int> $ids */
                $ids = array_values(array_unique($ids));
                foreach ($ids as $id) {
                    $this->media->requireKind($id, MediaKind::Image, $field('config.media_ids'));
                }
                $normalized = ['media_ids' => $ids];
                $mediaIds = $ids;
                break;
            case BlockType::VisitCounter:
                foreach (['show_page', 'show_total', 'show_countries'] as $flag) {
                    $value = $config[$flag] ?? true;
                    if (!\is_bool($value)) {
                        throw ValidationException::field($field('config.' . $flag), 'Deve essere vero o falso.');
                    }
                    $normalized[$flag] = $value;
                }
                break;
            case BlockType::Login:
            case BlockType::SocialLinks:
                break;
        }

        return ['config' => $normalized, 'content_html' => $html, 'media_ids' => $mediaIds];
    }

    /**
     * Media della media library del tipo richiesto oppure URL esterno ammesso (esattamente uno dei due).
     *
     * @param array<string, mixed>     $config
     * @param callable(string): string $field
     * @return array{0: ?int, 1: string}
     */
    private function source(array $config, MediaKind $kind, callable $field): array
    {
        $mediaId = self::optionalId($config, 'media_id', $field('config.media_id'));
        $url = self::text($config, 'url', $field('config.url'), 2048);
        if (($mediaId === null) === ($url === '')) {
            throw ValidationException::field($field('config.media_id'), 'Scegli un ' . $kind->label() . ' dalla media library oppure indica un indirizzo esterno (non entrambi).');
        }
        if ($mediaId !== null) {
            $this->media->requireKind($mediaId, $kind, $field('config.media_id'));

            return [$mediaId, ''];
        }
        if (preg_match('#^https://#i', $url) !== 1) {
            throw ValidationException::field($field('config.url'), 'L\'indirizzo esterno deve iniziare con https://.');
        }
        $error = HtmlSanitizer::mediaUrlError($url, $this->settings->stringList('content.media_hosts'));
        if ($error !== null) {
            throw ValidationException::field($field('config.url'), $error);
        }

        return [null, $url];
    }

    /**
     * @param array<string, mixed>     $config
     * @param callable(string): string $field
     * @return array{count: int, category_ids: list<int>}
     */
    private function latestArticles(array $config, callable $field): array
    {
        $count = $config['count'] ?? self::DEFAULT_COUNT;
        if (!\is_int($count) || $count < 1 || $count > self::MAX_COUNT) {
            throw ValidationException::field($field('config.count'), 'Numero di articoli tra 1 e ' . self::MAX_COUNT . '.');
        }
        $categoryIds = $config['category_ids'] ?? [];
        if (!\is_array($categoryIds) || !array_is_list($categoryIds) || array_filter($categoryIds, static fn($id): bool => !\is_int($id)) !== []) {
            throw ValidationException::field($field('config.category_ids'), 'Deve essere una lista di id di categorie.');
        }
        /** @var list<int> $categoryIds */
        $categoryIds = array_values(array_unique($categoryIds));
        if ($categoryIds !== []) {
            $found = (int) $this->db->fetchValue('SELECT COUNT(*) FROM categories WHERE id IN (' . Row::placeholders($categoryIds) . ')', $categoryIds);
            if ($found !== \count($categoryIds)) {
                throw ValidationException::field($field('config.category_ids'), 'Una o più categorie non esistono.');
            }
        }

        return ['count' => $count, 'category_ids' => $categoryIds];
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function optionalId(array $config, string $key, string $field): ?int
    {
        $value = $config[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (!\is_int($value) || $value < 1) {
            throw ValidationException::field($field, 'Id non valido.');
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function text(array $config, string $key, string $field, int $max): string
    {
        $value = $config[$key] ?? '';
        if (!\is_string($value) || preg_match('/[\x00-\x1F\x7F]/u', $value) === 1 || preg_match('//u', $value) !== 1) {
            throw ValidationException::field($field, 'Deve essere un testo su una riga.');
        }
        $value = trim($value);
        if (mb_strlen($value) > $max) {
            throw ValidationException::field($field, "Al massimo {$max} caratteri.");
        }

        return $value;
    }
}
