<?php

declare(strict_types=1);

namespace MyCms\Cli;

use MyCms\Config;
use MyCms\Domain\Clock;
use MyCms\Infrastructure\Database\Database;
use PDO;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Dump SQL di schema e dati (§9.5), senza mysqldump: solo PDO, così funziona ovunque ci sia PHP.
 * Le righe vengono lette una tabella alla volta e scritte a blocchi.
 */
#[AsCommand(name: 'backup:db', description: 'Scrive un dump SQL del database (§9.5)')]
final class BackupDbCommand extends Command
{
    private const ROWS_PER_INSERT = 200;

    public function __construct(
        private readonly Database $db,
        private readonly Config $config,
        private readonly Clock $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'File di destinazione (default: storage/backups/mycms-<data>.sql)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $file = $input->getOption('output');
        if (!\is_string($file) || $file === '') {
            $dir = $this->config->storagePath() . '/backups';
            if (!is_dir($dir) && !mkdir($dir, 0o750, true)) {
                $output->writeln("<error>Impossibile creare {$dir}</error>");

                return self::FAILURE;
            }
            $file = $dir . '/mycms-' . $this->clock->now()->format('Ymd-His') . '.sql';
        }
        $handle = fopen($file, 'wb');
        if ($handle === false) {
            $output->writeln("<error>Impossibile scrivere {$file}</error>");

            return self::FAILURE;
        }

        $pdo = $this->db->pdo();
        fwrite($handle, "-- MyCms backup " . $this->clock->now()->format('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET time_zone = '+00:00';\n\n");
        $tables = array_map(
            static fn(array $row): string => (string) $row['name'],
            $this->db->fetchAll("SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name"),
        );
        foreach ($tables as $table) {
            $create = $this->db->fetch("SHOW CREATE TABLE `{$table}`");
            fwrite($handle, "DROP TABLE IF EXISTS `{$table}`;\n" . (string) ($create['Create Table'] ?? '') . ";\n\n");

            $rows = $pdo->query("SELECT * FROM `{$table}`");
            $batch = [];
            $columns = null;
            while ($rows !== false && ($row = $rows->fetch(PDO::FETCH_ASSOC)) !== false) {
                $columns ??= '(' . implode(', ', array_map(static fn(string $c): string => "`{$c}`", array_keys($row))) . ')';
                $batch[] = '(' . implode(', ', array_map(static fn(mixed $v): string => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)) . ')';
                if (\count($batch) === self::ROWS_PER_INSERT) {
                    fwrite($handle, "INSERT INTO `{$table}` {$columns} VALUES\n" . implode(",\n", $batch) . ";\n");
                    $batch = [];
                }
            }
            if ($batch !== []) {
                fwrite($handle, "INSERT INTO `{$table}` {$columns} VALUES\n" . implode(",\n", $batch) . ";\n");
            }
            fwrite($handle, "\n");
        }
        fwrite($handle, "SET FOREIGN_KEY_CHECKS = 1;\n");
        fclose($handle);

        $output->writeln("Backup scritto in {$file} (" . \count($tables) . ' tabelle).');

        return self::SUCCESS;
    }
}
