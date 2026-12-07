<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');

require_once BASE_PATH . '/config/database.php';
require_once BASE_PATH . '/includes/functions.php';

/**
 * Tự động nạp các lớp trong thư mục app/ theo quy ước tên thư mục và tên lớp (OOP - Học phần 11).
 */
spl_autoload_register(static function (string $className): void {
    $directories = [
        APP_PATH . '/Core/',
        APP_PATH . '/Models/',
        APP_PATH . '/Services/',
        APP_PATH . '/Controllers/',
    ];

    foreach ($directories as $directory) {
        $file = $directory . $className . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});
