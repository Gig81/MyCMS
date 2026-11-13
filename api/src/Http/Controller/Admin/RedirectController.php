<?php

declare(strict_types=1);

namespace MyCms\Http\Controller\Admin;

use MyCms\Application\Content\RedirectService;
use MyCms\Domain\Content\Redirect;
use MyCms\Http\Controller\RequestHelpers;
use MyCms\Http\Input;
use MyCms\Http\Json;
use MyCms\Http\Pagination;
use MyCms\Http\Presenter\ContentPresenter;
use MyCms\Infrastructure\Persistence\NotFoundLogRepository;
use MyCms\Infrastructure\Persistence\RedirectRepository;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * /api/admin/redirects e /api/admin/not-found (A13).
 */
final readonly class RedirectController
{
    use RequestHelpers;

    public const MAX_CSV_BYTES = 1_000_000;

    public function __construct(
        private RedirectRepository $redirects,
        private NotFoundLogRepository $notFound,
        private RedirectService $service,
        private ContentPresenter $presenter,
    ) {}

    public function index(Request $request, Response $response): Response
    {
        $pagination = Pagination::fromRequest($request, 50);
        [$redirects, $total] = $this->redirects->search(self::queryString($request, 'q'), $pagination->page, $pagination->perPage);

        return Json::paginated($response, array_map(fn(Redirect $r): array => $this->presenter->redirect($r), $redirects), $pagination, $total);
    }

    /**
     * @param array<string, mixed> $args
     */
    public function show(Request $request, Response $response, array $args): Response
    {
        return Json::respond($response, $this->presenter->redirect($this->service->get(self::intArg($args, 'id'))));
    }

    public function create(Request $request, Response $response): Response
    {
        [$source, $target, $status] = $this->read($request);

        return Json::respond($response, $this->presenter->redirect($this->service->create($source, $target, $status, self::requireUser($request)->id)), 201);
    }

    /**
     * @param array<string, mixed> $args
     */
    public function update(Request $request, Response $response, array $args): Response
    {
        [$source, $target, $status] = $this->read($request);
        $redirect = $this->service->update(self::intArg($args, 'id'), $source, $target, $status, self::requireUser($request)->id);

        return Json::respond($response, $this->presenter->redirect($redirect));
    }

    /**
     * @param array<string, mixed> $args
     */
    public function delete(Request $request, Response $response, array $args): Response
    {
        $this->service->delete(self::intArg($args, 'id'), self::requireUser($request)->id);

        return Json::noContent($response);
    }

    /** POST /import: corpo text/csv, oppure JSON { csv }. */
    public function import(Request $request, Response $response): Response
    {
        if (str_starts_with(strtolower($request->getHeaderLine('Content-Type')), 'text/csv')) {
            $csv = (string) $request->getBody();
        } else {
            $input = Input::fromRequest($request);
            $csv = $input->string('csv', max: self::MAX_CSV_BYTES, multiline: true);
            $input->validate();
        }
        if (\strlen($csv) > self::MAX_CSV_BYTES || preg_match('//u', $csv) !== 1) {
            $input = new Input([]);
            $input->error('csv', 'File CSV non valido (UTF-8, al massimo 1 MB).');
            $input->validate();
        }

        return Json::respond($response, $this->service->import($csv, self::requireUser($request)->id));
    }

    /** GET /api/admin/not-found: registro dei 404, per numero di accessi o data (sort=-hits, -last_seen_at, path). */
    public function notFound(Request $request, Response $response): Response
    {
        $pagination = Pagination::fromRequest($request, 50);
        [$sort, $descending] = self::sort($request, NotFoundLogRepository::SORTS, '-last_seen_at');
        [$rows, $total] = $this->notFound->search(self::queryString($request, 'q'), $sort, $descending, $pagination->page, $pagination->perPage);

        return Json::paginated($response, array_map(static fn(array $r): array => [
            'id' => $r['id'],
            'path' => $r['path'],
            'referer' => $r['referer'],
            'hits' => $r['hits'],
            'first_seen_at' => \MyCms\Infrastructure\Persistence\Dates::toApi($r['first_seen_at']),
            'last_seen_at' => \MyCms\Infrastructure\Persistence\Dates::toApi($r['last_seen_at']),
        ], $rows), $pagination, $total);
    }

    /**
     * @return array{0: string, 1: string, 2: int}
     */
    private function read(Request $request): array
    {
        $input = Input::fromRequest($request);
        $source = $input->string('source_path', max: 512);
        $target = $input->string('target_path', required: false, max: 2048);
        $status = (int) $input->int('status_code', 301);
        $input->validate();

        return [$source, $target, $status];
    }
}
