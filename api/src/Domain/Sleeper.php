<?php

declare(strict_types=1);

namespace MyCms\Domain;

/**
 * Attesa, iniettata come il Clock: serve a uniformare i tempi di risposta e nei test non aspetta.
 */
interface Sleeper
{
    public function sleep(float $seconds): void;
}
