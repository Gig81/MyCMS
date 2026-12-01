<?php

declare(strict_types=1);

namespace MyCms\Application\Settings;

use MyCms\Application\Content\ContentChanges;
use MyCms\Application\Exception\ValidationException;
use MyCms\Application\Media\MediaUsageTracker;
use MyCms\Domain\Clock;
use MyCms\Domain\Media\MediaKind;
use MyCms\Infrastructure\Html\HtmlSanitizer;
use MyCms\Infrastructure\Persistence\MediaRepository;
use MyCms\Infrastructure\Persistence\SettingsRepository;

/**
 * Modifica delle impostazioni (A14, A17). PUT parziale: si salvano solo le chiavi presenti; chiavi
 * sconosciute o valori non validi danno 422 con l'errore sulla chiave. I campi `*_html` passano dal
 * sanitizer con le allowlist risultanti dalla stessa richiesta.
 */
final readonly class SettingsService
{
    public const SOCIAL_NETWORKS = ['qrz', 'eqsl', 'facebook', 'instagram', 'linkedin', 'github', 'telegram', 'other'];
    public const MAX_SLIDES = 20;
    public const MAX_LINKS = 30;
    public const MAX_HOSTS = 50;

    public function __construct(
        private Settings $settings,
        private SettingsRepository $repository,
        private HtmlSanitizer $sanitizer,
        private ContentChanges $changes,
        private MediaUsageTracker $usage,
        private MediaRepository $media,
        private Clock $clock,
    ) {}

    /**
     * @param array<string, mixed> $input chiave => nuovo valore
     * @return array<string, mixed> tutte le impostazioni dopo la modifica
     */
    public function update(array $input, ?int $actorId): array
    {
        $errors = [];
        $values = [];
        foreach ($input as $key => $value) {
            if (!\array_key_exists($key, Settings::DEFAULTS)) {
                $errors[$key] = 'Impostazione sconosciuta.';
                continue;
            }
            try {
                $values[$key] = $this->normalize($key, $value);
            } catch (ValidationException $e) {
                $errors += $e->errors;
            }
        }
        if (isset($values['home.slides']) && \is_array($values['home.slides'])) {
            $ids = array_column($values['home.slides'], 'media_id');
            $found = $this->media->findMany($ids);
            if (\count($found) !== \count(array_unique($ids))) {
                $errors['home.slides'] = 'Una o più immagini delle slide non esistono.';
            }
            foreach ($found as $item) {
                if (MediaKind::fromMime($item->mime) !== MediaKind::Image) {
                    $errors['home.slides'] = 'Le slide possono contenere solo immagini.';
                }
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $current = $this->settings->all();
        /** @var list<string> $iframeHosts */
        $iframeHosts = $values['content.iframe_hosts'] ?? $current['content.iframe_hosts'];
        /** @var list<string> $imageHosts */
        $imageHosts = $values['content.image_hosts'] ?? $current['content.image_hosts'];
        /** @var list<string> $mediaHosts */
        $mediaHosts = $values['content.media_hosts'] ?? $current['content.media_hosts'];
        foreach ($values as $key => $value) {
            if (str_ends_with($key, '_html') && \is_string($value)) {
                $values[$key] = $this->sanitizer->purifyField($key, $value, $iframeHosts, $imageHosts, $mediaHosts);
            }
        }

        if ($values !== []) {
            $this->changes->apply($actorId, 'update', 'settings', function () use ($values): int {
                foreach ($values as $key => $value) {
                    $this->repository->save($key, $value, $this->clock->now());
                }
                $this->syncMediaUsage();

                return 0;
            });
        }

        return $this->settings->all();
    }

    /** Immagini usate dalle impostazioni: nei campi html e nelle slide della home. */
    private function syncMediaUsage(): void
    {
        $stored = $this->repository->all();
        $html = '';
        foreach ($stored as $key => $value) {
            if (str_ends_with($key, '_html') && \is_string($value)) {
                $html .= $value;
            }
        }
        $slides = \is_array($stored['home.slides'] ?? null) ? $stored['home.slides'] : [];
        $ids = array_values(array_filter(array_map(static fn($s): mixed => \is_array($s) ? ($s['media_id'] ?? null) : null, $slides), \is_int(...)));
        $this->usage->sync('settings', MediaUsageTracker::SETTINGS_ENTITY_ID, $html, $ids);
    }

    private function normalize(string $key, mixed $value): mixed
    {
        return match ($key) {
            'site.title' => $this->text($key, $value, 1, 120),
            'site.tagline' => $this->text($key, $value, 0, 200),
            'seo.default_description' => $this->text($key, $value, 0, 300),
            'site.footer_html', 'contact.intro_html', 'contact.privacy_html' => $this->html($key, $value),
            'contact.recipient_email' => $this->email($key, $value),
            'contact.retention_months' => \is_int($value) && $value >= 1 && $value <= 120
                ? $value
                : throw ValidationException::field($key, 'Numero di mesi tra 1 e 120.'),
            'content.iframe_hosts', 'content.image_hosts', 'content.media_hosts' => $this->hosts($key, $value),
            'home.slides' => $this->slides($key, $value),
            'social.links' => $this->socialLinks($key, $value),
            default => throw ValidationException::field($key, 'Impostazione sconosciuta.'),
        };
    }

    private function text(string $key, mixed $value, int $min, int $max): string
    {
        if (!\is_string($value) || preg_match('/[\x00-\x1F\x7F]/u', $value) === 1 || preg_match('//u', $value) !== 1) {
            throw ValidationException::field($key, 'Deve essere un testo su una riga.');
        }
        $value = trim($value);
        if (mb_strlen($value) < $min || mb_strlen($value) > $max) {
            throw ValidationException::field($key, $min > 0 ? "Tra {$min} e {$max} caratteri." : "Al massimo {$max} caratteri.");
        }

        return $value;
    }

    private function html(string $key, mixed $value): string
    {
        if (!\is_string($value) || preg_match('//u', $value) !== 1 || \strlen($value) > 200_000) {
            throw ValidationException::field($key, 'Deve essere un testo HTML (al massimo 200 KB).');
        }

        return $value;
    }

    private function email(string $key, mixed $value): string
    {
        $value = mb_strtolower($this->text($key, $value, 0, 190));
        if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::field($key, 'Indirizzo email non valido.');
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private function hosts(string $key, mixed $value): array
    {
        if (!\is_array($value) || !array_is_list($value) || \count($value) > self::MAX_HOSTS) {
            throw ValidationException::field($key, 'Deve essere una lista di nomi host (al massimo ' . self::MAX_HOSTS . ').');
        }
        $hosts = [];
        foreach ($value as $host) {
            $host = \is_string($host) ? mb_strtolower(trim($host)) : '';
            if (preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host) !== 1) {
                throw ValidationException::field($key, 'Nome host non valido: indicare solo il dominio, es. www.youtube.com.');
            }
            $hosts[] = $host;
        }

        return array_values(array_unique($hosts));
    }

    /**
     * @return list<array{media_id: int, title: string, link: string}>
     */
    private function slides(string $key, mixed $value): array
    {
        if (!\is_array($value) || !array_is_list($value) || \count($value) > self::MAX_SLIDES) {
            throw ValidationException::field($key, 'Deve essere una lista di slide (al massimo ' . self::MAX_SLIDES . ').');
        }
        $slides = [];
        foreach ($value as $slide) {
            if (!\is_array($slide) || !\is_int($slide['media_id'] ?? null) || $slide['media_id'] < 1) {
                throw ValidationException::field($key, 'Ogni slide deve avere un media_id.');
            }
            $link = $this->text($key, $slide['link'] ?? '', 0, 2048);
            if ($link !== '' && !str_starts_with($link, '/') && preg_match('#^https?://#i', $link) !== 1) {
                throw ValidationException::field($key, 'Il link di una slide deve essere un path che inizia con "/" o un URL http(s).');
            }
            $slides[] = ['media_id' => $slide['media_id'], 'title' => $this->text($key, $slide['title'] ?? '', 0, 200), 'link' => $link];
        }

        return $slides;
    }

    /**
     * @return list<array{network: string, url: string, label: string}>
     */
    private function socialLinks(string $key, mixed $value): array
    {
        if (!\is_array($value) || !array_is_list($value) || \count($value) > self::MAX_LINKS) {
            throw ValidationException::field($key, 'Deve essere una lista di profili (al massimo ' . self::MAX_LINKS . ').');
        }
        $links = [];
        foreach ($value as $link) {
            if (!\is_array($link) || !\in_array($link['network'] ?? null, self::SOCIAL_NETWORKS, true)) {
                throw ValidationException::field($key, 'Rete non ammessa (ammesse: ' . implode(', ', self::SOCIAL_NETWORKS) . ').');
            }
            $url = $this->text($key, $link['url'] ?? '', 1, 2048);
            if (preg_match('#^https://[^/\s]+#i', $url) !== 1) {
                throw ValidationException::field($key, 'L\'indirizzo di un profilo deve iniziare con https://.');
            }
            $links[] = ['network' => (string) $link['network'], 'url' => $url, 'label' => $this->text($key, $link['label'] ?? '', 0, 100)];
        }

        return $links;
    }
}
