<?php

declare(strict_types=1);

/**
 * Database configuration — returns a singleton PDO instance.
 */

return new class {
    private ?\PDO $pdo = null;

    public function getConnection(): \PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $_ENV['DB_HOST']    ?? '127.0.0.1',
            $_ENV['DB_PORT']    ?? '3306',
            $_ENV['DB_NAME']    ?? 'customs_ingestion',
            $_ENV['DB_CHARSET'] ?? 'utf8mb4',
        );

        $this->pdo = new \PDO($dsn, $_ENV['DB_USER'] ?? 'root', $_ENV['DB_PASS'] ?? '', [
            \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES   => false,
            \PDO::ATTR_STRINGIFY_FETCHES   => false,
            \PDO::MYSQL_ATTR_INIT_COMMAND  => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
        ]);

        return $this->pdo;
    }
};
