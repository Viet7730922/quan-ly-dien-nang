<?php

declare(strict_types=1);

/**
 * Lớp cơ sở cho tầng Model / Data Access Layer (Học phần 09 & 11).
 * Đóng gói kết nối PDO dùng chung cho các lớp Model con kế thừa.
 */
abstract class BaseModel
{
    protected PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getInstance()->getConnection();
    }
}
