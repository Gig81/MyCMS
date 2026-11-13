<?php

declare(strict_types=1);

// Unico front controller: API JSON (/api/*) e shell HTML della SPA per ogni altro path.

// Valori sicuri anche se .user.ini non viene applicato (§3, §9.1).
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header_remove('X-Powered-By');

// La root dell'app (src/, config/, vendor/) dipende dal layout:
// repository → api/; pacchetto con tutto in htdocs → htdocs/app; layout preferito → ../mycms/app (§12).
$appRoot = null;
foreach ([getenv('MYCMS_APP_PATH'), __DIR__ . '/..', __DIR__ . '/app', __DIR__ . '/../mycms/app'] as $candidate) {
    if (\is_string($candidate) && $candidate !== '' && is_file($candidate . '/vendor/autoload.php')) {
        $appRoot = realpath($candidate);
        break;
    }
}

if (!\is_string($appRoot)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Installazione incompleta: cartella dell\'applicazione non trovata.';
    exit;
}

require $appRoot . '/vendor/autoload.php';

try {
    $config = MyCms\Config::load($appRoot);
} catch (MyCms\EnvFileException $e) {
    // Il log di MyCms non è ancora configurato: messaggio chiaro, con riga e nome della variabile ma
    // mai il valore (il messaggio di phpdotenv lo contiene: potrebbe essere una password).
    error_log('MyCms: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $e->getMessage(), "\n";
    exit;
}

// Errori di PHP su file in storage (§9.1), mai a video.
$logDir = $config->storagePath() . '/logs';
if (is_dir($logDir) || @mkdir($logDir, 0o750, true)) {
    ini_set('error_log', $logDir . '/php-error.log');
}

// L'app può stare in una sottocartella del dominio (§8): il prefisso è la cartella di index.php.
$basePath = MyCms\Http\BasePath::fromScriptName(\is_string($_SERVER['SCRIPT_NAME'] ?? null) ? $_SERVER['SCRIPT_NAME'] : '/index.php');

MyCms\Kernel::create($config, __DIR__, $basePath)->run();
