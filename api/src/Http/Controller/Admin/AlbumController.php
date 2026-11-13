<?php

declare(strict_types=1);

namespace MyCms\Http\Controller\Admin;

use MyCms\Application\Media\AlbumData;
use MyCms\Application\Media\AlbumService;
use MyCms\Domain\Content\Access;
use MyCms\Domain\Content\Slug;
use MyCms\Domain\Media\Album;
use MyCms\Http\Controller\RequestHelpers;
use MyCms\Http\Input;
use MyCms\Http\Json;
use MyCms\Http\Presenter\MediaPresenter;
use MyCms\Infrastructure\Persistence\AlbumRepository;
use MyCms\Infrastructure\Persistence\MediaRepository;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * /api/admin/albums (A10). Le foto si caricano con POST /api/admin/media e album_id; ordine,
 * didascalie e copertina con PUT /api/admin/albums/{id}/photos.
 */
final readonly class AlbumController
{
    use RequestHelpers;

    public function __construct(
        private AlbumRepository $albums,
        private MediaRepository $media,
        private AlbumService $service,
        private MediaPresenter $presenter,
    ) {}

    public function index(Request $request, Response $response): Response
    {
        $albums = $this->albums->all();
        $covers = $this->media->findMany(array_values(array_filter(array_map(static fn(Album $a): ?int => $a->coverMediaId, $albums))));

        return Json::respond($response, ['data' => array_map(fn(Album $a): array => $this->presenter->adminAlbum($a, $covers), $albums)]);
    }

    /**
     * Dettaglio con tutte le foto.
     *
     * @param array<string, mixed> $args
     */
    public function show(Request $request, Response $response, array $args): Response
    {
        return Json::respond($response, $this->full($this->service->get(self::intArg($args, 'id'))));
    }

    public function create(Request $request, Response $response): Response
    {
        $album = $this->service->create($this->read($request), self::requireUser($request)->id);

        return Json::respond($response, $this->full($album), 201);
    }

    /**
     * @param array<string, mixed> $args
     */
    public function update(Request $request, Response $response, array $args): Response
    {
        $album = $this->service->update(self::intArg($args, 'id'), $this->read($request), self::requireUser($request)->id);

        return Json::respond($response, $this->full($album));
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
     * PUT /{id}/photos { photos: [{ media_id, caption }], cover_media_id }: ordine, didascalie, copertina.
     *
     * @param array<string, mixed> $args
     */
    public function photos(Request $request, Response $response, array $args): Response
    {
        $input = Input::fromRequest($request);
        $raw = $input->raw('photos');
        $photos = [];
        if (!\is_array($raw) || !array_is_list($raw)) {
            $input->error('photos', 'Deve essere una lista di { media_id, caption }.');
        } else {
            foreach ($raw as $index => $photo) {
                $mediaId = \is_array($photo) ? ($photo['media_id'] ?? null) : null;
                $caption = \is_array($photo) ? ($photo['caption'] ?? '') : null;
                if (!\is_int($mediaId) || $mediaId < 1 || !\is_string($caption) || mb_strlen($caption) > AlbumService::CAPTION_MAX
                    || preg_match('/[\x00-\x1F\x7F]/u', $caption) === 1) {
                    $input->error('photos', 'Foto non valida alla posizione ' . ($index + 1) . '.');
                    break;
                }
                $photos[] = ['media_id' => $mediaId, 'caption' => trim($caption)];
            }
        }
        $cover = $input->id('cover_media_id');
        $input->validate();

        $album = $this->service->savePhotos(self::intArg($args, 'id'), $photos, $cover, self::requireUser($request)->id);

        return Json::respond($response, $this->full($album));
    }

    /**
     * @return array<string, mixed>
     */
    private function full(Album $album): array
    {
        $photos = $this->albums->photos($album->id);
        $covers = $album->coverMediaId === null ? [] : $this->media->findMany([$album->coverMediaId]);

        return $this->presenter->adminAlbum($album, $covers, $photos);
    }

    private function read(Request $request): AlbumData
    {
        $input = Input::fromRequest($request);
        $slug = $input->string('slug', required: false, max: Slug::MAX_LENGTH);
        if ($slug !== '' && !Slug::isValid($slug)) {
            $input->error('slug', 'Solo lettere minuscole, cifre e trattini.');
        }
        $eventDate = $input->string('event_date', required: false, max: 10);
        if ($eventDate !== '' && (preg_match('/^\d{4}-\d{2}-\d{2}$/', $eventDate) !== 1 || !checkdate((int) substr($eventDate, 5, 2), (int) substr($eventDate, 8, 2), (int) substr($eventDate, 0, 4)))) {
            $input->error('event_date', 'Data non valida (formato AAAA-MM-GG).');
        }
        $data = new AlbumData(
            title: $input->string('title', max: 200),
            slug: $slug,
            descriptionHtml: $input->html('description_html'),
            eventDate: $eventDate === '' ? null : $eventDate,
            access: $input->enum('access', Access::class, required: false) ?? Access::Public,
            isPublished: $input->bool('is_published', true),
            ordering: $input->int('ordering', null, 0, 100000),
        );
        $input->validate();

        return $data;
    }
}
