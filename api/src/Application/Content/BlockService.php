<?php

declare(strict_types=1);

namespace MyCms\Application\Content;

use MyCms\Application\Exception\ApiException;
use MyCms\Application\Media\MediaUsageTracker;
use MyCms\Domain\Clock;
use MyCms\Domain\Content\Block;
use MyCms\Infrastructure\Persistence\BlockRepository;

/**
 * Blocchi laterali e del footer (A11, A18). La configurazione dipende dal tipo ed è validata da
 * BlockConfigNormalizer; i media usati (testo html e media scelti per id) finiscono in `media_usage`.
 */
final readonly class BlockService
{
    public function __construct(
        private BlockRepository $blocks,
        private BlockConfigNormalizer $normalizer,
        private ContentChanges $changes,
        private MediaUsageTracker $usage,
        private Clock $clock,
    ) {}

    public function create(BlockData $data, ?int $actorId): Block
    {
        [$values, $mediaIds] = $this->values($data);
        $values['ordering'] = $data->ordering ?? $this->blocks->nextOrdering($data->position);
        $id = $this->changes->apply($actorId, 'create', 'block', function () use ($values, $mediaIds): int {
            $id = $this->blocks->insert($values, $this->clock->now());
            $this->usage->sync('block', $id, (string) $values['content_html'], $mediaIds);

            return $id;
        });

        return $this->get($id);
    }

    public function update(int $id, BlockData $data, ?int $actorId): Block
    {
        $block = $this->get($id);
        [$values, $mediaIds] = $this->values($data);
        $values['ordering'] = $data->ordering ?? ($data->position === $block->position ? $block->ordering : $this->blocks->nextOrdering($data->position));
        $this->changes->apply($actorId, 'update', 'block', function () use ($block, $values, $mediaIds): int {
            $this->blocks->update($block->id, $values, $this->clock->now());
            $this->usage->sync('block', $block->id, (string) $values['content_html'], $mediaIds);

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
     * @return array{0: array<string, mixed>, 1: list<int>}
     */
    private function values(BlockData $data): array
    {
        $normalized = $this->normalizer->normalize($data->type, $data->config, $data->contentHtml);

        return [[
            'title' => $data->title,
            'show_title' => $data->showTitle,
            'type' => $data->type->value,
            'position' => $data->position->value,
            'config' => json_encode((object) $normalized['config'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            'content_html' => $normalized['content_html'],
            'is_published' => $data->isPublished,
        ], $normalized['media_ids']];
    }
}
