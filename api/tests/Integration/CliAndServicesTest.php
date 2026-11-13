<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration;

use MyCms\Application\Exception\ApiException;
use MyCms\Application\User\UserService;
use MyCms\Cli\AdminCreateCommand;
use MyCms\Cli\BackupDbCommand;
use MyCms\Domain\User\Role;
use MyCms\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\CommandTester;

final class CliAndServicesTest extends IntegrationTestCase
{
    #[Test]
    public function adminCreateCreaUnAmministratore(): void
    {
        $command = $this->container()->get(AdminCreateCommand::class);
        \assert($command instanceof AdminCreateCommand);
        $tester = new CommandTester($command);
        $tester->setInputs(['Password-da-terminale-1', 'Password-da-terminale-1']);

        $exit = $tester->execute(['--username' => 'luigi', '--email' => 'luigi@example.com']);

        self::assertSame(0, $exit, $tester->getDisplay());
        self::assertSame('admin', $this->db()->fetchValue("SELECT role FROM users WHERE username = 'luigi'"));
        $this->login('luigi', 'Password-da-terminale-1')->assertStatus(200);
    }

    #[Test]
    public function adminCreateRifiutaPasswordDeboliEDuplicati(): void
    {
        $this->createUser('luigi');
        $command = $this->container()->get(AdminCreateCommand::class);
        \assert($command instanceof AdminCreateCommand);
        $tester = new CommandTester($command);
        $tester->setInputs(['corta', 'corta']);

        $exit = $tester->execute(['--username' => 'luigi', '--email' => 'luigi@example.com']);

        self::assertSame(1, $exit);
        self::assertStringContainsString('username: Username già in uso', $tester->getDisplay());
        self::assertStringContainsString('password:', $tester->getDisplay());
    }

    #[Test]
    public function ilServizioImpedisceDiTogliereLUltimoAdminAttivo(): void
    {
        // Via API non si arriva mai a questo caso (chi agisce è a sua volta un admin attivo):
        // il controllo nel servizio protegge comunque da altri chiamanti.
        $admin = $this->createAdmin('unico');
        $other = $this->createUser('mario', ['role' => Role::Admin, 'is_blocked' => true]);
        $service = $this->container()->get(UserService::class);
        \assert($service instanceof UserService);

        try {
            $service->delete($admin->id, $other);
            self::fail('Attesa ApiException last-admin');
        } catch (ApiException $e) {
            self::assertSame('last-admin', $e->type);
        }
        self::assertSame(1, (int) $this->db()->fetchValue("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_blocked = 0"));
    }

    #[Test]
    public function backupDbScriveUnDumpRicaricabile(): void
    {
        $this->createUser('mario');
        $file = sys_get_temp_dir() . '/mycms-backup-test.sql';
        $command = $this->container()->get(BackupDbCommand::class);
        \assert($command instanceof BackupDbCommand);

        $exit = (new CommandTester($command))->execute(['--output' => $file]);

        self::assertSame(0, $exit);
        $dump = (string) file_get_contents($file);
        self::assertStringContainsString('CREATE TABLE `users`', $dump);
        self::assertStringContainsString("'mario'", $dump);

        // Il dump si ricarica sul DB di test e ripristina i dati.
        $this->db()->execute('DELETE FROM users');
        foreach (array_filter(array_map('trim', explode(";\n", $dump))) as $statement) {
            if (!str_starts_with($statement, '--')) {
                $this->db()->pdo()->exec($statement);
            }
        }
        self::assertSame('mario', $this->db()->fetchValue('SELECT username FROM users'));
        unlink($file);
    }
}
