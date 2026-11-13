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
 * e imposta la cache di 30 giorni (§9.2): viene scritto alla prima creazione se manca.
 */
final readonly class MediaStorage
{
    public const URL_PREFIX = '/media/';

    public const HTACCESS = <<<'HTACCESS'
        # Generato da MyCms (M6): nella cartella dei media non si esegue codice.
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
            ExpiresDefault "access plus 30 days"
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

    private function ensureRoot(): void
    {
        if (!is_dir($this->root) && !@mkdir($this->root, 0o755, true) && !is_dir($this->root)) {
            throw new RuntimeException("Impossibile creare la cartella dei media {$this->root}.");
        }
        $htaccess = $this->root . '/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, self::HTACCESS);
        }
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr((\ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = \chr((\ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
