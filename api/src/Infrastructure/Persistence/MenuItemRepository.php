<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use DateTimeImmutable;
use MyCms\Domain\Content\Access;
use MyCms\Domain\Content\MenuItem;
use MyCms\Domain\Content\MenuItemType;
use MyCms\Infrastructure\Database\Database;

final readonly class MenuItemRepository
{
    private const COLUMNS = 'id, parent_id, title, slug, path, type, target_id, url, is_published, access, ordering, show_in_nav, sidebar';

    public function __construct(private Database $db) {}

    /**
     * Tutte le voci in ordine di albero.
     *
     * @return list<MenuItem>
     */
    public function all(): array
    {
        return array_map(self::hydrate(...), $this->allRows());
    }

    /**
     * Righe grezze (per la cache dei contenuti).
     *
     * @return list<array<string, mixed>>
     */
    public function allRows(): array
    {
        return $this->db->fetchAll('SELECT ' . self::COLUMNS . ' FROM menu_items ORDER BY parent_id IS NOT NULL, parent_id, ordering, id');
    }

    public function find(int $id): ?MenuItem
    {
        $row = $this->db->fetch('SELECT ' . self::COLUMNS . ' FROM menu_items WHERE id = ?', [$id]);

        return $row === null ? null : self::hydrate($row);
    }

    public function pathExists(string $path, ?int $exceptId = null): bool
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM menu_items WHERE path = ? AND id <> ?', [$path, $exceptId ?? 0]) > 0;
    }

    public function homeExists(?int $exceptId = null): bool
    {
        return (int) $this->db->fetchValue("SELECT COUNT(*) FROM menu_items WHERE type = 'home' AND id <> ?", [$exceptId ?? 0]) > 0;
    }

    public function countChildren(int $id): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM menu_items WHERE parent_id = ?', [$id]);
    }

    /**
     * Voci che puntano a un contenuto (per bloccarne l'eliminazione).
     *
     * @param list<MenuItemType> $types
     */
    public function countTargeting(array $types, int $targetId): int
    {
        $values = array_map(static fn(MenuItemType $t): string => $t->value, $types);

        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM menu_items WHERE type IN (' . Row::placeholders($values) . ') AND target_id = ?',
            [...$values, $targetId],
        );
    }

    public function nextOrdering(?int $parentId): int
    {
        return (int) $this->db->fetchValue('SELECT COALESCE(MAX(ordering), -1) + 1 FROM menu_items WHERE parent_id <=> ?', [$parentId]);
    }

    /**
     * @param array<string, mixed> $values
     */
    public function insert(array $values, DateTimeImmutable $now): int
    {
        return $this->db->insert('menu_items', $values + ['created_at' => Dates::toDb($now), 'updated_at' => Dates::toDb($now)]);
    }

    /**
     * @param array<string, mixed> $values
     */
    public function update(int $id, array $values, DateTimeImmutable $now): void
    {
        $this->db->update('menu_items', $id, $values + ['updated_at' => Dates::toDb($now)]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM menu_items WHERE id = ?', [$id]);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function hydrate(array $row): MenuItem
    {
        return new MenuItem(
            id: Row::int($row, 'id'),
            parentId: Row::nullableInt($row, 'parent_id'),
            title: Row::string($row, 'title'),
            slug: Row::string($row, 'slug'),
            path: Row::nullableString($row, 'path'),
            type: MenuItemType::from(Row::string($row, 'type')),
            targetId: Row::nullableInt($row, 'target_id'),
            url: Row::nullableString($row, 'url'),
            isPublished: Row::bool($row, 'is_published'),
            access: Access::from(Row::string($row, 'access')),
            ordering: Row::int($row, 'ordering'),
            showInNav: Row::bool($row, 'show_in_nav'),
            sidebar: Row::nullableJson($row, 'sidebar'),
        );
    }
}
