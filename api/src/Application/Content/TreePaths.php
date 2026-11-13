<?php

declare(strict_types=1);

namespace MyCms\Application\Content;

use MyCms\Application\Exception\ValidationException;

/**
 * Calcolo dei path materializzati di un albero (categorie, voci di menu) a partire da genitori e slug.
 */
final class TreePaths
{
    /**
     * @param array<int, ?int>                     $parents  id => id del genitore (null = radice)
     * @param callable(int, string): ?string       $ownPath  (id, path del genitore) => path del nodo
     * @return array<int, ?string> id => path
     *
     * @throws ValidationException se un genitore non esiste o c'è un ciclo
     */
    public static function compute(array $parents, callable $ownPath): array
    {
        $paths = [];
        $resolve = function (int $id, array $visiting) use (&$resolve, &$paths, $parents, $ownPath): ?string {
            if (\array_key_exists($id, $paths)) {
                return $paths[$id];
            }
            if (isset($visiting[$id])) {
                throw ValidationException::field('tree', 'L\'albero contiene un ciclo.');
            }
            $parent = $parents[$id];
            if ($parent !== null && !\array_key_exists($parent, $parents)) {
                throw ValidationException::field('tree', "Genitore {$parent} inesistente.");
            }
            $parentPath = $parent === null ? '' : ($resolve($parent, $visiting + [$id => true]) ?? '');

            return $paths[$id] = $ownPath($id, $parentPath);
        };
        foreach (array_keys($parents) as $id) {
            $resolve($id, []);
        }

        return $paths;
    }

    /**
     * Profondità di ogni nodo (radice = 1).
     *
     * @param array<int, ?int> $parents
     * @return array<int, int>
     */
    public static function depths(array $parents): array
    {
        $depths = [];
        foreach (array_keys($parents) as $id) {
            $depth = 1;
            for ($p = $parents[$id]; $p !== null && $depth <= \count($parents); $p = $parents[$p] ?? null) {
                ++$depth;
            }
            $depths[$id] = $depth;
        }

        return $depths;
    }
}
