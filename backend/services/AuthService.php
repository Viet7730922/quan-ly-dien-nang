<?php

declare(strict_types=1);

final class AuthService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getInstance()->getConnection();
    }

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_DISABLED) {
            throw new RuntimeException('Session hiện không được bật.');
        }

        if (session_status() === PHP_SESSION_NONE) {
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            $cookie = session_get_cookie_params();
            $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => $cookie['path'] ?: '/',
                'domain' => $cookie['domain'],
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);

            if (!session_start()) {
                throw new RuntimeException('Không thể khởi tạo session.');
            }
        }
    }

    public function currentUser(): ?array
    {
        self::startSession();
        $userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
        if ($userId === false || $userId === null || $userId < 1) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT id, username, role, is_active FROM users WHERE id = ? LIMIT 1'
        );
        $statement->execute([$userId]);
        $user = $statement->fetch();

        if (!$user || !(bool) $user['is_active']) {
            unset($_SESSION['user_id']);
            return null;
        }

        return [
            'id' => (int) $user['id'],
            'username' => (string) $user['username'],
            'role' => (string) $user['role'],
        ];
    }

    public function authenticate(string $username, string $password): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, username, password_hash, role
             FROM users
             WHERE username = ? AND is_active = 1
             LIMIT 1'
        );
        $statement->execute([$username]);
        $user = $statement->fetch();

        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            return null;
        }

        $this->pdo->prepare('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE id = ?')
            ->execute([$user['id']]);

        return [
            'id' => (int) $user['id'],
            'username' => (string) $user['username'],
            'role' => (string) $user['role'],
        ];
    }

    public function registerViewer(string $username, string $password): array
    {
        $statement = $this->pdo->prepare(
            "INSERT INTO users (username, password_hash, role) VALUES (?, ?, 'viewer')"
        );
        $statement->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);

        return [
            'id' => (int) $this->pdo->lastInsertId(),
            'username' => $username,
            'role' => 'viewer',
        ];
    }

    public static function signIn(array $user): void
    {
        self::startSession();
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Không thể làm mới session sau khi đăng nhập.');
        }

        $_SESSION = [
            'user_id' => (int) $user['id'],
            'csrf_token' => bin2hex(random_bytes(32)),
        ];
    }

    public static function signOut(): void
    {
        self::startSession();
        $_SESSION = [];
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $cookie['path'] ?: '/',
            'domain' => $cookie['domain'],
            'secure' => $cookie['secure'],
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_destroy();
    }

    public static function csrfToken(): string
    {
        self::startSession();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return (string) $_SESSION['csrf_token'];
    }

    public static function isValidCsrf(mixed $requestToken): bool
    {
        $sessionToken = self::csrfToken();
        $valid = is_string($requestToken)
            && $requestToken !== ''
            && hash_equals($sessionToken, $requestToken);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        return $valid;
    }

    public static function userHasRole(?array $user, array $roles): bool
    {
        return $user !== null && in_array($user['role'] ?? null, $roles, true);
    }

    public static function requireApiRole(array $roles): array
    {
        $user = (new self())->currentUser();
        if ($user === null) {
            jsonResponse(['success' => false, 'message' => 'Vui lòng đăng nhập để tiếp tục.'], 401);
        }
        if (!self::userHasRole($user, $roles)) {
            jsonResponse(['success' => false, 'message' => 'Bạn không có quyền thực hiện thao tác này.'], 403);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        return $user;
    }
}
