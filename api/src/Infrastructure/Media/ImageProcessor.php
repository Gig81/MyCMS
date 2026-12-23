<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Media;

use GdImage;
use MyCms\Application\Exception\ApiException;
use MyCms\Application\Exception\ValidationException;
use MyCms\Domain\Media\Media;

/**
 * Validazione e ricodifica delle immagini con GD (M1, M3, M4).
 *
 * - Formati: JPEG, PNG, GIF, WebP, riconosciuti dal contenuto (fileinfo), con estensione coerente.
 * - Al massimo 2560 × 2560 pixel (il client ridimensiona prima dell'upload, M2): limita la memoria.
 * - L'immagine viene sempre ricodificata: i metadati (EXIF, GPS, commenti) non sopravvivono e
 *   l'orientamento EXIF viene applicato ai pixel. Di una GIF animata resta il primo fotogramma.
 * - Varianti: original (ricodificato) e thumb 400, medium 1024, large 2048 px sul lato lungo, nel formato
 *   originale e in WebP. thumb c'è sempre; medium e large solo se il lato lungo supera 1024 px, e large è
 *   larga al più quanto l'originale (niente ingrandimenti).
 *
 * Le immagini GD si elaborano una alla volta e vengono liberate subito (§3: 256M di memoria).
 *
 * @phpstan-type Variant array{width: int, height: int, files: array<string, string>}
 * @phpstan-type Result array{mime: string, width: int, height: int, bytes: int, variants: array<string, Variant>}
 */
final class ImageProcessor
{
    public const MAX_PIXELS = 2560 * 2560;
    public const MAX_SIDE = 4096;
    public const VARIANTS = ['thumb' => 400, 'medium' => 1024, 'large' => 2048];

    /** MIME => [estensione di uscita, estensioni ammesse in ingresso]. */
    public const FORMATS = [
        'image/jpeg' => ['jpg', ['jpg', 'jpeg', 'jpe']],
        'image/png' => ['png', ['png']],
        'image/gif' => ['gif', ['gif']],
        'image/webp' => ['webp', ['webp']],
    ];

    private const JPEG_QUALITY = 85;
    private const WEBP_QUALITY = 80;
    private const PNG_COMPRESSION = 6;
    /** Byte stimati per pixel di un'immagine truecolor in GD, con margine. */
    private const BYTES_PER_PIXEL = 5;

    /**
     * Controlla il file caricato e restituisce MIME, larghezza e altezza originali.
     *
     * @return array{0: string, 1: int, 2: int}
     *
     * @throws ValidationException
     */
    public function inspect(string $path, string $originalName): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!\is_string($mime) || !isset(self::FORMATS[$mime])) {
            throw ValidationException::field('file', 'Formato non ammesso: sono accettate solo immagini JPEG, PNG, GIF e WebP.');
        }
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!\in_array($extension, self::FORMATS[$mime][1], true)) {
            throw ValidationException::field('file', "L'estensione del file non corrisponde al contenuto ({$mime}).");
        }
        $size = @getimagesize($path);
        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw ValidationException::field('file', 'Immagine danneggiata o non leggibile.');
        }
        [$width, $height] = $size;
        if ($width * $height > self::MAX_PIXELS || max($width, $height) > self::MAX_SIDE) {
            throw ValidationException::field('file', "Immagine troppo grande ({$width} × {$height} px): ridimensionala a 2560 px sul lato lungo.");
        }

        return [$mime, $width, $height];
    }

    /**
     * Ricodifica l'immagine e scrive original e varianti in $targetDir (che deve esistere).
     *
     * @return Result
     *
     * @throws ValidationException|ApiException
     */
    public function process(string $path, string $originalName, string $targetDir): array
    {
        [$mime, $width, $height] = $this->inspect($path, $originalName);
        $this->assertMemory($width, $height);

        $image = $this->load($path, $mime);
        try {
            if ($mime === 'image/jpeg') {
                $image = $this->applyOrientation($image, $path);
            }
            $width = imagesx($image);
            $height = imagesy($image);
            $extension = self::FORMATS[$mime][0];

            $variants = [];
            $file = "original.{$extension}";
            $this->save($image, $mime, $targetDir . '/' . $file);
            $variants['original'] = ['width' => $width, 'height' => $height, 'files' => [$extension => $file]];
            $bytes = (int) filesize($targetDir . '/' . $file);

            foreach (self::variantNames($width, $height) as $name) {
                $variants[$name] = $this->writeVariant($image, $mime, $name, $targetDir);
            }
        } finally {
            imagedestroy($image);
        }

        return ['mime' => $mime, 'width' => $width, 'height' => $height, 'bytes' => $bytes, 'variants' => $variants];
    }

    /**
     * Varianti previste per un'immagine di queste dimensioni (original esclusa).
     *
     * @return list<string>
     */
    public static function variantNames(int $width, int $height): array
    {
        return max($width, $height) > self::VARIANTS['medium'] ? ['thumb', 'medium', 'large'] : ['thumb'];
    }

    /**
     * Varianti previste che un'immagine già caricata non ha.
     *
     * @return list<string>
     */
    public static function missingVariants(Media $media): array
    {
        if (!isset(self::FORMATS[$media->mime], $media->variants['original'])) {
            return [];
        }

        return array_values(array_diff(self::variantNames($media->width, $media->height), array_keys($media->variants)));
    }

    /**
     * Genera dal file originale le varianti mancanti e restituisce tutte le varianti del media.
     *
     * @return array<string, Variant>
     *
     * @throws ValidationException|ApiException
     */
    public function completeVariants(string $dir, Media $media): array
    {
        $variants = $media->variants;
        $path = $dir . '/' . (array_values($variants['original']['files'] ?? [])[0] ?? '');
        if (!is_file($path)) {
            throw new \RuntimeException("File originale mancante: {$path}");
        }
        $this->assertMemory($media->width, $media->height);
        // L'originale è già stato ricodificato e orientato al caricamento.
        $image = $this->load($path, $media->mime);
        try {
            foreach (self::missingVariants($media) as $name) {
                $variants[$name] = $this->writeVariant($image, $media->mime, $name, $dir);
            }
        } finally {
            imagedestroy($image);
        }

        return $variants;
    }

    /**
     * Ridimensiona e salva una variante nel formato originale e in WebP.
     *
     * @return Variant
     */
    private function writeVariant(GdImage $source, string $mime, string $name, string $targetDir): array
    {
        [$width, $height] = self::fit(imagesx($source), imagesy($source), self::VARIANTS[$name]);
        $resized = $this->resize($source, $width, $height);
        try {
            $files = [];
            foreach (array_unique([$mime, 'image/webp']) as $format) {
                $ext = self::FORMATS[$format][0];
                $this->save($resized, $format, "{$targetDir}/{$name}.{$ext}");
                $files[$ext] = "{$name}.{$ext}";
            }
        } finally {
            imagedestroy($resized);
        }

        return ['width' => $width, 'height' => $height, 'files' => $files];
    }

    /**
     * Dimensioni che stanno in un quadrato di lato $side senza ingrandire.
     *
     * @return array{0: int, 1: int}
     */
    public static function fit(int $width, int $height, int $side): array
    {
        $scale = min(1.0, $side / max($width, $height));

        return [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
    }

    /** Errore gestito (M4) invece di un fatal error per memoria esaurita. */
    private function assertMemory(int $width, int $height): void
    {
        $limit = self::memoryLimit();
        if ($limit === null) {
            return;
        }
        // Sorgente + copia ridimensionata più grande (in pratica fino a due volte la sorgente).
        $needed = $width * $height * self::BYTES_PER_PIXEL * 2;
        if (memory_get_usage(true) + $needed > $limit * 0.9) {
            throw new ApiException(422, 'insufficient-memory', 'Memoria insufficiente', 'Memoria del server insufficiente per elaborare questa immagine: riducine le dimensioni.');
        }
    }

    private static function memoryLimit(): ?int
    {
        $value = trim((string) ini_get('memory_limit'));
        if ($value === '' || $value === '-1') {
            return null;
        }
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private function load(string $path, string $mime): GdImage
    {
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/gif' => @imagecreatefromgif($path),
            'image/webp' => @imagecreatefromwebp($path),
            default => false,
        };
        if (!$image instanceof GdImage) {
            throw ValidationException::field('file', 'Immagine danneggiata o non leggibile.');
        }
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    /** Applica l'orientamento EXIF (fotocamere e telefoni salvano i pixel ruotati e un'etichetta). */
    private function applyOrientation(GdImage $image, string $path): GdImage
    {
        $exif = \function_exists('exif_read_data') ? @exif_read_data($path, 'IFD0') : false;
        $orientation = \is_array($exif) && \is_int($exif['Orientation'] ?? null) ? $exif['Orientation'] : 1;
        if ($orientation < 2 || $orientation > 8) {
            return $image;
        }
        if (\in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => 270, // imagerotate ruota in senso antiorario
            7, 8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }
        $rotated = imagerotate($image, $angle, 0);
        if (!$rotated instanceof GdImage) {
            return $image;
        }
        imagedestroy($image);

        return $rotated;
    }

    private function resize(GdImage $source, int $width, int $height): GdImage
    {
        $target = imagecreatetruecolor(max(1, $width), max(1, $height));
        if (!$target instanceof GdImage) {
            throw new \RuntimeException('Impossibile creare l\'immagine ridimensionata.');
        }
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, (int) imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        return $target;
    }

    private function save(GdImage $image, string $mime, string $file): void
    {
        $ok = match ($mime) {
            'image/jpeg' => imageinterlace($image, true) !== false && imagejpeg($image, $file, self::JPEG_QUALITY),
            'image/png' => imagepng($image, $file, self::PNG_COMPRESSION),
            'image/gif' => imagegif($image, $file),
            'image/webp' => imagewebp($image, $file, self::WEBP_QUALITY),
            default => false,
        };
        if (!$ok || !is_file($file)) {
            throw new \RuntimeException("Impossibile scrivere {$file}.");
        }
    }
}
