<?php

declare(strict_types=1);

namespace MyCms\Http\Controller;

use MyCms\Application\Exception\ApiException;
use MyCms\Application\Setup\SetupService;
use MyCms\Domain\User\Role;
use MyCms\Http\Input;
use MyCms\Http\Json;
use MyCms\Http\Presenter\UserPresenter;
use MyCms\Http\UserInput;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * /api/setup (S2): GET risponde 200 solo se il setup è disponibile, altrimenti 404.
 */
final readonly class SetupController
{
    use RequestHelpers;

    public function __construct(private SetupService $setup) {}

    public function status(Request $request, Response $response): Response
    {
        if (!$this->setup->isAvailable()) {
            throw ApiException::notFound();
        }

        return Json::respond($response, ['available' => true]);
    }

    public function create(Request $request, Response $response): Response
    {
        if (!$this->setup->isAvailable()) {
            throw ApiException::notFound();
        }
        $input = Input::fromRequest($request);
        $token = $input->password('setup_token');
        $data = UserInput::read($input, passwordRequired: true, defaultRole: Role::Admin);

        $user = $this->setup->createFirstAdmin($token, $data, self::clientIp($request));

        return Json::respond($response, ['user' => UserPresenter::present($user)], 201);
    }
}
