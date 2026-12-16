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
        $viewFile = FRONTEND_PATH . '/views/' . $view . '.php';
        if (!is_file($viewFile)) {
            http_response_code(500);
            exit('Không tìm thấy tệp giao diện: ' . e($view));
        }

        if (!empty($data['currentUser']) && !isset($data['openAnomalyCount'])) {
            $data['openAnomalyCount'] = (int) (
                $data['openAnomalies'] ?? (new AnomalyModel())->countOpen()
            );
        }

        extract($data, EXTR_SKIP);

        require FRONTEND_PATH . '/views/layouts/header.php';
        require $viewFile;
        require FRONTEND_PATH . '/views/layouts/footer.php';
    }

    /**
     * Trả về kết quả JSON cho các API endpoint (tương tự JsonResult).
     */
    protected function json(array $payload, int $status = 200): never
    {
        jsonResponse($payload, $status);
    }
}
