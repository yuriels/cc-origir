<?php
declare(strict_types=1);

namespace Origir\CC;

final class Auth
{
    public static function check(): bool
    {
        return !empty($_SESSION['admin_id']) && self::admin() !== null;
    }

    public static function id(): ?int
    {
        $admin = self::admin();
        return $admin !== null ? (int) $admin['id'] : null;
    }

    public static function admin(): ?array
    {
        static $cached = false;
        if ($cached === false) {
            $id = (int) ($_SESSION['admin_id'] ?? 0);
            $cached = $id > 0 ? Database::fetch('SELECT id, username, created_at FROM admins WHERE id = ?', [$id]) : null;
        }
        return $cached;
    }

    public static function login(int $adminId): void
    {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = $adminId;
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
        }
        session_destroy();
    }
}
