<?php

declare(strict_types=1);

namespace MyCms\Cli;

use MyCms\Application\Exception\ValidationException;
use MyCms\Application\User\UserService;
use MyCms\Domain\User\Role;
use MyCms\Http\Input as BodyInput;
use MyCms\Http\UserInput;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;

/**
 * Creazione di un amministratore (S1). La password si legge da stdin con --password-stdin (CI),
 * altrimenti viene chiesta senza eco: non passa mai dalla riga di comando.
 */
#[AsCommand(name: 'admin:create', description: 'Crea un utente amministratore (S1)')]
final class AdminCreateCommand extends Command
{
    public function __construct(private readonly UserService $users)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('username', null, InputOption::VALUE_REQUIRED, 'Username (minuscolo)')
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'Email')
            ->addOption('display-name', null, InputOption::VALUE_REQUIRED, 'Nome visualizzato')
            ->addOption('password-stdin', null, InputOption::VALUE_NONE, 'Legge la password dalla prima riga di stdin');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $helper = new QuestionHelper();
        $ask = static function (string $label, bool $hidden = false) use ($helper, $input, $output): string {
            $question = new Question($label . ': ');
            $question->setHidden($hidden);
            $answer = $helper->ask($input, $output, $question);

            return \is_string($answer) ? $answer : '';
        };
        $option = static fn(string $name): string => \is_string($input->getOption($name)) ? $input->getOption($name) : '';

        $username = $option('username') !== '' ? $option('username') : $ask('Username');
        $email = $option('email') !== '' ? $option('email') : $ask('Email');
        if ($input->getOption('password-stdin') === true) {
            $password = rtrim((string) fgets(STDIN), "\r\n");
        } else {
            $password = $ask('Password', hidden: true);
            if ($password !== $ask('Ripeti la password', hidden: true)) {
                $output->writeln('<error>Le password non coincidono.</error>');

                return self::FAILURE;
            }
        }

        try {
            $data = UserInput::read(new BodyInput([
                'username' => $username,
                'email' => $email,
                'display_name' => $option('display-name'),
                'password' => $password,
            ]), passwordRequired: true, defaultRole: Role::Admin);
            $user = $this->users->create($data, actorId: null);
        } catch (ValidationException $e) {
            foreach ($e->errors as $field => $message) {
                $output->writeln("<error>{$field}: {$message}</error>");
            }

            return self::FAILURE;
        }

        $output->writeln("Amministratore \"{$user->username}\" creato (id {$user->id}).");

        return self::SUCCESS;
    }
}
