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

$options = getopt('', ['days::', 'interval::']);
$days = max(1, min((int) ($options['days'] ?? 14), 90));
$intervalSeconds = max(60, min((int) ($options['interval'] ?? 300), 3600));
$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$endTimestamp = intdiv($now->getTimestamp(), $intervalSeconds) * $intervalSeconds;
$startTimestamp = $endTimestamp - ($days * 86400);
$from = (new DateTimeImmutable('@' . $startTimestamp))->setTimezone(new DateTimeZone('UTC'));

$devices = $pdo->query(
    'SELECT d.id AS device_id, d.device_uid, d.room_id, r.room_code, r.room_type,
            r.baseline_power, r.max_power
     FROM devices d
     JOIN rooms r ON r.id = d.room_id
     ORDER BY d.id'
)->fetchAll();

if (!$devices) {
    exit("Không có thiết bị. Hãy import sql/database.sql trước.\n");
}

$insert = $pdo->prepare(
    'INSERT INTO power_readings (
        room_id, device_id, recorded_at, sequence_no,
        voltage_v, current_a, power_w, power_factor,
        frequency_hz, energy_kwh, signal_rssi, quality
     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE
        voltage_v = VALUES(voltage_v),
        current_a = VALUES(current_a),
        power_w = VALUES(power_w),
        power_factor = VALUES(power_factor),
        frequency_hz = VALUES(frequency_hz),
        energy_kwh = VALUES(energy_kwh),
        signal_rssi = VALUES(signal_rssi),
        quality = VALUES(quality)'
);

$randomFloat = static fn (float $min, float $max): float =>
    $min + (mt_rand() / mt_getrandmax()) * ($max - $min);

$totalRows = 0;
$pdo->beginTransaction();

foreach ($devices as $device) {
    $energyStatement = $pdo->prepare(
        'SELECT COALESCE(MAX(energy_kwh), ?) FROM power_readings WHERE device_id = ? AND recorded_at < ?'
    );
    $initialEnergy = $randomFloat(80, 350);
    $energyStatement->execute([$initialEnergy, $device['device_id'], $from->format('Y-m-d H:i:s')]);
    $energy = (float) $energyStatement->fetchColumn();

    $sequenceStatement = $pdo->prepare(
        'SELECT COALESCE(MAX(sequence_no), 0) FROM power_readings WHERE device_id = ?'
    );
    $sequenceStatement->execute([$device['device_id']]);
    $sequence = (int) $sequenceStatement->fetchColumn() + 1;

    for ($timestamp = $startTimestamp; $timestamp <= $endTimestamp; $timestamp += $intervalSeconds) {
        $utc = (new DateTimeImmutable('@' . $timestamp))->setTimezone(new DateTimeZone('UTC'));
        $local = $utc->setTimezone(new DateTimeZone('Asia/Bangkok'));
        $hour = (int) $local->format('G');
        $weekday = (int) $local->format('N');
        $isWeekday = $weekday <= 5;
        $baseline = (float) $device['baseline_power'];

        if ($device['room_type'] === 'ky_tuc_xa') {
            $factor = ($hour >= 18 || $hour < 1) ? $randomFloat(0.75, 1.35)
                : (($hour >= 6 && $hour < 9) ? $randomFloat(0.55, 1.0) : $randomFloat(0.12, 0.45));
        } elseif ($device['room_type'] === 'phong_may') {
            $factor = ($isWeekday && $hour >= 7 && $hour < 21)
                ? $randomFloat(0.85, 1.45)
                : $randomFloat(0.05, 0.18);
        } else {
            $factor = ($isWeekday && $hour >= 7 && $hour < 18)
                ? $randomFloat(0.6, 1.35)
                : $randomFloat(0.03, 0.16);
        }

        $power = max(15, $baseline * $factor + $randomFloat(-45, 45));
        if (mt_rand(1, 1000) <= 4) {
            $power *= $randomFloat(2.1, 3.4);
        }

        $voltage = $randomFloat(216.5, 224.5);
        $powerFactor = $randomFloat(0.88, 0.98);
        $current = $power / max($voltage * $powerFactor, 1);
        $energy += ($power / 1000) * ($intervalSeconds / 3600);
        $recordedAt = $utc->format('Y-m-d H:i:s');

        $insert->execute([
            $device['room_id'],
            $device['device_id'],
            $recordedAt,
            $sequence++,
            round($voltage, 3),
            round($current, 4),
            round($power, 3),
            round($powerFactor, 4),
            round($randomFloat(49.85, 50.15), 3),
            round($energy, 6),
            mt_rand(-76, -45),
            'good',
        ]);
        $totalRows++;
    }

    $updateDevice = $pdo->prepare(
        "UPDATE devices SET status = 'online', last_seen_at = ?, firmware_version = 'simulator-1.0' WHERE id = ?"
    );
    $updateDevice->execute([
        (new DateTimeImmutable('@' . $endTimestamp))->format('Y-m-d H:i:s'),
        $device['device_id'],
    ]);
}

$pdo->commit();
$detection = detectHistoricalAnomalies($pdo, $from);
$aggregates = rebuildAggregates($pdo, $from);

echo 'Đã tạo/cập nhật ' . $totalRows . ' mẫu telemetry cho ' . $days . " ngày.\n";
echo 'Đã đánh giá ' . $detection['evaluated'] . ' mẫu và thêm ' . $detection['inserted'] . " cảnh báo.\n";
echo 'Đã làm mới bảng tổng hợp: ' . json_encode($aggregates, JSON_UNESCAPED_UNICODE) . "\n";
