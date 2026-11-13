<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use DateTimeImmutable;
use MyCms\Domain\Content\Block;
use MyCms\Domain\Content\BlockPosition;
use MyCms\Domain\Content\BlockType;
use MyCms\Infrastructure\Database\Database;

final readonly class BlockRepository
{
    private const COLUMNS = 'id, title, show_title, type, position, config, content_html, is_published, ordering, created_at, updated_at';

    public function __construct(private Database $db) {}

    /**
     * @return list<Block>
     */
    public function all(): array
    {
        return array_map(self::hydrate(...), $this->db->fetchAll('SELECT ' . self::COLUMNS . ' FROM blocks ORDER BY position, ordering, id'));
    }

    public function find(int $id): ?Block
    {
        $row = $this->db->fetch('SELECT ' . self::COLUMNS . ' FROM blocks WHERE id = ?', [$id]);

        return $row === null ? null : self::hydrate($row);
    }

    public function nextOrdering(BlockPosition $position): int
    {
        return (int) $this->db->fetchValue('SELECT COALESCE(MAX(ordering), -1) + 1 FROM blocks WHERE position = ?', [$position->value]);
    }

    /**
     * @param array<string, mixed> $values
     */
    public function insert(array $values, DateTimeImmutable $now): int
    {
        return $this->db->insert('blocks', $values + ['created_at' => Dates::toDb($now), 'updated_at' => Dates::toDb($now)]);
    }

    /**
     * @param array<string, mixed> $values
     */
    public function update(int $id, array $values, DateTimeImmutable $now): void
    {
        $this->db->update('blocks', $id, $values + ['updated_at' => Dates::toDb($now)]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM blocks WHERE id = ?', [$id]);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function hydrate(array $row): Block
    {
        $config = json_decode(Row::string($row, 'config') ?: '{}', true);
        $normalized = [];
        if (\is_array($config)) {
            foreach ($config as $key => $value) {
                $normalized[(string) $key] = $value;
            }
        }

        return new Block(
            id: Row::int($row, 'id'),
            title: Row::string($row, 'title'),
            showTitle: Row::bool($row, 'show_title'),
            type: BlockType::from(Row::string($row, 'type')),
            position: BlockPosition::from(Row::string($row, 'position')),
            config: $normalized,
            contentHtml: Row::string($row, 'content_html'),
            isPublished: Row::bool($row, 'is_published'),
            ordering: Row::int($row, 'ordering'),
            createdAt: Row::date($row, 'created_at'),
            updatedAt: Row::date($row, 'updated_at'),
        );
    }
}
