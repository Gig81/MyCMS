<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Database;

use MyCms\Config;
use MyCms\Infrastructure\Cache\ContentCache;
use Phinx\Config\Config as PhinxConfig;
use Phinx\Migration\Manager;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Applica le migrazioni Phinx sulla connessione dell'app: usato dalla CLI (bin/mycms migrate),
 * dall'endpoint POST /api/admin/system/migrate e dai test di integrazione.
 */
final readonly class Migrator
{
    private const TABLE = 'phinxlog';

    public function __construct(
        private Database $db,
        private ConnectionFactory $connections,
        private Config $config,
        private ContentCache $cache,
    ) {}

    /** true se almeno una migrazione è stata applicata (esiste la tabella di Phinx). */
    public function isInstalled(): bool
    {
        return $this->tableExists();
    }

    /**
     * true se ci sono migrazioni da applicare: il codice è più nuovo dello schema del database
     * (zip di una nuova versione caricato, migrazioni non ancora lanciate dal pannello).
     */
    public function hasPending(): bool
    {
        return array_any($this->status(), static fn(array $m): bool => !$m['applied']);
    }

    /**
     * @return list<array{version: string, name: string, applied: bool}>
     */
    public function status(): array
    {
        $applied = $this->appliedVersions();
        $status = [];
        foreach ($this->availableMigrations() as [$version, $name]) {
            $status[] = ['version' => $version, 'name' => $name, 'applied' => \in_array($version, $applied, true)];
        }

        return $status;
    }

    /**
     * Applica le migrazioni mancanti.
     *
     * @return list<string> nomi delle migrazioni applicate
     */
    public function migrate(): array
    {
        $pending = array_values(array_map(
            static fn(array $m): string => $m['name'],
            array_filter($this->status(), static fn(array $m): bool => !$m['applied']),
        ));
        if ($pending === []) {
            return [];
        }

        $output = new BufferedOutput();
        $manager = new Manager($this->phinxConfig(), new ArrayInput([]), $output);
        $manager->migrate('app');
        // I dati in cache possono avere la forma del vecchio schema: si ricalcolano dal database.
        $this->cache->clear();

        return $pending;
    }

    private function phinxConfig(): PhinxConfig
    {
        return new PhinxConfig([
            'paths' => ['migrations' => $this->config->appRoot . '/migrations'],
            'environments' => [
                'default_migration_table' => self::TABLE,
                'default_environment' => 'app',
                'app' => [
                    'name' => $this->connections->databaseName(),
                    'connection' => $this->db->pdo(),
                ],
            ],
            'version_order' => 'creation',
        ]);
    }

    /**
     * Versioni come stringhe: usate come chiavi di array diventerebbero interi.
     *
     * @return list<array{0: string, 1: string}> [versione, nome leggibile], in ordine di versione
     */
    private function availableMigrations(): array
    {
        $migrations = [];
        foreach (glob($this->config->appRoot . '/migrations/*.php') ?: [] as $file) {
            if (preg_match('/^(\d{14})_(\w+)\.php$/', basename($file), $m) === 1) {
                $migrations[] = [$m[1], $m[2]];
            }
        }
        usort($migrations, static fn(array $a, array $b): int => strcmp($a[0], $b[0]));

        return $migrations;
    }

    /**
     * @return list<string>
     */
    private function appliedVersions(): array
    {
        if (!$this->tableExists()) {
            return [];
        }

        return array_map(static fn(array $row): string => (string) $row['version'], $this->db->fetchAll('SELECT version FROM ' . self::TABLE));
    }

    private function tableExists(): bool
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [self::TABLE],
        ) > 0;
    }
}
