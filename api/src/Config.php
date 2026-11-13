<?php

declare(strict_types=1);

namespace MyCms;

use Dotenv\Dotenv;
use Dotenv\Exception\ExceptionInterface as DotenvException;
use RuntimeException;

/**
 * Configurazione dell'applicazione (§10).
 *
 * I valori arrivano dal file .env, che sta nella cartella superiore alla root dell'app
 * (in sviluppo la radice del repository, in produzione la cartella che contiene app/), e dalle
 * variabili d'ambiente del processo, che hanno la precedenza.
 */
final readonly class Config
{
    /**
     * @param array<string, string> $values
     */
    private function __construct(
        private array $values,
        public string $appRoot,
    ) {}

    public static function load(string $appRoot): self
    {
        $values = [];
        $envFile = \dirname($appRoot) . '/.env';
        if (is_file($envFile)) {
            $contents = file_get_contents($envFile);
            if ($contents !== false) {
                try {
                    $parsed = Dotenv::parse($contents);
                } catch (DotenvException $e) {
                    throw EnvFileException::fromContents($contents, $e);
                }
                $values = array_map(static fn(?string $v): string => $v ?? '', $parsed);
            }
        }

        return new self(array_merge($values, getenv()), $appRoot);
    }

    /**
     * @param array<string, string> $values
     */
    public static function fromArray(array $values, string $appRoot): self
    {
        return new self($values, $appRoot);
    }

    /**
     * @param array<string, string> $values
     */
    public function with(array $values): self
    {
        return new self(array_merge($this->values, $values), $this->appRoot);
    }

    public function get(string $key, string $default = ''): string
    {
        $value = $this->values[$key] ?? '';

        return $value !== '' ? $value : $default;
    }

    public function env(): string
    {
        return $this->get('APP_ENV', 'production');
    }

    public function isProduction(): bool
    {
        return $this->env() === 'production';
    }

    public function isTest(): bool
    {
        return $this->env() === 'test';
    }

    /**
     * Cartella di log, cache e backup: STORAGE_PATH, oppure storage/ accanto ad app/ e a .env.
     * Un STORAGE_PATH non assoluto viene ignorato: risolto rispetto alla cartella corrente potrebbe
     * finire dentro la docroot pubblica.
     */
    public function storagePath(): string
    {
        $path = $this->get('STORAGE_PATH');
        if (!str_starts_with($path, '/') && preg_match('/^[A-Za-z]:[\\\\\/]/', $path) !== 1) {
            $path = \dirname($this->appRoot) . '/storage';
        }

        return rtrim($path, '/');
    }

    /**
     * Cartella dei media caricati (M5): MEDIA_PATH se assoluto, altrimenti media/ nella cartella
     * pubblica (accanto a index.php). I file sono serviti da Apache all'URL <prefisso>/media/.
     */
    public function mediaPath(string $publicPath): string
    {
        $path = $this->get('MEDIA_PATH');
        if (!str_starts_with($path, '/') && preg_match('/^[A-Za-z]:[\\\\\/]/', $path) !== 1) {
            $path = $publicPath . '/media';
        }

        return rtrim($path, '/');
    }

    /** URL pubblico dell'installazione, sottocartella compresa e senza slash finale. */
    public function appUrl(): string
    {
        return rtrim($this->get('APP_URL', 'http://localhost'), '/');
    }

    /** Chiave per le firme (32 byte, in .env codificata base64, con o senza prefisso "base64:"). */
    public function appKey(): string
    {
        $raw = $this->get('APP_KEY');
        $key = base64_decode(str_starts_with($raw, 'base64:') ? substr($raw, 7) : $raw, true);
        if ($key === false || \strlen($key) !== 32) {
            throw new RuntimeException('APP_KEY mancante o non valida: generala con "bin/mycms key:generate".');
        }

        return $key;
    }
}
