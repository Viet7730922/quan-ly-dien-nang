<?php

declare(strict_types=1);

require_once __DIR__ . '/../backend/bootstrap.php';

$passed = 0;
$failed = 0;

function runAuthTest(string $name, callable $test): void
{
    global $passed, $failed;

    try {
        $test();
        $passed++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $exception) {
        $failed++;
        fwrite(STDERR, "[FAIL] {$name}: {$exception->getMessage()}\n");
    }
}

function assertAuthSame(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf(
            'Expected %s, got %s.',
            var_export($expected, true),
            var_export($actual, true)
        ));
    }
}

$pdo = Database::getInstance()->getConnection();
$pdo->beginTransaction();

try {
    $username = 'auth-test-' . bin2hex(random_bytes(6));
    $password = 'test-password-123';
    $insert = $pdo->prepare(
        'INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)'
    );
    $insert->execute([$username, password_hash($password, PASSWORD_DEFAULT), 'operator']);
    $insert->execute([
        $username . '-disabled',
        password_hash($password, PASSWORD_DEFAULT),
        'viewer',
    ]);
    $disabledId = (int) $pdo->lastInsertId();
    $pdo->prepare('UPDATE users SET is_active = 0 WHERE id = ?')->execute([$disabledId]);

    $auth = new AuthService($pdo);

    runAuthTest('rejects non-string CSRF tokens', static function (): void {
        assertAuthSame(false, AuthService::isValidCsrf(['invalid-token']));
    });

    runAuthTest('authenticates active users with a valid password', static function () use ($auth, $username): void {
        $user = $auth->authenticate($username, 'test-password-123');
        assertAuthSame('operator', $user['role'] ?? null);
    });

    runAuthTest('registers new accounts with viewer-only access', static function () use ($auth): void {
        $user = $auth->registerViewer('registered-' . bin2hex(random_bytes(5)), 'registration-test-123');
        assertAuthSame('viewer', $user['role'] ?? null);
    });

    runAuthTest('rejects invalid passwords and inactive accounts', static function () use ($auth, $username): void {
        assertAuthSame(null, $auth->authenticate($username, 'wrong-password'));
        assertAuthSame(null, $auth->authenticate($username . '-disabled', 'test-password-123'));
    });

    runAuthTest('checks operator and viewer permissions by role', static function (): void {
        assertAuthSame(true, AuthService::userHasRole(['role' => 'operator'], ['admin', 'operator']));
        assertAuthSame(false, AuthService::userHasRole(['role' => 'viewer'], ['admin', 'operator']));
        assertAuthSame(true, AuthService::userHasRole(['role' => 'viewer'], ['admin', 'operator', 'viewer']));
    });

    runAuthTest('creates, updates, lists, and deletes accounts via UserModel', static function () use ($pdo, $auth): void {
        $userModel = new UserModel($pdo);
        $managedUsername = 'managed-' . bin2hex(random_bytes(5));
        $id = $userModel->createUser($managedUsername, 'initial-pass-123', 'viewer', true);

        $created = $userModel->findById($id);
        assertAuthSame($managedUsername, $created['username'] ?? null);
        assertAuthSame('viewer', $created['role'] ?? null);

        $userModel->updateUser($id, $managedUsername . '-edited', 'operator', true, 'updated-pass-123');
        $updated = $userModel->findById($id);
        assertAuthSame($managedUsername . '-edited', $updated['username'] ?? null);
        assertAuthSame('operator', $updated['role'] ?? null);
        assertAuthSame('operator', $auth->authenticate($managedUsername . '-edited', 'updated-pass-123')['role'] ?? null);

        $userModel->deleteUser($id);
        assertAuthSame(null, $userModel->findById($id));
    });
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

echo "{$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
