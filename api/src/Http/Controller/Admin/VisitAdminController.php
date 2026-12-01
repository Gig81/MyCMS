<?php

declare(strict_types=1);

namespace MyCms\Http\Controller\Admin;

use MyCms\Application\Site\ContentIndex;
use MyCms\Application\Visit\CountryLookup;
use MyCms\Application\Visit\VisitService;
use MyCms\Domain\Visit\VisitSubject;
use MyCms\Http\Controller\RequestHelpers;
use MyCms\Http\Input;
use MyCms\Http\Json;
use MyCms\Infrastructure\Persistence\AlbumRepository;
use MyCms\Infrastructure\Persistence\Dates;
use MyCms\Infrastructure\Persistence\TagRepository;
use MyCms\Infrastructure\Persistence\VisitRepository;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * /api/admin/visits (A20): contatori di visita con titolo e URL, paesi, azzeramento.
 */
final readonly class VisitAdminController
{
    use RequestHelpers;

    private const MAX_ARTICLES = 500;

    public function __construct(
        private VisitService $service,
        private VisitRepository $visits,
        private ContentIndex $index,
        private AlbumRepository $albums,
        private TagRepository $tags,
        private CountryLookup $countries,
    ) {}

    /** GET: totale del sito, paesi e contatori delle pagine e degli articoli, dal più alto. */
    public function index(Request $request, Response $response): Response
    {
        $data = [];
        foreach ($this->visits->counters() as $counter) {
            $data[] = $this->describe($counter['subject']) + ['subject' => $counter['subject'], 'hits' => $counter['hits']];
        }
        foreach ($this->visits->articleCounters(self::MAX_ARTICLES) as $article) {
            $data[] = [
                'subject' => 'article:' . $article['id'],
                'type' => 'article',
                'title' => $article['title'],
                'url' => $this->index->articleUrl($article['id'], $article['slug'], $article['category_id']),
                'hits' => $article['hits'],
            ];
        }
        usort($data, static fn(array $a, array $b): int => [$b['hits'], $a['subject']] <=> [$a['hits'], $b['subject']]);

        return Json::respond($response, [
            'data' => $data,
            'site' => [
                'hits' => $this->visits->hits(VisitSubject::SITE),
                'reset_at' => Dates::toApi($this->visits->resetAt(VisitSubject::SITE)),
            ],
            'countries' => $this->visits->countries(250),
            'geoip_available' => $this->countries->isAvailable(),
        ]);
    }

    /** POST { subjects: [...] } oppure { all: true }: azzera i contatori indicati o tutti. */
    public function reset(Request $request, Response $response): Response
    {
        $input = Input::fromRequest($request);
        $all = $input->bool('all');
        $subjects = $input->raw('subjects') ?? [];
        if (!\is_array($subjects) || !array_is_list($subjects) || \count($subjects) > 1000 || array_filter($subjects, static fn($s): bool => !\is_string($s)) !== []) {
            $input->error('subjects', 'Deve essere una lista di contatori (es. "article:12", "site", "countries").');
            $subjects = [];
        }
        if (!$all && $subjects === [] && !$input->hasError('subjects')) {
            $input->error('subjects', 'Indicare i contatori da azzerare oppure all: true.');
        }
        $input->validate();
        /** @var list<string> $subjects */
        $this->service->reset($subjects, $all, self::requireUser($request)->id);

        return Json::noContent($response);
    }

    /**
     * @return array{type: string, title: string, url: ?string}
     */
    private function describe(string $subject): array
    {
        [$type, $id] = array_pad(explode(':', $subject, 2), 2, null);
        $id = $id === null ? null : (int) $id;

        return match ($type) {
            'home' => ['type' => 'home', 'title' => 'Home', 'url' => '/'],
            'album_index' => ['type' => 'album_index', 'title' => 'Album', 'url' => $this->index->albumIndexUrl()],
            'contact' => ['type' => 'contact', 'title' => 'Contatti', 'url' => $this->index->contactUrl()],
            'category' => ($category = $this->index->category((int) $id)) !== null
                ? ['type' => 'category', 'title' => $category->title, 'url' => $this->index->categoryUrl($category->id)]
                : ['type' => 'category', 'title' => "Categoria eliminata ({$id})", 'url' => null],
            'album' => ($album = $this->albums->find((int) $id)) !== null
                ? ['type' => 'album', 'title' => $album->title, 'url' => $this->index->albumUrl($album->id, $album->slug)]
                : ['type' => 'album', 'title' => "Album eliminato ({$id})", 'url' => null],
            'tag' => ($tag = $this->tags->find((int) $id)) !== null
                ? ['type' => 'tag', 'title' => 'Tag: ' . $tag->title, 'url' => $this->index->tagUrl($tag->id, $tag->slug)]
                : ['type' => 'tag', 'title' => "Tag eliminato ({$id})", 'url' => null],
            default => ['type' => (string) $type, 'title' => $subject, 'url' => null],
        };
    }
}
