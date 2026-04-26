<?php

declare(strict_types=1);

namespace App\Middleware;

/**
 * Simple session-based authentication for the admin dashboard.
 * Supports bcrypt password verification and optional IP whitelisting.
 */
final class AuthMiddleware
{
    private const SESSION_KEY = 'admin_authenticated';

    /**
     * Enforce authentication. Redirects to login if not authenticated.
     */
    public static function requireAuth(): void
    {
        self::startSession();
        self::checkIpWhitelist();

        if (empty($_SESSION[self::SESSION_KEY])) {
            header('Location: ./login.php');
            exit;
        }
    }

    /**
     * Attempt login. Returns true on success.
     */
    public static function login(string $username, string $password): bool
    {
        self::startSession();
        self::checkIpWhitelist();

        $validUser = $_ENV['ADMIN_USERNAME'] ?? 'admin';
        $validHash = $_ENV['ADMIN_PASSWORD_HASH'] ?? '';

        if ($username === $validUser && password_verify($password, $validHash)) {
            session_regenerate_id(true);
            $_SESSION[self::SESSION_KEY] = true;
            $_SESSION['login_time']      = time();
            return true;
        }

        return false;
    }

    /**
     * Destroy the session.
     */
    public static function logout(): void
    {
        self::startSession();
        $_SESSION = [];
        session_destroy();
    }

    /**
     * Check if the current request is authenticated.
     */
    public static function isAuthenticated(): bool
    {
        self::startSession();
        return !empty($_SESSION[self::SESSION_KEY]);
    }

    // ─── Helpers ────────────────────────────────────────────

    private static function startSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start([
                'cookie_httponly' => true,
                'cookie_secure'  => ($_ENV['APP_ENV'] ?? 'production') === 'production',
                'cookie_samesite' => 'Strict',
                'gc_maxlifetime'  => 3600,
            ]);
        }
    }

    /**
     * If ALLOWED_IPS is configured, block any IP not on the list.
     */
    private static function checkIpWhitelist(): void
    {
        $allowed = trim($_ENV['ALLOWED_IPS'] ?? '');
        if ($allowed === '') {
            return;
        }

        $list = array_map('trim', explode(',', $allowed));
        $ip   = $_SERVER['REMOTE_ADDR'] ?? '';

        if (!in_array($ip, $list, true)) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
    }
}
