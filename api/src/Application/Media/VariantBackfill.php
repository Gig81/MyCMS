<?php

declare(strict_types=1);

namespace MyCms\Application\Media;

use MyCms\Application\Content\ContentChanges;
use MyCms\Domain\Clock;
use MyCms\Domain\Media\Media;
use MyCms\Infrastructure\Media\ImageProcessor;
use MyCms\Infrastructure\Media\MediaStorage;
use MyCms\Infrastructure\Persistence\MediaRepository;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Completa le varianti mancanti delle immagini già caricate (M4), a lotti: senza cron né code, il
 * pannello ripete la richiesta finché `remaining` è 0. Una immagine alla volta, entro un budget di tempo.
 */
final readonly class VariantBackfill
{
    public const BUDGET_SECONDS = 5.0;

    public function __construct(
        private MediaRepository $media,
        private ImageProcessor $processor,
        private MediaStorage $storage,
        private ContentChanges $changes,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    /**
     * Il budget conta solo dopo la prima immagine riuscita: ogni richiesta con `remaining` > 0 ne ha
     * completata almeno una, quindi la ripetizione termina anche se qualche immagine non è elaborabile.
     *
     * @return array{processed: int, remaining: int, failed: int}
     */
    public function run(?int $actorId, float $budget = self::BUDGET_SECONDS): array
    {
        $pending = array_values(array_filter($this->media->images(), static fn(Media $m): bool => ImageProcessor::missingVariants($m) !== []));
        $start = $this->time();
        $processed = 0;
        $failed = 0;
        foreach ($pending as $media) {
            if ($processed > 0 && $this->time() - $start >= $budget) {
                break;
            }
            try {
                $variants = $this->processor->completeVariants($this->storage->absolute($media->storagePath), $media);
                $this->media->updateVariants($media->id, $variants, $this->clock->now());
                ++$processed;
            } catch (Throwable $e) {
                ++$failed;
                $this->logger->warning('Varianti dell\'immagine non generate', ['media_id' => $media->id, 'exception' => $e]);
            }
        }
        if ($processed > 0) {
            // Una riga di audit per lotto e cache dei contenuti svuotata.
            $this->changes->apply($actorId, 'variants', 'media', static fn(): int => 0);
        }

        return ['processed' => $processed, 'remaining' => \count($pending) - $processed - $failed, 'failed' => $failed];
    }

    private function time(): float
    {
        return (float) $this->clock->now()->format('U.u');
    }
}
