<?php

declare(strict_types=1);

namespace MyCms\Application\Site;

use MyCms\Domain\Content\Access;
use MyCms\Domain\Content\Category;
use MyCms\Domain\Content\ContentPath;
use MyCms\Domain\Content\MenuItem;
use MyCms\Domain\Content\MenuItemType;
use MyCms\Infrastructure\Cache\ContentCache;
use MyCms\Infrastructure\Persistence\CategoryRepository;
use MyCms\Infrastructure\Persistence\MenuItemRepository;

/**
 * Albero delle categorie e delle voci di menu, letto dalla cache dei contenuti: serve a risolvere i
 * path e a calcolare gli URL canonici (§8) senza query.
 *
 * URL restituiti: relativi alla cartella di installazione, con slash iniziale ("/moto/viaggi").
 * URL canonico di un contenuto = la voce di menu pubblicata più specifica:
 * - voce che punta al contenuto;
 * - per articoli e categorie, la voce della categoria (o dell'antenato più vicino) seguita dal path
 *   relativo: "/<voce categoria>/<sottocategoria>/<slug articolo>";
 * - altrimenti la forma fissa (/articolo/<id>-<slug>, /categoria/<path>, /tag/<slug>, /album/<slug>).
 */
final class ContentIndex
{
    /** @var array<int, Category>|null */
    private ?array $categories = null;
    /** @var array<string, Category> */
    private array $categoriesByPath = [];
    /** @var array<int, MenuItem>|null */
    private ?array $menuItems = null;
    private int $generation = -1;

    public function __construct(
        private readonly ContentCache $cache,
        private readonly CategoryRepository $categoryRepository,
        private readonly MenuItemRepository $menuItemRepository,
    ) {}

    // --- Categorie ---------------------------------------------------------------------------

    /**
     * @return array<int, Category>
     */
    public function categories(): array
    {
        $this->refresh();
        if ($this->categories === null) {
            /** @var list<array<string, mixed>> $rows */
            $rows = $this->cache->remember('categories', $this->categoryRepository->allRows(...));
            $this->categories = [];
            $this->categoriesByPath = [];
            foreach ($rows as $row) {
                $category = CategoryRepository::hydrate($row);
                $this->categories[$category->id] = $category;
                $this->categoriesByPath[$category->path] = $category;
            }
        }

        return $this->categories;
    }

    public function category(int $id): ?Category
    {
        return $this->categories()[$id] ?? null;
    }

    public function categoryByPath(string $path): ?Category
    {
        $this->categories();

        return $this->categoriesByPath[$path] ?? null;
    }

    /**
     * La categoria e i suoi antenati, dalla radice.
     *
     * @return list<Category>
     */
    public function categoryChain(int $id): array
    {
        $chain = [];
        for ($category = $this->category($id); $category !== null && \count($chain) < 50; $category = $category->parentId === null ? null : $this->category($category->parentId)) {
            array_unshift($chain, $category);
        }

        return $chain;
    }

    /**
     * Stato di una categoria per il visitatore: null se visibile, altrimenti "not-found"
     * (lei o un antenato non pubblicati) o "login-required" (riservata e visitatore anonimo).
     */
    public function categoryDenial(int $id, bool $authenticated): ?string
    {
        $chain = $this->categoryChain($id);
        if ($chain === []) {
            return 'not-found';
        }
        $access = Access::Public;
        foreach ($chain as $category) {
            if (!$category->isPublished) {
                return 'not-found';
            }
            $access = $access->and($category->access);
        }

        return $access === Access::Registered && !$authenticated ? 'login-required' : null;
    }

    /** Accesso effettivo della categoria (il più restrittivo lungo la catena). */
    public function categoryAccess(int $id): Access
    {
        $access = Access::Public;
        foreach ($this->categoryChain($id) as $category) {
            $access = $access->and($category->access);
        }

        return $access;
    }

    /**
     * Id della categoria e di tutti i discendenti visibili al visitatore.
     *
     * @return list<int>
     */
    public function visibleSubtree(int $id, bool $authenticated): array
    {
        $root = $this->category($id);
        if ($root === null) {
            return [];
        }
        $ids = [];
        foreach ($this->categories() as $category) {
            if (($category->id === $root->id || str_starts_with($category->path, $root->path . '/'))
                && $this->categoryDenial($category->id, $authenticated) === null) {
                $ids[] = $category->id;
            }
        }

        return $ids;
    }

    /**
     * Sottocategorie dirette visibili al visitatore.
     *
     * @return list<Category>
     */
    public function visibleChildren(int $parentId, bool $authenticated): array
    {
        return array_values(array_filter(
            $this->categories(),
            fn(Category $c): bool => $c->parentId === $parentId && $this->categoryDenial($c->id, $authenticated) === null,
        ));
    }

    /** true se la categoria (o un antenato) è raggiungibile da un ospite tramite una voce di menu (§9.3). */
    public function isCategoryInPublicMenu(int $id): bool
    {
        $ids = array_map(static fn(Category $c): int => $c->id, $this->categoryChain($id));
        foreach ($this->menuItems() as $item) {
            if ($item->type->isCategory() && \in_array($item->targetId, $ids, true)
                && $this->isMenuItemPublished($item) && $this->menuItemAccess($item) === Access::Public) {
                return true;
            }
        }

        return false;
    }

    /**
     * Id di tutte le categorie visibili al visitatore.
     *
     * @return list<int>
     */
    public function visibleCategoryIds(bool $authenticated): array
    {
        return array_values(array_filter(
            array_keys($this->categories()),
            fn(int $id): bool => $this->categoryDenial($id, $authenticated) === null,
        ));
    }

    // --- Menu --------------------------------------------------------------------------------

    /**
     * @return array<int, MenuItem>
     */
    public function menuItems(): array
    {
        $this->refresh();
        if ($this->menuItems === null) {
            /** @var list<array<string, mixed>> $rows */
            $rows = $this->cache->remember('menu', $this->menuItemRepository->allRows(...));
            $this->menuItems = [];
            foreach ($rows as $row) {
                $item = MenuItemRepository::hydrate($row);
                $this->menuItems[$item->id] = $item;
            }
        }

        return $this->menuItems;
    }

    /** Voce pubblicata, con tutti gli antenati pubblicati. */
    public function isMenuItemPublished(MenuItem $item): bool
    {
        for ($current = $item, $guard = 0; $current !== null && $guard < 10; ++$guard) {
            if (!$current->isPublished) {
                return false;
            }
            $current = $current->parentId === null ? null : ($this->menuItems()[$current->parentId] ?? null);
        }

        return true;
    }

    public function menuItemAccess(MenuItem $item): Access
    {
        $access = Access::Public;
        for ($current = $item, $guard = 0; $current !== null && $guard < 10; ++$guard) {
            $access = $access->and($current->access);
            $current = $current->parentId === null ? null : ($this->menuItems()[$current->parentId] ?? null);
        }

        return $access;
    }

    public function homeItem(): ?MenuItem
    {
        foreach ($this->menuItems() as $item) {
            if ($item->type === MenuItemType::Home && $this->isMenuItemPublished($item)) {
                return $item;
            }
        }

        return null;
    }

    /**
     * Voce pubblicata con il path più lungo che è prefisso di $path, con la parte restante.
     *
     * @return array{0: MenuItem, 1: string}|null
     */
    public function menuItemForPath(string $path): ?array
    {
        $byPath = [];
        foreach ($this->menuItems() as $item) {
            if ($item->path !== null && $item->path !== '' && $this->isMenuItemPublished($item)) {
                $byPath[$item->path] = $item;
            }
        }
        foreach (ContentPath::prefixes($path) as $prefix) {
            if (isset($byPath[$prefix])) {
                return [$byPath[$prefix], (string) ContentPath::relative($path, $prefix)];
            }
        }

        return null;
    }

    /**
     * Prima voce pubblicata di uno dei tipi indicati che punta a $targetId.
     *
     * @param list<MenuItemType> $types
     */
    private function menuItemFor(array $types, ?int $targetId): ?MenuItem
    {
        foreach ($this->menuItems() as $item) {
            if (\in_array($item->type, $types, true) && $item->targetId === $targetId && $item->path !== null && $this->isMenuItemPublished($item)) {
                return $item;
            }
        }

        return null;
    }

    /** Dopo una modifica ai contenuti (cache svuotata) i dati in memoria vanno ricaricati. */
    private function refresh(): void
    {
        if ($this->generation !== $this->cache->generation()) {
            $this->generation = $this->cache->generation();
            $this->categories = null;
            $this->menuItems = null;
        }
    }

    // --- URL ---------------------------------------------------------------------------------

    public function menuItemUrl(MenuItem $item): string
    {
        return $item->type === MenuItemType::ExternalUrl ? (string) $item->url : '/' . $item->path;
    }

    public function articleUrl(int $id, string $slug, int $categoryId): string
    {
        $item = $this->menuItemFor([MenuItemType::Article], $id);
        if ($item !== null) {
            return '/' . $item->path;
        }
        $home = $this->homeItem();
        if ($home !== null && $home->targetId === $id) {
            return '/';
        }
        $base = $this->categoryMenuBase($categoryId);

        return $base === null ? '/articolo/' . $id . '-' . $slug : rtrim($base, '/') . '/' . $slug;
    }

    public function categoryUrl(int $id): string
    {
        $category = $this->category($id);

        return $this->categoryMenuBase($id) ?? '/categoria/' . ($category->path ?? '');
    }

    public function tagUrl(int $id, string $slug): string
    {
        $item = $this->menuItemFor([MenuItemType::Tag], $id);

        return $item === null ? '/tag/' . $slug : '/' . $item->path;
    }

    public function albumUrl(int $id, string $slug): string
    {
        $item = $this->menuItemFor([MenuItemType::Album], $id);

        return $item === null ? '/album/' . $slug : '/' . $item->path;
    }

    public function albumIndexUrl(): string
    {
        $item = $this->menuItemFor([MenuItemType::AlbumIndex], null);

        return $item === null ? '/album' : '/' . $item->path;
    }

    public function contactUrl(): string
    {
        $item = $this->menuItemFor([MenuItemType::Contact], null);

        return $item === null ? '/contatti' : '/' . $item->path;
    }

    /**
     * URL della voce di categoria più specifica per la categoria $id (la sua o quella dell'antenato più
     * vicino, seguita dal path relativo), oppure null se nessuna voce copre la categoria.
     */
    private function categoryMenuBase(int $id): ?string
    {
        $chain = $this->categoryChain($id);
        $target = end($chain);
        if ($target === false) {
            return null;
        }
        foreach (array_reverse($chain) as $ancestor) {
            $item = $this->menuItemFor([MenuItemType::CategoryBlog], $ancestor->id)
                ?? $this->menuItemFor([MenuItemType::CategoryList], $ancestor->id);
            if ($item !== null) {
                $relative = (string) ContentPath::relative($target->path, $ancestor->path);

                return '/' . ContentPath::join((string) $item->path, $relative);
            }
        }

        return null;
    }
}
