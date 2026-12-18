<?php

declare(strict_types=1);

/**
 * Model quản lý tài khoản người dùng và phân quyền (RBAC).
 */
class UserModel extends BaseModel
{
    public const ALLOWED_ROLES = ['admin', 'operator', 'viewer'];

    public function getAllUsers(): array
    {
        $sql = "SELECT id, username, role, is_active, last_login_at, created_at, updated_at
                FROM users
                ORDER BY FIELD(role, 'admin', 'operator', 'viewer'), id ASC";

        return $this->pdo->query($sql)->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, username, role, is_active, last_login_at, created_at, updated_at
             FROM users
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function countActiveAdmins(?int $excludeUserId = null): int
    {
        if ($excludeUserId !== null) {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1 AND id <> ?"
            );
            $stmt->execute([$excludeUserId]);
            return (int) $stmt->fetchColumn();
        }

        return (int) $this->pdo
            ->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")
            ->fetchColumn();
    }

    public function createUser(string $username, string $password, string $role, bool $isActive = true): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (username, password_hash, role, is_active) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            $username,
            password_hash($password, PASSWORD_DEFAULT),
            $role,
            $isActive ? 1 : 0,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateUser(
        int $id,
        string $username,
        string $role,
        bool $isActive,
        ?string $newPassword = null
    ): void {
        if ($newPassword !== null && $newPassword !== '') {
            $stmt = $this->pdo->prepare(
                'UPDATE users
                 SET username = ?, role = ?, is_active = ?, password_hash = ?
                 WHERE id = ?'
            );
            $stmt->execute([
                $username,
                $role,
                $isActive ? 1 : 0,
                password_hash($newPassword, PASSWORD_DEFAULT),
                $id,
            ]);
            return;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE users
             SET username = ?, role = ?, is_active = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $username,
            $role,
            $isActive ? 1 : 0,
            $id,
        ]);
    }

    public function deleteUser(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM users WHERE id = ?');
        $stmt->execute([$id]);
    }
}
