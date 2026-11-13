<?php

declare(strict_types=1);

namespace MyCms\Cli;

use MyCms\Infrastructure\Database\Migrator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'migrate', description: 'Applica le migrazioni del database (S3)')]
final class MigrateCommand extends Command
{
    public function __construct(private readonly Migrator $migrator)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('status', null, InputOption::VALUE_NONE, 'Mostra lo stato senza applicare nulla');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('status') !== true) {
            $applied = $this->migrator->migrate();
            $output->writeln($applied === [] ? 'Nessuna migrazione da applicare.' : 'Applicate: ' . implode(', ', $applied));
        }
        foreach ($this->migrator->status() as $migration) {
            $output->writeln(\sprintf('  [%s] %s %s', $migration['applied'] ? 'x' : ' ', $migration['version'], $migration['name']));
        }

        return self::SUCCESS;
    }
}
