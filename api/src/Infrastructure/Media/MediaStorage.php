<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Media;

use MyCms\Config;
use MyCms\Domain\Clock;
use MyCms\Http\PublicPath;
use RuntimeException;

/**
 * File dei media su disco (M5): media/YYYY/MM/<uuid>/<variante>.<ext>, serviti da Apache all'URL
 * <prefisso>/media/... . La cartella contiene un .htaccess che impedisce l'esecuzione di script (M6)
 * e imposta la cache di un anno (§9.2: le cartelle hanno un UUID, i file non cambiano). Viene scritto se
 * manca e riscritto se è di una versione precedente; un file senza l'intestazione dell'app non si tocca.
 */
final readonly class MediaStorage
{
    public const URL_PREFIX = '/media/';

    /** Da incrementare a ogni modifica di HTACCESS (e nella sua prima riga). */
    public const HTACCESS_VERSION = 2;

    public const HTACCESS = <<<'HTACCESS'
        # Generato da MyCms (M6), versione 2: nella cartella dei media non si esegue codice.
        # MyCms aggiorna questo file: per conservare modifiche a mano, togli la prima riga.
        Options -Indexes -ExecCGI
        <IfModule mod_mime.c>
            RemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar .pht .cgi .pl .py .sh
            RemoveType .php .phtml .php3 .php4 .php5 .php7 .php8 .phar .pht
        </IfModule>
        <FilesMatch "(?i)\.(php\d?|phtml|phar|pht|cgi|pl|py|sh|htaccess|user\.ini)$">
            Require all denied
        </FilesMatch>
        <IfModule mod_rewrite.c>
            RewriteEngine On
            RewriteRule (^|/)\. - [F,L]
            RewriteCond %{REQUEST_FILENAME} !-f
            RewriteRule ^ - [R=404,L]
        </IfModule>
        <IfModule mod_expires.c>
            ExpiresActive On
            ExpiresDefault "access plus 1 year"
        </IfModule>

        HTACCESS;

    private string $root;

    public function __construct(Config $config, PublicPath $publicPath, private Clock $clock)
    {
        $this->root = $config->mediaPath($publicPath->path);
    }

    public function root(): string
    {
        return $this->root;
    }

    /**
     * Crea la cartella di un nuovo media e ne restituisce il path relativo ("2026/11/<uuid>").
     */
    public function createDirectory(): string
    {
        $this->ensureRoot();
        $relative = $this->clock->now()->format('Y/m') . '/' . self::uuid();
        $dir = $this->root . '/' . $relative;
        if (!@mkdir($dir, 0o755, true) && !is_dir($dir)) {
            throw new RuntimeException("Impossibile creare la cartella {$dir}: controlla i permessi di media/.");
        }

        return $relative;
    }

    public function absolute(string $relative): string
    {
        return $this->root . '/' . $relative;
    }

    /** URL relativo alla cartella di installazione, es. "/media/2026/11/<uuid>/thumb.webp". */
    public function url(string $relative, string $file): string
    {
        return self::URL_PREFIX . $relative . '/' . $file;
    }

    /** Elimina la cartella di un media con i suoi file (solo cartelle nel formato YYYY/MM/uuid). */
    public function deleteDirectory(string $relative): void
    {
        if (preg_match('#^\d{4}/\d{2}/[a-f0-9-]{36}$#', $relative) !== 1) {
            return;
        }
        $dir = $this->absolute($relative);
        foreach (glob($dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($dir);
    }

    /**
     * Scrive il .htaccess se manca o se è di una versione precedente dell'app.
     *
     * @return bool true se il file è stato scritto
     */
    public function refreshHtaccess(): bool
    {
        if (!is_dir($this->root)) {
            return false;
        }
        $htaccess = $this->root . '/.htaccess';
        if (is_file($htaccess)) {
            $current = (string) @file_get_contents($htaccess);
            // La prima versione non aveva il numero.
            if (preg_match('/\A# Generato da MyCms \(M6\)(?:, versione (\d+))?/', $current, $m) !== 1
                || (int) ($m[1] ?? 1) >= self::HTACCESS_VERSION) {
                return false;
            }
        }

        return @file_put_contents($htaccess, self::HTACCESS) !== false;
    }

    private function ensureRoot(): void
    {
        if (!is_dir($this->root) && !@mkdir($this->root, 0o755, true) && !is_dir($this->root)) {
            throw new RuntimeException("Impossibile creare la cartella dei media {$this->root}.");
        }
        $this->refreshHtaccess();
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr((\ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = \chr((\ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
