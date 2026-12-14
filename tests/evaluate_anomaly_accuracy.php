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

$zscoreThreshold = (float)($settings['zscore_threshold'] ?? 3.0);
$windowSize      = (int)($settings['rolling_window'] ?? 12);
$spikePercent    = (float)($settings['spike_percent'] ?? 50.0);
$nightMaxPower   = (float)($settings['night_max_power'] ?? 300.0);
$intervalSec     = max(60, (int)($settings['telemetry_interval'] ?? 300)); // mặc định 5 phút

// Lấy 1 phòng học (classroom/lab) để kiểm thử đầy đủ cả 5 loại cảnh báo (bao gồm night_high)
$roomStmt = $pdo->query("
    SELECT r.id AS room_id, r.room_code, r.room_type, r.baseline_power, r.max_power, d.id AS device_id
    FROM rooms r
    JOIN devices d ON d.room_id = r.id
    WHERE r.room_type IN ('classroom', 'lab')
    LIMIT 1
");
$room = $roomStmt->fetch(PDO::FETCH_ASSOC);

if (!$room) {
    fwrite(STDERR, "[ERR] Không tìm thấy phòng học/phòng máy trong CSDL để chạy kiểm thử.\n");
    exit(1);
}

$roomId        = (int)$room['room_id'];
$deviceId      = (int)$room['device_id'];
$baselinePower = max(150.0, (float)$room['baseline_power']);
$maxPower      = max(2000.0, (float)$room['max_power']);

// Bắt đầu Transaction để cô lập dữ liệu kiểm thử
$pdo->beginTransaction();

try {
    // Dọn tạm dữ liệu cũ của phòng trong phiên giao dịch này để tránh nhiễu cửa sổ trượt
    $pdo->prepare("DELETE FROM anomalies WHERE room_id = ?")->execute([$roomId]);
    $pdo->prepare("DELETE FROM power_readings WHERE room_id = ?")->execute([$roomId]);

    // 1. Tạo chuỗi dữ liệu nền bình thường (48 giờ = 576 mẫu, mỗi mẫu cách nhau 5 phút)
    $stepSec    = 300;
    $totalSteps = 576;
    $startTime  = strtotime('2026-12-01 00:00:00');
    $samples    = [];

    for ($i = 0; $i < $totalSteps; $i++) {
        $ts   = $startTime + ($i * $stepSec);
        $hour = (int)date('G', $ts);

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
    // Lưu ý: Đặt cách nhau tối thiểu 20 mẫu (~100 phút) để cửa sổ trượt hồi phục hoàn toàn

    // Nhóm A: Quá tải công suất (overload) - 5 điểm (kèm tăng đột biến nếu nhảy từ nền)
    $overloadIndices = [100, 130, 240, 390, 510];
    foreach ($overloadIndices as $idx) {
        $samples[$idx]['power_w']  = round($maxPower * 1.15, 2); // vượt 15% công suất tối đa
        $samples[$idx]['labels'][] = 'overload';
        // Nếu bước nhảy so với mẫu trước vượt ngưỡng spike_percent và >= 300W thì cũng hợp lệ nhãn sudden_spike/zscore
        if (($samples[$idx]['power_w'] - $samples[$idx - 1]['power_w']) >= 300) {
            $samples[$idx]['labels'][] = 'sudden_spike';
            $samples[$idx]['labels'][] = 'zscore';
        }
    }

    // Nhóm B: Tăng công suất đột ngột (sudden_spike) nhưng chưa quá tải - 5 điểm
    $spikeIndices = [115, 155, 265, 415, 535];
    foreach ($spikeIndices as $idx) {
        $prevW = $samples[$idx - 1]['power_w'];
        // Tăng 85% so với mẫu trước (vượt 50% và >= 300W) nhưng vẫn dưới max_power
        $targetW = min($maxPower * 0.85, max($prevW * 1.85, $prevW + 450));
        $samples[$idx]['power_w']  = round($targetW, 2);
        $samples[$idx]['labels'][] = 'sudden_spike';
        $samples[$idx]['labels'][] = 'zscore';
    }

    // Nhóm C: Bất thường thống kê Z-score (tăng từ từ hoặc vượt ngưỡng Z mà chưa đạt mức spike 50%) - 5 điểm
    $zscoreIndices = [175, 200, 310, 445, 555];
    foreach ($zscoreIndices as $idx) {
        // Tạo 12 mẫu liền trước cực kỳ ổn định quanh baseline để độ lệch chuẩn s nhỏ (> 1W)
        for ($k = $idx - $windowSize; $k < $idx; $k++) {
            $samples[$k]['power_w'] = round($baselinePower + (($k % 2 === 0) ? 3.0 : -3.0), 2);
        }
        // Tăng ~35% so với baseline (dưới ngưỡng spike 50% nhưng Z-score > 3.0)
        $samples[$idx]['power_w']  = round($baselinePower * 1.38, 2);
        $samples[$idx]['labels'][] = 'zscore';
    }

    // Nhóm D: Tiêu thụ cao ban đêm (night_high, khung 22:00 - 06:00) - 5 điểm
    // Chọn các chỉ số rơi vào khoảng 01:00 - 03:00 sáng
    $nightIndices = [18, 22, 306, 312, 460]; // 18*5p = 01:30 ngày 1; 306*5p = 01:30 ngày 2...
    foreach ($nightIndices as $idx) {
        // Nâng dần 2 mẫu trước để tách bạch với sudden_spike, tập trung kiểm tra night_high
        $samples[$idx - 2]['power_w'] = round($nightMaxPower * 0.7, 2);
        $samples[$idx - 1]['power_w'] = round($nightMaxPower * 0.95, 2);
        $samples[$idx]['power_w']     = round($nightMaxPower + 180.0, 2);
        $samples[$idx]['labels'][]    = 'night_high';
    }

    // Nhóm E: Mất dữ liệu cảm biến (missing_data) - 4 khoảng trống (bỏ qua 4 mẫu liên tiếp = 20 phút > 900s)
    $missingStartIndices = [50, 215, 355, 490];
    $expectedMissingTs   = [];
    foreach ($missingStartIndices as $startIdx) {
        for ($m = 0; $m < 4; $m++) {
            $samples[$startIdx + $m]['is_missing'] = true;
        }
        // Mẫu ngay sau khoảng mất dữ liệu là điểm batch detector phát hiện missing_data
        $resumeIdx = $startIdx + 4;
        $samples[$resumeIdx]['labels'][] = 'missing_data';
        $expectedMissingTs[] = date('Y-m-d H:i:s', $samples[$resumeIdx]['ts']);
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

    foreach ($samples as $i => $s) {
        if ($s['is_missing']) {
            continue; // Giả lập mất kết nối: không gửi gói tin lên server
        }

        $recordedAt = date('Y-m-d H:i:s', $s['ts']);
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

        // Gọi kiểm tra thời gian thực (tự động thích ứng tên phương thức của service)
        if (method_exists($detector, 'evaluateReading')) {
            $detector->evaluateReading($readingId);
        } elseif (method_exists($detector, 'detectForReading')) {
            $detector->detectForReading($readingId);
        } elseif (method_exists($detector, 'analyzeReading')) {
            $detector->analyzeReading($readingId);
        }
    }

    // Gọi quét lịch sử theo lô để phát hiện missing_data
    $fromStr = date('Y-m-d H:i:s', $startTime);
    $toStr   = date('Y-m-d H:i:s', $startTime + ($totalSteps * $stepSec));
    if (method_exists($detector, 'detectBatch')) {
        $detector->detectBatch($roomId, $fromStr, $toStr);
    } elseif (method_exists($detector, 'scanHistorical')) {
        $detector->scanHistorical($fromStr, $toStr);
    } elseif (method_exists($detector, 'runBatch')) {
        $detector->runBatch($fromStr, $toStr);
    }

    // 4. Truy xuất kết quả dự đoán từ bảng anomalies và tính TP, FP, FN
    $predStmt = $pdo->prepare("
        SELECT detected_at, anomaly_type
        FROM anomalies
        WHERE room_id = ?
    ");
    $predStmt->execute([$roomId]);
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