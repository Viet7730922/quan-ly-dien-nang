<?php

declare(strict_types=1);

/**
 * Controller trang Quản lý tài khoản & Phân quyền (chỉ dành cho Admin).
 */
class UserController extends BaseController
{
    public function index(array $context): void
    {
        $currentUser = $context['currentUser'];
        if (!AuthService::userHasRole($currentUser, ['admin'])) {
            http_response_code(403);
            exit('Bạn không có quyền quản lý tài khoản và phân quyền.');
        }

        $userModel = new UserModel();
        $flashSuccess = null;
        $flashError = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!AuthService::isValidCsrf($_POST['_csrf_token'] ?? null)) {
                http_response_code(403);
                exit('Token bảo mật không hợp lệ.');
            }

            $action = (string) ($_POST['action'] ?? '');

            try {
                if ($action === 'create') {
                    $username = trim((string) ($_POST['username'] ?? ''));
                    $password = (string) ($_POST['password'] ?? '');
                    $role = (string) ($_POST['role'] ?? 'viewer');
                    $isActive = isset($_POST['is_active']) && $_POST['is_active'] === '1';

                    $this->validateUsername($username);
                    $this->validateRole($role);
                    if (strlen($password) < 12) {
                        throw new InvalidArgumentException('Mật khẩu phải có ít nhất 12 ký tự.');
                    }

                    $userModel->createUser($username, $password, $role, $isActive);
                    $flashSuccess = "Đã tạo tài khoản {$username} thành công.";
                } elseif ($action === 'update') {
                    $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
                    if (!$userId) {
                        throw new InvalidArgumentException('Thiếu ID tài khoản cần cập nhật.');
                    }

                    $targetUser = $userModel->findById((int) $userId);
                    if ($targetUser === null) {
                        throw new InvalidArgumentException('Không tìm thấy tài khoản cần cập nhật.');
                    }

                    $username = trim((string) ($_POST['username'] ?? ''));
                    $role = (string) ($_POST['role'] ?? 'viewer');
                    $isActive = isset($_POST['is_active']) && $_POST['is_active'] === '1';
                    $newPassword = (string) ($_POST['password'] ?? '');

                    $this->validateUsername($username);
                    $this->validateRole($role);
                    if ($newPassword !== '' && strlen($newPassword) < 12) {
                        throw new InvalidArgumentException('Mật khẩu mới phải có ít nhất 12 ký tự.');
                    }

                    if ((int) $userId === (int) $currentUser['id']) {
                        if ($role !== 'admin') {
                            throw new InvalidArgumentException('Không thể tự hạ quyền quản trị của chính mình.');
                        }
                        if (!$isActive) {
                            throw new InvalidArgumentException('Không thể tự khóa tài khoản đang đăng nhập.');
                        }
                    }

                    $wasActiveAdmin = $targetUser['role'] === 'admin' && (bool) $targetUser['is_active'];
                    $willBeActiveAdmin = $role === 'admin' && $isActive;
                    if ($wasActiveAdmin && !$willBeActiveAdmin && $userModel->countActiveAdmins((int) $userId) === 0) {
                        throw new InvalidArgumentException('Hệ thống phải có ít nhất một tài khoản quản trị đang hoạt động.');
                    }

                    $userModel->updateUser(
                        (int) $userId,
                        $username,
                        $role,
                        $isActive,
                        $newPassword !== '' ? $newPassword : null
                    );
                    $flashSuccess = "Đã cập nhật tài khoản {$username}.";
                } elseif ($action === 'delete') {
                    $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
                    if (!$userId) {
                        throw new InvalidArgumentException('Thiếu ID tài khoản cần xóa.');
                    }

                    if ((int) $userId === (int) $currentUser['id']) {
                        throw new InvalidArgumentException('Không thể xóa tài khoản đang đăng nhập.');
                    }

                    $targetUser = $userModel->findById((int) $userId);
                    if ($targetUser === null) {
                        throw new InvalidArgumentException('Không tìm thấy tài khoản cần xóa.');
                    }

                    if (
                        $targetUser['role'] === 'admin'
                        && (bool) $targetUser['is_active']
                        && $userModel->countActiveAdmins((int) $userId) === 0
                    ) {
                        throw new InvalidArgumentException('Không thể xóa tài khoản quản trị hoạt động cuối cùng.');
                    }

                    $userModel->deleteUser((int) $userId);
                    $flashSuccess = "Đã xóa tài khoản {$targetUser['username']}.";
                }
            } catch (Throwable $exception) {
                if ($exception instanceof PDOException && $exception->getCode() === '23000') {
                    $flashError = 'Tên đăng nhập này đã tồn tại trong hệ thống.';
                } else {
                    $flashError = $exception->getMessage();
                }
            }
        }

        $users = $userModel->getAllUsers();
        $roleCounts = [
            'admin' => 0,
            'operator' => 0,
            'viewer' => 0,
        ];
        $activeCount = 0;
        foreach ($users as $u) {
            $r = (string) ($u['role'] ?? '');
            if (isset($roleCounts[$r])) {
                $roleCounts[$r]++;
            }
            if (!empty($u['is_active'])) {
                $activeCount++;
            }
        }

        $this->render('users/index', [
            'activePage' => $context['activePage'],
            'pageTitle' => $context['pageTitle'],
            'currentUser' => $currentUser,
            'csrfToken' => $context['csrfToken'],
            'users' => $users,
            'roleCounts' => $roleCounts,
            'activeCount' => $activeCount,
            'flashSuccess' => $flashSuccess,
            'flashError' => $flashError,
        ]);
    }

    private function validateUsername(string $username): void
    {
        if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
            throw new InvalidArgumentException(
                'Tên đăng nhập phải dài 3–50 ký tự và chỉ gồm chữ, số, dấu chấm, gạch ngang hoặc gạch dưới.'
            );
        }
    }

    private function validateRole(string $role): void
    {
        if (!in_array($role, UserModel::ALLOWED_ROLES, true)) {
            throw new InvalidArgumentException('Vai trò được chọn không hợp lệ.');
        }
    }
}
