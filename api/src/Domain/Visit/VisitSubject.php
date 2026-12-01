<?php

declare(strict_types=1);

namespace MyCms\Domain\Visit;

use MyCms\Domain\Content\MenuItem;
use MyCms\Domain\Content\MenuItemType;

/**
 * Soggetto di un contatore di visite (P22): "article:<id>", "category:<id>", "album:<id>", "tag:<id>",
 * "home", "album_index", "contact"; "site" è il totale del sito. Le visite degli articoli stanno in
 * `articles.hits`, le altre in `visit_counters`.
 */
final class VisitSubject
{
    public const SITE = 'site';
    public const PATTERN = '/^(?:(?:article|category|album|tag):[1-9]\d{0,18}|home|album_index|contact)$/';

    public static function isValid(string $subject): bool
    {
        return preg_match(self::PATTERN, $subject) === 1;
    }

    /** Id dell'articolo per "article:<id>", altrimenti null. */
    public static function articleId(string $subject): ?int
    {
        return preg_match('/^article:(\d+)$/', $subject, $m) === 1 ? (int) $m[1] : null;
    }

    /** Soggetto della pagina raggiunta da una voce di menu (null per i link esterni o senza destinazione). */
    public static function forMenuItem(MenuItem $item): ?string
    {
        return match ($item->type) {
            MenuItemType::Home => 'home',
            MenuItemType::Article => $item->targetId === null ? null : 'article:' . $item->targetId,
            MenuItemType::CategoryBlog, MenuItemType::CategoryList => $item->targetId === null ? null : 'category:' . $item->targetId,
            MenuItemType::Album => $item->targetId === null ? null : 'album:' . $item->targetId,
            MenuItemType::Tag => $item->targetId === null ? null : 'tag:' . $item->targetId,
            MenuItemType::AlbumIndex => 'album_index',
            MenuItemType::Contact => 'contact',
            MenuItemType::ExternalUrl => null,
        };
    }
}
