<?php

declare(strict_types=1);

namespace MyCms\Http\Controller;

use MyCms\Application\Contact\ContactMessage;
use MyCms\Application\Contact\ContactService;
use MyCms\Http\Input;
use MyCms\Http\Json;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Form dei contatti (P15–P17): GET /api/contact/form-token e POST /api/contact.
 */
final readonly class ContactController
{
    use RequestHelpers;

    public const MAX_MESSAGE = 5000;
    public const SUCCESS = 'Grazie, il messaggio è stato inviato.';

    public function __construct(private ContactService $service) {}

    public function formToken(Request $request, Response $response): Response
    {
        return Json::respond($response, ['form_token' => $this->service->formToken()])->withHeader('Cache-Control', 'no-store');
    }

    /**
     * Errori di compilazione → 422 per campo. Spam e invii oltre il rate limit ricevono la stessa
     * risposta 202 dei messaggi accettati (P16).
     */
    public function submit(Request $request, Response $response): Response
    {
        $input = Input::fromRequest($request);
        $message = new ContactMessage(
            name: $input->string('name', max: 200),
            email: $input->email('email'),
            subject: $input->string('subject', max: 300),
            message: $input->string('message', max: self::MAX_MESSAGE, multiline: true),
            formToken: $input->string('form_token', required: false, max: 200),
            website: $input->string('website', required: false, max: 500, multiline: true),
        );
        if (!$input->bool('privacy')) {
            $input->error('privacy', 'Per inviare il messaggio devi accettare l\'informativa sulla privacy.');
        }
        $input->validate();

        $this->service->submit($message, self::clientIp($request), $request->getHeaderLine('User-Agent'));

        return Json::respond($response, ['message' => self::SUCCESS], 202);
    }
}
