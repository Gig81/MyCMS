<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Cache;

use DateTimeImmutable;
use MyCms\Config;

/**
 * Cache applicativa su file (§9.2) per menu, categorie, impostazioni e blocchi: dati letti a ogni
 * richiesta e modificati di rado. Ogni modifica admin ai contenuti chiama clear(); la manutenzione
 * elimina comunque i file più vecchi di un giorno.
 *
 * I valori sono salvati in JSON: solo array e scalari. Scrittura atomica (file temporaneo + rename),
 * così una richiesta concorrente legge il file vecchio o quello nuovo, mai uno a metà.
 *
 * Ogni file porta il numero di FORMAT: un file scritto da un'altra versione del codice (per esempio
 * quella precedente, rimasta in storage/cache dopo un aggiornamento) viene ignorato e ricalcolato.
 */
final class ContentCache
{
    /**
     * Da incrementare quando cambia la forma di un valore in cache (righe di menu, categorie,
     * impostazioni, blocchi...). 1.2.0 ha cambiato i blocchi senza un formato: i file di 1.1.x non ne
     * hanno, quindi vengono scartati.
     */
    public const FORMAT = 2;

    /** @var array<string, mixed> copia in memoria per la durata della richiesta */
    private array $memory = [];
    private int $generation = 0;

    public function __construct(private readonly Config $config) {}

    /**
     * @template T
     * @param callable(): T $compute
     * @return T
     */
    public function remember(string $key, callable $compute): mixed
    {
        if (\array_key_exists($key, $this->memory)) {
            /** @var T */
            return $this->memory[$key];
        }
        $file = $this->file($key);
        $raw = is_file($file) ? @file_get_contents($file) : false;
        if (\is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (\is_array($decoded) && ($decoded['f'] ?? null) === self::FORMAT && \array_key_exists('v', $decoded)) {
                /** @var T */
                return $this->memory[$key] = $decoded['v'];
            }
        }

        $value = $compute();
        $this->memory[$key] = $value;
        $this->write($file, json_encode(['f' => self::FORMAT, 'v' => $value], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $value;
    }

    /**
     * Come remember(), per valori che scadono: $compute restituisce il valore e l'istante di scadenza.
     *
     * @template T
     * @param callable(): array{0: T, 1: DateTimeImmutable} $compute
     * @return T
     */
    public function rememberUntil(string $key, DateTimeImmutable $now, callable $compute): mixed
    {
        $entry = $this->memory[$key] ?? null;
        if (!\is_array($entry)) {
            $file = $this->file($key);
            $raw = is_file($file) ? @file_get_contents($file) : false;
            $decoded = \is_string($raw) ? json_decode($raw, true) : null;
            $entry = \is_array($decoded) && ($decoded['f'] ?? null) === self::FORMAT && \array_key_exists('v', $decoded) ? $decoded : null;
        }
        if ($entry !== null && ($entry['e'] ?? 0) > $now->getTimestamp()) {
            $this->memory[$key] = $entry;

            /** @var T */
            return $entry['v'];
        }

        [$value, $expires] = $compute();
        $entry = ['f' => self::FORMAT, 'e' => $expires->getTimestamp(), 'v' => $value];
        $this->memory[$key] = $entry;
        $this->write($this->file($key), json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $value;
    }

    /** Svuota tutta la cache dei contenuti (chiamato dopo ogni modifica admin). */
    public function clear(): void
    {
        $this->memory = [];
        ++$this->generation;
        foreach (glob($this->dir() . '/content-*.cache') ?: [] as $file) {
            @unlink($file);
        }
    }

    /**
     * Cambia a ogni clear(): chi tiene in memoria dati derivati dalla cache (ContentIndex) lo confronta
     * per sapere se ricaricarli, anche all'interno della stessa richiesta.
     */
    public function generation(): int
    {
        return $this->generation;
    }

    private function write(string $file, string $contents): void
    {
        $dir = \dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0o750, true) && !is_dir($dir)) {
            return; // senza cache su disco si continua con i dati calcolati
        }
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $contents) !== false && !@rename($tmp, $file)) {
            @unlink($tmp);
        }
    }

    private function file(string $key): string
    {
        return $this->dir() . '/content-' . preg_replace('/[^a-z0-9_.-]/', '_', strtolower($key)) . '.cache';
    }

    private function dir(): string
    {
        return $this->config->storagePath() . '/cache';
    }
}
