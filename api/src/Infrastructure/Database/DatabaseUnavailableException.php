<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Database;

use RuntimeException;

/**
 * Connessione al database impossibile: DB_* vuoti nel .env, host irraggiungibile, credenziali o
 * nome del database sbagliati. Diventa un 503 con un messaggio chiaro (ProblemErrorHandler); il
 * dettaglio tecnico (messaggio di PDO) finisce solo nel log.
 */
final class DatabaseUnavailableException extends RuntimeException {}
