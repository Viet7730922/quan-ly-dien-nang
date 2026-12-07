<?php

declare(strict_types=1);

/**
 * Lớp cơ sở cho tầng Controller (Học phần 08 & 11).
 * Cung cấp các phương thức dùng chung: render View kèm Layout và trả JSON Response.
 */
abstract class BaseController
{
    /**
     * Kết xuất View nằm trong app/Views/ kèm Layout chung (header + footer).
     */
    protected function render(string $view, array $data = []): void
    {
        $viewFile = APP_PATH . '/Views/' . $view . '.php';
        if (!is_file($viewFile)) {
            http_response_code(500);
            exit('Không tìm thấy tệp giao diện: ' . e($view));
        }

        extract($data, EXTR_SKIP);

        require APP_PATH . '/Views/layouts/header.php';
        require $viewFile;
        require APP_PATH . '/Views/layouts/footer.php';
    }

    /**
     * Trả về kết quả JSON cho các API endpoint (tương tự JsonResult).
     */
    protected function json(array $payload, int $status = 200): never
    {
        jsonResponse($payload, $status);
    }
}
