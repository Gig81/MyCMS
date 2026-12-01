<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use DateTimeImmutable;
use MyCms\Infrastructure\Database\Database;

/**
 * Tabelle del contatore visite (P22): `visit_log` (visite già contate oggi), `visit_counters` (pagine
 * diverse dagli articoli e totale "site") e `visit_countries`. Le visite degli articoli sono in
 * `articles.hits` (ArticleRepository).
 */
final readonly class VisitRepository
{
    public function __construct(private Database $db) {}

    /** Registra la visita del giorno: true se è la prima del visitatore per quel soggetto. */
    public function logOnce(string $day, string $visitor, string $subject): bool
    {
        return $this->db->execute(
            'INSERT IGNORE INTO visit_log (day, visitor, subject) VALUES (?, ?, ?)',
            [$day, $visitor, $subject],
        ) === 1;
    }

    public function increment(string $subject, DateTimeImmutable $now): void
    {
        $this->db->execute(
            'INSERT INTO visit_counters (subject, hits, updated_at) VALUES (:s, 1, :t1) AS new
             ON DUPLICATE KEY UPDATE hits = visit_counters.hits + 1, updated_at = new.updated_at',
            ['s' => $subject, 't1' => Dates::toDb($now)],
        );
    }

    public function incrementCountry(string $country): void
    {
        $this->db->execute(
            'INSERT INTO visit_countries (country, hits) VALUES (?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1',
            [$country],
        );
    }

    public function hits(string $subject): int
    {
        return (int) $this->db->fetchValue('SELECT hits FROM visit_counters WHERE subject = ?', [$subject]);
    }

    public function resetAt(string $subject): ?DateTimeImmutable
    {
        return Dates::fromDb($this->db->fetchValue('SELECT reset_at FROM visit_counters WHERE subject = ?', [$subject]));
    }

    /**
     * Paesi per numero di visitatori, dal più frequente.
     *
     * @return list<array{country: string, hits: int}>
     */
    public function countries(int $limit): array
    {
        return array_map(
            static fn(array $row): array => ['country' => Row::string($row, 'country'), 'hits' => Row::int($row, 'hits')],
            $this->db->fetchAll('SELECT country, hits FROM visit_countries WHERE hits > 0 ORDER BY hits DESC, country LIMIT :limit', ['limit' => $limit]),
        );
    }

    /**
     * Contatori delle pagine (escluso il totale del sito), dal più alto.
     *
     * @return list<array{subject: string, hits: int}>
     */
    public function counters(): array
    {
        return array_map(
            static fn(array $row): array => ['subject' => Row::string($row, 'subject'), 'hits' => Row::int($row, 'hits')],
            $this->db->fetchAll("SELECT subject, hits FROM visit_counters WHERE subject <> 'site' AND hits > 0 ORDER BY hits DESC, subject"),
        );
    }

    /**
     * Articoli con almeno una visita (non nel cestino), dal più visto.
     *
     * @return list<array{id: int, title: string, slug: string, category_id: int, hits: int}>
     */
    public function articleCounters(int $limit): array
    {
        return array_map(
            static fn(array $row): array => [
                'id' => Row::int($row, 'id'), 'title' => Row::string($row, 'title'), 'slug' => Row::string($row, 'slug'),
                'category_id' => Row::int($row, 'category_id'), 'hits' => Row::int($row, 'hits'),
            ],
            $this->db->fetchAll(
                "SELECT id, title, slug, category_id, hits FROM articles WHERE hits > 0 AND status <> 'trashed' ORDER BY hits DESC, id LIMIT :limit",
                ['limit' => $limit],
            ),
        );
    }

    /** Azzera un contatore di pagina o il totale del sito. */
    public function reset(string $subject, DateTimeImmutable $now): void
    {
        $this->db->execute(
            'INSERT INTO visit_counters (subject, hits, reset_at, updated_at) VALUES (:s, 0, :t1, :t2) AS new
             ON DUPLICATE KEY UPDATE hits = 0, reset_at = new.reset_at, updated_at = new.updated_at',
            ['s' => $subject, 't1' => Dates::toDb($now), 't2' => Dates::toDb($now)],
        );
    }

    public function resetArticle(int $id): void
    {
        $this->db->execute('UPDATE articles SET hits = 0 WHERE id = ?', [$id]);
    }

    /** Azzera tutto: articoli, pagine, totale del sito, paesi e visite del giorno. */
    public function resetAll(DateTimeImmutable $now): void
    {
        $this->db->execute('UPDATE articles SET hits = 0 WHERE hits <> 0');
        $this->db->execute('DELETE FROM visit_counters');
        $this->db->execute('DELETE FROM visit_countries');
        $this->db->execute('DELETE FROM visit_log');
        $this->reset('site', $now);
    }

    public function resetCountries(): void
    {
        $this->db->execute('DELETE FROM visit_countries');
    }
}
