<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Media;

use MyCms\Application\Exception\ValidationException;
use RuntimeException;

/**
 * File audio e video della media library (M7). Non c'è modo di ricodificarli sull'hosting (niente
 * ffmpeg): il tipo è verificato con fileinfo, l'estensione deve essere coerente e il file viene salvato
 * così com'è come "original.<ext>". I browser li riproducono direttamente (Apache serve le richieste
 * Range per lo scorrimento).
 */
final class AvFileInspector
{
    /** Estensione => [MIME salvato, MIME riconosciuti da fileinfo]. */
    public const FORMATS = [
        'mp3' => ['audio/mpeg', ['audio/mpeg', 'audio/mp3', 'audio/x-mp3', 'audio/mpeg3']],
        'wav' => ['audio/wav', ['audio/wav', 'audio/x-wav', 'audio/vnd.wave', 'audio/wave']],
        'ogg' => ['audio/ogg', ['audio/ogg', 'application/ogg']],
        'oga' => ['audio/ogg', ['audio/ogg', 'application/ogg']],
        'm4a' => ['audio/mp4', ['audio/mp4', 'audio/x-m4a', 'audio/m4a', 'video/mp4']],
        'aac' => ['audio/aac', ['audio/aac', 'audio/x-aac', 'audio/x-hx-aac-adts']],
        'flac' => ['audio/flac', ['audio/flac', 'audio/x-flac']],
        'mp4' => ['video/mp4', ['video/mp4', 'application/mp4', 'video/x-m4v']],
        'm4v' => ['video/mp4', ['video/mp4', 'video/x-m4v']],
        'webm' => ['video/webm', ['video/webm', 'audio/webm']],
    ];

    /** MIME riconosciuti da fileinfo che indicano un file audio o video (per scegliere il percorso di upload). */
    public static function isAvMime(string $mime): bool
    {
        foreach (self::FORMATS as [, $detected]) {
            if (\in_array($mime, $detected, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{0: string, 1: string} MIME da salvare ed estensione del file
     *
     * @throws ValidationException
     */
    public function inspect(string $path, string $originalName): array
    {
        $detected = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $format = self::FORMATS[$extension] ?? null;
        if (!\is_string($detected) || $format === null || !\in_array($detected, $format[1], true)) {
            if (\is_string($detected) && self::isAvMime($detected)) {
                throw ValidationException::field('file', "L'estensione del file non corrisponde al contenuto ({$detected}).");
            }
            throw ValidationException::field('file', 'Formato non ammesso: audio MP3, WAV, OGG, M4A, AAC, FLAC; video MP4, WebM.');
        }
        // Un .webm con sola traccia audio resta audio.
        $mime = $extension === 'webm' && $detected === 'audio/webm' ? 'audio/webm' : $format[0];

        return [$mime, $extension];
    }

    /**
     * Copia il file caricato in $targetDir/original.<ext> e restituisce i dati da salvare.
     *
     * @return array{mime: string, width: int, height: int, bytes: int, variants: array<string, array{width: int, height: int, files: array<string, string>}>}
     */
    public function store(string $path, string $mime, string $extension, string $targetDir): array
    {
        $file = 'original.' . $extension;
        if (!@copy($path, $targetDir . '/' . $file)) {
            throw new RuntimeException("Impossibile salvare il file in {$targetDir}.");
        }

        return [
            'mime' => $mime,
            'width' => 0,
            'height' => 0,
            'bytes' => (int) filesize($targetDir . '/' . $file),
            'variants' => ['original' => ['width' => 0, 'height' => 0, 'files' => [$extension => $file]]],
        ];
    }
}
