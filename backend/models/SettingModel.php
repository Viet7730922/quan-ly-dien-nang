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
}
