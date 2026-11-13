<?php

declare(strict_types=1);

namespace MyCms\Http\Controller\Admin;

use MyCms\Application\Settings\Settings;
use MyCms\Application\Settings\SettingsService;
use MyCms\Http\Controller\RequestHelpers;
use MyCms\Http\Json;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * /api/admin/settings (A14, A17): tutte le chiavi di §5; PUT parziale.
 */
final readonly class SettingsController
{
    use RequestHelpers;

    public function __construct(
        private Settings $settings,
        private SettingsService $service,
    ) {}

    public function show(Request $request, Response $response): Response
    {
        return Json::respond($response, $this->settings->all());
    }

    public function update(Request $request, Response $response): Response
    {
        $body = $request->getParsedBody();
        $input = [];
        foreach (\is_array($body) ? $body : [] as $key => $value) {
            $input[(string) $key] = $value;
        }

        return Json::respond($response, $this->service->update($input, self::requireUser($request)->id));
    }
}
