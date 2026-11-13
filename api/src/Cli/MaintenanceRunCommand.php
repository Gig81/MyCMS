<?php

declare(strict_types=1);

namespace MyCms\Cli;

use MyCms\Infrastructure\Maintenance;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'maintenance:run', description: 'Esegue subito la manutenzione (§9.5)')]
final class MaintenanceRunCommand extends Command
{
    public function __construct(private readonly Maintenance $maintenance)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        foreach ($this->maintenance->run() as $item => $deleted) {
            $output->writeln(\sprintf('  %-18s %d eliminati', $item, $deleted));
        }

        return self::SUCCESS;
    }
}
