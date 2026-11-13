<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Database;

use MyCms\Config;
use PDO;
use PDOException;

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
        if (!$this->isConfigured()) {
            throw new DatabaseUnavailableException('Database non configurato: DB_HOST o DB_NAME vuoti (file .env non trovato o incompleto).');
        }
        $dsn = \sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $this->config->get('DB_HOST'),
            $this->config->get('DB_PORT', '3306'),
            $this->config->get('DB_NAME'),
        );

        try {
            $pdo = $this->connect($dsn);
        } catch (PDOException $e) {
            throw new DatabaseUnavailableException('Connessione al database non riuscita: ' . $e->getMessage(), 0, $e);
        }
        $pdo->exec("SET time_zone = '+00:00', sql_mode = '" . self::SQL_MODE . "'");

        return $pdo;
    }

    private function connect(string $dsn): PDO
    {
        return new PDO($dsn, $this->config->get('DB_USER'), $this->config->get('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_TIMEOUT => 5,
        ]);
    }
}
