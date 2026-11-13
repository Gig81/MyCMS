<?php

declare(strict_types=1);

namespace MyCms\Http\Controller\Admin;

use MyCms\Application\Content\BlockService;
use MyCms\Domain\Content\Block;
use MyCms\Http\ContentInput;
use MyCms\Http\Controller\RequestHelpers;
use MyCms\Http\Input;
use MyCms\Http\Json;
use MyCms\Http\Presenter\ContentPresenter;
use MyCms\Infrastructure\Persistence\BlockRepository;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * /api/admin/blocks (A11).
 */
final readonly class BlockController
{
    use RequestHelpers;

    public function __construct(
        private BlockRepository $blocks,
        private BlockService $service,
        private ContentPresenter $presenter,
    ) {}

    public function index(Request $request, Response $response): Response
    {
        return Json::respond($response, ['data' => array_map(fn(Block $b): array => $this->presenter->adminBlock($b), $this->blocks->all())]);
    }

    /**
     * @param array<string, mixed> $args
     */
    public function show(Request $request, Response $response, array $args): Response
    {
        return Json::respond($response, $this->presenter->adminBlock($this->service->get(self::intArg($args, 'id'))));
    }

    public function create(Request $request, Response $response): Response
    {
        $block = $this->service->create(ContentInput::block(Input::fromRequest($request)), self::requireUser($request)->id);

        return Json::respond($response, $this->presenter->adminBlock($block), 201);
    }

    /**
     * @param array<string, mixed> $args
     */
    public function update(Request $request, Response $response, array $args): Response
    {
        $block = $this->service->update(self::intArg($args, 'id'), ContentInput::block(Input::fromRequest($request)), self::requireUser($request)->id);

        return Json::respond($response, $this->presenter->adminBlock($block));
    }

    /**
     * @param array<string, mixed> $args
     */
    public function delete(Request $request, Response $response, array $args): Response
    {
        $this->service->delete(self::intArg($args, 'id'), self::requireUser($request)->id);

        return Json::noContent($response);
    }
}
