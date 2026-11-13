<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Cache;

use MyCms\Config;

/**
 * Cache applicativa su file (§9.2) per menu, categorie, impostazioni e blocchi: dati letti a ogni
 * richiesta e modificati di rado. Ogni modifica admin ai contenuti chiama clear(); la manutenzione
 * elimina comunque i file più vecchi di un giorno.
 *
 * I valori sono salvati in JSON: solo array e scalari. Scrittura atomica (file temporaneo + rename),
 * così una richiesta concorrente legge il file vecchio o quello nuovo, mai uno a metà.
 */
final class ContentCache
{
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
            if (\is_array($decoded) && \array_key_exists('v', $decoded)) {
                /** @var T */
                return $this->memory[$key] = $decoded['v'];
            }
        }

        $value = $compute();
        $this->memory[$key] = $value;
        $this->write($file, json_encode(['v' => $value], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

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
