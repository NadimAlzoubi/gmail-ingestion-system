#!/usr/bin/env php
<?php

/**
 * ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
 *  Gmail OAuth2 — Refresh Token Generator
 *
 *  Usage:
 *    1. Set GMAIL_CLIENT_ID and GMAIL_CLIENT_SECRET in your .env
 *    2. Run:  php scripts/get_refresh_token.php
 *    3. Open the URL in your browser, authorise, paste the code
 *    4. Copy the refresh token into your .env
 * ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use Google\Client as GoogleClient;
use Google\Service\Gmail;

$dotenv = Dotenv::createImmutable(dirname(__DIR__));
$dotenv->load();

$client = new GoogleClient();
$client->setClientId($_ENV['GMAIL_CLIENT_ID']);
$client->setClientSecret($_ENV['GMAIL_CLIENT_SECRET']);
$client->setRedirectUri('urn:ietf:wg:oauth:2.0:oob');
$client->addScope(Gmail::GMAIL_READONLY);
$client->setAccessType('offline');
$client->setPrompt('consent');

$authUrl = $client->createAuthUrl();

echo PHP_EOL;
echo "╔══════════════════════════════════════════════════════╗" . PHP_EOL;
echo "║   Gmail OAuth2 — Refresh Token Generator            ║" . PHP_EOL;
echo "╚══════════════════════════════════════════════════════╝" . PHP_EOL;
echo PHP_EOL;
echo "1. Open this URL in your browser:" . PHP_EOL;
echo "   {$authUrl}" . PHP_EOL;
echo PHP_EOL;
echo "2. Authorise the application and copy the code." . PHP_EOL;
echo PHP_EOL;
echo "Enter the authorisation code: ";

$code = trim((string) fgets(STDIN));

if ($code === '') {
    echo "Error: No code provided." . PHP_EOL;
    exit(1);
}

$token = $client->fetchAccessTokenWithAuthCode($code);

if (isset($token['error'])) {
    echo "Error: {$token['error']} — {$token['error_description']}" . PHP_EOL;
    exit(1);
}

$refreshToken = $token['refresh_token'] ?? null;

if ($refreshToken === null) {
    echo "Warning: No refresh token returned. Try revoking access and running again." . PHP_EOL;
    echo "Full token response:" . PHP_EOL;
    print_r($token);
    exit(1);
}

echo PHP_EOL;
echo "Success! Add this to your .env file:" . PHP_EOL;
echo PHP_EOL;
echo "  GMAIL_REFRESH_TOKEN={$refreshToken}" . PHP_EOL;
echo PHP_EOL;
