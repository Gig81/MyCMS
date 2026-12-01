<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Geo;

use MaxMind\Db\Reader;
use MyCms\Application\Visit\CountryLookup;
use MyCms\Config;
use Throwable;

/**
 * Paese di un indirizzo IP (P22) da un database locale in formato MaxMind DB: "IP to Country Lite" di
 * DB-IP (https://db-ip.com, licenza CC BY 4.0, attribuzione nel pannello del contatore). Nessun
 * servizio esterno: il file viene scaricato dalla CI nel pacchetto (tools/geoip/download.sh) in
 * app/resources/geoip/. Se manca o è illeggibile, il paese è sconosciuto (null) e il resto funziona.
 */
final class GeoIp implements CountryLookup
{
    public const RELATIVE_PATH = '/resources/geoip/dbip-country-lite.mmdb';

    private ?Reader $reader = null;
    private bool $opened = false;
    private string $path;

    public function __construct(Config $config)
    {
        $this->path = $config->appRoot . self::RELATIVE_PATH;
    }

    public function isAvailable(): bool
    {
        return is_file($this->path);
    }

    /** Codice ISO 3166-1 alpha-2 in maiuscolo, null se sconosciuto (IP privati, DB assente). */
    public function country(string $ip): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return null;
        }
        $reader = $this->reader();
        if ($reader === null) {
            return null;
        }
        try {
            $record = $reader->get($ip);
        } catch (Throwable) {
            return null;
        }
        $code = \is_array($record) && \is_array($record['country'] ?? null) ? ($record['country']['iso_code'] ?? null) : null;

        return \is_string($code) && preg_match('/^[A-Z]{2}$/', $code) === 1 ? $code : null;
    }

    private function reader(): ?Reader
    {
        if (!$this->opened) {
            $this->opened = true;
            try {
                $this->reader = is_file($this->path) ? new Reader($this->path) : null;
            } catch (Throwable) {
                $this->reader = null;
            }
        }

        return $this->reader;
    }
}
