<?php

declare(strict_types=1);

namespace MyCms\Application\Settings;

use MyCms\Infrastructure\Cache\ContentCache;
use MyCms\Infrastructure\Persistence\SettingsRepository;

/**
 * Lettura delle impostazioni (§5): valori salvati sopra i default, con cache su file.
 * La scrittura e la validazione sono in SettingsService.
 */
final readonly class Settings
{
    /** Chiavi dell'MVP con il loro valore di default. */
    public const DEFAULTS = [
        'site.title' => 'MyCms',
        'site.tagline' => '',
        'site.footer_html' => '',
        'home.slides' => [],
        'content.iframe_hosts' => ['www.youtube-nocookie.com', 'www.youtube.com', 'player.vimeo.com', 'www.openstreetmap.org'],
        'content.image_hosts' => [],
        'content.media_hosts' => [],
        'seo.default_description' => '',
        'social.links' => [],
        'contact.recipient_email' => '',
        'contact.intro_html' => '',
        'contact.privacy_html' => '',
        'contact.retention_months' => 12,
    ];

    /** Chiavi esposte dal sito pubblico in GET /api/site (mai l'email destinataria dei contatti). */
    public const PUBLIC_KEYS = ['site.title', 'site.tagline', 'site.footer_html', 'home.slides', 'seo.default_description', 'social.links'];

    public function __construct(
        private SettingsRepository $repository,
        private ContentCache $cache,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        /** @var array<string, mixed> $stored */
        $stored = $this->cache->remember('settings', $this->repository->all(...));

        return array_intersect_key($stored, self::DEFAULTS) + self::DEFAULTS;
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    public function string(string $key): string
    {
        $value = $this->get($key);

        return \is_string($value) ? $value : '';
    }

    /**
     * @return list<string>
     */
    public function stringList(string $key): array
    {
        $value = $this->get($key);

        return \is_array($value) ? array_values(array_filter($value, \is_string(...))) : [];
    }

    /**
     * @return array<string, mixed>
     */
    public function publicValues(): array
    {
        return array_intersect_key($this->all(), array_flip(self::PUBLIC_KEYS));
    }
}
