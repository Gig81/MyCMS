<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Audio/video, colonna destra per contenuto e contatore visite (§5, P19–P22, A18–A20).
 *
 * Solo modifiche additive (§12): nuovi valori in coda all'ENUM dei blocchi, colonne JSON facoltative,
 * tabelle nuove. Il codice della versione precedente ignora colonne e tabelle; i blocchi dei tipi nuovi
 * vanno eliminati prima di un eventuale rollback (docs/03).
 */
final class MediaWidgetsVisits extends AbstractMigration
{
    private const TABLE_OPTIONS = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    public function up(): void
    {
        $this->execute("ALTER TABLE blocks MODIFY type ENUM('html','latest_articles','login','social_links','iframe','audio','video','image','gallery','visit_counter') NOT NULL");
        $this->execute('ALTER TABLE articles ADD COLUMN sidebar JSON NULL');
        $this->execute('ALTER TABLE menu_items ADD COLUMN sidebar JSON NULL');

        // Contatori delle pagine diverse dagli articoli (che usano articles.hits) e del sito ("site").
        $this->execute(<<<'SQL'
            CREATE TABLE visit_counters (
                subject VARCHAR(64) NOT NULL,
                hits INT UNSIGNED NOT NULL DEFAULT 0,
                reset_at DATETIME NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (subject)
            )
            SQL . ' ' . self::TABLE_OPTIONS);
        // Visite già contate oggi: hash giornaliero del visitatore (mai l'IP), cancellate dopo 2 giorni.
        $this->execute(<<<'SQL'
            CREATE TABLE visit_log (
                day DATE NOT NULL,
                visitor BINARY(16) NOT NULL,
                subject VARCHAR(64) NOT NULL,
                PRIMARY KEY (day, visitor, subject)
            )
            SQL . ' ' . self::TABLE_OPTIONS);
        $this->execute(<<<'SQL'
            CREATE TABLE visit_countries (
                country CHAR(2) NOT NULL,
                hits INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (country)
            )
            SQL . ' ' . self::TABLE_OPTIONS);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS visit_countries');
        $this->execute('DROP TABLE IF EXISTS visit_log');
        $this->execute('DROP TABLE IF EXISTS visit_counters');
        $this->execute('ALTER TABLE menu_items DROP COLUMN sidebar');
        $this->execute('ALTER TABLE articles DROP COLUMN sidebar');
        $this->execute("DELETE FROM blocks WHERE type IN ('iframe','audio','video','image','gallery','visit_counter')");
        $this->execute("ALTER TABLE blocks MODIFY type ENUM('html','latest_articles','login','social_links') NOT NULL");
    }
}
