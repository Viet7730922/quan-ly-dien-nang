<?php

declare(strict_types=1);

require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/batch_anomaly_detector.php';
require __DIR__ . '/../includes/aggregation.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Script này chỉ được chạy từ dòng lệnh.');
}

$options = getopt('', ['days::']);
$days = max(1, min((int) ($options['days'] ?? 7), 365));
$from = new DateTimeImmutable('-' . $days . ' days', new DateTimeZone('UTC'));
$result = detectHistoricalAnomalies($pdo, $from);
$aggregates = rebuildAggregates($pdo, $from);

echo 'Hoàn tất phát hiện: ' . json_encode($result, JSON_UNESCAPED_UNICODE) . "\n";
echo 'Đã cập nhật tổng hợp: ' . json_encode($aggregates, JSON_UNESCAPED_UNICODE) . "\n";
