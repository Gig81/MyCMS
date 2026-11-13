<?php

declare(strict_types=1);

namespace MyCms\Http\Controller\Admin;

use MyCms\Application\Contact\ContactService;
use MyCms\Application\Exception\ApiException;
use MyCms\Application\Exception\ValidationException;
use MyCms\Http\Controller\RequestHelpers;
use MyCms\Http\Input;
use MyCms\Http\Json;
use MyCms\Http\Pagination;
use MyCms\Infrastructure\Persistence\AuditLog;
use MyCms\Infrastructure\Persistence\ContactMessageRepository;
use MyCms\Infrastructure\Persistence\Dates;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * /api/admin/contact-messages (A16): elenco con filtri, dettaglio, cambio di stato, eliminazione,
 * reinvio dell'email.
 */
final readonly class ContactMessageController
{
    use RequestHelpers;

    public function __construct(
        private ContactMessageRepository $messages,
        private ContactService $service,
        private AuditLog $audit,
    ) {}

    /** GET: filtri status (senza filtro lo spam è escluso) e q; meta.new = messaggi nuovi (badge). */
    public function index(Request $request, Response $response): Response
    {
        $pagination = Pagination::fromRequest($request);
        $status = self::queryString($request, 'status', 20);
        if ($status !== '' && !\in_array($status, ContactMessageRepository::STATUSES, true)) {
            throw ValidationException::field('status', 'Stato non ammesso.');
        }
        [$rows, $total] = $this->messages->search($status === '' ? null : $status, self::queryString($request, 'q'), $pagination->page, $pagination->perPage);

        return Json::respond($response, [
            'data' => array_map(self::present(...), $rows),
            'meta' => ['page' => $pagination->page, 'per_page' => $pagination->perPage, 'total' => $total, 'new' => $this->messages->countNew()],
        ]);
    }

    /**
     * @param array<string, mixed> $args
     */
    public function show(Request $request, Response $response, array $args): Response
    {
        return Json::respond($response, self::present($this->get(self::intArg($args, 'id'))));
    }

    /**
     * PUT { status }: letto, archiviato, spam o di nuovo nuovo.
     *
     * @param array<string, mixed> $args
     */
    public function update(Request $request, Response $response, array $args): Response
    {
        $message = $this->get(self::intArg($args, 'id'));
        $input = Input::fromRequest($request);
        $status = $input->string('status', max: 20);
        if ($status !== '' && !\in_array($status, ContactMessageRepository::STATUSES, true)) {
            $input->error('status', 'Stato non ammesso (new, read, archived, spam).');
        }
        $input->validate();
        $this->messages->setStatus($message['id'], $status);
        $this->audit->record(self::requireUser($request)->id, 'update', 'contact_message', $message['id']);

        return Json::respond($response, self::present($this->get($message['id'])));
    }

    /**
     * @param array<string, mixed> $args
     */
    public function delete(Request $request, Response $response, array $args): Response
    {
        $message = $this->get(self::intArg($args, 'id'));
        $this->messages->delete($message['id']);
        $this->audit->record(self::requireUser($request)->id, 'delete', 'contact_message', $message['id']);

        return Json::noContent($response);
    }

    /**
     * POST /{id}/resend: reinvia l'email (A16).
     *
     * @param array<string, mixed> $args
     */
    public function resend(Request $request, Response $response, array $args): Response
    {
        $message = $this->get(self::intArg($args, 'id'));
        $this->service->resend($message['id']);
        $this->audit->record(self::requireUser($request)->id, 'resend', 'contact_message', $message['id']);

        return Json::respond($response, self::present($this->get($message['id'])));
    }

    /**
     * @return array{id: int, name: string, email: string, subject: string, message: string, ip: string, user_agent: string, status: string, mail_sent: bool, created_at: \DateTimeImmutable}
     */
    private function get(int $id): array
    {
        return $this->messages->find($id) ?? throw ApiException::notFound('Messaggio non trovato.');
    }

    /**
     * @param array{id: int, name: string, email: string, subject: string, message: string, ip: string, user_agent: string, status: string, mail_sent: bool, created_at: \DateTimeImmutable} $m
     * @return array<string, mixed>
     */
    private static function present(array $m): array
    {
        return ['created_at' => Dates::toApi($m['created_at'])] + $m;
    }
}
