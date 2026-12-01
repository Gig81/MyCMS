<?php

declare(strict_types=1);

namespace MyCms\Application\Content;

use MyCms\Application\Exception\ApiException;
use MyCms\Application\Exception\ValidationException;
use MyCms\Application\Media\MediaUsageTracker;
use MyCms\Domain\Clock;
use MyCms\Domain\Content\ContentPath;
use MyCms\Domain\Content\MenuItem;
use MyCms\Domain\Content\MenuItemType;
use MyCms\Domain\Content\Slug;
use MyCms\Infrastructure\Database\Database;
use MyCms\Infrastructure\Persistence\MenuItemRepository;

/**
 * Voci di menu ad albero (A8). Il path di una voce è il path del genitore più il suo slug; la home
 * ha il path vuoto e i link esterni non hanno path. Spostamenti e cambi di slug ricalcolano i path
 * dei discendenti. Il menu ha al massimo 3 livelli (P2).
 */
final readonly class MenuItemService
{
    public const MAX_DEPTH = 3;

    public function __construct(
        private MenuItemRepository $items,
        private ContentChanges $changes,
        private Database $db,
        private ContentSidebar $sidebar,
        private MediaUsageTracker $usage,
        private Clock $clock,
    ) {}

    public function create(MenuItemData $data, ?int $actorId): MenuItem
    {
        $this->validate($data, null);
        $sidebar = $this->sidebar->normalize($data->hasSidebar ? $data->sidebar : null);
        $id = $this->changes->apply($actorId, 'create', 'menu_item', function () use ($data, $sidebar): int {
            $id = $this->items->insert($this->values($data) + [
                'parent_id' => $data->parentId,
                'ordering' => $this->items->nextOrdering($data->parentId),
                'path' => '~new',
                'sidebar' => $sidebar['json'],
            ], $this->clock->now());
            $this->rewritePaths();
            $this->usage->sync('menu_item', $id, $sidebar['html'], $sidebar['media_ids']);

            return $id;
        });

        return $this->get($id);
    }

    public function update(int $id, MenuItemData $data, ?int $actorId): MenuItem
    {
        $item = $this->get($id);
        $this->validate($data, $item);
        $values = $this->values($data) + ['parent_id' => $data->parentId];
        if ($data->parentId !== $item->parentId) {
            $values['ordering'] = $this->items->nextOrdering($data->parentId);
        }
        $sidebar = null;
        if ($data->hasSidebar) {
            $sidebar = $this->sidebar->normalize($data->sidebar);
            $values['sidebar'] = $sidebar['json'];
        }
        $this->changes->apply($actorId, 'update', 'menu_item', function () use ($item, $values, $sidebar): int {
            $this->items->update($item->id, $values, $this->clock->now());
            $this->rewritePaths();
            if ($sidebar !== null) {
                $this->usage->sync('menu_item', $item->id, $sidebar['html'], $sidebar['media_ids']);
            }

            return $item->id;
        });

        return $this->get($id);
    }

    public function delete(int $id, ?int $actorId): void
    {
        $item = $this->get($id);
        if ($this->items->countChildren($item->id) > 0) {
            throw ApiException::conflict('menu-has-children', 'La voce ha delle sottovoci: spostale o eliminale prima.');
        }
        $this->changes->apply($actorId, 'delete', 'menu_item', function () use ($item): int {
            $this->items->delete($item->id);
            $this->usage->clear('menu_item', $item->id);

            return $item->id;
        });
    }

    /**
     * Riordino e spostamento in blocco (PUT /api/admin/menu-items/tree): tutte le voci, ognuna con
     * genitore e posizione tra i fratelli.
     *
     * @param list<array{id: int, parent_id: ?int, ordering: int}> $tree
     */
    public function saveTree(array $tree, ?int $actorId): void
    {
        $existing = [];
        foreach ($this->items->all() as $item) {
            $existing[$item->id] = $item;
        }
        $parents = [];
        foreach ($tree as $node) {
            $parents[$node['id']] = $node['parent_id'];
        }
        if (array_diff_key($existing, $parents) !== [] || array_diff_key($parents, $existing) !== []) {
            throw ValidationException::field('items', 'L\'albero deve contenere tutte e sole le voci esistenti.');
        }
        $this->changes->apply($actorId, 'reorder', 'menu_item', function () use ($tree): int {
            $now = $this->clock->now();
            foreach ($tree as $node) {
                $this->items->update($node['id'], ['parent_id' => $node['parent_id'], 'ordering' => $node['ordering']], $now);
            }
            $this->rewritePaths();

            return 0;
        });
    }

    public function get(int $id): MenuItem
    {
        return $this->items->find($id) ?? throw ApiException::notFound('Voce di menu non trovata.');
    }

    /**
     * Ricalcola i path di tutte le voci (dopo una modifica nella stessa transazione) e verifica
     * profondità, unicità e path riservati sull'albero risultante.
     */
    private function rewritePaths(): void
    {
        $all = [];
        $parents = [];
        foreach ($this->items->all() as $item) {
            $all[$item->id] = $item;
            $parents[$item->id] = $item->parentId;
        }
        $paths = TreePaths::compute($parents, static function (int $id, string $parentPath) use ($all): ?string {
            $item = $all[$id];

            return match ($item->type) {
                MenuItemType::Home => '',
                MenuItemType::ExternalUrl => null,
                default => ContentPath::join($parentPath, $item->slug),
            };
        });

        $seen = [];
        foreach (TreePaths::depths($parents) as $id => $depth) {
            $item = $all[$id];
            if ($depth > self::MAX_DEPTH) {
                throw ValidationException::field('parent_id', "Il menu ha al massimo " . self::MAX_DEPTH . " livelli (\"{$item->title}\").");
            }
            if ($item->type === MenuItemType::Home && $item->parentId !== null) {
                throw ValidationException::field('parent_id', 'La voce home deve stare al primo livello.');
            }
            $path = $paths[$id];
            if ($path === null) {
                continue;
            }
            if (isset($seen[$path])) {
                throw ValidationException::field('slug', "Il path \"/{$path}\" è già usato da un'altra voce.");
            }
            $seen[$path] = true;
            // Eccezione: la voce che coincide con la forma fissa del suo stesso contenuto (§8).
            $ownFixedPath = ($item->type === MenuItemType::AlbumIndex && $path === 'album')
                || ($item->type === MenuItemType::Contact && $path === 'contatti');
            if ($path !== '' && !$ownFixedPath && ContentPath::isReserved($path)) {
                throw ValidationException::field('slug', "Il path \"/{$path}\" inizia con un nome riservato.");
            }
            if (mb_strlen($path) > ContentPath::MAX_LENGTH) {
                throw ValidationException::field('slug', 'Il path supera i ' . ContentPath::MAX_LENGTH . ' caratteri.');
            }
        }

        $changed = array_filter(array_keys($all), static fn(int $id): bool => $all[$id]->path !== $paths[$id]);
        // Due passaggi per non violare l'indice univoco su path con stati intermedi.
        foreach ($changed as $id) {
            $this->db->execute('UPDATE menu_items SET path = ? WHERE id = ?', ['~' . $id, $id]);
        }
        foreach ($changed as $id) {
            $this->db->execute('UPDATE menu_items SET path = ? WHERE id = ?', [$paths[$id], $id]);
        }
    }

    private function validate(MenuItemData $data, ?MenuItem $current): void
    {
        if ($data->type === MenuItemType::Home && $this->items->homeExists($current?->id)) {
            throw ValidationException::field('type', 'Esiste già una voce home.');
        }
        if ($data->parentId !== null) {
            if ($data->parentId === $current?->id) {
                throw ValidationException::field('parent_id', 'Una voce non può stare dentro se stessa.');
            }
            if ($this->items->find($data->parentId) === null) {
                throw ValidationException::field('parent_id', 'Voce genitore inesistente.');
            }
        }
        $table = $data->type->targetTable();
        if ($data->targetId !== null && $table !== null) {
            if ((int) $this->db->fetchValue("SELECT COUNT(*) FROM `{$table}` WHERE id = ?", [$data->targetId]) === 0) {
                throw ValidationException::field('target_id', 'Contenuto di destinazione inesistente.');
            }
        } elseif ($data->type->requiresTarget()) {
            throw ValidationException::field('target_id', 'Scegli il contenuto di destinazione.');
        }
        if ($data->type === MenuItemType::ExternalUrl && preg_match('#^https?://[^\s/$.?\#][^\s]*$#i', $data->url) !== 1) {
            throw ValidationException::field('url', 'Indirizzo non valido: deve iniziare con http:// o https://.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function values(MenuItemData $data): array
    {
        $slug = match ($data->type) {
            MenuItemType::Home, MenuItemType::ExternalUrl => '',
            default => $data->slug !== '' ? $data->slug : (Slug::generate($data->title) ?: 'voce'),
        };

        return [
            'title' => $data->title,
            'slug' => $slug,
            'type' => $data->type->value,
            'target_id' => $data->type->targetTable() === null ? null : $data->targetId,
            'url' => $data->type === MenuItemType::ExternalUrl ? $data->url : null,
            'is_published' => $data->isPublished,
            'access' => $data->access->value,
            'show_in_nav' => $data->showInNav,
        ];
    }
}
