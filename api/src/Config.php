<?php

declare(strict_types=1);

namespace MyCms;

use Dotenv\Dotenv;

/**
 * Configurazione dell'applicazione (§10).
 *
 * I valori arrivano dal file .env, che sta nella cartella superiore alla root dell'app
 * (in sviluppo la radice del repository, in produzione la cartella mycms/), e dalle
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
                $values = array_map(static fn(?string $v): string => $v ?? '', Dotenv::parse($contents));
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
}
