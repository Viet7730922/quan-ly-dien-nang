<?php

declare(strict_types=1);

/**
 * Controller trang Tùy chỉnh giao diện.
 */
class ThemeController extends BaseController
{
    public function index(array $context): void
    {
        $themeFields = [
            'background' => ['Nền trang', 'Màu nền chung của toàn bộ website.', '#0B0F17'],
            'panel' => ['Thẻ và bảng', 'Các khối nội dung, thanh điều hướng và nền biểu đồ.', '#111827'],
            'border' => ['Viền và lưới', 'Đường phân cách, viền thẻ và lưới biểu đồ.', '#1F2937'],
            'text' => ['Chữ chính', 'Tiêu đề và nội dung chính.', '#F9FAFB'],
            'muted' => ['Nhãn phụ và offline', 'Mô tả, nhãn biểu đồ và phòng mất kết nối.', '#9CA3AF'],
            'energy' => ['Năng lượng và bình thường', 'Chỉ số điện năng, đường công suất và phòng hoạt động bình thường.', '#10B981'],
            'telemetry' => ['Telemetry phụ', 'Điện áp, dòng điện và các chỉ số phụ.', '#06B6D4'],
            'warning' => ['Cảnh báo', 'Cảnh báo đang mở và tải cao.', '#F59E0B'],
            'critical' => ['Nghiêm trọng', 'Cảnh báo nghiêm trọng và phòng quá tải.', '#EF4444'],
        ];

        $this->render('theme/index', [
            'activePage' => $context['activePage'],
            'pageTitle' => $context['pageTitle'],
            'themeFields' => $themeFields,
            'currentUser' => $context['currentUser'],
            'csrfToken' => $context['csrfToken'],
        ]);
    }
}
