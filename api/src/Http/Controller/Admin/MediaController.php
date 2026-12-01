<?php

declare(strict_types=1);

namespace MyCms\Http\Controller\Admin;

use MyCms\Application\Exception\ValidationException;
use MyCms\Application\Media\MediaService;
use MyCms\Domain\Media\Media;
use MyCms\Domain\Media\MediaKind;
use MyCms\Http\Controller\RequestHelpers;
use MyCms\Http\Input;
use MyCms\Http\Json;
use MyCms\Http\Pagination;
use MyCms\Http\Presenter\MediaPresenter;
use MyCms\Infrastructure\Persistence\MediaRepository;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;

/**
 * /api/admin/media (A9): media library.
 */
final readonly class MediaController
{
    use RequestHelpers;

    private const UPLOAD_ERRORS = [
        UPLOAD_ERR_INI_SIZE => 'File troppo grande per la configurazione del server.',
        UPLOAD_ERR_FORM_SIZE => 'File troppo grande.',
        UPLOAD_ERR_PARTIAL => 'Caricamento interrotto: riprova.',
        UPLOAD_ERR_NO_FILE => 'Nessun file ricevuto.',
        UPLOAD_ERR_NO_TMP_DIR => 'Cartella temporanea del server mancante.',
        UPLOAD_ERR_CANT_WRITE => 'Il server non riesce a salvare il file.',
        UPLOAD_ERR_EXTENSION => 'Caricamento bloccato dal server.',
    ];

    public function __construct(
        private MediaRepository $media,
        private MediaService $service,
    ) {}

    /** GET: dal più recente; filtri q (nome o alt), unused=1 (solo media non usati) e kind (image, audio, video). */
    public function index(Request $request, Response $response): Response
    {
        $pagination = Pagination::fromRequest($request, 40);
        $kind = MediaKind::tryFrom(self::queryString($request, 'kind'));
        [$items, $total] = $this->media->search(self::queryString($request, 'q'), self::queryBool($request, 'unused') === true, $pagination->page, $pagination->perPage, $kind);

        return Json::paginated($response, array_map(MediaPresenter::media(...), $items), $pagination, $total);
    }

    /**
     * GET: dettaglio con gli utilizzi.
     *
     * @param array<string, mixed> $args
     */
    public function show(Request $request, Response $response, array $args): Response
    {
        $media = $this->service->get(self::intArg($args, 'id'));

        return Json::respond($response, $this->withUsages($media));
    }

    /**
     * POST multipart/form-data: `file` (una sola immagine, M2), `alt` e `album_id` facoltativi.
     */
    public function create(Request $request, Response $response): Response
    {
        $files = $request->getUploadedFiles();
        $file = $files['file'] ?? null;
        if (!$file instanceof UploadedFileInterface) {
            throw ValidationException::field('file', 'Nessun file ricevuto (campo "file").');
        }
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw ValidationException::field('file', self::UPLOAD_ERRORS[$file->getError()] ?? 'Caricamento non riuscito.');
        }
        $path = $file->getStream()->getMetadata('uri');
        if (!\is_string($path)) {
            throw ValidationException::field('file', 'File caricato non leggibile.');
        }

        $input = Input::fromRequest($request);
        $alt = $input->string('alt', required: false, max: MediaService::ALT_MAX);
        $albumId = $input->id('album_id');
        $input->validate();

        $media = $this->service->upload($path, (string) $file->getClientFilename(), (int) $file->getSize(), $alt, $albumId, self::requireUser($request)->id);

        return Json::respond($response, $this->withUsages($media), 201);
    }

    /**
     * PUT { alt }: l'unico campo modificabile (il file non si sostituisce).
     *
     * @param array<string, mixed> $args
     */
    public function update(Request $request, Response $response, array $args): Response
    {
        $input = Input::fromRequest($request);
        $alt = $input->string('alt', required: false, max: MediaService::ALT_MAX);
        $input->validate();

        return Json::respond($response, $this->withUsages($this->service->updateAlt(self::intArg($args, 'id'), $alt, self::requireUser($request)->id)));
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
     * @return array<string, mixed>
     */
    private function withUsages(Media $media): array
    {
        $usages = $this->media->usages($media->id);

        return ['usage_count' => \count($usages)] + MediaPresenter::media($media) + ['usages' => $usages];
    }
}
