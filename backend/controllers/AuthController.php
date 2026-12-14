<?php

declare(strict_types=1);

class AuthController extends BaseController
{
    private const POST_LOGIN_PAGES = ['dashboard', 'rooms', 'anomalies', 'reports', 'settings', 'theme'];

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

    private function safeNextPage(string $page): string
    {
        return in_array($page, self::POST_LOGIN_PAGES, true) ? $page : 'dashboard';
    }
}
