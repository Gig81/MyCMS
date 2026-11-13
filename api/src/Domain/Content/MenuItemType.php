<?php

declare(strict_types=1);

namespace MyCms\Domain\Content;

/**
 * Tipi di voce di menu (§5). Il tipo determina la destinazione (`target_id` o `url`).
 */
enum MenuItemType: string
{
    case Home = 'home';
    case Article = 'article';
    case CategoryBlog = 'category_blog';
    case CategoryList = 'category_list';
    case AlbumIndex = 'album_index';
    case Album = 'album';
    case Tag = 'tag';
    case Contact = 'contact';
    case ExternalUrl = 'external_url';

    /** Tabella del contenuto di destinazione, oppure null se la voce non ha `target_id`. */
    public function targetTable(): ?string
    {
        return match ($this) {
            self::Article => 'articles',
            self::CategoryBlog, self::CategoryList => 'categories',
            self::Album => 'albums',
            self::Tag => 'tags',
            self::Home => 'articles', // la home mostra l'articolo collegato (facoltativo, P3)
            default => null,
        };
    }

    public function requiresTarget(): bool
    {
        return \in_array($this, [self::Article, self::CategoryBlog, self::CategoryList, self::Album, self::Tag], true);
    }

    public function isCategory(): bool
    {
        return $this === self::CategoryBlog || $this === self::CategoryList;
    }

    /** Le voci esterne non hanno un path nel sito; la home ha il path vuoto. */
    public function hasPath(): bool
    {
        return $this !== self::ExternalUrl;
    }
}
