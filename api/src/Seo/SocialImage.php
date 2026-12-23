<?php

declare(strict_types=1);

namespace MyCms\Seo;

use MyCms\Application\Media\MediaImages;
use MyCms\Config;

/**
 * Immagine per Open Graph (§9.3): la prima adatta tra le immagini del contenuto, la copertina
 * dell'album e le slide della home. Adatta = della media library con lato lungo di almeno 600 px.
 *
 * @phpstan-import-type Image from MediaImages
 */
final readonly class SocialImage
{
    public const MIN_SIDE = 600;

    public function __construct(
        private MediaImages $images,
        private Config $config,
    ) {}

    /**
     * @param array<string, mixed> $data     dati della Resolution
     * @param array<string, mixed> $settings impostazioni pubbliche (slide della home)
     * @return array{url: string, width: int, height: int, alt: string}|null
     */
    public function select(array $data, array $settings, string $title): ?array
    {
        foreach ($this->candidates($data, $settings) as $image) {
            foreach (['large', 'medium', 'original'] as $name) {
                $variant = $image['variants'][$name] ?? null;
                if ($variant === null || max($variant['width'], $variant['height']) < self::MIN_SIDE) {
                    continue;
                }
                // Il formato originale è accettato da tutti i social; WebP solo se l'immagine è WebP.
                $urls = $variant['urls'];
                if (\count($urls) > 1) {
                    unset($urls['webp']);
                }
                $url = array_values($urls)[0] ?? null;
                if ($url !== null) {
                    return [
                        'url' => $this->config->appUrl() . $url,
                        'width' => $variant['width'],
                        'height' => $variant['height'],
                        'alt' => $image['alt'] !== '' ? $image['alt'] : $title,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $settings
     * @return iterable<Image>
     */
    private function candidates(array $data, array $settings): iterable
    {
        $html = '';
        if (\is_array($data['article'] ?? null)) {
            $html = (string) ($data['article']['intro_html'] ?? '') . (string) ($data['article']['body_html'] ?? '');
        } elseif (\is_array($data['category'] ?? null)) {
            $html = (string) ($data['category']['description_html'] ?? '');
        }
        yield from $this->images->fromHtml($html);

        if (\is_array($data['album'] ?? null) && \is_array($data['album']['cover'] ?? null)) {
            /** @var Image $cover */
            $cover = $data['album']['cover'];
            yield $cover;
        }
        foreach (\is_array($settings['home_slides'] ?? null) ? $settings['home_slides'] : [] as $slide) {
            if (\is_array($slide) && \is_array($slide['image'] ?? null)) {
                /** @var Image $image */
                $image = $slide['image'];
                yield $image;
            }
        }
    }
}
