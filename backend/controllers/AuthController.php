<?php

declare(strict_types=1);

class AuthController extends BaseController
{
    private const POST_LOGIN_PAGES = ['dashboard', 'rooms', 'anomalies', 'reports', 'settings', 'theme', 'account', 'users'];

    public function login(array $context): void
    {
        $auth = new AuthService();
        if ($auth->currentUser() !== null) {
            header('Location: index.php?page=dashboard');
            exit;
        }

        $nextCandidate = $_POST['next'] ?? $_GET['next'] ?? 'dashboard';
        $nextPage = $this->safeNextPage(is_string($nextCandidate) ? $nextCandidate : 'dashboard');
        $error = null;
        $usernameValue = $_POST['username'] ?? '';
        $username = is_string($usernameValue) ? trim($usernameValue) : '';
        $csrfToken = AuthService::csrfToken();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!AuthService::isValidCsrf($_POST['_csrf_token'] ?? null)) {
                http_response_code(403);
                $error = 'Phiên đăng nhập đã hết hạn. Hãy tải lại trang và thử lại.';
            } else {
                $password = $_POST['password'] ?? '';
                $user = $auth->authenticate($username, is_string($password) ? $password : '');
                if ($user === null) {
                    $error = 'Tên đăng nhập hoặc mật khẩu không đúng.';
                } else {
                    AuthService::signIn($user);
                    header('Location: index.php?page=' . rawurlencode($nextPage));
                    exit;
                }
            }
        }

        $userCount = (int) Database::getInstance()->getConnection()
            ->query('SELECT COUNT(*) FROM users')
            ->fetchColumn();

        $this->render('auth/login', [
            'activePage' => 'login',
            'pageTitle' => 'Đăng nhập',
            'currentUser' => null,
            'csrfToken' => $csrfToken,
            'nextPage' => $nextPage,
            'username' => $username,
            'error' => $error,
            'needsAdminSetup' => $userCount === 0,
        ]);
    }

    public function register(array $context): void
    {
        if ((new AuthService())->currentUser() !== null) {
            header('Location: index.php?page=dashboard');
            exit;
        }

        $error = null;
        $usernameValue = $_POST['username'] ?? '';
        $username = is_string($usernameValue) ? trim($usernameValue) : '';
        $csrfToken = AuthService::csrfToken();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!AuthService::isValidCsrf($_POST['_csrf_token'] ?? null)) {
                http_response_code(403);
                $error = 'Phiên đăng ký đã hết hạn. Hãy tải lại trang và thử lại.';
            } else {
                $password = $_POST['password'] ?? '';
                $passwordConfirmation = $_POST['password_confirmation'] ?? '';
                $password = is_string($password) ? $password : '';
                $passwordConfirmation = is_string($passwordConfirmation) ? $passwordConfirmation : '';

                if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
                    $error = 'Tên đăng nhập phải dài 3–50 ký tự và chỉ gồm chữ, số, dấu chấm, gạch ngang hoặc gạch dưới.';
                } elseif (strlen($password) < 12) {
                    $error = 'Mật khẩu phải có ít nhất 12 ký tự.';
                } elseif (!hash_equals($password, $passwordConfirmation)) {
                    $error = 'Mật khẩu xác nhận không khớp.';
                } else {
                    try {
                        $user = (new AuthService())->registerViewer($username, $password);
                        AuthService::signIn($user);
                        header('Location: index.php?page=dashboard');
                        exit;
                    } catch (PDOException $exception) {
                        if ($exception->getCode() !== '23000') {
                            throw $exception;
                        }
                        $error = 'Tên đăng nhập này đã được sử dụng.';
                    }
                }
            }
        }

        $this->render('auth/register', [
            'activePage' => 'register',
            'pageTitle' => 'Đăng ký tài khoản',
            'currentUser' => null,
            'csrfToken' => $csrfToken,
            'username' => $username,
            'error' => $error,
        ]);
    }

    public function logout(array $context): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Allow: POST');
            http_response_code(405);
            exit('Chỉ hỗ trợ phương thức POST.');
        }

        if (!AuthService::isValidCsrf($_POST['_csrf_token'] ?? null)) {
            http_response_code(403);
            exit('Token bảo mật không hợp lệ.');
        }

        AuthService::signOut();
        header('Location: index.php?page=login');
        exit;
    }

    public function account(array $context): void
    {
        $currentUser = $context['currentUser'];
        $pdo = Database::getInstance()->getConnection();
        $error = null;
        $success = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!AuthService::isValidCsrf($_POST['_csrf_token'] ?? null)) {
                http_response_code(403);
                $error = 'Phiên làm việc đã hết hạn. Hãy tải lại trang và thử lại.';
            } else {
                $currentPassword = $_POST['current_password'] ?? '';
                $newPassword = $_POST['new_password'] ?? '';
                $confirmPassword = $_POST['confirm_password'] ?? '';

                if (!is_string($currentPassword) || !is_string($newPassword) || !is_string($confirmPassword)) {
                    $error = 'Dữ liệu không hợp lệ.';
                } elseif (strlen($newPassword) < 12) {
                    $error = 'Mật khẩu mới phải có ít nhất 12 ký tự.';
                } elseif ($newPassword !== $confirmPassword) {
                    $error = 'Mật khẩu xác nhận không khớp.';
                } else {
                    $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
                    $stmt->execute([$currentUser['id']]);
                    $hash = $stmt->fetchColumn();

                    if (!is_string($hash) || !password_verify($currentPassword, $hash)) {
                        $error = 'Mật khẩu hiện tại không đúng.';
                    } else {
                        $update = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                        $update->execute([password_hash($newPassword, PASSWORD_DEFAULT), $currentUser['id']]);
                        $success = 'Đổi mật khẩu thành công.';
                    }
                }
            }
        }

        $stmt = $pdo->prepare(
            'SELECT id, username, role, is_active, created_at, last_login_at
             FROM users
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->execute([$currentUser['id']]);
        $account = $stmt->fetch() ?: $currentUser;

        $this->render('auth/account', [
            'activePage' => $context['activePage'],
            'pageTitle' => $context['pageTitle'],
            'currentUser' => $currentUser,
            'csrfToken' => $context['csrfToken'],
            'account' => $account,
            'error' => $error,
            'success' => $success,
        ]);
    }

    private function safeNextPage(string $page): string
    {
        return in_array($page, self::POST_LOGIN_PAGES, true) ? $page : 'dashboard';
    }
}
