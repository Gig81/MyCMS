<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use DateTimeImmutable;
use MyCms\Domain\Content\Tag;
use MyCms\Infrastructure\Database\Database;

final readonly class TagRepository
{
    public function __construct(private Database $db) {}

    public function find(int $id): ?Tag
    {
        $row = $this->db->fetch('SELECT id, title, slug FROM tags WHERE id = ?', [$id]);

        return $row === null ? null : self::hydrate($row);
    }

    public function findBySlug(string $slug): ?Tag
    {
        $row = $this->db->fetch('SELECT id, title, slug FROM tags WHERE slug = ?', [$slug]);

        return $row === null ? null : self::hydrate($row);
    }

    /**
     * @param list<int> $ids
     * @return list<Tag>
     */
    public function findMany(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return array_map(self::hydrate(...), $this->db->fetchAll(
            'SELECT id, title, slug FROM tags WHERE id IN (' . Row::placeholders($ids) . ') ORDER BY title',
            $ids,
        ));
    }

    public function slugExists(string $slug, ?int $exceptId = null): bool
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM tags WHERE slug = ? AND id <> ?', [$slug, $exceptId ?? 0]) > 0;
    }

    /**
     * Elenco admin con il numero di articoli (A7), filtrabile per testo (autocomplete dell'editor).
     *
     * @return array{0: list<Tag>, 1: int}
     */
    public function search(string $query, int $page, int $perPage): array
    {
        $where = '';
        $params = [];
        if ($query !== '') {
            $where = 'WHERE t.title LIKE :q1 OR t.slug LIKE :q2';
            $like = '%' . addcslashes($query, '%_\\') . '%';
            $params = ['q1' => $like, 'q2' => $like];
        }
        $total = (int) $this->db->fetchValue("SELECT COUNT(*) FROM tags t {$where}", $params);
        $rows = $this->db->fetchAll(
            "SELECT t.id, t.title, t.slug, (SELECT COUNT(*) FROM article_tag at WHERE at.tag_id = t.id) AS article_count
             FROM tags t {$where} ORDER BY t.title, t.id LIMIT :limit OFFSET :offset",
            $params + ['limit' => $perPage, 'offset' => ($page - 1) * $perPage],
        );

        return [array_map(self::hydrate(...), $rows), $total];
    }

    public function countArticles(int $id): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM article_tag WHERE tag_id = ?', [$id]);
    }

    public function insert(string $title, string $slug, DateTimeImmutable $now): int
    {
        return $this->db->insert('tags', ['title' => $title, 'slug' => $slug, 'created_at' => Dates::toDb($now), 'updated_at' => Dates::toDb($now)]);
    }

    public function update(int $id, string $title, string $slug, DateTimeImmutable $now): void
    {
        $this->db->update('tags', $id, ['title' => $title, 'slug' => $slug, 'updated_at' => Dates::toDb($now)]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM tags WHERE id = ?', [$id]);
    }

    /** Sposta gli articoli di $sourceId su $targetId (senza duplicati) ed elimina $sourceId. */
    public function merge(int $sourceId, int $targetId): void
    {
        $this->db->execute(
            'INSERT IGNORE INTO article_tag (article_id, tag_id) SELECT article_id, ? FROM article_tag WHERE tag_id = ?',
            [$targetId, $sourceId],
        );
        $this->delete($sourceId);
    }

    /**
     * Tag degli articoli indicati, raggruppati per articolo.
     *
     * @param list<int> $articleIds
     * @return array<int, list<Tag>>
     */
    public function forArticles(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $result = [];
        $rows = $this->db->fetchAll(
            'SELECT at.article_id, t.id, t.title, t.slug FROM article_tag at JOIN tags t ON t.id = at.tag_id
             WHERE at.article_id IN (' . Row::placeholders($articleIds) . ') ORDER BY t.title',
            $articleIds,
        );
        foreach ($rows as $row) {
            $result[Row::int($row, 'article_id')][] = self::hydrate($row);
        }

        return $result;
    }

    /**
     * @param list<int> $tagIds
     */
    public function syncArticle(int $articleId, array $tagIds): void
    {
        $this->db->execute('DELETE FROM article_tag WHERE article_id = ?', [$articleId]);
        foreach ($tagIds as $tagId) {
            $this->db->execute('INSERT INTO article_tag (article_id, tag_id) VALUES (?, ?)', [$articleId, $tagId]);
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function hydrate(array $row): Tag
    {
        return new Tag(
            id: Row::int($row, 'id'),
            title: Row::string($row, 'title'),
            slug: Row::string($row, 'slug'),
            articleCount: Row::nullableInt($row, 'article_count'),
        );
    }
}
