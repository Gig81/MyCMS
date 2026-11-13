<?php

declare(strict_types=1);

namespace MyCms\Tests\Unit\Http;

use MyCms\Application\Exception\ValidationException;
use MyCms\Domain\User\Role;
use MyCms\Http\Input;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class InputTest extends TestCase
{
    #[Test]
    public function leggeEValidaICampi(): void
    {
        $input = new Input(['name' => '  Mario  ', 'email' => 'Mario@Example.COM', 'active' => true, 'role' => 'admin']);

        self::assertSame('Mario', $input->string('name'));
        self::assertSame('mario@example.com', $input->email('email'));
        self::assertTrue($input->bool('active'));
        self::assertSame(Role::Admin, $input->enum('role', Role::class));
        $input->validate();
    }

    #[Test]
    public function accumulaUnErrorePerCampo(): void
    {
        $input = new Input(['name' => str_repeat('x', 11), 'email' => 'no', 'active' => 'sì', 'role' => 'root', 'tipo' => ['array']]);

        $input->string('name', max: 10);
        $input->string('mancante');
        $input->email('email');
        $input->bool('active');
        $input->enum('role', Role::class);
        $input->string('tipo');

        try {
            $input->validate();
            self::fail('Attesa ValidationException');
        } catch (ValidationException $e) {
            self::assertSame(['name', 'mancante', 'email', 'active', 'role', 'tipo'], array_keys($e->errors));
            self::assertSame('Al massimo 10 caratteri.', $e->errors['name']);
        }
    }

    #[Test]
    public function rifiutaICaratteriDiControlloSalvoIlTestoMultiriga(): void
    {
        $input = new Input(['oggetto' => "Ciao\r\nBcc: vittima@example.com", 'messaggio' => "Riga 1\nRiga 2", 'nul' => "a\0b"]);

        $input->string('oggetto');
        self::assertSame("Riga 1\nRiga 2", $input->string('messaggio', multiline: true));
        $input->string('nul', multiline: true);

        $this->expectException(ValidationException::class);
        try {
            $input->validate();
        } catch (ValidationException $e) {
            self::assertSame(['oggetto', 'nul'], array_keys($e->errors));

            throw $e;
        }
    }

    #[Test]
    public function laPasswordNonVieneModificata(): void
    {
        self::assertSame('  spazi ai lati  ', (new Input(['p' => '  spazi ai lati  ']))->password('p'));
    }
}
