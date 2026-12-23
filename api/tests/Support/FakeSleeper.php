<?php

declare(strict_types=1);

namespace MyCms\Tests\Support;

use MyCms\Domain\Sleeper;

/** Registra le attese richieste senza aspettare davvero. */
final class FakeSleeper implements Sleeper
{
    /** @var list<float> */
    public array $sleeps = [];

    public function sleep(float $seconds): void
    {
        $this->sleeps[] = $seconds;
    }
}
