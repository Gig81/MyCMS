<?php

declare(strict_types=1);

namespace MyCms\Application\Content;

use MyCms\Application\Exception\ValidationException;
use MyCms\Domain\Content\BlockType;

/**
 * Colonna destra personalizzata di un articolo o di una pagina (voce di menu) (P21, A19), salvata nella
 * colonna JSON `sidebar`:
 *
 *     { mode: "append" | "replace", show_visits: bool, blocks: [{ type, title, show_title, config, content_html }] }
 *
 * - `append`: i widget compaiono sopra i blocchi globali della sidebar; `replace`: al loro posto;
 * - `show_visits`: false nasconde il blocco globale del contatore visite su questa pagina (A20);
 * - `blocks`: al massimo 10 widget, con gli stessi tipi e la stessa configurazione dei blocchi.
 *
 * Il valore di default (append, contatore visibile, nessun widget) si salva come NULL.
 */
final readonly class ContentSidebar
{
    public const MAX_BLOCKS = 10;
    public const MODES = ['append', 'replace'];
    public const DEFAULT = ['mode' => 'append', 'show_visits' => true, 'blocks' => []];

    public function __construct(private BlockConfigNormalizer $normalizer) {}

    /**
     * @return array{json: ?string, html: string, media_ids: list<int>}
     *
     * @throws ValidationException
     */
    public function normalize(mixed $raw): array
    {
        if ($raw === null) {
            return ['json' => null, 'html' => '', 'media_ids' => []];
        }
        if (!\is_array($raw) || (array_is_list($raw) && $raw !== [])) {
            throw ValidationException::field('sidebar', 'Deve essere un oggetto { mode, show_visits, blocks }.');
        }
        $mode = $raw['mode'] ?? 'append';
        if (!\in_array($mode, self::MODES, true)) {
            throw ValidationException::field('sidebar.mode', 'Modalità non valida (append o replace).');
        }
        $showVisits = $raw['show_visits'] ?? true;
        if (!\is_bool($showVisits)) {
            throw ValidationException::field('sidebar.show_visits', 'Deve essere vero o falso.');
        }
        $items = $raw['blocks'] ?? [];
        if (!\is_array($items) || !array_is_list($items) || \count($items) > self::MAX_BLOCKS) {
            throw ValidationException::field('sidebar.blocks', 'Deve essere una lista di al massimo ' . self::MAX_BLOCKS . ' widget.');
        }

        $blocks = [];
        $html = '';
        $mediaIds = [];
        foreach ($items as $i => $item) {
            $prefix = "sidebar.blocks.{$i}.";
            if (!\is_array($item)) {
                throw ValidationException::field("sidebar.blocks.{$i}", 'Widget non valido.');
            }
            $type = \is_string($item['type'] ?? null) ? BlockType::tryFrom($item['type']) : null;
            if ($type === null) {
                throw ValidationException::field($prefix . 'type', 'Tipo di widget non valido.');
            }
            $title = $item['title'] ?? '';
            if (!\is_string($title) || preg_match('/[\x00-\x1F\x7F]/u', $title) === 1 || mb_strlen(trim($title)) > 200) {
                throw ValidationException::field($prefix . 'title', 'Titolo su una riga, al massimo 200 caratteri.');
            }
            $showTitle = $item['show_title'] ?? true;
            if (!\is_bool($showTitle)) {
                throw ValidationException::field($prefix . 'show_title', 'Deve essere vero o falso.');
            }
            $config = $item['config'] ?? [];
            if (!\is_array($config) || (array_is_list($config) && $config !== [])) {
                throw ValidationException::field($prefix . 'config', 'Deve essere un oggetto.');
            }
            $contentHtml = $item['content_html'] ?? '';
            if (!\is_string($contentHtml) || \strlen($contentHtml) > 200_000) {
                throw ValidationException::field($prefix . 'content_html', 'Deve essere un testo HTML (al massimo 200 KB).');
            }
            $stringKeys = [];
            foreach ($config as $key => $value) {
                $stringKeys[(string) $key] = $value;
            }
            $normalized = $this->normalizer->normalize($type, $stringKeys, $contentHtml, $prefix);
            $blocks[] = [
                'type' => $type->value,
                'title' => trim($title),
                'show_title' => $showTitle && trim($title) !== '',
                'config' => (object) $normalized['config'],
                'content_html' => $normalized['content_html'],
            ];
            $html .= $normalized['content_html'];
            $mediaIds = [...$mediaIds, ...$normalized['media_ids']];
        }

        if ($mode === 'append' && $showVisits && $blocks === []) {
            return ['json' => null, 'html' => '', 'media_ids' => []];
        }

        return [
            'json' => json_encode(['mode' => $mode, 'show_visits' => $showVisits, 'blocks' => $blocks], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'html' => $html,
            'media_ids' => array_values(array_unique($mediaIds)),
        ];
    }

    /**
     * Testo html e media scelti per id di una colonna già salvata (per `media_usage`).
     *
     * @param array<mixed>|null $stored
     * @return array{html: string, media_ids: list<int>}
     */
    public static function usageOf(?array $stored): array
    {
        $html = '';
        $ids = [];
        foreach (self::fromStored($stored)['blocks'] as $block) {
            $html .= $block['content_html'];
            $ids = [...$ids, ...self::mediaIdsOf($block['config'])];
        }

        return ['html' => $html, 'media_ids' => array_values(array_unique($ids))];
    }

    /**
     * Id dei media citati dalla configurazione di un blocco o widget.
     *
     * @param array<string, mixed> $config
     * @return list<int>
     */
    public static function mediaIdsOf(array $config): array
    {
        $ids = [];
        foreach (['media_id', 'poster_media_id'] as $key) {
            if (\is_int($config[$key] ?? null)) {
                $ids[] = $config[$key];
            }
        }
        foreach (\is_array($config['media_ids'] ?? null) ? $config['media_ids'] : [] as $id) {
            if (\is_int($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Valore salvato (JSON già decodificato o null) nella forma completa, per l'admin e il sito.
     *
     * @return array{mode: string, show_visits: bool, blocks: list<array{type: string, title: string, show_title: bool, config: array<string, mixed>, content_html: string}>}
     */
    public static function fromStored(mixed $stored): array
    {
        if (!\is_array($stored)) {
            return self::DEFAULT;
        }
        $blocks = [];
        foreach (\is_array($stored['blocks'] ?? null) ? $stored['blocks'] : [] as $block) {
            if (!\is_array($block) || !\is_string($block['type'] ?? null) || BlockType::tryFrom($block['type']) === null) {
                continue;
            }
            $config = [];
            foreach (\is_array($block['config'] ?? null) ? $block['config'] : [] as $key => $value) {
                $config[(string) $key] = $value;
            }
            $blocks[] = [
                'type' => $block['type'],
                'title' => \is_string($block['title'] ?? null) ? $block['title'] : '',
                'show_title' => ($block['show_title'] ?? true) === true,
                'config' => $config,
                'content_html' => \is_string($block['content_html'] ?? null) ? $block['content_html'] : '',
            ];
        }

        return [
            'mode' => ($stored['mode'] ?? '') === 'replace' ? 'replace' : 'append',
            'show_visits' => ($stored['show_visits'] ?? true) !== false,
            'blocks' => $blocks,
        ];
    }
}
