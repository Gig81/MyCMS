<?php

declare(strict_types=1);

namespace MyCms\Http\Controller;

use MyCms\Application\Exception\ValidationException;
use MyCms\Application\Visit\VisitService;
use MyCms\Domain\User\Role;
use MyCms\Http\Input;
use MyCms\Http\Json;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Contatore visite pubblico (P22).
 *
 * POST /api/visits non richiede il token CSRF (§9.1): non agisce per conto di un utente e così i
 * visitatori anonimi non ricevono sessioni né cookie. Conta solo richieste dallo stesso sito
 * (Sec-Fetch-Site / Origin), non da bot, prefetch o amministratori; le altre ricevono i contatori senza
 * incrementarli.
 */
final readonly class VisitController
{
    use RequestHelpers;

    /** User agent di crawler, strumenti e anteprime dei link (oltre a quelli vuoti). */
    private const BOT_PATTERN = '/bot|crawl|spider|slurp|archiver|fetch|preview|scanner|monitor|lighthouse|headless|phantom|curl|wget|python|java\/|go-http|okhttp|facebookexternalhit|whatsapp|telegram|discord|embedly|pingdom|uptime/i';

    public function __construct(private VisitService $visits) {}

    /** POST { token }: registra la visita della pagina e restituisce i contatori. */
    public function record(Request $request, Response $response): Response
    {
        $input = Input::fromRequest($request);
        $token = $input->string('token', max: 120);
        $input->validate();
        $subject = $this->visits->subjectFromToken($token) ?? throw ValidationException::field('token', 'Token della pagina non valido.');

        $result = $this->visits->record($subject, self::clientIp($request), $request->getHeaderLine('User-Agent'), $this->shouldCount($request));

        return Json::respond($response, $result);
    }

    /** GET: totale del sito e paesi principali (pagine senza contatore proprio). */
    public function summary(Request $request, Response $response): Response
    {
        return Json::respond($response, $this->visits->summary());
    }

    private function shouldCount(Request $request): bool
    {
        $userAgent = $request->getHeaderLine('User-Agent');
        if ($userAgent === '' || preg_match(self::BOT_PATTERN, $userAgent) === 1) {
            return false;
        }
        $purpose = strtolower($request->getHeaderLine('Sec-Purpose') . ' ' . $request->getHeaderLine('Purpose'));
        if (str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender')) {
            return false;
        }
        $fetchSite = strtolower($request->getHeaderLine('Sec-Fetch-Site'));
        if ($fetchSite !== '' && $fetchSite !== 'same-origin') {
            return false;
        }
        $origin = $request->getHeaderLine('Origin');
        if ($origin !== '' && strtolower((string) parse_url($origin, PHP_URL_HOST)) !== strtolower($request->getUri()->getHost())) {
            return false;
        }

        return self::currentUser($request)?->role !== Role::Admin;
    }
}
