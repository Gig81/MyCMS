<?php

declare(strict_types=1);

namespace MyCms\Http\Controller\Admin;

use MyCms\Application\Content\TagService;
use MyCms\Domain\Content\Slug;
use MyCms\Domain\Content\Tag;
use MyCms\Http\Controller\RequestHelpers;
use MyCms\Http\Input;
use MyCms\Http\Json;
use MyCms\Http\Pagination;
use MyCms\Http\Presenter\ContentPresenter;
use MyCms\Infrastructure\Persistence\TagRepository;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * /api/admin/tags (A7).
 */
final readonly class TagController
{
    use RequestHelpers;

    public function __construct(
        private TagRepository $tags,
        private TagService $service,
        private ContentPresenter $presenter,
    ) {}

    /** GET: filtro q (anche per l'autocomplete dell'editor), paginato, con il numero di articoli. */
    public function index(Request $request, Response $response): Response
    {
        $pagination = Pagination::fromRequest($request, 50);
        [$tags, $total] = $this->tags->search(self::queryString($request, 'q'), $pagination->page, $pagination->perPage);

        return Json::paginated($response, array_map(fn(Tag $t): array => $this->presenter->adminTag($t), $tags), $pagination, $total);
    }

    /**
     * @param array<string, mixed> $args
     */
    public function show(Request $request, Response $response, array $args): Response
    {
        $tag = $this->service->get(self::intArg($args, 'id'));

        return Json::respond($response, $this->presenter->adminTag(new Tag($tag->id, $tag->title, $tag->slug, $this->tags->countArticles($tag->id))));
    }

    public function create(Request $request, Response $response): Response
    {
        [$title, $slug] = $this->read($request);
        $tag = $this->service->create($title, $slug, self::requireUser($request)->id);

        return Json::respond($response, $this->presenter->adminTag(new Tag($tag->id, $tag->title, $tag->slug, 0)), 201);
    }

    /**
     * @param array<string, mixed> $args
     */
    public function update(Request $request, Response $response, array $args): Response
    {
        [$title, $slug] = $this->read($request);
        $tag = $this->service->update(self::intArg($args, 'id'), $title, $slug, self::requireUser($request)->id);

        return Json::respond($response, $this->presenter->adminTag(new Tag($tag->id, $tag->title, $tag->slug, $this->tags->countArticles($tag->id))));
    }

    /**
     * @param array<string, mixed> $args
     */
    public function delete(Request $request, Response $response, array $args): Response
    {
        $this->service->delete(self::intArg($args, 'id'), self::requireUser($request)->id);

        return Json::noContent($response);
    }

    /**
     * POST /{id}/merge { target_id }: unisce il tag {id} in target_id.
     *
     * @param array<string, mixed> $args
     */
    public function merge(Request $request, Response $response, array $args): Response
    {
        $input = Input::fromRequest($request);
        $targetId = (int) $input->id('target_id', required: true);
        $input->validate();
        $tag = $this->service->merge(self::intArg($args, 'id'), $targetId, self::requireUser($request)->id);

        return Json::respond($response, $this->presenter->adminTag(new Tag($tag->id, $tag->title, $tag->slug, $this->tags->countArticles($tag->id))));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function read(Request $request): array
    {
        $input = Input::fromRequest($request);
        $title = $input->string('title', max: TagService::TITLE_MAX);
        $slug = $input->string('slug', required: false, max: TagService::SLUG_MAX);
        if ($slug !== '' && !Slug::isValid($slug, TagService::SLUG_MAX)) {
            $input->error('slug', 'Solo lettere minuscole, cifre e trattini.');
        }
        $input->validate();

        return [$title, $slug];
    }
}
