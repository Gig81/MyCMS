<?php

declare(strict_types=1);

namespace MyCms\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use MyCms\Domain\Clock;

final class SystemClock implements Clock
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
