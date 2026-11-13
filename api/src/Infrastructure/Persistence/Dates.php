<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Conversione delle date tra PHP e le colonne DATETIME (sempre in UTC, §5).
 */
final class Dates
{
    public const DB_FORMAT = 'Y-m-d H:i:s';

    public static function toDb(DateTimeInterface $date): string
    {
        return DateTimeImmutable::createFromInterface($date)->setTimezone(new DateTimeZone('UTC'))->format(self::DB_FORMAT);
    }

    public static function fromDb(mixed $value): ?DateTimeImmutable
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat(self::DB_FORMAT, $value, new DateTimeZone('UTC'));

        return $date === false ? null : $date;
    }

    /** Formato delle API: ISO 8601 in UTC, es. "2026-11-12T19:03:30Z". */
    public static function toApi(?DateTimeInterface $date): ?string
    {
        return $date === null
            ? null
            : DateTimeImmutable::createFromInterface($date)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
