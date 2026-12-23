<?php

declare(strict_types=1);

namespace MyCms\Infrastructure;

use MyCms\Domain\Sleeper;

final class SystemSleeper implements Sleeper
{
    public function sleep(float $seconds): void
    {
        if ($seconds > 0) {
            usleep((int) round($seconds * 1_000_000));
        }
    }
}
