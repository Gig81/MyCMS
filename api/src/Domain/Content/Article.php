<?php

declare(strict_types=1);

namespace MyCms\Domain\Content;

use DateTimeImmutable;

final readonly class Article
{
    /**
     * @param list<Tag>         $tags
     * @param array<mixed>|null $sidebar colonna destra personalizzata (P21), JSON decodificato; null = default
     *                                   (o non letta, negli elenchi)
     */
    public function __construct(
        public int $id,
        public int $categoryId,
        public string $title,
        public string $slug,
        public string $introHtml,
        /** Vuoto negli elenchi (non viene letto): usare $hasBody. */
        public string $bodyHtml,
        /** Il corpo non è vuoto: negli elenchi del sito compare "Leggi tutto" (P4). */
        public bool $hasBody,
        public ArticleStatus $status,
        public bool $isFeatured,
        public Access $access,
        public ?int $authorId,
        public ?string $authorName,
        public ?DateTimeImmutable $publishedAt,
        public int $hits,
        public string $metaDescription,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public array $tags = [],
        public ?array $sidebar = null,
    ) {}

    /** Pubblicato e con data di pubblicazione raggiunta (le date future sono "programmate"). */
    public function isVisibleAt(DateTimeImmutable $now): bool
    {
        return $this->status === ArticleStatus::Published && $this->publishedAt !== null && $this->publishedAt <= $now;
    }

    /**
     * @param list<Tag> $tags
     */
    public function withTags(array $tags): self
    {
        return new self(
            $this->id,
            $this->categoryId,
            $this->title,
            $this->slug,
            $this->introHtml,
            $this->bodyHtml,
            $this->hasBody,
            $this->status,
            $this->isFeatured,
            $this->access,
            $this->authorId,
            $this->authorName,
            $this->publishedAt,
            $this->hits,
            $this->metaDescription,
            $this->createdAt,
            $this->updatedAt,
            $tags,
            $this->sidebar,
        );
    }
}
