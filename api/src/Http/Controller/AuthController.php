<?php

declare(strict_types=1);

namespace MyCms\Http\Controller;

use MyCms\Application\Auth\AuthService;
use MyCms\Application\Auth\PasswordResetService;
use MyCms\Http\Input;
use MyCms\Http\Json;
use MyCms\Http\Presenter\UserPresenter;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * /api/auth/*: token CSRF, login, logout, utente corrente, cambio e reset della password.
 */
final readonly class AuthController
{
    use RequestHelpers;

    public function __construct(
        private AuthService $auth,
        private PasswordResetService $passwordReset,
    ) {}

    /** GET /api/auth/csrf: token da inviare nell'header X-CSRF-Token (anche per il login). */
    public function csrf(Request $request, Response $response): Response
    {
        return Json::respond($response, ['csrf_token' => self::session($request)->csrfToken()]);
    }

    public function login(Request $request, Response $response): Response
    {
        $input = Input::fromRequest($request);
        $login = $input->string('username', max: 190);
        $password = $input->password('password');
        $input->validate();

        $result = $this->auth->login($login, $password, self::clientIp($request), self::session($request));

        return Json::respond($response, [
            'user' => UserPresenter::presentCurrent($result['user']),
            'csrf_token' => $result['csrf_token'],
        ]);
    }

    public function logout(Request $request, Response $response): Response
    {
        $this->auth->logout(self::session($request));

        return Json::noContent($response);
    }

    public function me(Request $request, Response $response): Response
    {
        return Json::respond($response, ['user' => UserPresenter::presentCurrent(self::requireUser($request))]);
    }

    /** PUT /api/auth/password: cambio della propria password. */
    public function changePassword(Request $request, Response $response): Response
    {
        $user = self::requireUser($request);
        $input = Input::fromRequest($request);
        $current = $input->password('current_password');
        $new = $input->password('new_password');
        $input->validate();

        $csrf = $this->auth->changePassword($user, $current, $new, self::session($request));

        return Json::respond($response, ['csrf_token' => $csrf]);
    }

    /** POST /api/auth/password/forgot: risponde sempre 202, che l'email esista o no. */
    public function forgotPassword(Request $request, Response $response): Response
    {
        $input = Input::fromRequest($request);
        $email = $input->email('email');
        $input->validate();

        $this->passwordReset->request($email, self::clientIp($request));

        return Json::respond($response, ['message' => 'Se l\'indirizzo è registrato, riceverai un\'email con le istruzioni.'], 202);
    }

    public function resetPassword(Request $request, Response $response): Response
    {
        $input = Input::fromRequest($request);
        $token = $input->string('token', max: 64);
        $password = $input->password('password');
        $input->validate();

        $this->passwordReset->reset($token, $password);

        return Json::noContent($response);
    }
}
