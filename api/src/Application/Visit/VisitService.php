<?php

declare(strict_types=1);

namespace MyCms\Application\Visit;

use DateTimeZone;
use MyCms\Application\Content\ContentChanges;
use MyCms\Application\Exception\ValidationException;
use MyCms\Config;
use MyCms\Domain\Clock;
use MyCms\Domain\Visit\VisitSubject;
use MyCms\Infrastructure\Persistence\ArticleRepository;
use MyCms\Infrastructure\Persistence\VisitRepository;
use RuntimeException;

/**
 * Contatore visite (P22, A20).
 *
 * - Una visita vale una volta al giorno (Europe/Rome) per visitatore e pagina: refresh e accessi
 *   ripetuti dallo stesso visitatore non contano. Il visitatore è un hash HMAC di IP e user agent con
 *   il giorno come sale: l'IP non viene salvato e il giorno dopo l'hash non è più collegabile.
 * - Il totale del sito conta i visitatori unici di ogni giorno; i paesi si aggiornano con lo stesso
 *   criterio, dal database GeoIP locale.
 * - La pagina riceve dalla risoluzione un token firmato con il soggetto: si contano solo pagine
 *   realmente risolte, senza interrogare di nuovo il database.
 * - Bot, prefetch e amministratori sono esclusi dal chiamante (VisitController).
 */
final readonly class VisitService
{
    public const TOP_COUNTRIES = 5;

    public function __construct(
        private VisitRepository $visits,
        private ArticleRepository $articles,
        private CountryLookup $countries,
        private ContentChanges $changes,
        private Config $config,
        private Clock $clock,
    ) {}

    /** Token della pagina per POST /api/visits, null senza APP_KEY valida (il contatore non conta). */
    public function token(string $subject): ?string
    {
        try {
            $key = $this->config->appKey();
        } catch (RuntimeException) {
            return null;
        }

        return $subject . '.' . substr(hash_hmac('sha256', 'visit|' . $subject, $key), 0, 24);
    }

    /** Soggetto di un token valido, altrimenti null. */
    public function subjectFromToken(string $token): ?string
    {
        $dot = strrpos($token, '.');
        if ($dot === false) {
            return null;
        }
        $subject = substr($token, 0, $dot);
        $expected = VisitSubject::isValid($subject) ? $this->token($subject) : null;

        return $expected !== null && hash_equals($expected, $token) ? $subject : null;
    }

    /**
     * Registra la visita (se $count) e restituisce i contatori per il pannello del sito.
     *
     * @return array{counted: bool, page: ?int, site: int, countries: list<array{country: string, hits: int}>}
     */
    public function record(string $subject, string $ip, string $userAgent, bool $count): array
    {
        $counted = false;
        if ($count) {
            try {
                $key = $this->config->appKey();
            } catch (RuntimeException) {
                $key = null;
            }
            if ($key !== null) {
                $day = $this->clock->now()->setTimezone(new DateTimeZone($this->config->get('APP_TIMEZONE', 'Europe/Rome')))->format('Y-m-d');
                $visitor = substr(hash_hmac('sha256', $day . '|' . $ip . '|' . $userAgent, $key, true), 0, 16);
                $counted = $this->countOnce($day, $visitor, $subject);
                if ($this->visits->logOnce($day, $visitor, VisitSubject::SITE)) {
                    $this->visits->increment(VisitSubject::SITE, $this->clock->now());
                    $country = $this->countries->country($ip);
                    if ($country !== null) {
                        $this->visits->incrementCountry($country);
                    }
                }
            }
        }

        return ['counted' => $counted, 'page' => $this->hits($subject)] + $this->summary();
    }

    /**
     * Totale del sito e paesi principali.
     *
     * @return array{site: int, countries: list<array{country: string, hits: int}>}
     */
    public function summary(): array
    {
        return [
            'site' => $this->visits->hits(VisitSubject::SITE),
            'countries' => $this->visits->countries(self::TOP_COUNTRIES),
        ];
    }

    public function hits(string $subject): ?int
    {
        $articleId = VisitSubject::articleId($subject);

        return $articleId !== null ? $this->articles->hits($articleId) : $this->visits->hits($subject);
    }

    /**
     * Azzeramento (A20): soggetti indicati ("site" = totale del sito, "countries" = paesi) oppure tutto.
     *
     * @param list<string> $subjects
     */
    public function reset(array $subjects, bool $all, ?int $actorId): void
    {
        foreach ($subjects as $subject) {
            if (!VisitSubject::isValid($subject) && $subject !== VisitSubject::SITE && $subject !== 'countries') {
                throw ValidationException::field('subjects', "Contatore sconosciuto: {$subject}.");
            }
        }
        $this->changes->apply($actorId, $all ? 'reset_all' : 'reset', 'visits', function () use ($subjects, $all): int {
            $now = $this->clock->now();
            if ($all) {
                $this->visits->resetAll($now);

                return 0;
            }
            foreach ($subjects as $subject) {
                $articleId = VisitSubject::articleId($subject);
                match (true) {
                    $articleId !== null => $this->visits->resetArticle($articleId),
                    $subject === 'countries' => $this->visits->resetCountries(),
                    default => $this->visits->reset($subject, $now),
                };
            }

            return 0;
        });
    }

    private function countOnce(string $day, string $visitor, string $subject): bool
    {
        if (!$this->visits->logOnce($day, $visitor, $subject)) {
            return false;
        }
        $articleId = VisitSubject::articleId($subject);
        if ($articleId !== null) {
            $this->articles->incrementHits($articleId);
        } else {
            $this->visits->increment($subject, $this->clock->now());
        }

        return true;
    }
}
