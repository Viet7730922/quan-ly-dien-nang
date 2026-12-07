<?php

declare(strict_types=1);

require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/aggregation.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Script này chỉ được chạy từ dòng lệnh.');
}

$options = getopt('', ['days::']);
$days = max(1, min((int) ($options['days'] ?? 90), 3650));
$from = new DateTimeImmutable('-' . $days . ' days', new DateTimeZone('UTC'));
$result = rebuildAggregates($pdo, $from);

echo 'Hoàn tất tổng hợp: ' . json_encode($result, JSON_UNESCAPED_UNICODE) . "\n";
