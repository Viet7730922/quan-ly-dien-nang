<?php
/**
 * Chèn dữ liệu mô phỏng có nhãn vào database và đo TP, FP, FN.
 *
 * Chạy mặc định 30 ngày:
 * php tests/evaluate_anomaly_accuracy.php
 *
 * Tùy chỉnh số ngày và xóa dữ liệu benchmark của lần chạy trước:
 * php tests/evaluate_anomaly_accuracy.php --days=30 --replace
 *
 * Chỉ xem logic dọn dữ liệu mà không chạy benchmark:
 * php tests/evaluate_anomaly_accuracy.php --clean
 */

require_once __DIR__ . '/../backend/bootstrap.php';

$pdo = Database::getInstance()->getConnection();
$options = getopt('', ['days::', 'replace', 'clean']);
$totalDays = max(1, min((int) ($options['days'] ?? 30), 365));
$replace = array_key_exists('replace', $options);
$cleanOnly = array_key_exists('clean', $options);

$pdo->exec("
    CREATE TABLE IF NOT EXISTS anomaly_benchmark_runs (
        id VARCHAR(32) NOT NULL PRIMARY KEY,
        room_id INT UNSIGNED NOT NULL,
        from_at DATETIME NOT NULL,
        to_at DATETIME NOT NULL,
        total_tp INT UNSIGNED NOT NULL DEFAULT 0,
        total_fp INT UNSIGNED NOT NULL DEFAULT 0,
        total_fn INT UNSIGNED NOT NULL DEFAULT 0,
        precision_percent DECIMAL(8,2) NOT NULL DEFAULT 0,
        recall_percent DECIMAL(8,2) NOT NULL DEFAULT 0,
        f1_percent DECIMAL(8,2) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB
");

$pdo->exec("
    CREATE TABLE IF NOT EXISTS anomaly_benchmark_ground_truth (
        run_id VARCHAR(32) NOT NULL,
        reading_id BIGINT UNSIGNED NOT NULL,
        detected_at DATETIME NOT NULL,
        anomaly_type VARCHAR(50) NOT NULL,
        PRIMARY KEY (run_id, reading_id, anomaly_type),
        INDEX idx_benchmark_lookup (run_id, detected_at, anomaly_type),
        CONSTRAINT fk_benchmark_gt_run
            FOREIGN KEY (run_id) REFERENCES anomaly_benchmark_runs(id) ON DELETE CASCADE,
        CONSTRAINT fk_benchmark_gt_reading
            FOREIGN KEY (reading_id) REFERENCES power_readings(id) ON DELETE CASCADE
    ) ENGINE=InnoDB
");

$pdo->exec("
    CREATE TABLE IF NOT EXISTS anomaly_benchmark_results (
        run_id VARCHAR(32) NOT NULL,
        anomaly_type VARCHAR(50) NOT NULL,
        tp INT UNSIGNED NOT NULL DEFAULT 0,
        fp INT UNSIGNED NOT NULL DEFAULT 0,
        fn INT UNSIGNED NOT NULL DEFAULT 0,
        precision_percent DECIMAL(8,2) NOT NULL DEFAULT 0,
        recall_percent DECIMAL(8,2) NOT NULL DEFAULT 0,
        f1_percent DECIMAL(8,2) NOT NULL DEFAULT 0,
        PRIMARY KEY (run_id, anomaly_type),
        CONSTRAINT fk_benchmark_result_run
            FOREIGN KEY (run_id) REFERENCES anomaly_benchmark_runs(id) ON DELETE CASCADE
    ) ENGINE=InnoDB
");

$benchmarkFrom = new DateTimeImmutable('2099-12-01 00:00:00', new DateTimeZone('Asia/Bangkok'));
$benchmarkTo = $benchmarkFrom->modify('+' . $totalDays . ' days');
$fromStr = $benchmarkFrom->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
$toStr = $benchmarkTo->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');

// Luôn dọn benchmark cũ trước khi chạy lại để không nhân đôi kết quả.
if ($replace || $cleanOnly) {
    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'DELETE FROM anomalies
             WHERE detected_at >= ? AND detected_at < ?'
        )->execute([$fromStr, $toStr]);
        $pdo->prepare(
            'DELETE FROM power_readings
             WHERE recorded_at >= ? AND recorded_at < ?'
        )->execute([$fromStr, $toStr]);
        $pdo->prepare(
            'DELETE FROM anomaly_benchmark_runs
             WHERE from_at < ? AND to_at > ?'
        )->execute([$toStr, $fromStr]);
        $pdo->commit();
        echo "Đã dọn dữ liệu benchmark trong khoảng {$fromStr} đến {$toStr}.\n";
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

if ($cleanOnly) {
    exit(0);
}

$settings = $pdo->query(
    'SELECT setting_key, setting_value FROM settings'
)->fetchAll(PDO::FETCH_KEY_PAIR);

$windowSize = max(6, (int) ($settings['moving_avg_window'] ?? 12));
$spikePercent = (float) ($settings['spike_percent'] ?? 50.0);
$nightMaxPower = (float) ($settings['night_max_power'] ?? 300.0);
$intervalSec = max(5, (int) ($settings['telemetry_interval_seconds'] ?? 10));
$nightStart = $settings['night_start'] ?? '22:00';
$nightEnd = $settings['night_end'] ?? '06:00';
$samplesPerDay = 288;
$nightStartTime = DateTimeImmutable::createFromFormat('!H:i', $nightStart);
$nightEndTime = DateTimeImmutable::createFromFormat('!H:i', $nightEnd);
if (
    $nightStartTime === false
    || $nightEndTime === false
    || $nightStartTime->format('H:i') !== $nightStart
    || $nightEndTime->format('H:i') !== $nightEnd
) {
    fwrite(STDERR, "[ERR] Cấu hình khung giờ ban đêm không hợp lệ.\n");
    exit(1);
}
$nightStartMinute = ((int) $nightStartTime->format('G') * 60)
    + (int) $nightStartTime->format('i');
$nightEndMinute = ((int) $nightEndTime->format('G') * 60)
    + (int) $nightEndTime->format('i');
$nightDuration = $nightEndMinute - $nightStartMinute;
if ($nightDuration <= 0) {
    $nightDuration += 24 * 60;
}
$nightIndexOffset = intdiv(
    ($nightStartMinute + intdiv($nightDuration, 2)) % (24 * 60),
    5
);
if ($nightIndexOffset >= $samplesPerDay) {
    throw new RuntimeException('Khung giờ ban đêm không nằm trong chu kỳ mẫu.');
}

$roomStmt = $pdo->query("
    SELECT r.id AS room_id, r.room_code, r.room_type, r.baseline_power, r.max_power,
           d.id AS device_id
    FROM rooms r
    JOIN devices d ON d.room_id = r.id
    WHERE r.room_type IN ('phong_hoc', 'phong_may')
    ORDER BY r.id
    LIMIT 1
");
$room = $roomStmt->fetch(PDO::FETCH_ASSOC);
if (!$room) {
    fwrite(STDERR, "[ERR] Không tìm thấy phòng học/phòng máy có thiết bị.\n");
    exit(1);
}

$roomId = (int) $room['room_id'];
$deviceId = (int) $room['device_id'];
$baselinePower = max(150.0, (float) $room['baseline_power']);
$maxPower = max(2000.0, (float) $room['max_power']);
$stepSec = 300;
$totalSteps = $samplesPerDay * $totalDays;
$stableWindowSize = max(24, $windowSize);
$eventGap = max(40, $stableWindowSize + 5);
$eventStart = 120;
$missingThresholdSeconds = max($intervalSec * 3, 900);
$missingSampleCount = intdiv($missingThresholdSeconds, $stepSec) + 1;

// Khóa lại khoảng benchmark để lần chạy sau không ghép chồng dữ liệu.
$collision = $pdo->prepare(
    'SELECT COUNT(*) FROM power_readings
     WHERE room_id = ? AND recorded_at >= ? AND recorded_at < ?'
);
$collision->execute([$roomId, $fromStr, $toStr]);
if ((int) $collision->fetchColumn() !== 0) {
    fwrite(STDERR, "[ERR] Khoảng benchmark đã có dữ liệu. Chạy lại với --replace.\n");
    exit(1);
}

$runId = 'bench-' . gmdate('Ymd-His');
$insertRun = $pdo->prepare(
    'INSERT INTO anomaly_benchmark_runs
     (id, room_id, from_at, to_at)
     VALUES (?, ?, ?, ?)'
);
$insertRun->execute([$runId, $roomId, $fromStr, $toStr]);

$samples = [];
$startTimestamp = $benchmarkFrom->getTimestamp();

for ($i = 0; $i < $totalSteps; $i++) {
    $timestamp = $startTimestamp + ($i * $stepSec);
    $hour = (int) (new DateTimeImmutable('@' . $timestamp))
        ->setTimezone(new DateTimeZone('Asia/Bangkok'))
        ->format('G');
    $base = ($hour >= 7 && $hour <= 20) ? $baselinePower : 40.0;
    $noise = (($i % 5) - 2) * ($base * 0.015);

    $samples[$i] = [
        'ts' => $timestamp,
        'power_w' => round(max(10.0, $base + $noise), 2),
        'is_missing' => false,
        'labels' => [],
    ];
}

// Chèn nhiều điểm bất thường: năm nhóm x mỗi ngày.
for ($day = 0; $day < $totalDays; $day++) {
    $dayOffset = $day * $samplesPerDay;

    $overloadIndex = $dayOffset + $eventStart;
    $spikeIndex = $dayOffset + $eventStart + $eventGap;
    $zscoreIndex = $dayOffset + $eventStart + ($eventGap * 2);
    $nightIndex = $dayOffset + $nightIndexOffset;
    $missingStartIndex = $dayOffset + 70;

    $samples[$overloadIndex]['power_w'] = round($maxPower * 1.15, 2);
    $samples[$overloadIndex]['labels'][] = 'overload';
    $previousPower = max($samples[$overloadIndex - 1]['power_w'], 1.0);
    $increase = (($samples[$overloadIndex]['power_w'] - $previousPower) / $previousPower) * 100;
    if ($increase >= $spikePercent && ($samples[$overloadIndex]['power_w'] - $previousPower) >= 300) {
        $samples[$overloadIndex]['labels'][] = 'sudden_spike';
        $samples[$overloadIndex]['labels'][] = 'zscore';
    }

    $previousPower = max($samples[$spikeIndex - 1]['power_w'], 1.0);
    $targetPower = min(
        $maxPower * 0.85,
        max($previousPower * (1 + ($spikePercent + 35) / 100), $previousPower + 450)
    );
    $samples[$spikeIndex]['power_w'] = round($targetPower, 2);
    $samples[$spikeIndex]['labels'][] = 'sudden_spike';
    $samples[$spikeIndex]['labels'][] = 'zscore';

    for ($k = $zscoreIndex - $stableWindowSize; $k < $zscoreIndex; $k++) {
        if (isset($samples[$k])) {
            $samples[$k]['power_w'] = round($baselinePower + (($k % 2 === 0) ? 3.0 : -3.0), 2);
        }
    }
    $samples[$zscoreIndex]['power_w'] = round($baselinePower * 1.38, 2);
    $samples[$zscoreIndex]['labels'][] = 'zscore';

    $samples[$nightIndex - 2]['power_w'] = round($nightMaxPower * 0.70, 2);
    $samples[$nightIndex - 1]['power_w'] = round($nightMaxPower * 0.95, 2);
    $samples[$nightIndex]['power_w'] = round($nightMaxPower + 180.0, 2);
    $samples[$nightIndex]['labels'][] = 'night_high';

    $resumeIndex = $missingStartIndex + $missingSampleCount;
    if ($resumeIndex >= $totalSteps) {
        throw new RuntimeException('Chu kỳ mất dữ liệu vượt quá số mẫu benchmark.');
    }
    for ($m = 0; $m < $missingSampleCount; $m++) {
        $samples[$missingStartIndex + $m]['is_missing'] = true;
    }
    $samples[$resumeIndex]['labels'][] = 'missing_data';
}

$detector = new AnomalyDetectorService($pdo);
$insertReading = $pdo->prepare("
    INSERT INTO power_readings
    (room_id, device_id, recorded_at, sequence_no, voltage_v, current_a,
     power_w, energy_kwh, quality, is_missing)
    VALUES (?, ?, ?, ?, 220, ?, ?, ?, 'good', 0)
");
$insertGroundTruth = $pdo->prepare(
    'INSERT INTO anomaly_benchmark_ground_truth
     (run_id, reading_id, detected_at, anomaly_type)
     VALUES (?, ?, ?, ?)'
);

$groundTruth = [];
$cumKwh = 0.0;

$pdo->beginTransaction();
try {
    foreach ($samples as $i => $sample) {
        if ($sample['is_missing']) {
            continue;
        }

        $recordedAt = gmdate('Y-m-d H:i:s', $sample['ts']);
        $power = $sample['power_w'];
        $cumKwh += ($power / 1000.0) * ($stepSec / 3600.0);

        $insertReading->execute([
            $roomId,
            $deviceId,
            $recordedAt,
            $i + 1,
            round($power / (220.0 * 0.92), 4),
            $power,
            round($cumKwh, 6),
        ]);
        $readingId = (int) $pdo->lastInsertId();

        foreach (array_unique($sample['labels']) as $type) {
            $insertGroundTruth->execute([$runId, $readingId, $recordedAt, $type]);
            $groundTruth[$recordedAt][$type] = true;
        }

        $detector->detectRealtime($room, [
            'id' => $readingId,
            'recorded_at' => $recordedAt,
            'power_w' => $power,
        ]);
    }

    $detector->detectHistorical(
        new DateTimeImmutable($fromStr, new DateTimeZone('UTC'))
    );
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

$predictionStatement = $pdo->prepare("
    SELECT a.detected_at, a.anomaly_type
    FROM anomalies a
    JOIN power_readings pr ON pr.id = a.reading_id
    WHERE a.room_id = ?
      AND pr.recorded_at >= ?
      AND pr.recorded_at < ?
");
$predictionStatement->execute([$roomId, $fromStr, $toStr]);
$predicted = [];
foreach ($predictionStatement->fetchAll(PDO::FETCH_ASSOC) as $prediction) {
    $predicted[$prediction['detected_at']][$prediction['anomaly_type']] = true;
}

$types = ['overload', 'sudden_spike', 'zscore', 'night_high', 'missing_data'];
$metrics = [];
foreach ($types as $type) {
    $metrics[$type] = ['TP' => 0, 'FP' => 0, 'FN' => 0];
}

foreach ($groundTruth as $timestamp => $typesAtPoint) {
    foreach ($typesAtPoint as $type => $_) {
        if (isset($predicted[$timestamp][$type])) {
            $metrics[$type]['TP']++;
        } else {
            $metrics[$type]['FN']++;
        }
    }
}

foreach ($predicted as $timestamp => $typesAtPoint) {
    foreach ($typesAtPoint as $type => $_) {
        if (isset($metrics[$type]) && !isset($groundTruth[$timestamp][$type])) {
            $metrics[$type]['FP']++;
        }
    }
}

$insertResult = $pdo->prepare(
    'INSERT INTO anomaly_benchmark_results
     (run_id, anomaly_type, tp, fp, fn, precision_percent, recall_percent, f1_percent)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
);
$updateRun = $pdo->prepare(
    'UPDATE anomaly_benchmark_runs
     SET total_tp = ?, total_fp = ?, total_fn = ?,
         precision_percent = ?, recall_percent = ?, f1_percent = ?
     WHERE id = ?'
);

echo "\n=== ĐÁNH GIÁ {$totalDays} NGÀY - RUN {$runId} - PHÒNG {$room['room_code']} ===\n";
printf("%-15s | %6s | %6s | %6s | %9s | %9s | %9s\n",
    'Loại', 'TP', 'FP', 'FN', 'Precision', 'Recall', 'F1');
echo str_repeat('-', 80) . "\n";

$totalTp = $totalFp = $totalFn = 0;
foreach ($types as $type) {
    $tp = $metrics[$type]['TP'];
    $fp = $metrics[$type]['FP'];
    $fn = $metrics[$type]['FN'];
    $totalTp += $tp;
    $totalFp += $fp;
    $totalFn += $fn;

    $precision = ($tp + $fp) > 0 ? ($tp / ($tp + $fp)) * 100 : 0.0;
    $recall = ($tp + $fn) > 0 ? ($tp / ($tp + $fn)) * 100 : 0.0;
    $f1 = ($precision + $recall) > 0
        ? (2 * $precision * $recall) / ($precision + $recall)
        : 0.0;

    $insertResult->execute([
        $runId, $type, $tp, $fp, $fn,
        round($precision, 2), round($recall, 2), round($f1, 2),
    ]);

    printf("%-15s | %6d | %6d | %6d | %8.2f%% | %8.2f%% | %8.2f%%\n",
        $type, $tp, $fp, $fn, $precision, $recall, $f1);
}

$overallPrecision = ($totalTp + $totalFp) > 0
    ? ($totalTp / ($totalTp + $totalFp)) * 100
    : 0.0;
$overallRecall = ($totalTp + $totalFn) > 0
    ? ($totalTp / ($totalTp + $totalFn)) * 100
    : 0.0;
$overallF1 = ($overallPrecision + $overallRecall) > 0
    ? (2 * $overallPrecision * $overallRecall) / ($overallPrecision + $overallRecall)
    : 0.0;

$updateRun->execute([
    $totalTp, $totalFp, $totalFn,
    round($overallPrecision, 2),
    round($overallRecall, 2),
    round($overallF1, 2),
    $runId,
]);

echo str_repeat('-', 80) . "\n";
printf("%-15s | %6d | %6d | %6d | %8.2f%% | %8.2f%% | %8.2f%%\n\n",
    'TỔNG HỢP', $totalTp, $totalFp, $totalFn,
    $overallPrecision, $overallRecall, $overallF1);

echo "Đã lưu dữ liệu và kết quả trong database.\n";
echo "SQL kiểm tra ground truth:\n";
echo "  SELECT * FROM anomaly_benchmark_ground_truth WHERE run_id = '{$runId}';\n";
echo "SQL kiểm tra kết quả:\n";
echo "  SELECT * FROM anomaly_benchmark_results WHERE run_id = '{$runId}';\n";