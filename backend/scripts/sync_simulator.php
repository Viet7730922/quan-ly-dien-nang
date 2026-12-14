<?php
// backend/scripts/sync_simulator.php
require_once __DIR__ . '/../bootstrap.php';

$options = getopt('', ['mode::', 'days::', 'scenario::', 'room::']);
$mode = $options['mode'] ?? 'realtime'; // 'realtime' hoặc 'history'
$days = max(1, min(31, (int)($options['days'] ?? 7)));
$scenario = $options['scenario'] ?? null; // normal | peak | outage
$targetRoom = $options['room'] ?? null;

$baseUrl = 'https://sim.anvatkimchi.store/v1/power';
$pdo = Database::getInstance()->getConnection();
$detector = new AnomalyDetectorService($pdo);
$aggregator = new AggregationService($pdo);

function callSimulatorApi(string $url): ?array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => false, // Tránh lỗi chứng chỉ SSL cục bộ trên XAMPP Windows
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200 || !$response) {
        return null;
    }
    return json_decode($response, true);
}

// Lấy danh sách phòng và thiết bị gắn kèm
$sql = "SELECT r.id AS room_id, r.room_code, d.id AS device_id
        FROM rooms r
        JOIN devices d ON d.room_id = r.id";
if ($targetRoom) {
    $sql .= " WHERE r.room_code = :room_code";
}
$stmt = $pdo->prepare($sql);
$stmt->execute($targetRoom ? ['room_code' => $targetRoom] : []);
$rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($mode === 'history') {
    $fromDate = date('Y-m-d', strtotime("-{$days} days"));
    $toDate = date('Y-m-d');

    foreach ($rooms as $r) {
        $query = http_build_query(array_filter([
            'from' => $fromDate,
            'to' => $toDate,
            'scenario' => $scenario
        ]));
        $url = "{$baseUrl}/" . rawurlencode($r['room_code']) . "/energy?{$query}";
        $data = callSimulatorApi($url);

        if (!$data || empty($data['hourly'])) {
            echo "[SKIP] Không lấy được dữ liệu lịch sử cho {$r['room_code']}\n";
            continue;
        }

        // Lấy chỉ số kWh tích lũy hiện tại của thiết bị
        $lastStmt = $pdo->prepare("SELECT COALESCE(MAX(energy_kwh), 0) FROM power_readings WHERE device_id = ?");
        $lastStmt->execute([$r['device_id']]);
        $cumulativeKwh = (float)$lastStmt->fetchColumn();

        foreach ($data['hourly'] as $item) {
            $recordedAt = date('Y-m-d H:i:s', strtotime(trim($item['hour_start'])));
            $kwh = (float)$item['kwh'];
            $powerW = round($kwh * 1000, 3); // Trung bình công suất trong 1 giờ (kWh * 1000 = W)
            $voltageV = ($powerW > 0) ? 220.0 : 0.0;
            $currentA = ($voltageV > 0) ? round($powerW / ($voltageV * 0.92), 4) : 0.0;
            $cumulativeKwh += $kwh;

            $insert = $pdo->prepare("
                INSERT IGNORE INTO power_readings
                (room_id, device_id, recorded_at, sequence_no, voltage_v, current_a, power_w, energy_kwh, quality, is_missing)
                VALUES (:room_id, :device_id, :recorded_at, :seq, :v, :a, :w, :kwh, 'good', 0)
            ");
            $insert->execute([
                'room_id' => $r['room_id'],
                'device_id' => $r['device_id'],
                'recorded_at' => $recordedAt,
                'seq' => strtotime($recordedAt),
                'v' => $voltageV,
                'a' => $currentA,
                'w' => $powerW,
                'kwh' => round($cumulativeKwh, 6),
            ]);

            if ($insert->rowCount() > 0) {
                $readingId = (int)$pdo->lastInsertId();
                $detector->evaluateReading($readingId);
            }
        }
        echo "[OK] Đã đồng bộ {$days} ngày cho phòng {$r['room_code']}\n";
    }

    // Cập nhật lại 3 bảng thống kê giờ/ngày/tháng
    $aggregator->aggregateFrom($fromDate);
    echo "[DONE] Hoàn tất tổng hợp dữ liệu!\n";
} else {
    // Chế độ realtime: gọi /v1/power/{room}/now
    foreach ($rooms as $r) {
        $query = $scenario ? ('?' . http_build_query(['scenario' => $scenario])) : '';
        $url = "{$baseUrl}/" . rawurlencode($r['room_code']) . "/now{$query}";
        $data = callSimulatorApi($url);

        if (!$data) {
            echo "[ERR] Lỗi kết nối API phòng {$r['room_code']}\n";
            continue;
        }

        $recordedAt = date('Y-m-d H:i:s', strtotime(trim($data['time'])));
        $powerW = round(((float)$data['power_kw']) * 1000, 3);
        $voltageV = (float)$data['voltage_v'];
        $currentA = (float)$data['current_a'];
        $powerFactor = isset($data['power_factor'])
            ? max(0.0, min(1.0, (float)$data['power_factor']))
            : null;

        // Tính sản lượng tích lũy dựa trên bản ghi liền trước
        $prevStmt = $pdo->prepare("SELECT recorded_at, energy_kwh FROM power_readings WHERE device_id = ? ORDER BY recorded_at DESC LIMIT 1");
        $prevStmt->execute([$r['device_id']]);
        $prev = $prevStmt->fetch(PDO::FETCH_ASSOC);

        $deltaHours = $prev ? max(0, (strtotime($recordedAt) - strtotime($prev['recorded_at'])) / 3600) : (10 / 3600);
        $cumulativeKwh = ($prev ? (float)$prev['energy_kwh'] : 0.0) + (((float)$data['power_kw']) * $deltaHours);

        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare("
                INSERT IGNORE INTO power_readings
                (room_id, device_id, recorded_at, sequence_no, voltage_v, current_a, power_w, power_factor, energy_kwh, quality, is_missing)
                VALUES (:room_id, :device_id, :recorded_at, :seq, :v, :a, :w, :pf, :kwh, 'good', 0)
            ");
            $ins->execute([
                'room_id' => $r['room_id'],
                'device_id' => $r['device_id'],
                'recorded_at' => $recordedAt,
                'seq' => time(),
                'v' => $voltageV,
                'a' => $currentA,
                'w' => $powerW,
                'pf' => $powerFactor,
                'kwh' => round($cumulativeKwh, 6),
            ]);

            $pdo->prepare("UPDATE devices SET status = 'online', last_seen_at = ? WHERE id = ?")
                ->execute([$recordedAt, $r['device_id']]);

            if ($ins->rowCount() > 0) {
                $readingId = (int)$pdo->lastInsertId();
                $detector->evaluateReading($readingId);
            }
            $pdo->commit();
            echo "[LIVE] {$r['room_code']} ({$data['scenario']}): {$powerW} W | {$voltageV} V\n";
        } catch (Throwable $e) {
            $pdo->rollBack();
            echo "[FAIL] {$r['room_code']}: " . $e->getMessage() . "\n";
        }
    }
}