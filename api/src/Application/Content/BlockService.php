<?php

declare(strict_types=1);

namespace MyCms\Application\Content;

use MyCms\Application\Exception\ApiException;
use MyCms\Application\Exception\ValidationException;
use MyCms\Application\Media\MediaUsageTracker;
use MyCms\Domain\Clock;
use MyCms\Domain\Content\Block;
use MyCms\Domain\Content\BlockType;
use MyCms\Infrastructure\Database\Database;
use MyCms\Infrastructure\Html\HtmlSanitizer;
use MyCms\Infrastructure\Persistence\BlockRepository;
use MyCms\Infrastructure\Persistence\Row;

/**
 * Blocchi laterali e del footer (A11). La configurazione dipende dal tipo:
 * - `html`: nessuna configurazione, contenuto in `content_html` (sanitizzato);
 * - `latest_articles`: `count` (1–20, default 5) e `category_ids` (vuoto = tutte le categorie);
 * - `login`, `social_links`: nessuna configurazione.
 */
final readonly class BlockService
{
    public const DEFAULT_COUNT = 5;
    public const MAX_COUNT = 20;

    public function __construct(
        private BlockRepository $blocks,
        private HtmlSanitizer $sanitizer,
        private ContentChanges $changes,
        private MediaUsageTracker $usage,
        private Database $db,
        private Clock $clock,
    ) {}

    public function create(BlockData $data, ?int $actorId): Block
    {
        $values = $this->values($data);
        $values['ordering'] = $data->ordering ?? $this->blocks->nextOrdering($data->position);
        $id = $this->changes->apply($actorId, 'create', 'block', function () use ($values): int {
            $id = $this->blocks->insert($values, $this->clock->now());
            $this->usage->sync('block', $id, (string) $values['content_html']);

            return $id;
        });

        return $this->get($id);
    }

    public function update(int $id, BlockData $data, ?int $actorId): Block
    {
        $block = $this->get($id);
        $values = $this->values($data);
        $values['ordering'] = $data->ordering ?? ($data->position === $block->position ? $block->ordering : $this->blocks->nextOrdering($data->position));
        $this->changes->apply($actorId, 'update', 'block', function () use ($block, $values): int {
            $this->blocks->update($block->id, $values, $this->clock->now());
            $this->usage->sync('block', $block->id, (string) $values['content_html']);

            return $block->id;
        });

        return $this->get($id);
    }

    public function delete(int $id, ?int $actorId): void
    {
        $block = $this->get($id);
        $this->changes->apply($actorId, 'delete', 'block', function () use ($block): int {
            $this->blocks->delete($block->id);
            $this->usage->clear('block', $block->id);

            return $block->id;
        });
    }

    public function get(int $id): Block
    {
        return $this->blocks->find($id) ?? throw ApiException::notFound('Blocco non trovato.');
    }

    /**
     * @return array<string, mixed>
     */
    private function values(BlockData $data): array
    {
        return [
            'title' => $data->title,
            'show_title' => $data->showTitle,
            'type' => $data->type->value,
            'position' => $data->position->value,
            'config' => json_encode((object) $this->config($data), JSON_THROW_ON_ERROR),
            'content_html' => $data->type === BlockType::Html ? $this->sanitizer->purify($data->contentHtml) : '',
            'is_published' => $data->isPublished,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function config(BlockData $data): array
    {
        if ($data->type !== BlockType::LatestArticles) {
            return [];
        }
        $count = $data->config['count'] ?? self::DEFAULT_COUNT;
        if (!\is_int($count) || $count < 1 || $count > self::MAX_COUNT) {
            throw ValidationException::field('config.count', 'Numero di articoli tra 1 e ' . self::MAX_COUNT . '.');
        }
        $categoryIds = $data->config['category_ids'] ?? [];
        if (!\is_array($categoryIds) || !array_is_list($categoryIds) || array_filter($categoryIds, static fn($id): bool => !\is_int($id)) !== []) {
            throw ValidationException::field('config.category_ids', 'Deve essere una lista di id di categorie.');
        }
        /** @var list<int> $categoryIds */
        $categoryIds = array_values(array_unique($categoryIds));
        if ($categoryIds !== []) {
            $found = (int) $this->db->fetchValue('SELECT COUNT(*) FROM categories WHERE id IN (' . Row::placeholders($categoryIds) . ')', $categoryIds);
            if ($found !== \count($categoryIds)) {
                throw ValidationException::field('config.category_ids', 'Una o più categorie non esistono.');
            }
        }

        return ['count' => $count, 'category_ids' => $categoryIds];
    }
}
