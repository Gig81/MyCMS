<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Database;

use MyCms\Config;
use PDO;

/**
 * Crea la connessione PDO a MySQL con le impostazioni di sicurezza di §9.1:
 * prepared statement reali, eccezioni sugli errori, sessione in UTC e in modalità strict
 * (il server di produzione ha time_zone=SYSTEM).
 */
final readonly class ConnectionFactory
{
    private const SQL_MODE = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION,ONLY_FULL_GROUP_BY';

    public function __construct(private Config $config) {}

    public function isConfigured(): bool
    {
        return $this->config->get('DB_HOST') !== '' && $this->config->get('DB_NAME') !== '';
    }

    public function databaseName(): string
    {
        return $this->config->get('DB_NAME');
    }

    public function create(): PDO
    {
        $dsn = \sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $this->config->get('DB_HOST'),
            $this->config->get('DB_PORT', '3306'),
            $this->config->get('DB_NAME'),
        );

        $pdo = new PDO($dsn, $this->config->get('DB_USER'), $this->config->get('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_TIMEOUT => 5,
        ]);
        $pdo->exec("SET time_zone = '+00:00', sql_mode = '" . self::SQL_MODE . "'");

        return $pdo;
    }
}
