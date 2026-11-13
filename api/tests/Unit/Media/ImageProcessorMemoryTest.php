<?php

declare(strict_types=1);

namespace MyCms\Tests\Unit\Media;

use MyCms\Tests\Support\TestImages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Criterio di F3: un'immagine di 2560 px si elabora con il limite di produzione (256M), e con un
 * limite troppo basso l'errore è gestito (M4) invece di un fatal error.
 */
final class ImageProcessorMemoryTest extends TestCase
{
    /**
     * @return array{0: int, 1: string}
     */
    private static function runIsolated(string $file, string $memoryLimit): array
    {
        $target = sys_get_temp_dir() . '/mycms-memory-' . bin2hex(random_bytes(4));
        mkdir($target);
        $command = escapeshellarg(PHP_BINARY) . ' -d memory_limit=' . $memoryLimit . ' '
            . escapeshellarg(\dirname(__DIR__, 2) . '/Support/process-image.php') . ' '
            . escapeshellarg($file) . ' ' . escapeshellarg($target) . ' 2>&1';
        exec($command, $output, $exit);
        array_map('unlink', glob($target . '/*') ?: []);
        rmdir($target);

        return [$exit, implode("\n", $output)];
    }

    /**
     * @return iterable<string, array{'jpeg'|'png'|'webp', string}>
     */
    public static function formats(): iterable
    {
        yield 'jpeg' => ['jpeg', 'jpg'];
        yield 'png con trasparenza' => ['png', 'png'];
        yield 'webp' => ['webp', 'webp'];
    }

    /**
     * @param 'jpeg'|'png'|'webp' $format
     */
    #[Test]
    #[DataProvider('formats')]
    public function unaFotoDa2560PxStaNei256M(string $format, string $extension): void
    {
        $file = TestImages::create($format, 2560, 2560, "grande-2560.{$extension}", alpha: $format === 'png');

        [$exit, $output] = self::runIsolated($file, '256M');

        self::assertSame(0, $exit, $output);
        $peak = (int) $output;
        self::assertGreaterThan(0, $peak, $output);
        self::assertLessThan(256 * 1024 * 1024, $peak);
        fwrite(STDERR, \sprintf("\n  picco di memoria %s 2560×2560: %.0f MB", $format, $peak / 1024 / 1024));
    }

    #[Test]
    public function memoriaInsufficienteDaUnErroreGestito(): void
    {
        $file = TestImages::create('jpeg', 2560, 2560, 'grande-poca-memoria.jpg');

        [$exit, $output] = self::runIsolated($file, '48M');

        self::assertSame(2, $exit, $output);
        self::assertSame('ERRORE insufficient-memory', $output);
    }
}
