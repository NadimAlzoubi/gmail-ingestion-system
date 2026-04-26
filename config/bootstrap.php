<?php

declare(strict_types=1);

/**
 * Bootstrap: autoloader + environment + timezone.
 * Include this file at the top of every entry point.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(dirname(__DIR__));
$dotenv->load();

$dotenv->required([
    'GMAIL_CLIENT_ID',
    'GMAIL_CLIENT_SECRET',
    'GMAIL_REFRESH_TOKEN',
    'AZURE_STORAGE_CONNECTION_STRING',
    'AZURE_CONTAINER_NAME',
    'DB_HOST',
    'DB_NAME',
    'DB_USER',
])->notEmpty();

date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'Asia/Dubai');
