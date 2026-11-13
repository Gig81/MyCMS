<?php

declare(strict_types=1);

namespace MyCms\Http\Controller\Admin;

use MyCms\Application\Exception\ApiException;
use MyCms\Application\User\UserService;
use MyCms\Domain\User\Role;
use MyCms\Http\Controller\RequestHelpers;
use MyCms\Http\Input;
use MyCms\Http\Json;
use MyCms\Http\Pagination;
use MyCms\Http\Presenter\UserPresenter;
use MyCms\Http\UserInput;
use MyCms\Infrastructure\Persistence\UserRepository;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * /api/admin/users (A12).
 */
final readonly class UserController
{
    use RequestHelpers;

    public function __construct(
        private UserRepository $users,
        private UserService $service,
    ) {}

    /** GET: filtri q (testo) e role, ordinamento sort=campo o -campo, paginazione. */
    public function index(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        $pagination = Pagination::fromRequest($request);
        $text = \is_string($query['q'] ?? null) ? trim($query['q']) : '';
        $role = \is_string($query['role'] ?? null) ? Role::tryFrom($query['role']) : null;
        $sort = \is_string($query['sort'] ?? null) ? $query['sort'] : 'username';
        $descending = str_starts_with($sort, '-');
        $sort = ltrim($sort, '-');
        if (!isset(UserRepository::SORTS[$sort])) {
            $sort = 'username';
        }

        [$users, $total] = $this->users->search($text, $role, $sort, $descending, $pagination->page, $pagination->perPage);

        return Json::paginated($response, array_map(UserPresenter::present(...), $users), $pagination, $total);
    }

    /**
     * @param array<string, mixed> $args
     */
    public function show(Request $request, Response $response, array $args): Response
    {
        $user = $this->users->find(self::intArg($args, 'id')) ?? throw ApiException::notFound('Utente non trovato.');

        return Json::respond($response, UserPresenter::present($user));
    }

    /** POST: un utente creato da un admin deve cambiare la password al primo accesso, salvo diversa indicazione. */
    public function create(Request $request, Response $response): Response
    {
        $data = UserInput::read(Input::fromRequest($request), passwordRequired: true, defaultMustChange: true);
        $user = $this->service->create($data, self::requireUser($request)->id);

        return Json::respond($response, UserPresenter::present($user), 201);
    }

    /**
     * PUT: sostituisce tutti i campi; la password è facoltativa (assente = invariata).
     *
     * @param array<string, mixed> $args
     */
    public function update(Request $request, Response $response, array $args): Response
    {
        $data = UserInput::read(Input::fromRequest($request), passwordRequired: false);
        $user = $this->service->update(self::intArg($args, 'id'), $data, self::requireUser($request));

        return Json::respond($response, UserPresenter::present($user));
    }

    /**
     * @param array<string, mixed> $args
     */
    public function delete(Request $request, Response $response, array $args): Response
    {
        $this->service->delete(self::intArg($args, 'id'), self::requireUser($request));

        return Json::noContent($response);
    }
}
