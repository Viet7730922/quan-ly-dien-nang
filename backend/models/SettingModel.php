<?php

declare(strict_types=1);

/**
 * Model đọc tham số cấu hình hệ thống từ bảng settings (Tính tiến hóa - Học phần 09).
 */
class SettingModel extends BaseModel
{
    public function get(string $key, string $default): string
    {
        return getSetting($this->pdo, $key, $default);
    }

    public function getAll(): array
    {
        $rows = $this->pdo->query(
            'SELECT setting_key, setting_value, description, updated_at FROM settings ORDER BY id'
        )->fetchAll();

        $result = [];
        foreach ($rows as $row) {
            $result[$row['setting_key']] = $row;
        }

        return $result;
    }

    public function upsertMany(array $items): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO settings (setting_key, setting_value, description)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE
                setting_value = VALUES(setting_value),
                description = COALESCE(VALUES(description), description)'
        );

        $this->pdo->beginTransaction();
        try {
            foreach ($items as $key => $item) {
                $statement->execute([
                    $key,
                    (string) $item['value'],
                    $item['description'] ?? null,
                ]);
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }
}
