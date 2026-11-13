<?php

declare(strict_types=1);

namespace MyCms\Http\Controller\Admin;

use MyCms\Application\Content\ArticleService;
use MyCms\Domain\Content\Article;
use MyCms\Domain\Content\ArticleStatus;
use MyCms\Http\ContentInput;
use MyCms\Http\Controller\RequestHelpers;
use MyCms\Http\Input;
use MyCms\Http\Json;
use MyCms\Http\Pagination;
use MyCms\Http\Presenter\ContentPresenter;
use MyCms\Infrastructure\Persistence\ArticleRepository;
use MyCms\Infrastructure\Persistence\TagRepository;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * /api/admin/articles (A3, A5).
 */
final readonly class ArticleController
{
    use RequestHelpers;

    public function __construct(
        private ArticleRepository $articles,
        private TagRepository $tags,
        private ArticleService $service,
        private ContentPresenter $presenter,
    ) {}

    /** GET: filtri q, category_id, status (default: tutti tranne il cestino), tag_id, featured; sort=campo o -campo. */
    public function index(Request $request, Response $response): Response
    {
        $input = new Input($request->getQueryParams());
        $pagination = Pagination::fromRequest($request);
        $filters = array_filter([
            'q' => $input->string('q', required: false, max: 200),
            'category_id' => $input->id('category_id'),
            'status' => $input->enum('status', ArticleStatus::class, required: false),
            'tag_id' => $input->id('tag_id'),
            'featured' => self::queryBool($request, 'featured'),
        ], static fn($v): bool => $v !== null && $v !== '');
        $input->validate();
        [$sort, $descending] = self::sort($request, ArticleRepository::SORTS, '-updated_at');

        /** @var array{q?: string, category_id?: int, status?: ArticleStatus, tag_id?: int, featured?: bool} $filters */
        [$articles, $total] = $this->articles->adminSearch($filters, $sort, $descending, $pagination->page, $pagination->perPage);
        $tags = $this->tags->forArticles(array_map(static fn(Article $a): int => $a->id, $articles));

        return Json::paginated(
            $response,
            array_map(fn(Article $a): array => $this->presenter->adminArticle($a->withTags($tags[$a->id] ?? []), withBody: false), $articles),
            $pagination,
            $total,
        );
    }

    /**
     * @param array<string, mixed> $args
     */
    public function show(Request $request, Response $response, array $args): Response
    {
        return Json::respond($response, $this->presenter->adminArticle($this->service->get(self::intArg($args, 'id'))));
    }

    public function create(Request $request, Response $response): Response
    {
        $article = $this->service->create(ContentInput::article(Input::fromRequest($request)), self::requireUser($request)->id);

        return Json::respond($response, $this->presenter->adminArticle($article), 201);
    }

    /**
     * @param array<string, mixed> $args
     */
    public function update(Request $request, Response $response, array $args): Response
    {
        $article = $this->service->update(self::intArg($args, 'id'), ContentInput::article(Input::fromRequest($request)), self::requireUser($request)->id);

        return Json::respond($response, $this->presenter->adminArticle($article));
    }

    /**
     * DELETE: sposta nel cestino; con ?permanent=1 elimina definitivamente un articolo già nel cestino.
     *
     * @param array<string, mixed> $args
     */
    public function delete(Request $request, Response $response, array $args): Response
    {
        $id = self::intArg($args, 'id');
        if (self::queryBool($request, 'permanent') === true) {
            $this->service->delete($id, self::requireUser($request)->id);

            return Json::noContent($response);
        }

        return Json::respond($response, $this->presenter->adminArticle($this->service->trash($id, self::requireUser($request)->id)));
    }

    /**
     * @param array<string, mixed> $args
     */
    public function restore(Request $request, Response $response, array $args): Response
    {
        return Json::respond($response, $this->presenter->adminArticle($this->service->restore(self::intArg($args, 'id'), self::requireUser($request)->id)));
    }

    /**
     * @param array<string, mixed> $args
     */
    public function duplicate(Request $request, Response $response, array $args): Response
    {
        return Json::respond($response, $this->presenter->adminArticle($this->service->duplicate(self::intArg($args, 'id'), self::requireUser($request)->id)), 201);
    }
}
