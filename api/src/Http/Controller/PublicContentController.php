<?php

declare(strict_types=1);

namespace MyCms\Http\Controller;

use MyCms\Application\Exception\ApiException;
use MyCms\Application\Site\ContentIndex;
use MyCms\Application\Site\PublicAlbums;
use MyCms\Application\Site\PublicArticles;
use MyCms\Domain\Content\Article;
use MyCms\Domain\Media\Album;
use MyCms\Http\Json;
use MyCms\Http\Pagination;
use MyCms\Http\Presenter\ContentPresenter;
use MyCms\Http\Presenter\MediaPresenter;
use MyCms\Infrastructure\Persistence\TagRepository;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * API pubbliche dei contenuti (§7): articoli, categorie, tag, ricerca e album. Tutto è filtrato per
 * stato di pubblicazione e accesso dell'utente corrente. Le visite sono in VisitController (P22).
 */
final readonly class PublicContentController
{
    use RequestHelpers;

    public function __construct(
        private PublicArticles $articles,
        private TagRepository $tags,
        private ContentIndex $index,
        private ContentPresenter $presenter,
        private PublicAlbums $albums,
        private MediaPresenter $mediaPresenter,
    ) {}

    /** GET /api/articles?category=&tag=&featured=&page= */
    public function articles(Request $request, Response $response): Response
    {
        $authenticated = self::currentUser($request) !== null;
        $pagination = Pagination::fromRequest($request, 10);
        $query = $request->getQueryParams();

        $categoryIds = null;
        $category = filter_var($query['category'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($category !== false) {
            $this->assertCategoryVisible($category, $authenticated);
            $categoryIds = $this->index->visibleSubtree($category, $authenticated);
        }
        $tagId = null;
        if (\is_string($query['tag'] ?? null) && $query['tag'] !== '') {
            $tagId = $this->tags->findBySlug($query['tag'])->id ?? throw ApiException::notFound('Tag non trovato.');
        }
        [$articles, $total] = $this->articles->list($categoryIds, $authenticated, $pagination->page, $pagination->perPage, $tagId, self::queryBool($request, 'featured'));

        return Json::paginated($response, array_map(fn(Article $a): array => $this->presenter->articleSummary($a), $articles), $pagination, $total);
    }

    /**
     * GET /api/articles/{id}
     *
     * @param array<string, mixed> $args
     */
    public function article(Request $request, Response $response, array $args): Response
    {
        return Json::respond($response, $this->presenter->article($this->visibleArticle($request, self::intArg($args, 'id'))));
    }

    /**
     * GET /api/categories/{id}: dati della categoria e sottocategorie visibili.
     *
     * @param array<string, mixed> $args
     */
    public function category(Request $request, Response $response, array $args): Response
    {
        $authenticated = self::currentUser($request) !== null;
        $id = self::intArg($args, 'id');
        $this->assertCategoryVisible($id, $authenticated);
        $category = $this->index->category($id) ?? throw ApiException::notFound();
        $children = [];
        foreach ($this->index->categories() as $child) {
            if ($child->parentId === $id && $this->index->categoryDenial($child->id, $authenticated) === null) {
                $children[] = $this->presenter->categoryRef($child);
            }
        }

        return Json::respond($response, $this->presenter->category($category) + ['children' => $children]);
    }

    /**
     * GET /api/tags/{slug}
     *
     * @param array<string, mixed> $args
     */
    public function tag(Request $request, Response $response, array $args): Response
    {
        $slug = \is_string($args['slug'] ?? null) ? $args['slug'] : '';
        $tag = $this->tags->findBySlug($slug) ?? throw ApiException::notFound('Tag non trovato.');

        return Json::respond($response, $this->presenter->tagRef($tag));
    }

    /** GET /api/search?q=&page= (P10). */
    public function search(Request $request, Response $response): Response
    {
        $pagination = Pagination::fromRequest($request, 10);
        [$results, $total] = $this->articles->search(self::queryString($request, 'q'), self::currentUser($request) !== null, $pagination->page, $pagination->perPage);

        return Json::paginated(
            $response,
            array_map(fn(array $r): array => $this->presenter->articleSummary($r['article']) + ['excerpt' => $r['excerpt']], $results),
            $pagination,
            $total,
        );
    }

    /** GET /api/albums: indice degli album con le copertine (P8). */
    public function albums(Request $request, Response $response): Response
    {
        [$albums, $covers] = $this->albums->index(self::currentUser($request) !== null);

        return Json::respond($response, ['data' => array_map(fn(Album $a): array => $this->mediaPresenter->albumSummary($a, $covers), $albums)]);
    }

    /**
     * GET /api/albums/{slug}: album con le foto (P9).
     *
     * @param array<string, mixed> $args
     */
    public function album(Request $request, Response $response, array $args): Response
    {
        $slug = \is_string($args['slug'] ?? null) ? $args['slug'] : '';
        [$album, $photos, $denial] = $this->albums->find(null, $slug, self::currentUser($request) !== null);
        if ($album === null) {
            throw $denial === 'login-required' ? ApiException::loginRequired() : ApiException::notFound('Album non trovato.');
        }

        return Json::respond($response, $this->mediaPresenter->album($album, $photos));
    }

    private function visibleArticle(Request $request, int $id): Article
    {
        [$article, $denial] = $this->articles->find($id, self::currentUser($request) !== null);
        if ($article === null) {
            throw $denial === 'login-required'
                ? ApiException::loginRequired()
                : ApiException::notFound('Articolo non trovato.');
        }

        return $article;
    }

    private function assertCategoryVisible(int $id, bool $authenticated): void
    {
        $denial = $this->index->categoryDenial($id, $authenticated);
        if ($denial === 'login-required') {
            throw ApiException::loginRequired();
        }
        if ($denial !== null) {
            throw ApiException::notFound('Categoria non trovata.');
        }
    }
}
