<?php

declare(strict_types=1);

namespace MyCms\Seo;

use DateTimeImmutable;
use MyCms\Application\Site\ContentIndex;
use MyCms\Config;
use MyCms\Domain\Clock;
use MyCms\Domain\Content\Access;
use MyCms\Domain\Content\MenuItemType;
use MyCms\Infrastructure\Persistence\AlbumRepository;
use MyCms\Infrastructure\Persistence\ArticleRepository;
use MyCms\Infrastructure\Persistence\Dates;

/**
 * sitemap.xml (§9.3): tutti i contenuti pubblici con l'URL canonico e `lastmod`. I contenuti
 * riservati agli utenti registrati sono esclusi, così come le categorie che nessuna voce di menu raggiunge.
 * Il `lastmod` di una categoria tiene conto degli articoli che contiene, sottocategorie comprese.
 */
final readonly class SitemapBuilder
{
    public function __construct(
        private ContentIndex $index,
        private ArticleRepository $articles,
        private AlbumRepository $albums,
        private Config $config,
        private Clock $clock,
    ) {}

    public function xml(): string
    {
        $entries = [];
        $add = static function (string $url, ?DateTimeImmutable $lastmod) use (&$entries): void {
            $current = $entries[$url] ?? null;
            if (!\array_key_exists($url, $entries) || ($lastmod !== null && ($current === null || $lastmod > $current))) {
                $entries[$url] = $lastmod;
            }
        };

        $now = $this->clock->now();
        $categoryIds = $this->index->visibleCategoryIds(false);
        $articles = $this->articles->sitemapEntries($categoryIds, $now);
        $add('/', $articles === [] ? null : max(array_column($articles, 'updated_at')));

        foreach ($this->index->menuItems() as $item) {
            if ($item->path === null || $item->path === '' || $item->type === MenuItemType::Article
                || !$this->index->isMenuItemPublished($item) || $this->index->menuItemAccess($item) === Access::Registered) {
                continue;
            }
            if ($item->type === MenuItemType::Contact || $item->type === MenuItemType::AlbumIndex) {
                $add('/' . $item->path, null);
            }
        }
        // Ultima modifica degli articoli per categoria, propagata agli antenati.
        $latest = [];
        foreach ($articles as $article) {
            foreach ($this->index->categoryChain($article['category_id']) as $category) {
                if (!isset($latest[$category->id]) || $article['updated_at'] > $latest[$category->id]) {
                    $latest[$category->id] = $article['updated_at'];
                }
            }
        }
        foreach ($categoryIds as $id) {
            $category = $this->index->category($id);
            if ($category !== null && $this->index->categoryAccess($id) === Access::Public && $this->index->isCategoryInPublicMenu($id)) {
                $add($this->index->categoryUrl($id), max($category->updatedAt, $latest[$id] ?? $category->updatedAt));
            }
        }
        foreach ($articles as $article) {
            $add($this->index->articleUrl($article['id'], $article['slug'], $article['category_id']), $article['updated_at']);
        }
        foreach ($this->articles->publicTags($categoryIds, $now) as $tag) {
            $add($this->index->tagUrl($tag['id'], $tag['slug']), null);
        }
        $albums = $this->albums->published(true);
        if ($albums !== []) {
            $add($this->index->albumIndexUrl(), max(array_map(static fn($a): DateTimeImmutable => $a->updatedAt, $albums)));
        }
        foreach ($albums as $album) {
            $add($this->index->albumUrl($album->id, $album->slug), $album->updatedAt);
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($entries as $url => $lastmod) {
            $xml .= '  <url><loc>' . htmlspecialchars($this->config->appUrl() . $url, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>'
                . ($lastmod === null ? '' : '<lastmod>' . Dates::toApi($lastmod) . '</lastmod>') . "</url>\n";
        }

        return $xml . '</urlset>' . "\n";
    }
}
