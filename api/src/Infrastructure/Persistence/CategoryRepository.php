<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use DateTimeImmutable;
use MyCms\Domain\Content\Access;
use MyCms\Domain\Content\Category;
use MyCms\Infrastructure\Database\Database;

final readonly class CategoryRepository
{
    private const COLUMNS = 'id, parent_id, title, slug, path, description_html, access, is_published, ordering, meta_description, created_at, updated_at';

    public function __construct(private Database $db) {}

    /**
     * Tutte le categorie, in ordine di albero (genitore, ordinamento, titolo).
     *
     * @return list<Category>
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
        return $this->db->fetchAll('SELECT ' . self::COLUMNS . ' FROM categories ORDER BY parent_id IS NOT NULL, parent_id, ordering, title, id');
    }

    public function find(int $id): ?Category
    {
        $row = $this->db->fetch('SELECT ' . self::COLUMNS . ' FROM categories WHERE id = ?', [$id]);

        return $row === null ? null : self::hydrate($row);
    }

    public function slugExists(?int $parentId, string $slug, ?int $exceptId = null): bool
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM categories WHERE parent_id <=> ? AND slug = ? AND id <> ?',
            [$parentId, $slug, $exceptId ?? 0],
        ) > 0;
    }

    public function countArticles(int $id): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM articles WHERE category_id = ?', [$id]);
    }

    public function countChildren(int $id): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM categories WHERE parent_id = ?', [$id]);
    }

    public function nextOrdering(?int $parentId): int
    {
        return (int) $this->db->fetchValue('SELECT COALESCE(MAX(ordering), -1) + 1 FROM categories WHERE parent_id <=> ?', [$parentId]);
    }

    /**
     * @param array<string, mixed> $values colonna => valore (enum già convertiti)
     */
    public function insert(array $values, DateTimeImmutable $now): int
    {
        return $this->db->insert('categories', $values + ['created_at' => Dates::toDb($now), 'updated_at' => Dates::toDb($now)]);
    }

    /**
     * @param array<string, mixed> $values
     */
    public function update(int $id, array $values, DateTimeImmutable $now): void
    {
        $this->db->update('categories', $id, $values + ['updated_at' => Dates::toDb($now)]);
    }

    /**
     * Aggiorna il path dei discendenti dopo lo spostamento o la rinomina di un nodo.
     * "moto/viaggi/x" con $old = "moto/viaggi" e $new = "viaggi" diventa "viaggi/x".
     */
    public function replacePathPrefix(string $old, string $new): void
    {
        $this->db->execute(
            'UPDATE categories SET path = CONCAT(?, SUBSTRING(path, ?)) WHERE path LIKE ?',
            [$new . '/', mb_strlen($old) + 2, addcslashes($old, '%_\\') . '/%'],
        );
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM categories WHERE id = ?', [$id]);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function hydrate(array $row): Category
    {
        return new Category(
            id: Row::int($row, 'id'),
            parentId: Row::nullableInt($row, 'parent_id'),
            title: Row::string($row, 'title'),
            slug: Row::string($row, 'slug'),
            path: Row::string($row, 'path'),
            descriptionHtml: Row::string($row, 'description_html'),
            access: Access::from(Row::string($row, 'access')),
            isPublished: Row::bool($row, 'is_published'),
            ordering: Row::int($row, 'ordering'),
            metaDescription: Row::string($row, 'meta_description'),
            createdAt: Row::date($row, 'created_at'),
            updatedAt: Row::date($row, 'updated_at'),
        );
    }
}
