<?php

declare(strict_types=1);

namespace MyCms\Cli;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'key:generate', description: 'Genera un valore per APP_KEY (32 byte casuali, base64)')]
final class KeyGenerateCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('APP_KEY=base64:' . base64_encode(random_bytes(32)));

        return self::SUCCESS;
    }
}
