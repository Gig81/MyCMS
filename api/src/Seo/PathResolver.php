<?php

declare(strict_types=1);

namespace MyCms\Seo;

use MyCms\Application\Content\RedirectService;
use MyCms\Application\Settings\Settings;
use MyCms\Application\Site\ContentIndex;
use MyCms\Application\Site\PublicArticles;
use MyCms\Domain\Clock;
use MyCms\Domain\Content\Access;
use MyCms\Domain\Content\Article;
use MyCms\Domain\Content\Category;
use MyCms\Domain\Content\ContentPath;
use MyCms\Domain\Content\MenuItem;
use MyCms\Domain\Content\MenuItemType;
use MyCms\Domain\Content\RequestPath;
use MyCms\Http\Presenter\ContentPresenter;
use MyCms\Infrastructure\Persistence\AlbumRepository;
use MyCms\Infrastructure\Persistence\NotFoundLogRepository;
use MyCms\Infrastructure\Persistence\TagRepository;

/**
 * Risoluzione di un path pubblico (§8): redirect configurati, forma canonica e contenuto.
 *
 * Passi: (1) un path non normalizzato (maiuscole, slash finale o doppi) → 301 alla forma normalizzata;
 * (2) regole di `redirects` (P14); (3) forme fisse (/articolo, /categoria, /tag, /album, /cerca,
 * /accedi, /contatti) o voce di menu con il prefisso più lungo; (4) se il path non è quello canonico
 * del contenuto → 301 al canonico. Un 404 viene registrato in `not_found_log` (P13).
 *
 * Menu e categorie arrivano dalla cache dei contenuti: per un articolo bastano le query su redirect,
 * articolo e tag.
 */
final readonly class PathResolver
{
    public const PER_PAGE = 10;

    public function __construct(
        private ContentIndex $index,
        private PublicArticles $articles,
        private RedirectService $redirects,
        private TagRepository $tags,
        private AlbumRepository $albums,
        private NotFoundLogRepository $notFound,
        private ContentPresenter $presenter,
        private Settings $settings,
        private Clock $clock,
    ) {}

    /**
     * @param string                $rawPath path richiesto, senza il prefisso di installazione
     * @param array<string, string> $query   parametri della query string
     */
    public function resolve(string $rawPath, array $query, bool $authenticated, ?string $referer = null): Resolution
    {
        $normalized = RequestPath::normalize($rawPath);
        $queryString = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        if ($normalized !== rawurldecode($rawPath === '' ? '/' : $rawPath)) {
            return Resolution::redirect(self::encodePath($normalized) . ($queryString !== '' ? '?' . $queryString : ''));
        }

        $lowerQuery = [];
        foreach ($query as $name => $value) {
            $lowerQuery[mb_strtolower((string) $name)] = (string) $value;
        }
        $rule = $this->redirects->match($normalized, $lowerQuery);
        if ($rule !== null) {
            return $rule->statusCode === 410 ? Resolution::gone() : Resolution::redirect($rule->targetPath, $rule->statusCode);
        }

        $page = max(1, (int) ($query['page'] ?? 1));
        $resolution = $this->route(RequestPath::toContentPath($normalized), $query, $page, $authenticated);
        if ($resolution->status === 404) {
            $this->notFound->record($normalized, $referer, $this->clock->now());
        }
        // Forma canonica: stesso path del contenuto, altrimenti 301 (la query string resta).
        if ($resolution->meta !== null && $resolution->meta['canonical'] !== $normalized) {
            return Resolution::redirect(self::encodePath($resolution->meta['canonical']) . ($queryString !== '' ? '?' . $queryString : ''));
        }

        return $resolution;
    }

    /**
     * @param array<string, string> $query
     */
    private function route(string $path, array $query, int $page, bool $authenticated): Resolution
    {
        $segments = $path === '' ? [] : explode('/', $path);
        $first = $segments[0] ?? '';
        $rest = implode('/', \array_slice($segments, 1));

        return match (true) {
            $path === '' => $this->home($authenticated),
            $first === 'articolo' && \count($segments) === 2 => $this->articleById($segments[1], $authenticated),
            $first === 'categoria' && $rest !== '' => $this->categoryByPath($rest, null, $page, $authenticated),
            $first === 'tag' && \count($segments) === 2 => $this->tag($segments[1], $page, $authenticated),
            $path === 'album' => $this->albumIndex($authenticated),
            $first === 'album' && \count($segments) === 2 => $this->album($segments[1], null, $authenticated),
            $path === 'cerca' => $this->search($query['q'] ?? '', $page, $authenticated),
            $path === 'accedi' => $this->page('login', 'Accedi', '/accedi'),
            $path === 'accedi/reimposta' => $this->page('password_reset', 'Reimposta la password', '/accedi/reimposta'),
            $path === 'contatti' => $this->contact(null),
            ContentPath::isReserved($path) => Resolution::notFound(),
            default => $this->menu($path, $page, $authenticated),
        };
    }

    private function menu(string $path, int $page, bool $authenticated): Resolution
    {
        $match = $this->index->menuItemForPath($path);
        if ($match === null) {
            return Resolution::notFound();
        }
        [$item, $remainder] = $match;
        if ($this->index->menuItemAccess($item) === Access::Registered && !$authenticated) {
            return Resolution::loginRequired();
        }
        if ($remainder !== '') {
            return $item->type->isCategory() && $item->targetId !== null
                ? $this->categoryDescendant($item, $remainder, $page, $authenticated)
                : Resolution::notFound();
        }

        return match ($item->type) {
            MenuItemType::Article => $this->articleResolution($this->articles->find((int) $item->targetId, $authenticated)),
            MenuItemType::CategoryBlog, MenuItemType::CategoryList => $this->categoryContent((int) $item->targetId, $item, $page, $authenticated),
            MenuItemType::Tag => $this->tag(null, $page, $authenticated, $item),
            MenuItemType::AlbumIndex => $this->albumIndex($authenticated),
            MenuItemType::Album => $this->album(null, $item, $authenticated),
            MenuItemType::Contact => $this->contact($item),
            default => Resolution::notFound(),
        };
    }

    /** "/<voce categoria>/<sottocategoria>" oppure "/<voce categoria>[/<sottocategoria>]/<slug articolo>". */
    private function categoryDescendant(MenuItem $item, string $remainder, int $page, bool $authenticated): Resolution
    {
        $base = $this->index->category((int) $item->targetId);
        if ($base === null) {
            return Resolution::notFound();
        }
        $subcategory = $this->index->categoryByPath(ContentPath::join($base->path, $remainder));
        if ($subcategory !== null) {
            return $this->categoryContent($subcategory->id, $item, $page, $authenticated);
        }
        $parts = explode('/', $remainder);
        $slug = (string) array_pop($parts);
        $category = $parts === [] ? $base : $this->index->categoryByPath(ContentPath::join($base->path, implode('/', $parts)));
        if ($category === null) {
            return Resolution::notFound();
        }

        return $this->articleResolution($this->articles->findInCategory($category->id, $slug, $authenticated));
    }

    private function home(bool $authenticated): Resolution
    {
        $item = $this->index->homeItem();
        if ($item !== null && $this->index->menuItemAccess($item) === Access::Registered && !$authenticated) {
            return Resolution::loginRequired();
        }
        $article = null;
        if ($item?->targetId !== null) {
            [$found] = $this->articles->find($item->targetId, $authenticated);
            $article = $found === null ? null : $this->presenter->article($found);
        }

        return Resolution::content('home', ['title' => $item->title ?? '', 'article' => $article], $this->meta(
            $this->settings->string('site.title'),
            $article === null ? '' : (string) $article['meta_description'],
            '/',
        ));
    }

    private function articleById(string $segment, bool $authenticated): Resolution
    {
        if (preg_match('/^(\d+)(?:-[a-z0-9-]*)?$/', $segment, $m) !== 1) {
            return Resolution::notFound();
        }

        return $this->articleResolution($this->articles->find((int) $m[1], $authenticated));
    }

    /**
     * @param array{0: ?Article, 1: ?string} $found
     */
    private function articleResolution(array $found): Resolution
    {
        [$article, $denial] = $found;
        if ($article === null) {
            return Resolution::denied($denial ?? 'not-found');
        }
        $data = $this->presenter->article($article);
        $registered = $this->articles->effectiveAccess($article) === Access::Registered;

        return Resolution::content('article', ['article' => $data], $this->meta(
            $article->title,
            $article->metaDescription !== '' ? $article->metaDescription : self::summary($article->introHtml . ' ' . $article->bodyHtml),
            (string) $data['url'],
            $registered,
        ));
    }

    private function categoryByPath(string $path, ?MenuItem $item, int $page, bool $authenticated): Resolution
    {
        $category = $this->index->categoryByPath($path);

        return $category === null ? Resolution::notFound() : $this->categoryContent($category->id, $item, $page, $authenticated);
    }

    private function categoryContent(int $categoryId, ?MenuItem $item, int $page, bool $authenticated): Resolution
    {
        $category = $this->index->category($categoryId);
        $denial = $category === null ? 'not-found' : $this->index->categoryDenial($categoryId, $authenticated);
        if ($category === null || $denial !== null) {
            return Resolution::denied($denial ?? 'not-found');
        }
        $view = $item?->type === MenuItemType::CategoryList ? 'list' : 'blog';
        [$articles, $total] = $this->articles->list($this->index->visibleSubtree($categoryId, $authenticated), $authenticated, $page, self::PER_PAGE);

        return Resolution::content('category', [
            'view' => $view,
            'category' => $this->presenter->category($category),
            'children' => $this->children($category, $authenticated),
            'articles' => array_map($this->presenter->articleSummary(...), $articles),
            'meta' => ['page' => $page, 'per_page' => self::PER_PAGE, 'total' => $total],
        ], $this->meta(
            $category->title,
            $category->metaDescription !== '' ? $category->metaDescription : self::summary($category->descriptionHtml),
            $this->index->categoryUrl($category->id),
            $this->index->categoryAccess($category->id) === Access::Registered,
        ));
    }

    /**
     * @return list<array{id: int, title: string, url: string}>
     */
    private function children(Category $parent, bool $authenticated): array
    {
        $children = [];
        foreach ($this->index->categories() as $category) {
            if ($category->parentId === $parent->id && $this->index->categoryDenial($category->id, $authenticated) === null) {
                $children[] = $this->presenter->categoryRef($category);
            }
        }

        return $children;
    }

    private function tag(?string $slug, int $page, bool $authenticated, ?MenuItem $item = null): Resolution
    {
        $tag = $item !== null ? $this->tags->find((int) $item->targetId) : $this->tags->findBySlug((string) $slug);
        if ($tag === null) {
            return Resolution::notFound();
        }
        [$articles, $total] = $this->articles->list(null, $authenticated, $page, self::PER_PAGE, $tag->id);

        return Resolution::content('tag', [
            'tag' => $this->presenter->tagRef($tag),
            'articles' => array_map($this->presenter->articleSummary(...), $articles),
            'meta' => ['page' => $page, 'per_page' => self::PER_PAGE, 'total' => $total],
        ], $this->meta('Tag: ' . $tag->title, '', $this->index->tagUrl($tag->id, $tag->slug)));
    }

    private function albumIndex(bool $authenticated): Resolution
    {
        $albums = array_map(fn(array $a): array => [
            'id' => $a['id'],
            'title' => $a['title'],
            'slug' => $a['slug'],
            'url' => $this->index->albumUrl($a['id'], $a['slug']),
            'event_date' => $a['event_date'],
            'access' => $a['access'],
        ], $this->albums->published(!$authenticated));

        return Resolution::content('album_index', ['albums' => $albums], $this->meta('Album', '', $this->index->albumIndexUrl()));
    }

    private function album(?string $slug, ?MenuItem $item, bool $authenticated): Resolution
    {
        $album = $item !== null ? $this->albums->find((int) $item->targetId) : $this->albums->findBySlug((string) $slug);
        if ($album === null || !$album['is_published']) {
            return Resolution::notFound();
        }
        if ($album['access'] === Access::Registered->value && !$authenticated) {
            return Resolution::loginRequired();
        }

        return Resolution::content('album', ['album' => [
            'id' => $album['id'],
            'title' => $album['title'],
            'slug' => $album['slug'],
            'description_html' => $album['description_html'],
            'event_date' => $album['event_date'],
            'access' => $album['access'],
            'photos' => [], // F3
        ]], $this->meta(
            $album['title'],
            self::summary($album['description_html']),
            $this->index->albumUrl($album['id'], $album['slug']),
            $album['access'] === Access::Registered->value,
        ));
    }

    private function search(string $query, int $page, bool $authenticated): Resolution
    {
        $query = mb_substr(trim($query), 0, 200);
        [$results, $total] = $this->articles->search($query, $authenticated, $page, self::PER_PAGE);

        return Resolution::content('search', [
            'query' => $query,
            'results' => array_map(fn(array $r): array => $this->presenter->articleSummary($r['article']) + ['excerpt' => $r['excerpt']], $results),
            'meta' => ['page' => $page, 'per_page' => self::PER_PAGE, 'total' => $total],
        ], $this->meta('Cerca', '', '/cerca', noindex: true));
    }

    private function contact(?MenuItem $item): Resolution
    {
        return Resolution::content('contact', [
            'title' => $item->title ?? 'Contatti',
            'intro_html' => $this->settings->string('contact.intro_html'),
            'privacy_html' => $this->settings->string('contact.privacy_html'),
            'social_links' => $this->settings->get('social.links'),
        ], $this->meta($item->title ?? 'Contatti', '', $this->index->contactUrl()));
    }

    private function page(string $type, string $title, string $canonical): Resolution
    {
        return Resolution::content($type, [], $this->meta($title, '', $canonical, noindex: true));
    }

    /**
     * @return array{title: string, description: string, canonical: string, robots: string}
     */
    private function meta(string $title, string $description, string $canonical, bool $noindex = false): array
    {
        return [
            'title' => $title,
            'description' => $description !== '' ? $description : $this->settings->string('seo.default_description'),
            'canonical' => $canonical,
            'robots' => $noindex ? 'noindex' : 'index',
        ];
    }

    /** Descrizione di ripiego: primi 160 caratteri del testo (§9.3). */
    private static function summary(string $html): string
    {
        $text = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if (mb_strlen($text) <= 160) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, 159)) . '…';
    }

    /** Codifica ogni segmento del path per l'header Location. */
    private static function encodePath(string $path): string
    {
        if (preg_match('#^https?://#i', $path) === 1) {
            return $path;
        }

        return implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }
}
