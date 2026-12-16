<?php
declare(strict_types=1);

namespace App\Core;

/** Gestion de la session : démarrage sécurisé, jeton CSRF et utilisateur connecté. */
final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        session_set_cookie_params([
            'httponly' => true,
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'samesite' => 'Lax',
        ]);
        session_start();

        if (empty($_SESSION['csrf_token'])) {
            self::renewCsrfToken();
        }
    }

    public static function csrfToken(): string
    {
        return $_SESSION['csrf_token'];
    }

    public static function isValidCsrfToken(mixed $token): bool
    {
        return is_string($token) && hash_equals(self::csrfToken(), $token);
    }

    public static function renewCsrfToken(): void
    {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    public static function login(int $userId, string $userName): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        $_SESSION['user_name'] = $userName;
        self::renewCsrfToken();
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        self::renewCsrfToken();
    }

    public static function isLoggedIn(): bool
    {
        return !empty($_SESSION['user_id']);
    }

    public static function userId(): ?int
    {
        return self::isLoggedIn() ? (int) $_SESSION['user_id'] : null;
    }

    public static function userName(): ?string
    {
        return self::isLoggedIn() ? (string) $_SESSION['user_name'] : null;
    }
}
