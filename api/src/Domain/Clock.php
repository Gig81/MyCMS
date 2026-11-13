<?php

declare(strict_types=1);

namespace MyCms\Domain;

use DateTimeImmutable;

/**
 * Ora corrente in UTC. Iniettata ovunque serva il tempo, così i test possono fermarlo e spostarlo.
 */
interface Clock
{
    public function now(): DateTimeImmutable;
}
