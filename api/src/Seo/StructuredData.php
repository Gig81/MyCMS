<?php

declare(strict_types=1);

namespace MyCms\Seo;

use MyCms\Application\Site\ContentIndex;
use MyCms\Config;

/**
 * Dati strutturati schema.org (JSON-LD) della shell (§9.3): `WebSite` in home, `Article` sugli articoli
 * e `BreadcrumbList` dalla catena di voci di menu o categorie. Niente per i contenuti noindex
 * (riservati agli utenti registrati, ricerca, login).
 */
final readonly class StructuredData
{
    public function __construct(
        private ContentIndex $index,
        private Config $config,
    ) {}

    /**
     * @param array{title: string, description: string, canonical: string, robots: string} $meta
     * @param array<string, mixed>                                                        $data  dati della Resolution
     * @return list<array<string, mixed>>
     */
    public function build(string $type, array $data, array $meta, string $siteName, ?string $image): array
    {
        if ($meta['robots'] === 'noindex') {
            return [];
        }
        $url = $this->url($meta['canonical']);
        if ($type === 'home') {
            return [[
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => $siteName,
                'url' => $url,
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => ['@type' => 'EntryPoint', 'urlTemplate' => $this->url('/cerca') . '?q={search_term_string}'],
                    'query-input' => 'required name=search_term_string',
                ],
            ]];
        }

        $result = [];
        $article = $type === 'article' && \is_array($data['article'] ?? null) ? $data['article'] : null;
        // Un articolo usato come pagina (voce di menu) non è un articolo di un blog.
        if ($article !== null && ($article['as_page'] ?? false) !== true) {
            $item = [
                '@context' => 'https://schema.org',
                '@type' => 'Article',
                'headline' => mb_substr((string) $article['title'], 0, 110),
                'mainEntityOfPage' => $url,
            ];
            if (\is_string($article['published_at'] ?? null)) {
                $item['datePublished'] = $article['published_at'];
            }
            if (\is_string($article['updated_at'] ?? null)) {
                $item['dateModified'] = $article['updated_at'];
            }
            if (\is_string($article['author'] ?? null) && $article['author'] !== '') {
                $item['author'] = ['@type' => 'Person', 'name' => $article['author']];
            }
            if ($image !== null) {
                $item['image'] = [$image];
            }
            $result[] = $item;
        }

        $breadcrumbs = $this->breadcrumbs($data, $meta, $siteName);
        if (\count($breadcrumbs) > 1) {
            $result[] = [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => array_map(fn(int $i, array $crumb): array => [
                    '@type' => 'ListItem',
                    'position' => $i + 1,
                    'name' => $crumb['name'],
                    'item' => $this->url($crumb['url']),
                ], array_keys($breadcrumbs), $breadcrumbs),
            ];
        }

        return $result;
    }

    /**
     * Dalla home al contenuto. Se la pagina è una voce di menu si segue l'albero del menu, altrimenti la
     * catena delle categorie.
     *
     * @param array<string, mixed>                                                        $data
     * @param array{title: string, description: string, canonical: string, robots: string} $meta
     * @return list<array{name: string, url: string}>
     */
    private function breadcrumbs(array $data, array $meta, string $siteName): array
    {
        $crumbs = [['name' => $siteName, 'url' => '/']];
        $items = $this->index->menuItems();
        foreach ($items as $item) {
            if ($item->path !== null && $item->path !== '' && '/' . $item->path === $meta['canonical'] && $this->index->isMenuItemPublished($item)) {
                $chain = [];
                for ($current = $item; $current !== null && \count($chain) < 10; $current = $current->parentId === null ? null : ($items[$current->parentId] ?? null)) {
                    if ($current->path !== null && $current->path !== '') {
                        array_unshift($chain, ['name' => $current->title, 'url' => '/' . $current->path]);
                    }
                }

                return [...$crumbs, ...$chain];
            }
        }

        $categoryId = $data['article']['category']['id'] ?? $data['category']['id'] ?? null;
        if (!\is_int($categoryId)) {
            return $crumbs;
        }
        foreach ($this->index->categoryChain($categoryId) as $category) {
            $crumbs[] = ['name' => $category->title, 'url' => $this->index->categoryUrl($category->id)];
        }
        if (\is_array($data['article'] ?? null)) {
            $crumbs[] = ['name' => (string) $data['article']['title'], 'url' => $meta['canonical']];
        }

        return $crumbs;
    }

    private function url(string $path): string
    {
        return $this->config->appUrl() . $path;
    }
}
