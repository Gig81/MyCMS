<?php

declare(strict_types=1);

namespace MyCms;

use Dotenv\Dotenv;
use RuntimeException;
use Throwable;

/**
 * File .env con un errore di sintassi. Il messaggio indica riga e nome della variabile, mai il
 * valore (potrebbe essere una password): index.php lo mostra così com'è al posto di un 500 muto.
 */
final class EnvFileException extends RuntimeException
{
    public static function fromContents(string $contents, Throwable $previous): self
    {
        $where = '';
        foreach (preg_split('/\R/', $contents) ?: [] as $index => $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            try {
                Dotenv::parse($line);
            } catch (Throwable) {
                $name = trim(explode('=', $trimmed, 2)[0]);
                $where = ' alla riga ' . ($index + 1)
                    . (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) === 1 ? " ({$name})" : '');
                break;
            }
        }

        return new self(
            "Errore di sintassi nel file .env{$where}. I valori con spazi vanno tra virgolette (\"...\"), "
            . "le password con \$ \" \ o # tra apici singoli ('...'), i commenti su righe proprie.",
            0,
            $previous,
        );
    }
}
