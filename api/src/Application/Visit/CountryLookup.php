<?php

declare(strict_types=1);

namespace MyCms\Application\Visit;

/** Paese di un indirizzo IP per le statistiche di visita (P22). */
interface CountryLookup
{
    /** Codice ISO 3166-1 alpha-2 in maiuscolo, null se sconosciuto. */
    public function country(string $ip): ?string;

    /** Il database dei paesi è installato. */
    public function isAvailable(): bool;
}
