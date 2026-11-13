<?php

declare(strict_types=1);

namespace MyCms\Http;

/**
 * Prefisso URL sotto cui è installata l'applicazione: "" alla radice del dominio,
 * "/Pubblica/CMS" in una sottocartella (§8).
 *
 * Si ricava a runtime dalla posizione di index.php, così lo stesso pacchetto funziona in
 * qualunque cartella. I path salvati nel DB (categorie, menu, redirect) non lo includono.
 */
final readonly class BasePath
{
    private function __construct(public string $value) {}

    public static function fromScriptName(string $scriptName): self
    {
        $dir = str_replace('\\', '/', \dirname($scriptName));

        return self::fromString($dir);
    }

    public static function fromString(string $path): self
    {
        $path = rtrim($path, '/');

        return new self($path === '' || $path === '.' ? '' : '/' . ltrim($path, '/'));
    }

    /** Toglie il prefisso da un path di richiesta: "/Pubblica/CMS/moto" → "/moto". */
    public function strip(string $path): string
    {
        if ($this->value !== '' && ($path === $this->value || str_starts_with($path, $this->value . '/'))) {
            $path = substr($path, \strlen($this->value));
        }

        return $path === '' ? '/' : $path;
    }

    /** Aggiunge il prefisso a un path dell'applicazione: "/moto" → "/Pubblica/CMS/moto". */
    public function prefix(string $path): string
    {
        return $this->value . '/' . ltrim($path, '/');
    }
}
