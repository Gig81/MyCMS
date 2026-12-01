<?php

declare(strict_types=1);

namespace MyCms\Application\Content;

use DateTimeImmutable;
use MyCms\Domain\Content\Access;
use MyCms\Domain\Content\ArticleStatus;

/**
 * Campi dell'articolo (A5).
 */
final readonly class ArticleData
{
    /**
     * @param list<int|string> $tags id di tag esistenti o titoli di tag da creare al volo
     */
    public function __construct(
        public string $title,
        /** Vuoto = generato dal titolo (con suffisso -2, -3... se occupato). */
        public string $slug,
        public int $categoryId,
        public string $introHtml,
        public string $bodyHtml,
        public ArticleStatus $status,
        public bool $isFeatured,
        public Access $access,
        /** Null con stato "published" = adesso. */
        public ?DateTimeImmutable $publishedAt,
        public string $metaDescription,
        public array $tags,
        /** Colonna destra (P21) grezza, validata da ContentSidebar. */
        public mixed $sidebar = null,
        /** False se il campo `sidebar` manca dalla richiesta: si conserva quella salvata. */
        public bool $hasSidebar = false,
    ) {}
}
