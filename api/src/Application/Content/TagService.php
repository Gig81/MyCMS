<?php

declare(strict_types=1);

namespace MyCms\Application\Content;

use MyCms\Application\Exception\ApiException;
use MyCms\Application\Exception\ValidationException;
use MyCms\Domain\Clock;
use MyCms\Domain\Content\MenuItemType;
use MyCms\Domain\Content\Slug;
use MyCms\Domain\Content\Tag;
use MyCms\Infrastructure\Persistence\MenuItemRepository;
use MyCms\Infrastructure\Persistence\TagRepository;

/**
 * Tag (A7): CRUD, unione di due tag e creazione al volo dall'editor degli articoli (A5).
 */
final readonly class TagService
{
    public const TITLE_MAX = 100;
    public const SLUG_MAX = 120;

    public function __construct(
        private TagRepository $tags,
        private MenuItemRepository $menuItems,
        private ContentChanges $changes,
        private Clock $clock,
    ) {}

    public function create(string $title, string $slug, ?int $actorId): Tag
    {
        $slug = $this->slug($title, $slug, null);
        $id = $this->changes->apply($actorId, 'create', 'tag', fn(): int => $this->tags->insert($title, $slug, $this->clock->now()));

        return $this->get($id);
    }

    public function update(int $id, string $title, string $slug, ?int $actorId): Tag
    {
        $tag = $this->get($id);
        $slug = $this->slug($title, $slug, $tag->id);
        $this->changes->apply($actorId, 'update', 'tag', function () use ($tag, $title, $slug): int {
            $this->tags->update($tag->id, $title, $slug, $this->clock->now());

            return $tag->id;
        });

        return $this->get($id);
    }

    public function delete(int $id, ?int $actorId): void
    {
        $tag = $this->get($id);
        $this->assertNotInMenu($tag->id);
        $this->changes->apply($actorId, 'delete', 'tag', function () use ($tag): int {
            $this->tags->delete($tag->id);

            return $tag->id;
        });
    }

    /** Unisce $sourceId in $targetId: gli articoli passano al tag di destinazione, l'origine sparisce. */
    public function merge(int $sourceId, int $targetId, ?int $actorId): Tag
    {
        $source = $this->get($sourceId);
        $target = $this->tags->find($targetId) ?? throw ValidationException::field('target_id', 'Tag di destinazione inesistente.');
        if ($source->id === $target->id) {
            throw ValidationException::field('target_id', 'Non si può unire un tag con se stesso.');
        }
        $this->assertNotInMenu($source->id);
        $this->changes->apply($actorId, 'merge', 'tag', function () use ($source, $target): int {
            $this->tags->merge($source->id, $target->id);

            return $target->id;
        });

        return $this->get($target->id);
    }

    /**
     * Tag di un articolo: id esistenti o titoli, che vengono creati se non esiste un tag con lo stesso slug.
     * Da chiamare dentro la transazione del salvataggio dell'articolo.
     *
     * @param list<int|string> $references
     * @return list<int>
     */
    public function resolveReferences(array $references): array
    {
        $ids = [];
        foreach ($references as $index => $reference) {
            if (\is_int($reference)) {
                $ids[] = $this->tags->find($reference)->id ?? throw ValidationException::field('tags', "Tag {$reference} inesistente.");
                continue;
            }
            $title = trim($reference);
            $slug = Slug::generate($title, self::SLUG_MAX);
            if ($title === '' || $slug === '' || mb_strlen($title) > self::TITLE_MAX) {
                throw ValidationException::field('tags', 'Tag non valido alla posizione ' . ($index + 1) . '.');
            }
            $ids[] = $this->tags->findBySlug($slug)->id ?? $this->tags->insert($title, $slug, $this->clock->now());
        }

        return array_values(array_unique($ids));
    }

    public function get(int $id): Tag
    {
        return $this->tags->find($id) ?? throw ApiException::notFound('Tag non trovato.');
    }

    private function slug(string $title, string $slug, ?int $exceptId): string
    {
        if ($slug !== '') {
            if ($this->tags->slugExists($slug, $exceptId)) {
                throw ValidationException::field('slug', 'Esiste già un tag con questo slug.');
            }

            return $slug;
        }
        $base = Slug::generate($title, self::SLUG_MAX);
        if ($base === '') {
            throw ValidationException::field('title', 'Il titolo deve contenere almeno una lettera o una cifra.');
        }
        if ($this->tags->slugExists($base, $exceptId)) {
            throw ValidationException::field('title', 'Esiste già un tag con questo titolo.');
        }

        return $base;
    }

    private function assertNotInMenu(int $tagId): void
    {
        if ($this->menuItems->countTargeting([MenuItemType::Tag], $tagId) > 0) {
            throw ApiException::conflict('in-use', 'Il tag è usato da una voce di menu.');
        }
    }
}
