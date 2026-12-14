<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Script này chỉ được chạy từ dòng lệnh.');
}

require_once __DIR__ . '/../bootstrap.php';

$options = getopt('', ['username:', 'role:']);
$username = trim((string) ($options['username'] ?? ''));
$role = (string) ($options['role'] ?? '');
$passwordInput = stream_get_contents(STDIN);
if ($passwordInput === false) {
    fwrite(STDERR, "[ERR] Không thể đọc mật khẩu từ stdin.\n");
    exit(1);
}
$password = rtrim($passwordInput, "\r\n");
$allowedRoles = ['admin', 'operator', 'viewer'];

if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
    fwrite(STDERR, "[ERR] Username phải dài 3–50 ký tự và chỉ gồm chữ, số, dấu chấm, gạch ngang hoặc gạch dưới.\n");
    exit(2);
}
if (!in_array($role, $allowedRoles, true)) {
    fwrite(STDERR, "[ERR] --role phải là admin, operator hoặc viewer.\n");
    exit(2);
}
if (strlen($password) < 12) {
    fwrite(STDERR, "[ERR] Mật khẩu phải có ít nhất 12 ký tự.\n");
    exit(2);
}

$pdo = Database::getInstance()->getConnection();
$userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($userCount === 0 && $role !== 'admin') {
    fwrite(STDERR, "[ERR] Tài khoản đầu tiên phải có vai trò admin.\n");
    exit(2);
}

$statement = $pdo->prepare(
    'INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)'
);

try {
    $statement->execute([$username, password_hash($password, PASSWORD_DEFAULT), $role]);
} catch (PDOException $exception) {
    if ($exception->getCode() === '23000') {
        fwrite(STDERR, "[ERR] Username đã tồn tại.\n");
        exit(1);
    }
    throw $exception;
}

echo "Đã tạo tài khoản {$username} với vai trò {$role}.\n";
