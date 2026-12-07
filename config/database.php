<?php

declare(strict_types=1);

date_default_timezone_set('UTC');

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_NAME', getenv('DB_NAME') ?: 'quan_ly_dien_nang');

/**
 * Lớp quản lý kết nối CSDL theo mẫu Singleton Pattern (Học phần 10).
 * Đảm bảo toàn bộ ứng dụng chỉ sử dụng một kết nối PDO duy nhất trong mỗi request.
 */
final class Database
{
    private static ?self $instance = null;
    private PDO $connection;

    private function __construct()
    {
        try {
            $this->connection = new PDO(
                sprintf(
                    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                    DB_HOST,
                    DB_PORT,
                    DB_NAME
                ),
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
            $this->connection->exec("SET time_zone = '+00:00'");
        } catch (PDOException $exception) {
            error_log('Database connection failed: ' . $exception->getMessage());
            http_response_code(500);

            if (PHP_SAPI === 'cli') {
                throw $exception;
            }

            exit('Không thể kết nối cơ sở dữ liệu. Hãy kiểm tra cấu hình MySQL và tệp README.md.');
        }
    }

    private function __clone()
    {
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function getConnection(): PDO
    {
        return $this->connection;
    }
}

// Biến $pdo giữ tương thích cho các script CLI và helper dùng trực tiếp
$pdo = Database::getInstance()->getConnection();
