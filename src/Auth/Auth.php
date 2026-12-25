<?php

declare(strict_types=1);

namespace Clicktrack\Auth;

use Clicktrack\Repositories\UserRepository;

final class Auth
{
    private static ?array $user = null;

    public static function attempt(string $email, string $password): bool
    {
        $users = new UserRepository();
        $user = $users->findByEmail($email);
        if (!$user) {
            // Spend similar time as a real check so response timing does not reveal valid emails.
            password_verify($password, '$2y$10$Q30.PdVbWbYPokvbk4Y5LeRjeIDoWt9OOekVa0UmDaaQJflk3BmNO');
            return false;
        }
        if (!password_verify($password, (string) $user['password_hash'])) return false;
        $users->rehashIfNeeded($user, $password);
        self::login($user);
        return true;
    }

    public static function login(array $user): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        (new UserRepository())->touchLogin((int) $user['id']);
        self::$user = $user;
    }

    public static function user(): ?array
    {
        if (self::$user !== null) return self::$user;
        $id = (int) ($_SESSION['user_id'] ?? 0);
        if ($id <= 0) return null;
        return self::$user = (new UserRepository())->find($id);
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user ? (int) $user['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function refresh(): void
    {
        self::$user = null;
    }

    public static function logout(): void
    {
        self::$user = null;
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (ini_get('session.use_cookies')) {
                $p = session_get_cookie_params();
                setcookie(session_name(), '', [
                    'expires' => time() - 42000,
                    'path' => $p['path'],
                    'domain' => $p['domain'] ?? '',
                    'secure' => (bool) $p['secure'],
                    'httponly' => (bool) $p['httponly'],
                    'samesite' => $p['samesite'] ?? 'Lax',
                ]);
            }
            session_destroy();
        }
    }
}
