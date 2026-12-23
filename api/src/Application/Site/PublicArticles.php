<?php

declare(strict_types=1);

namespace MyCms\Application\Site;

use DateTimeImmutable;
use MyCms\Domain\Clock;
use MyCms\Domain\Content\Access;
use MyCms\Domain\Content\Article;
use MyCms\Domain\Content\HtmlText;
use MyCms\Infrastructure\Persistence\ArticleRepository;
use MyCms\Infrastructure\Persistence\TagRepository;

/**
 * Lettura degli articoli per il sito pubblico: solo pubblicati, con data raggiunta, in categorie
 * visibili; quelli riservati solo agli utenti autenticati (P4–P7, P10).
 */
final readonly class PublicArticles
{
    public const SEARCH_MAX_TERMS = 10;
    public const SEARCH_MIN_LENGTH = 3; // innodb_ft_min_token_size
    public const EXCERPT_LENGTH = 220;

    public function __construct(
        private ArticleRepository $articles,
        private TagRepository $tags,
        private ContentIndex $index,
        private Clock $clock,
    ) {}

    /**
     * Articolo visibile, oppure il motivo per cui non lo è: "not-found" o "login-required".
     *
     * @return array{0: ?Article, 1: ?string}
     */
    public function find(int $id, bool $authenticated): array
    {
        return $this->check($this->articles->find($id), $authenticated);
    }

    /**
     * @return array{0: ?Article, 1: ?string}
     */
    public function findInCategory(int $categoryId, string $slug, bool $authenticated): array
    {
        return $this->check($this->articles->findInCategory($categoryId, $slug), $authenticated);
    }

    public function effectiveAccess(Article $article): Access
    {
        return $article->access->and($this->index->categoryAccess($article->categoryId));
    }

    /**
     * Elenco paginato (blog o elenco di categoria, tag, in evidenza).
     *
     * @param list<int>|null $categoryIds null = tutte le categorie visibili
     * @return array{0: list<Article>, 1: int}
     */
    public function list(?array $categoryIds, bool $authenticated, int $page, int $perPage, ?int $tagId = null, ?bool $featured = null, bool $featuredFirst = true): array
    {
        $filter = [
            'category_ids' => $categoryIds ?? $this->index->visibleCategoryIds($authenticated),
            'public_only' => !$authenticated,
            'now' => $this->clock->now(),
        ];
        if ($tagId !== null) {
            $filter['tag_id'] = $tagId;
        }
        if ($featured !== null) {
            $filter['featured'] = $featured;
        }
        [$articles, $total] = $this->articles->publicList($filter, $page, $perPage, $featuredFirst);

        return [$this->withTags($articles), $total];
    }

    /**
     * Ultimi articoli per data (blocco "ultimi articoli"), senza tag, con la scadenza del risultato:
     * al più $ttl secondi, prima se nel frattempo ne viene pubblicato uno programmato.
     *
     * @param list<int>|null $categoryIds null = tutte le categorie visibili
     * @return array{0: list<Article>, 1: DateTimeImmutable}
     */
    public function latest(?array $categoryIds, bool $authenticated, int $limit, int $ttl): array
    {
        $now = $this->clock->now();
        $articles = $this->articles->latest([
            'category_ids' => $categoryIds ?? $this->index->visibleCategoryIds($authenticated),
            'public_only' => !$authenticated,
            'now' => $now,
        ], $limit);
        $expires = $now->modify("+{$ttl} seconds");
        $next = $this->articles->nextPublication($now);

        return [$articles, $next !== null && $next < $expires ? $next : $expires];
    }

    /**
     * Ricerca full-text (P10). Ogni parola di almeno 3 caratteri è obbligatoria e vale anche come prefisso.
     *
     * @return array{0: list<array{article: Article, excerpt: string}>, 1: int}
     */
    public function search(string $query, bool $authenticated, int $page, int $perPage): array
    {
        $terms = self::searchTerms($query);
        if ($terms === []) {
            return [[], 0];
        }
        $boolean = implode(' ', array_map(static fn(string $t): string => '+' . $t . '*', $terms));
        [$articles, $total] = $this->articles->search($boolean, [
            'category_ids' => $this->index->visibleCategoryIds($authenticated),
            'public_only' => !$authenticated,
            'now' => $this->clock->now(),
        ], $page, $perPage);

        $results = [];
        foreach ($this->withTags($articles) as $article) {
            $results[] = ['article' => $article, 'excerpt' => self::excerpt($article->introHtml . ' ' . $article->bodyHtml, $terms)];
        }

        return [$results, $total];
    }

    /**
     * Parole della ricerca: lettere e cifre (Unicode), in minuscolo, senza operatori di MySQL.
     *
     * @return list<string>
     */
    public static function searchTerms(string $query): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_values(array_unique(array_filter($words, static fn(string $w): bool => mb_strlen($w) >= self::SEARCH_MIN_LENGTH)));

        return \array_slice($words, 0, self::SEARCH_MAX_TERMS);
    }

    /**
     * Estratto in testo semplice intorno alla prima occorrenza di uno dei termini.
     *
     * @param list<string> $terms
     */
    public static function excerpt(string $html, array $terms): string
    {
        $text = HtmlText::plain($html);
        if (mb_strlen($text) <= self::EXCERPT_LENGTH) {
            return $text;
        }
        $position = null;
        $lower = mb_strtolower($text);
        foreach ($terms as $term) {
            $found = mb_strpos($lower, $term);
            if ($found !== false && ($position === null || $found < $position)) {
                $position = $found;
            }
        }
        $start = max(0, ($position ?? 0) - 60);
        $excerpt = mb_substr($text, $start, self::EXCERPT_LENGTH);

        return ($start > 0 ? '…' : '') . trim($excerpt) . ($start + self::EXCERPT_LENGTH < mb_strlen($text) ? '…' : '');
    }

    /**
     * @param list<Article> $articles
     * @return list<Article>
     */
    private function withTags(array $articles): array
    {
        $tags = $this->tags->forArticles(array_map(static fn(Article $a): int => $a->id, $articles));

        return array_map(static fn(Article $a): Article => $a->withTags($tags[$a->id] ?? []), $articles);
    }

    /**
     * @return array{0: ?Article, 1: ?string}
     */
    private function check(?Article $article, bool $authenticated): array
    {
        if ($article === null || !$article->isVisibleAt($this->clock->now())) {
            return [null, 'not-found'];
        }
        $denial = $this->index->categoryDenial($article->categoryId, $authenticated);
        if ($denial !== null) {
            return [null, $denial];
        }
        if ($article->access === Access::Registered && !$authenticated) {
            return [null, 'login-required'];
        }

        return [$this->withTags([$article])[0], null];
    }
}
