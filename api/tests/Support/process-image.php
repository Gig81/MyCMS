<?php

declare(strict_types=1);

// Elabora un'immagine con ImageProcessor in un processo separato, per misurare la memoria con il
// limite di produzione (php -d memory_limit=256M). Uso: process-image.php <file> <cartella di uscita>.
// Stampa il picco di memoria in byte, oppure "ERRORE <tipo>" con codice di uscita 2.

require __DIR__ . '/../../vendor/autoload.php';

use MyCms\Application\Exception\ApiException;
use MyCms\Infrastructure\Media\ImageProcessor;

[, $file, $target] = $argv + [null, '', ''];
try {
    (new ImageProcessor())->process((string) $file, basename((string) $file), (string) $target);
} catch (ApiException $e) {
    echo 'ERRORE ' . $e->type;
    exit(2);
}
echo memory_get_peak_usage(true);
