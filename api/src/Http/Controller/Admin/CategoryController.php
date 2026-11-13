<?php

declare(strict_types=1);

namespace MyCms\Http\Controller\Admin;

use MyCms\Application\Content\CategoryService;
use MyCms\Domain\Content\Category;
use MyCms\Http\ContentInput;
use MyCms\Http\Controller\RequestHelpers;
use MyCms\Http\Input;
use MyCms\Http\Json;
use MyCms\Http\Presenter\ContentPresenter;
use MyCms\Infrastructure\Persistence\CategoryRepository;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * /api/admin/categories (A6). L'elenco non è paginato: l'albero serve intero all'editor.
 */
final readonly class CategoryController
{
    use RequestHelpers;

    public function __construct(
        private CategoryRepository $categories,
        private CategoryService $service,
        private ContentPresenter $presenter,
    ) {}

    /** GET: tutte le categorie in ordine di albero. */
    public function index(Request $request, Response $response): Response
    {
        return Json::respond($response, ['data' => array_map(
            fn(Category $c): array => $this->presenter->adminCategory($c),
            $this->categories->all(),
        )]);
    }

    /**
     * @param array<string, mixed> $args
     */
    public function show(Request $request, Response $response, array $args): Response
    {
        return Json::respond($response, $this->presenter->adminCategory($this->service->get(self::intArg($args, 'id'))));
    }

    public function create(Request $request, Response $response): Response
    {
        $category = $this->service->create(ContentInput::category(Input::fromRequest($request)), self::requireUser($request)->id);

        return Json::respond($response, $this->presenter->adminCategory($category), 201);
    }

    /**
     * @param array<string, mixed> $args
     */
    public function update(Request $request, Response $response, array $args): Response
    {
        $category = $this->service->update(self::intArg($args, 'id'), ContentInput::category(Input::fromRequest($request)), self::requireUser($request)->id);

        return Json::respond($response, $this->presenter->adminCategory($category));
    }

    /**
     * @param array<string, mixed> $args
     */
    public function delete(Request $request, Response $response, array $args): Response
    {
        $this->service->delete(self::intArg($args, 'id'), self::requireUser($request)->id);

        return Json::noContent($response);
    }

    /** PUT /tree: { items: [{ id, parent_id, ordering }] } con tutte le categorie. */
    public function tree(Request $request, Response $response): Response
    {
        $this->service->saveTree(ContentInput::tree(Input::fromRequest($request)), self::requireUser($request)->id);

        return $this->index($request, $response);
    }
}
