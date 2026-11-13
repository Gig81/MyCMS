<?php

declare(strict_types=1);

// Crea uno zip di una cartella (con i file nascosti) usando ZipArchive: non serve il comando zip.
// Uso: php zip.php <cartella> <file.zip>

[, $source, $target] = $argv + [null, '', ''];
$source = rtrim((string) realpath((string) $source), '/');
if ($source === '' || !is_dir($source) || $target === '') {
    fwrite(STDERR, "Uso: php zip.php <cartella> <file.zip>\n");
    exit(1);
}

$zip = new ZipArchive();
if ($zip->open((string) $target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Impossibile creare {$target}\n");
    exit(1);
}
$base = basename($source);
$zip->addEmptyDir($base);
$items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
foreach ($items as $item) {
    \assert($item instanceof SplFileInfo);
    $name = $base . '/' . substr($item->getPathname(), \strlen($source) + 1);
    if ($item->isDir()) {
        $zip->addEmptyDir($name);
    } else {
        $zip->addFile($item->getPathname(), $name);
    }
}
$zip->close();
