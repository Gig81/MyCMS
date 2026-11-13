<?php

declare(strict_types=1);

namespace MyCms\Tests\Support;

use GdImage;
use RuntimeException;

/**
 * Immagini di prova generate con GD, in una cartella temporanea.
 */
final class TestImages
{
    public static function dir(): string
    {
        $dir = sys_get_temp_dir() . '/mycms-test-images';
        if (!is_dir($dir)) {
            mkdir($dir, 0o777, true);
        }

        return $dir;
    }

    /**
     * @param 'jpeg'|'png'|'gif'|'webp' $format
     */
    public static function create(string $format, int $width, int $height, string $name, bool $alpha = false): string
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        if (!$image instanceof GdImage) {
            throw new RuntimeException('GD non disponibile');
        }
        if ($alpha) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        }
        // Sfumatura a bande e qualche forma: abbastanza dettaglio per file realistici, ma veloce.
        $steps = 32;
        for ($i = 0; $i < $steps; ++$i) {
            $red = max(0, min(255, (int) (255 * $i / $steps)));
            $color = (int) imagecolorallocatealpha($image, $red, 120, 255 - $red, $alpha ? 40 : 0);
            imagefilledrectangle($image, (int) ($width * $i / $steps), 0, (int) ($width * ($i + 1) / $steps), (int) ($height * 0.7), $color);
        }
        imagefilledellipse($image, (int) ($width / 2), (int) ($height * 0.8), (int) ($width / 3), (int) ($height / 5), (int) imagecolorallocate($image, 250, 220, 40));
        // Un segno nell'angolo in alto a sinistra, per verificare le rotazioni.
        imagefilledrectangle($image, 0, 0, max(1, (int) ($width / 10)), max(1, (int) ($height / 10)), (int) imagecolorallocate($image, 255, 0, 0));

        $file = self::dir() . '/' . $name;
        $ok = match ($format) {
            'jpeg' => imagejpeg($image, $file, 90),
            'png' => imagepng($image, $file),
            'gif' => imagegif($image, $file),
            'webp' => imagewebp($image, $file, 90),
        };
        imagedestroy($image);
        if (!$ok) {
            throw new RuntimeException("Impossibile creare {$file}");
        }

        return $file;
    }

    public static function text(string $contents, string $name): string
    {
        $file = self::dir() . '/' . $name;
        file_put_contents($file, $contents);

        return $file;
    }

    /**
     * JPEG con un blocco EXIF che contiene l'orientamento (6 = ruotare di 90° in senso orario) e una
     * latitudine GPS, come quelli scattati con un telefono.
     */
    public static function jpegWithExif(int $width, int $height, string $name, int $orientation = 6): string
    {
        $file = self::create('jpeg', $width, $height, $name);
        $jpeg = (string) file_get_contents($file);

        // TIFF little endian: IFD0 con Orientation e puntatore all'IFD GPS; IFD GPS con GPSLatitudeRef.
        $ifd0Offset = 8;
        $gpsOffset = $ifd0Offset + 2 + 2 * 12 + 4;
        $tiff = 'II' . pack('v', 42) . pack('V', $ifd0Offset)
            . pack('v', 2)
            . pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
            . pack('vvVV', 0x8825, 4, 1, $gpsOffset)
            . pack('V', 0)
            . pack('v', 1)
            . pack('vvV', 0x0001, 2, 2) . "N\0\0\0"
            . pack('V', 0);
        $payload = "Exif\0\0" . $tiff;
        $app1 = "\xFF\xE1" . pack('n', \strlen($payload) + 2) . $payload;

        file_put_contents($file, substr($jpeg, 0, 2) . $app1 . substr($jpeg, 2));

        return $file;
    }
}
