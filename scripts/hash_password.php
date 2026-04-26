#!/usr/bin/env php
<?php

/**
 * Generate a bcrypt hash for the admin dashboard password.
 *
 * Usage:  php scripts/hash_password.php YourPassword
 */

declare(strict_types=1);

$password = $argv[1] ?? null;

if ($password === null) {
    echo "Usage: php scripts/hash_password.php <password>" . PHP_EOL;
    exit(1);
}

$hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

echo PHP_EOL;
echo "Add this to your .env:" . PHP_EOL;
echo "  ADMIN_PASSWORD_HASH={$hash}" . PHP_EOL;
echo PHP_EOL;
