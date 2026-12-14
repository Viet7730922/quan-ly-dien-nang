<?php
/**
 * Đánh giá độ chính xác thuật toán phát hiện bất thường (CLO2)
 * Chạy qua CLI: php tests/evaluate_anomaly_accuracy.php
 */

require_once __DIR__ . '/../backend/bootstrap.php';

$pdo = Database::getInstance()->getConnection();

// Đọc cấu hình ngưỡng hiện tại từ bảng settings
$settingsStmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
$settings = $settingsStmt->fetchAll(PDO::FETCH_KEY_PAIR);

$windowSize      = max(6, (int)($settings['moving_avg_window'] ?? 12));
$spikePercent    = (float)($settings['spike_percent'] ?? 50.0);
$nightMaxPower   = (float)($settings['night_max_power'] ?? 300.0);
$intervalSec     = max(5, (int)($settings['telemetry_interval_seconds'] ?? 10));
$nightStart = $settings['night_start'] ?? '22:00';
$nightEnd = $settings['night_end'] ?? '06:00';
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
$nightStartMinute = ((int)$nightStartTime->format('G') * 60) + (int)$nightStartTime->format('i');
$nightEndMinute = ((int)$nightEndTime->format('G') * 60) + (int)$nightEndTime->format('i');
$nightDuration = $nightEndMinute - $nightStartMinute;
if ($nightDuration <= 0) {
    $nightDuration += 24 * 60;
}
$nightOffset = max(2, intdiv(($nightStartMinute + intdiv($nightDuration, 2)) % (24 * 60), 5));

// Chọn phòng có thiết bị, không chọn ký túc xá vì detector bỏ qua tải ban đêm ở loại phòng này.
$roomStmt = $pdo->query("
    SELECT r.id AS room_id, r.room_code, r.room_type, r.baseline_power, r.max_power, d.id AS device_id
    FROM rooms r
    JOIN devices d ON d.room_id = r.id
    WHERE r.room_type IN ('phong_hoc', 'phong_may')
    ORDER BY r.id
    LIMIT 1
");
$room = $roomStmt->fetch(PDO::FETCH_ASSOC);

if (!$room) {
    fwrite(STDERR, "[ERR] Không tìm thấy phòng học/phòng máy có thiết bị để chạy kiểm thử.\n");
    exit(1);
}

$roomId        = (int)$room['room_id'];
$deviceId      = (int)$room['device_id'];
$baselinePower = max(150.0, (float)$room['baseline_power']);
$maxPower      = max(2000.0, (float)$room['max_power']);

$stepSec = 300;
$missingThresholdSeconds = max($intervalSec * 3, 900);
$missingSampleCount = intdiv($missingThresholdSeconds, $stepSec) + 1;
$stableWindowSize = max(24, $windowSize);
$eventGap = max(40, $stableWindowSize + 5);
$eventStart = 120;
if ($eventStart + ($eventGap * 2) >= 240) {
    fwrite(STDERR, "[ERR] Cửa sổ cấu hình quá lớn cho bộ dữ liệu benchmark trong ngày.\n");
    exit(1);
}

// Dùng một khoảng thời gian riêng và rollback để không thay đổi dữ liệu hiện có.
$pdo->beginTransaction();

try {
    $startTime = (new DateTimeImmutable('2099-12-01 00:00:00', new DateTimeZone('Asia/Bangkok')))->getTimestamp();

    // 1. Tạo chuỗi dữ liệu nền bình thường trong 5 ngày (mỗi mẫu cách nhau 5 phút).
    $samplesPerDay = 288;
    $totalDays = 5;
    $totalSteps = $samplesPerDay * $totalDays;
    if ($nightOffset >= $samplesPerDay) {
        throw new RuntimeException('Không thể đặt mẫu ban đêm trong chu kỳ dữ liệu benchmark.');
    }
    $samples    = [];

    for ($i = 0; $i < $totalSteps; $i++) {
        $ts   = $startTime + ($i * $stepSec);
        $hour = (int)(new DateTimeImmutable('@' . $ts))
            ->setTimezone(new DateTimeZone('Asia/Bangkok'))
            ->format('G');

        // Ban ngày hoạt động ổn định quanh baseline (±3%), ban đêm nghỉ (~40W)
        $isDay = ($hour >= 7 && $hour <= 20);
        $base  = $isDay ? $baselinePower : 40.0;
        $noise = (($i % 5) - 2) * ($base * 0.015); // dao động nhỏ có kiểm soát
        $power = round(max(10.0, $base + $noise), 2);

        $samples[$i] = [
            'ts'         => $ts,
            'power_w'    => $power,
            'is_missing' => false,
            'labels'     => [], // Danh sách nhãn bất thường kỳ vọng tại điểm này
        ];
    }

    // 2. Chèn chủ đích các điểm bất thường có gắn nhãn (Ground Truth)
    // Các nhóm chính cách nhau tối thiểu 40 mẫu để cửa sổ trượt hồi phục.

    // Mỗi ngày có một mẫu cho từng nhóm, cách nhau đủ xa để cửa sổ đo không chồng lấn.
    $overloadIndices = [];
    $spikeIndices = [];
    $zscoreIndices = [];
    $nightIndices = [];
    $missingStartIndices = [];
    for ($day = 0; $day < $totalDays; $day++) {
        $dayOffset = $day * $samplesPerDay;
        $overloadIndices[] = $dayOffset + $eventStart;
        $spikeIndices[] = $dayOffset + $eventStart + $eventGap;
        $zscoreIndices[] = $dayOffset + $eventStart + ($eventGap * 2);
        $nightIndices[] = $dayOffset + $nightOffset;
        $missingStartIndices[] = $dayOffset + 70;
    }

    // Nhóm A: Quá tải công suất (overload).
    foreach ($overloadIndices as $idx) {
        $samples[$idx]['power_w']  = round($maxPower * 1.15, 2); // vượt 15% công suất tối đa
        $samples[$idx]['labels'][] = 'overload';
        $increase = (($samples[$idx]['power_w'] - $samples[$idx - 1]['power_w']) / max($samples[$idx - 1]['power_w'], 1.0)) * 100;
        if ($increase >= $spikePercent && ($samples[$idx]['power_w'] - $samples[$idx - 1]['power_w']) >= 300) {
            $samples[$idx]['labels'][] = 'sudden_spike';
            $samples[$idx]['labels'][] = 'zscore';
        }
    }

    // Nhóm B: Tăng công suất đột ngột (sudden_spike) nhưng chưa quá tải.
    foreach ($spikeIndices as $idx) {
        $prevW = $samples[$idx - 1]['power_w'];
        // Tạo bước tăng rõ rệt nhưng giữ dưới max_power để tách khỏi nhóm overload.
        $targetW = min($maxPower * 0.85, max($prevW * (1 + ($spikePercent + 35) / 100), $prevW + 450));
        $samples[$idx]['power_w']  = round($targetW, 2);
        $samples[$idx]['labels'][] = 'sudden_spike';
        $samples[$idx]['labels'][] = 'zscore';
    }

    // Nhóm C: Bất thường thống kê Z-score chưa đạt mức sudden_spike.
    foreach ($zscoreIndices as $idx) {
        // Giữ ổn định cả cửa sổ realtime và cửa sổ lịch sử cấu hình được.
        for ($k = $idx - $stableWindowSize; $k < $idx; $k++) {
            $samples[$k]['power_w'] = round($baselinePower + (($k % 2 === 0) ? 3.0 : -3.0), 2);
        }
        // Tăng ~35% so với baseline (dưới ngưỡng spike 50% nhưng Z-score > 3.0)
        $samples[$idx]['power_w']  = round($baselinePower * 1.38, 2);
        $samples[$idx]['labels'][] = 'zscore';
    }

    // Nhóm D: Tiêu thụ cao ban đêm (night_high, khung cấu hình mặc định 22:00 - 06:00).
    foreach ($nightIndices as $idx) {
        // Nâng dần 2 mẫu trước để tách bạch với sudden_spike, tập trung kiểm tra night_high
        $samples[$idx - 2]['power_w'] = round($nightMaxPower * 0.7, 2);
        $samples[$idx - 1]['power_w'] = round($nightMaxPower * 0.95, 2);
        $samples[$idx]['power_w']     = round($nightMaxPower + 180.0, 2);
        $samples[$idx]['labels'][]    = 'night_high';
    }

    // Nhóm E: Mất dữ liệu cảm biến (missing_data), mỗi ngày một khoảng trống.
    foreach ($missingStartIndices as $startIdx) {
        $resumeIdx = $startIdx + $missingSampleCount;
        if ($resumeIdx >= $totalSteps) {
            throw new RuntimeException('Chu kỳ telemetry cấu hình quá dài cho bộ dữ liệu benchmark 5 ngày.');
        }
        for ($m = 0; $m < $missingSampleCount; $m++) {
            $samples[$startIdx + $m]['is_missing'] = true;
        }
        // Mẫu ngay sau khoảng mất dữ liệu là điểm batch detector phát hiện missing_data.
        $samples[$resumeIdx]['labels'][] = 'missing_data';
    }

    // 3. Nạp dữ liệu vào power_readings và gọi AnomalyDetectorService
    $detector = new AnomalyDetectorService($pdo);
    $insertStmt = $pdo->prepare("
        INSERT INTO power_readings
        (room_id, device_id, recorded_at, sequence_no, voltage_v, current_a, power_w, energy_kwh, quality, is_missing)
        VALUES (:room_id, :device_id, :recorded_at, :seq, 220.0, :current_a, :power_w, :energy_kwh, 'good', 0)
    ");

    $cumKwh = 0.0;
    $groundTruthMap = []; // [recorded_at => [anomaly_type => true]]
    $fromStr = gmdate('Y-m-d H:i:s', $startTime);
    $toStr = gmdate('Y-m-d H:i:s', $startTime + ($totalSteps * $stepSec));

    $collisionStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM power_readings WHERE room_id = ? AND recorded_at >= ? AND recorded_at < ?'
    );
    $collisionStmt->execute([$roomId, $fromStr, $toStr]);
    if ((int)$collisionStmt->fetchColumn() !== 0) {
        throw new RuntimeException('Khoảng thời gian benchmark đã có dữ liệu; không ghi đè dữ liệu hiện có.');
    }

    foreach ($samples as $i => $s) {
        if ($s['is_missing']) {
            continue; // Giả lập mất kết nối: không gửi gói tin lên server
        }

        $recordedAt = gmdate('Y-m-d H:i:s', $s['ts']);
        $powerW     = $s['power_w'];
        $currentA   = round($powerW / (220.0 * 0.92), 4);
        $cumKwh    += ($powerW / 1000.0) * ($stepSec / 3600.0);

        $insertStmt->execute([
            'room_id'     => $roomId,
            'device_id'   => $deviceId,
            'recorded_at' => $recordedAt,
            'seq'         => $i + 1,
            'current_a'   => $currentA,
            'power_w'     => $powerW,
            'energy_kwh'  => round($cumKwh, 6),
        ]);
        $readingId = (int)$pdo->lastInsertId();

        foreach ($s['labels'] as $lbl) {
            $groundTruthMap[$recordedAt][$lbl] = true;
        }

        $detector->detectRealtime($room, [
            'id' => $readingId,
            'recorded_at' => $recordedAt,
            'power_w' => $powerW,
        ]);
    }

    // Gọi quét lịch sử theo lô để phát hiện missing_data
    $detector->detectHistorical(new DateTimeImmutable($fromStr, new DateTimeZone('UTC')));

    // 4. Truy xuất kết quả dự đoán từ bảng anomalies và tính TP, FP, FN
    $predStmt = $pdo->prepare("
        SELECT a.detected_at, a.anomaly_type
        FROM anomalies a
        JOIN power_readings pr ON pr.id = a.reading_id
        WHERE a.room_id = ?
          AND pr.recorded_at >= ?
          AND pr.recorded_at < ?
    ");
    $predStmt->execute([$roomId, $fromStr, $toStr]);
    $predictions = $predStmt->fetchAll(PDO::FETCH_ASSOC);

    $predictedMap = [];
    foreach ($predictions as $p) {
        $predictedMap[$p['detected_at']][$p['anomaly_type']] = true;
    }
    $types = ['overload', 'sudden_spike', 'zscore', 'night_high', 'missing_data'];
    $metrics = [];
    foreach ($types as $t) {
        $metrics[$t] = ['TP' => 0, 'FP' => 0, 'FN' => 0];
    }

    // Tính TP và FN dựa trên Ground Truth
    foreach ($groundTruthMap as $ts => $expectedTypes) {
        foreach ($expectedTypes as $type => $_) {
            if (isset($predictedMap[$ts][$type])) {
                $metrics[$type]['TP']++;
            } else {
                $metrics[$type]['FN']++;
            }
        }
    }

    // Tính FP (cảnh báo hệ thống sinh ra nhưng không nằm trong Ground Truth)
    foreach ($predictedMap as $ts => $predTypes) {
        foreach ($predTypes as $type => $_) {
            if (isset($metrics[$type]) && !isset($groundTruthMap[$ts][$type])) {
                $metrics[$type]['FP']++;
            }
        }
    }

    // 5. In bảng kết quả đánh giá
    echo "\n=== KẾT QUẢ ĐÁNH GIÁ ĐỘ CHÍNH XÁC PHÁT HIỆN BẤT THƯỜNG (PHÒNG {$room['room_code']}) ===\n";
    printf("%-15s | %4s | %4s | %4s | %9s | %9s | %9s\n", 'Loại bất thường', 'TP', 'FP', 'FN', 'Precision', 'Recall', 'F1-Score');
    echo str_repeat('-', 72) . "\n";

    $totTP = $totFP = $totFN = 0;
    foreach ($types as $t) {
        $tp = $metrics[$t]['TP'];
        $fp = $metrics[$t]['FP'];
        $fn = $metrics[$t]['FN'];

        $totTP += $tp;
        $totFP += $fp;
        $totFN += $fn;

        $precision = ($tp + $fp) > 0 ? ($tp / ($tp + $fp)) * 100 : 0.0;
        $recall    = ($tp + $fn) > 0 ? ($tp / ($tp + $fn)) * 100 : 0.0;
        $f1        = ($precision + $recall) > 0 ? (2 * $precision * $recall) / ($precision + $recall) : 0.0;

        printf(
            "%-15s | %4d | %4d | %4d | %8.2f%% | %8.2f%% | %8.2f%%\n",
            $t, $tp, $fp, $fn, $precision, $recall, $f1
        );
    }

    echo str_repeat('-', 72) . "\n";
    $allPrec = ($totTP + $totFP) > 0 ? ($totTP / ($totTP + $totFP)) * 100 : 0.0;
    $allRec  = ($totTP + $totFN) > 0 ? ($totTP / ($totTP + $totFN)) * 100 : 0.0;
    $allF1   = ($allPrec + $allRec) > 0 ? (2 * $allPrec * $allRec) / ($allPrec + $allRec) : 0.0;
    printf(
        "%-15s | %4d | %4d | %4d | %8.2f%% | %8.2f%% | %8.2f%%\n\n",
        'TỔNG HỢP', $totTP, $totFP, $totFN, $allPrec, $allRec, $allF1
    );

} finally {
    // Hoàn tác toàn bộ dữ liệu kiểm thử để giữ nguyên trạng thái CSDL ban đầu
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}