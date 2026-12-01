<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use DateTimeImmutable;

/**
 * Lettura tipizzata delle colonne di una riga PDO (i valori arrivano come stringhe o interi).
 */
final class Row
{
    /**
     * @param array<string, mixed> $row
     */
    public static function int(array $row, string $column): int
    {
        $value = $row[$column] ?? 0;

        return \is_int($value) ? $value : (int) (\is_scalar($value) ? $value : 0);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function nullableInt(array $row, string $column): ?int
    {
        return ($row[$column] ?? null) === null ? null : self::int($row, $column);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function string(array $row, string $column): string
    {
        $value = $row[$column] ?? '';

        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function nullableString(array $row, string $column): ?string
    {
        return ($row[$column] ?? null) === null ? null : self::string($row, $column);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function bool(array $row, string $column): bool
    {
        return (bool) ($row[$column] ?? false);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function date(array $row, string $column): DateTimeImmutable
    {
        return Dates::fromDb($row[$column] ?? null) ?? new DateTimeImmutable('@0');
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function nullableDate(array $row, string $column): ?DateTimeImmutable
    {
        return Dates::fromDb($row[$column] ?? null);
    }

    /**
     * Colonna JSON facoltativa decodificata come array (null se assente, NULL o non valida).
     *
     * @param array<string, mixed> $row
     * @return array<mixed>|null
     */
    public static function nullableJson(array $row, string $column): ?array
    {
        $value = $row[$column] ?? null;
        if (!\is_string($value) || $value === '') {
            return null;
        }
        $decoded = json_decode($value, true);

        return \is_array($decoded) ? $decoded : null;
    }

    /**
     * Segnaposto posizionali per una lista IN (...): "?, ?, ?". Con una lista vuota "NULL" (nessun match).
     *
     * @param array<mixed> $values
     */
    public static function placeholders(array $values): string
    {
        return $values === [] ? 'NULL' : implode(', ', array_fill(0, \count($values), '?'));
    }
}
