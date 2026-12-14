<?php

declare(strict_types=1);

/**
 * Controller trang Cấu hình ngưỡng phát hiện bất thường và đơn giá điện.
 */
class SettingsController extends BaseController
{
    private const DEFINITIONS = [
        'zscore_threshold' => [
            'label' => 'Ngưỡng Z-score',
            'type' => 'float',
            'min' => 1.0,
            'max' => 10.0,
            'step' => '0.1',
            'default' => '3.0',
            'description' => 'Ngưỡng Z-score để cảnh báo bất thường thống kê.',
        ],
        'moving_avg_window' => [
            'label' => 'Cửa sổ trung bình trượt',
            'type' => 'int',
            'min' => 3,
            'max' => 100,
            'step' => '1',
            'default' => '12',
            'description' => 'Số mẫu dữ liệu dùng để tính trung bình trượt.',
        ],
        'spike_percent' => [
            'label' => 'Ngưỡng tăng đột ngột (%)',
            'type' => 'float',
            'min' => 10.0,
            'max' => 500.0,
            'step' => '1',
            'default' => '50',
            'description' => 'Phần trăm tăng đột ngột so với mẫu trước để phát hiện sudden_spike.',
        ],
        'night_start' => [
            'label' => 'Giờ bắt đầu ban đêm',
            'type' => 'time',
            'default' => '22:00',
            'description' => 'Giờ bắt đầu kiểm tra tải ban đêm (múi giờ Asia/Bangkok).',
        ],
        'night_end' => [
            'label' => 'Giờ kết thúc ban đêm',
            'type' => 'time',
            'default' => '06:00',
            'description' => 'Giờ kết thúc kiểm tra tải ban đêm (múi giờ Asia/Bangkok).',
        ],
        'night_max_power' => [
            'label' => 'Công suất tối đa ban đêm (W)',
            'type' => 'float',
            'min' => 10.0,
            'max' => 10000.0,
            'step' => '10',
            'default' => '300',
            'description' => 'Công suất tối đa cho phép ban đêm đối với phòng học và phòng máy.',
        ],
        'telemetry_interval_seconds' => [
            'label' => 'Chu kỳ gửi telemetry (giây)',
            'type' => 'int',
            'min' => 5,
            'max' => 3600,
            'step' => '1',
            'default' => '10',
            'description' => 'Chu kỳ gửi dữ liệu kỳ vọng từ thiết bị ESP32.',
        ],
        'electricity_price_vnd' => [
            'label' => 'Đơn giá điện ước tính (VNĐ/kWh)',
            'type' => 'float',
            'min' => 0.0,
            'max' => 20000.0,
            'step' => '50',
            'default' => '3000',
            'description' => 'Đơn giá dùng để ước tính chi phí điện năng trên trang Báo cáo.',
        ],
    ];

    public function index(array $context): void
    {
        $settingModel = new SettingModel();
        $flashSuccess = null;
        $flashErrors = [];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!AuthService::isValidCsrf($_POST['_csrf_token'] ?? null)) {
                http_response_code(403);
                exit('Token bảo mật không hợp lệ.');
            }

            $toSave = [];

            foreach (self::DEFINITIONS as $key => $meta) {
                $raw = trim((string) ($_POST[$key] ?? ''));

                if ($meta['type'] === 'time') {
                    if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $raw)) {
                        $flashErrors[] = "{$meta['label']} phải có định dạng HH:MM (ví dụ 22:00).";
                        continue;
                    }
                    $value = $raw;
                } elseif ($meta['type'] === 'int') {
                    $parsed = filter_var($raw, FILTER_VALIDATE_INT);
                    if ($parsed === false || $parsed < $meta['min'] || $parsed > $meta['max']) {
                        $flashErrors[] = "{$meta['label']} phải là số nguyên từ {$meta['min']} đến {$meta['max']}.";
                        continue;
                    }
                    $value = (string) $parsed;
                } else {
                    $parsed = filter_var($raw, FILTER_VALIDATE_FLOAT);
                    if ($parsed === false || $parsed < $meta['min'] || $parsed > $meta['max']) {
                        $flashErrors[] = "{$meta['label']} phải là số từ {$meta['min']} đến {$meta['max']}.";
                        continue;
                    }
                    $value = (string) $parsed;
                }

                $toSave[$key] = [
                    'value' => $value,
                    'description' => $meta['description'],
                ];
            }

            if (!$flashErrors) {
                $settingModel->upsertMany($toSave);
                $flashSuccess = 'Đã lưu cấu hình hệ thống thành công.';
            }
        }

        $stored = $settingModel->getAll();
        $fields = [];
        foreach (self::DEFINITIONS as $key => $meta) {
            $fields[$key] = array_merge($meta, [
                'value' => $stored[$key]['setting_value'] ?? $meta['default'],
                'updated_at' => $stored[$key]['updated_at'] ?? null,
            ]);
        }

        $this->render('settings/index', [
            'activePage' => $context['activePage'],
            'pageTitle' => $context['pageTitle'],
            'fields' => $fields,
            'flashSuccess' => $flashSuccess,
            'flashErrors' => $flashErrors,
            'csrfToken' => $context['csrfToken'],
            'currentUser' => $context['currentUser'],
        ]);
    }
}
