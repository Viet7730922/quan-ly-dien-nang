<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('BACKEND_PATH', BASE_PATH . '/backend');
define('FRONTEND_PATH', BASE_PATH . '/frontend');
define('DATABASE_PATH', BASE_PATH . '/database');

require_once BACKEND_PATH . '/config/database.php';
require_once BACKEND_PATH . '/includes/functions.php';

/**
 * Tự động nạp các lớp trong thư mục backend/ theo quy ước OOP (Học phần 11).
 */
spl_autoload_register(static function (string $className): void {
    $directories = [
        BACKEND_PATH . '/core/',
        BACKEND_PATH . '/models/',
        BACKEND_PATH . '/services/',
        BACKEND_PATH . '/controllers/',
    ];

    foreach ($directories as $directory) {
        $file = $directory . $className . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});
