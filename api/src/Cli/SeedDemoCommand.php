<?php

declare(strict_types=1);

namespace MyCms\Cli;

use MyCms\Application\Exception\ValidationException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'seed:demo', description: 'Crea i dati di esempio (solo sviluppo)')]
final class SeedDemoCommand extends Command
{
    public function __construct(private readonly DemoSeeder $seeder)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('fresh', null, InputOption::VALUE_NONE, 'Elimina prima tutti i contenuti (non gli utenti)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($this->seeder->hasContent()) {
            if (!(bool) $input->getOption('fresh')) {
                $output->writeln('<error>Il database contiene già dei contenuti: usa --fresh per eliminarli e ricrearli.</error>');

                return self::FAILURE;
            }
            $this->seeder->wipeContent();
            $output->writeln('Contenuti eliminati.');
        }
        try {
            $counts = $this->seeder->seed();
        } catch (ValidationException $e) {
            foreach ($e->errors as $field => $message) {
                $output->writeln("<error>{$field}: {$message}</error>");
            }

            return self::FAILURE;
        }
        foreach ($counts as $type => $count) {
            $output->writeln(\sprintf('  %-16s %d', $type, $count));
        }
        $output->writeln(\sprintf('Utente registrato di prova: %s / %s (solo sviluppo).', DemoSeeder::DEMO_USER, DemoSeeder::DEMO_PASSWORD));
        $output->writeln('<info>Dati di esempio creati.</info>');

        return self::SUCCESS;
    }
}
