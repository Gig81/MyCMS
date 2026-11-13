<?php

declare(strict_types=1);

namespace MyCms\Http\Controller\Admin;

use MyCms\Application\Content\MenuItemService;
use MyCms\Domain\Content\MenuItem;
use MyCms\Http\ContentInput;
use MyCms\Http\Controller\RequestHelpers;
use MyCms\Http\Input;
use MyCms\Http\Json;
use MyCms\Http\Presenter\ContentPresenter;
use MyCms\Infrastructure\Persistence\MenuItemRepository;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * /api/admin/menu-items (A8). L'elenco non è paginato: l'albero serve intero all'editor.
 */
final readonly class MenuItemController
{
    use RequestHelpers;

    public function __construct(
        private MenuItemRepository $items,
        private MenuItemService $service,
        private ContentPresenter $presenter,
    ) {}

    public function index(Request $request, Response $response): Response
    {
        return Json::respond($response, ['data' => array_map(
            fn(MenuItem $i): array => $this->presenter->adminMenuItem($i),
            $this->items->all(),
        )]);
    }

    /**
     * @param array<string, mixed> $args
     */
    public function show(Request $request, Response $response, array $args): Response
    {
        return Json::respond($response, $this->presenter->adminMenuItem($this->service->get(self::intArg($args, 'id'))));
    }

    public function create(Request $request, Response $response): Response
    {
        $item = $this->service->create(ContentInput::menuItem(Input::fromRequest($request)), self::requireUser($request)->id);

        return Json::respond($response, $this->presenter->adminMenuItem($item), 201);
    }

    /**
     * @param array<string, mixed> $args
     */
    public function update(Request $request, Response $response, array $args): Response
    {
        $item = $this->service->update(self::intArg($args, 'id'), ContentInput::menuItem(Input::fromRequest($request)), self::requireUser($request)->id);

        return Json::respond($response, $this->presenter->adminMenuItem($item));
    }

    /**
     * @param array<string, mixed> $args
     */
    public function delete(Request $request, Response $response, array $args): Response
    {
        $this->service->delete(self::intArg($args, 'id'), self::requireUser($request)->id);

        return Json::noContent($response);
    }

    /** PUT /tree: { items: [{ id, parent_id, ordering }] } con tutte le voci. */
    public function tree(Request $request, Response $response): Response
    {
        $this->service->saveTree(ContentInput::tree(Input::fromRequest($request)), self::requireUser($request)->id);

        return $this->index($request, $response);
    }
}
