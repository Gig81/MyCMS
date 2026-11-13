<?php

declare(strict_types=1);

namespace MyCms\Application\Media;

use MyCms\Application\Content\ContentChanges;
use MyCms\Application\Exception\ApiException;
use MyCms\Application\Exception\ValidationException;
use MyCms\Domain\Clock;
use MyCms\Domain\Media\Media;
use MyCms\Infrastructure\Media\ImageProcessor;
use MyCms\Infrastructure\Media\MediaStorage;
use MyCms\Infrastructure\Persistence\AlbumRepository;
use MyCms\Infrastructure\Persistence\MediaRepository;
use Throwable;

/**
 * Media library (A9): upload di un'immagine per richiesta (M2), modifica dell'alt, eliminazione
 * bloccata se il media è in uso. Un upload può aggiungere la foto direttamente a un album (A10).
 */
final readonly class MediaService
{
    public const MAX_BYTES = 15 * 1024 * 1024;
    public const ALT_MAX = 500;

    public function __construct(
        private MediaRepository $media,
        private AlbumRepository $albums,
        private ImageProcessor $processor,
        private MediaStorage $storage,
        private ContentChanges $changes,
        private Clock $clock,
    ) {}

    /**
     * @param string $path         file temporaneo caricato
     * @param string $originalName nome del file sul computer dell'utente (solo per il DB e l'estensione)
     */
    public function upload(string $path, string $originalName, int $size, string $alt, ?int $albumId, ?int $actorId): Media
    {
        if ($size <= 0 || !is_file($path)) {
            throw ValidationException::field('file', 'File vuoto o mancante.');
        }
        if ($size > self::MAX_BYTES) {
            throw ValidationException::field('file', 'File troppo grande (al massimo 15 MB).');
        }
        if ($albumId !== null && $this->albums->find($albumId) === null) {
            throw ValidationException::field('album_id', 'Album inesistente.');
        }
        $originalName = self::cleanName($originalName);
        $this->processor->inspect($path, $originalName);

        $relative = $this->storage->createDirectory();
        try {
            $result = $this->processor->process($path, $originalName, $this->storage->absolute($relative));
            $id = $this->changes->apply($actorId, 'upload', 'media', function () use ($relative, $originalName, $result, $alt, $actorId, $albumId): int {
                $id = $this->media->insert([
                    'storage_path' => $relative,
                    'original_name' => $originalName,
                    'mime' => $result['mime'],
                    'width' => $result['width'],
                    'height' => $result['height'],
                    'bytes' => $result['bytes'],
                    'variants' => json_encode($result['variants'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                    'alt' => $alt,
                    'uploaded_by' => $actorId,
                ], $this->clock->now());
                if ($albumId !== null) {
                    $this->albums->appendPhoto($albumId, $id, $this->clock->now());
                }

                return $id;
            });
        } catch (Throwable $e) {
            $this->storage->deleteDirectory($relative);
            throw $e;
        }

        return $this->get($id);
    }

    public function updateAlt(int $id, string $alt, ?int $actorId): Media
    {
        $media = $this->get($id);
        $this->changes->apply($actorId, 'update', 'media', function () use ($media, $alt): int {
            $this->media->updateAlt($media->id, $alt, $this->clock->now());

            return $media->id;
        });

        return $this->get($id);
    }

    public function delete(int $id, ?int $actorId): void
    {
        $media = $this->get($id);
        if ($this->media->isUsed($media->id)) {
            throw ApiException::conflict('in-use', 'L\'immagine è usata in articoli, blocchi, impostazioni o album: rimuovila da lì prima di eliminarla.');
        }
        $this->changes->apply($actorId, 'delete', 'media', function () use ($media): int {
            $this->media->delete($media->id);

            return $media->id;
        });
        $this->storage->deleteDirectory($media->storagePath);
    }

    public function get(int $id): Media
    {
        return $this->media->find($id) ?? throw ApiException::notFound('Immagine non trovata.');
    }

    /** Nome originale senza percorso né caratteri di controllo (serve solo come etichetta). */
    public static function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $name);
        if (preg_match('//u', $name) !== 1) {
            $name = (string) mb_convert_encoding($name, 'UTF-8', 'ISO-8859-1');
        }
        $name = trim($name);

        return mb_substr($name !== '' ? $name : 'immagine', 0, 255);
    }
}
