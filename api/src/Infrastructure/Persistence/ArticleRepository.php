<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use DateTimeImmutable;
use MyCms\Domain\Content\Access;
use MyCms\Domain\Content\Article;
use MyCms\Domain\Content\ArticleStatus;
use MyCms\Infrastructure\Database\Database;

/**
 * @phpstan-type PublicFilter array{category_ids: list<int>, public_only: bool, now: DateTimeImmutable, tag_id?: int, featured?: bool}
 */
final readonly class ArticleRepository
{
    private const BASE = 'a.id, a.category_id, a.title, a.slug, a.intro_html, a.status, a.is_featured, a.access, a.author_id,
        u.display_name AS author_name, a.published_at, a.hits, a.meta_description, a.created_at, a.updated_at, a.body_html <> \'\' AS has_body';
    private const FULL = self::BASE . ', a.body_html, a.sidebar';
    private const FROM = 'FROM articles a LEFT JOIN users u ON u.id = a.author_id';

    /** Ordinamenti ammessi nell'elenco admin: parametro → colonna. */
    public const SORTS = [
        'title' => 'a.title',
        'published_at' => 'a.published_at',
        'updated_at' => 'a.updated_at',
        'created_at' => 'a.created_at',
        'hits' => 'a.hits',
    ];

    public function __construct(private Database $db) {}

    public function find(int $id): ?Article
    {
        $row = $this->db->fetch('SELECT ' . self::FULL . ' ' . self::FROM . ' WHERE a.id = ?', [$id]);

        return $row === null ? null : self::hydrate($row);
    }

    public function findInCategory(int $categoryId, string $slug): ?Article
    {
        $row = $this->db->fetch('SELECT ' . self::FULL . ' ' . self::FROM . ' WHERE a.category_id = ? AND a.slug = ?', [$categoryId, $slug]);

        return $row === null ? null : self::hydrate($row);
    }

    public function slugExists(int $categoryId, string $slug, ?int $exceptId = null): bool
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM articles WHERE category_id = ? AND slug = ? AND id <> ?',
            [$categoryId, $slug, $exceptId ?? 0],
        ) > 0;
    }

    /**
     * Elenco admin (A3). Senza filtro di stato il cestino è escluso.
     *
     * @param array{q?: string, category_id?: int, status?: ArticleStatus, tag_id?: int, featured?: bool} $filters
     * @return array{0: list<Article>, 1: int}
     */
    public function adminSearch(array $filters, string $sort, bool $descending, int $page, int $perPage): array
    {
        $where = [];
        $params = [];
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(a.title LIKE :q1 OR a.slug LIKE :q2)';
            $like = '%' . addcslashes((string) $filters['q'], '%_\\') . '%';
            $params += ['q1' => $like, 'q2' => $like];
        }
        if (isset($filters['category_id'])) {
            $where[] = 'a.category_id = :category';
            $params['category'] = $filters['category_id'];
        }
        if (isset($filters['status'])) {
            $where[] = 'a.status = :status';
            $params['status'] = $filters['status']->value;
        } else {
            $where[] = "a.status <> 'trashed'";
        }
        if (isset($filters['tag_id'])) {
            $where[] = 'EXISTS (SELECT 1 FROM article_tag at WHERE at.article_id = a.id AND at.tag_id = :tag)';
            $params['tag'] = $filters['tag_id'];
        }
        if (isset($filters['featured'])) {
            $where[] = 'a.is_featured = :featured';
            $params['featured'] = $filters['featured'];
        }
        $whereSql = 'WHERE ' . implode(' AND ', $where);
        $column = self::SORTS[$sort] ?? 'a.updated_at';
        $direction = $descending ? 'DESC' : 'ASC';

        $total = (int) $this->db->fetchValue('SELECT COUNT(*) ' . self::FROM . " {$whereSql}", $params);
        $rows = $this->db->fetchAll(
            'SELECT ' . self::BASE . ' ' . self::FROM . " {$whereSql} ORDER BY {$column} {$direction}, a.id DESC LIMIT :limit OFFSET :offset",
            $params + ['limit' => $perPage, 'offset' => ($page - 1) * $perPage],
        );

        return [array_map(self::hydrate(...), $rows), $total];
    }

    /**
     * Articoli visibili sul sito: pubblicati, con data raggiunta, in una delle categorie indicate
     * (già filtrate per pubblicazione e accesso). In evidenza in cima, poi per data decrescente (P4).
     *
     * @param PublicFilter $filter
     * @return array{0: list<Article>, 1: int}
     */
    public function publicList(array $filter, int $page, int $perPage, bool $featuredFirst = true): array
    {
        [$whereSql, $params] = $this->publicWhere($filter);
        $total = (int) $this->db->fetchValue("SELECT COUNT(*) FROM articles a {$whereSql}", $params);
        if ($total === 0) {
            return [[], 0];
        }
        $rows = $this->db->fetchAll(
            'SELECT ' . self::BASE . ' ' . self::FROM . " {$whereSql}
             ORDER BY " . ($featuredFirst ? 'a.is_featured DESC, ' : '') . 'a.published_at DESC, a.id DESC LIMIT :limit OFFSET :offset',
            $params + ['limit' => $perPage, 'offset' => ($page - 1) * $perPage],
        );

        return [array_map(self::hydrate(...), $rows), $total];
    }

    /**
     * Gli ultimi articoli visibili per data, senza conteggio né paginazione (blocco "ultimi articoli").
     *
     * @param PublicFilter $filter
     * @return list<Article>
     */
    public function latest(array $filter, int $limit): array
    {
        [$whereSql, $params] = $this->publicWhere($filter);

        return array_map(self::hydrate(...), $this->db->fetchAll(
            'SELECT ' . self::BASE . ' ' . self::FROM . " {$whereSql} ORDER BY a.published_at DESC, a.id DESC LIMIT :limit",
            $params + ['limit' => $limit],
        ));
    }

    /** Data della prossima pubblicazione programmata, null se non ce ne sono. */
    public function nextPublication(DateTimeImmutable $now): ?DateTimeImmutable
    {
        return Dates::fromDb($this->db->fetchValue("SELECT MIN(published_at) FROM articles WHERE status = 'published' AND published_at > ?", [Dates::toDb($now)]));
    }

    /**
     * Ricerca full-text (P10) in boolean mode, ordinata per rilevanza. Restituisce anche il corpo per l'estratto.
     *
     * @param PublicFilter $filter
     * @return array{0: list<Article>, 1: int}
     */
    public function search(string $booleanQuery, array $filter, int $page, int $perPage): array
    {
        [$whereSql, $params] = $this->publicWhere($filter);
        $whereSql .= ' AND MATCH(a.title, a.intro_html, a.body_html) AGAINST (:m1 IN BOOLEAN MODE)';
        $params['m1'] = $booleanQuery;

        $total = (int) $this->db->fetchValue("SELECT COUNT(*) FROM articles a {$whereSql}", $params);
        if ($total === 0) {
            return [[], 0];
        }
        $rows = $this->db->fetchAll(
            'SELECT ' . self::FULL . ', MATCH(a.title, a.intro_html, a.body_html) AGAINST (:m2 IN BOOLEAN MODE) AS score
             ' . self::FROM . " {$whereSql} ORDER BY score DESC, a.published_at DESC, a.id DESC LIMIT :limit OFFSET :offset",
            $params + ['m2' => $booleanQuery, 'limit' => $perPage, 'offset' => ($page - 1) * $perPage],
        );

        return [array_map(self::hydrate(...), $rows), $total];
    }

    /**
     * Articoli pubblici per la sitemap: solo id, slug, categoria e data di modifica.
     *
     * @param list<int> $categoryIds categorie visibili agli ospiti
     * @return list<array{id: int, slug: string, category_id: int, updated_at: DateTimeImmutable}>
     */
    public function sitemapEntries(array $categoryIds, DateTimeImmutable $now): array
    {
        if ($categoryIds === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            "SELECT id, slug, category_id, updated_at FROM articles
             WHERE status = 'published' AND published_at <= ? AND access = 'public' AND category_id IN (" . Row::placeholders($categoryIds) . ')
             ORDER BY published_at DESC LIMIT 45000',
            [Dates::toDb($now), ...$categoryIds],
        );

        return array_map(static fn(array $row): array => [
            'id' => Row::int($row, 'id'),
            'slug' => Row::string($row, 'slug'),
            'category_id' => Row::int($row, 'category_id'),
            'updated_at' => Row::date($row, 'updated_at'),
        ], $rows);
    }

    /**
     * Id dei tag con almeno un articolo pubblico (per la sitemap).
     *
     * @param list<int> $categoryIds
     * @return list<array{id: int, slug: string}>
     */
    public function publicTags(array $categoryIds, DateTimeImmutable $now): array
    {
        if ($categoryIds === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            "SELECT DISTINCT t.id, t.slug FROM tags t JOIN article_tag at ON at.tag_id = t.id JOIN articles a ON a.id = at.article_id
             WHERE a.status = 'published' AND a.published_at <= ? AND a.access = 'public' AND a.category_id IN (" . Row::placeholders($categoryIds) . ')
             ORDER BY t.slug',
            [Dates::toDb($now), ...$categoryIds],
        );

        return array_map(static fn(array $row): array => ['id' => Row::int($row, 'id'), 'slug' => Row::string($row, 'slug')], $rows);
    }

    /**
     * @param array<string, mixed> $values
     */
    public function insert(array $values, DateTimeImmutable $now): int
    {
        return $this->db->insert('articles', $values + ['created_at' => Dates::toDb($now), 'updated_at' => Dates::toDb($now)]);
    }

    /**
     * @param array<string, mixed> $values
     */
    public function update(int $id, array $values, DateTimeImmutable $now): void
    {
        $this->db->update('articles', $id, $values + ['updated_at' => Dates::toDb($now)]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM articles WHERE id = ?', [$id]);
    }

    public function incrementHits(int $id): void
    {
        $this->db->execute('UPDATE articles SET hits = hits + 1 WHERE id = ?', [$id]);
    }

    public function hits(int $id): ?int
    {
        $value = $this->db->fetchValue('SELECT hits FROM articles WHERE id = ?', [$id]);

        return $value === null || $value === false ? null : (int) $value;
    }

    /**
     * @param PublicFilter $filter
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function publicWhere(array $filter): array
    {
        $categoryIds = $filter['category_ids'];
        $where = ["a.status = 'published'", 'a.published_at <= :now'];
        $params = ['now' => Dates::toDb($filter['now'])];
        if ($categoryIds === []) {
            $where[] = '0 = 1';
        } else {
            $names = [];
            foreach ($categoryIds as $i => $id) {
                $names[] = ':c' . $i;
                $params['c' . $i] = $id;
            }
            $where[] = 'a.category_id IN (' . implode(', ', $names) . ')';
        }
        if ($filter['public_only']) {
            $where[] = "a.access = 'public'";
        }
        if (isset($filter['tag_id'])) {
            $where[] = 'EXISTS (SELECT 1 FROM article_tag at WHERE at.article_id = a.id AND at.tag_id = :tag)';
            $params['tag'] = $filter['tag_id'];
        }
        if (isset($filter['featured'])) {
            $where[] = 'a.is_featured = :featured';
            $params['featured'] = $filter['featured'];
        }

        return ['WHERE ' . implode(' AND ', $where), $params];
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function hydrate(array $row): Article
    {
        return new Article(
            id: Row::int($row, 'id'),
            categoryId: Row::int($row, 'category_id'),
            title: Row::string($row, 'title'),
            slug: Row::string($row, 'slug'),
            introHtml: Row::string($row, 'intro_html'),
            bodyHtml: Row::string($row, 'body_html'),
            hasBody: Row::bool($row, 'has_body'),
            status: ArticleStatus::from(Row::string($row, 'status')),
            isFeatured: Row::bool($row, 'is_featured'),
            access: Access::from(Row::string($row, 'access')),
            authorId: Row::nullableInt($row, 'author_id'),
            authorName: Row::nullableString($row, 'author_name'),
            publishedAt: Row::nullableDate($row, 'published_at'),
            hits: Row::int($row, 'hits'),
            metaDescription: Row::string($row, 'meta_description'),
            createdAt: Row::date($row, 'created_at'),
            updatedAt: Row::date($row, 'updated_at'),
            sidebar: Row::nullableJson($row, 'sidebar'),
        );
    }
}
