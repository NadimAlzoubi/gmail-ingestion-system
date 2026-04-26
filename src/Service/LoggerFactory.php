<?php

declare(strict_types=1);

namespace App\Service;

use Monolog\Logger as MonologLogger;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Formatter\LineFormatter;
use Psr\Log\LoggerInterface;

/**
 * Centralized logger factory.
 * Returns a PSR-3 compatible Monolog instance with rotating daily files.
 */
final class LoggerFactory
{
    private static ?LoggerInterface $instance = null;

    public static function create(string $channel = 'ingestion'): LoggerInterface
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $logPath  = $_ENV['LOG_PATH'] ?? dirname(__DIR__, 2) . '/logs/app.log';
        $logLevel = self::resolveLevel($_ENV['LOG_LEVEL'] ?? 'info');

        $logger = new MonologLogger($channel);

        // Rotating daily log — keeps 30 days
        $fileHandler = new RotatingFileHandler($logPath, 30, $logLevel);
        $fileHandler->setFormatter(new LineFormatter(
            "[%datetime%] %channel%.%level_name%: %message% %context%\n",
            'Y-m-d H:i:s',
            true,
            true,
        ));
        $logger->pushHandler($fileHandler);

        // Also write to stderr when APP_DEBUG is on
        if (filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $logger->pushHandler(new StreamHandler('php://stderr', MonologLogger::DEBUG));
        }

        self::$instance = $logger;
        return $logger;
    }

    private static function resolveLevel(string $level): int
    {
        return match (strtolower($level)) {
            'debug'     => MonologLogger::DEBUG,
            'info'      => MonologLogger::INFO,
            'notice'    => MonologLogger::NOTICE,
            'warning'   => MonologLogger::WARNING,
            'error'     => MonologLogger::ERROR,
            'critical'  => MonologLogger::CRITICAL,
            default     => MonologLogger::INFO,
        };
    }
}
