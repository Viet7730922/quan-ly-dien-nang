<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

$options = getopt('', ['mode::', 'days::', 'scenario::', 'room::']);
$mode = (string) ($options['mode'] ?? 'realtime');
$daysValue = filter_var($options['days'] ?? 7, FILTER_VALIDATE_INT);
$scenario = isset($options['scenario']) ? trim((string) $options['scenario']) : null;
$targetRoom = isset($options['room']) ? trim((string) $options['room']) : null;

if (!in_array($mode, ['realtime', 'history'], true)) {
    fwrite(STDERR, "[ERR] --mode phải là realtime hoặc history.\n");
    exit(2);
}
if ($daysValue === false || $daysValue < 1 || $daysValue > 31) {
    fwrite(STDERR, "[ERR] --days phải là số nguyên từ 1 đến 31.\n");
    exit(2);
}
if ($scenario === '') {
    $scenario = null;
}
if ($scenario !== null && !in_array($scenario, ['normal', 'peak', 'outage'], true)) {
    fwrite(STDERR, "[ERR] --scenario phải là normal, peak hoặc outage.\n");
    exit(2);
}
if ($targetRoom === '') {
    fwrite(STDERR, "[ERR] --room không được để trống.\n");
    exit(2);
}

$days = $daysValue;
$pdo = Database::getInstance()->getConnection();
$detector = new AnomalyDetectorService($pdo);
$aggregator = new AggregationService($pdo);
$simulatorClient = new SimulatorApiClient();
$simulatorClient = new SimulatorApiClient();

$sql = 'SELECT
            r.id AS room_id,
            r.room_code,
            r.room_type,
            r.baseline_power,
            r.max_power,
            d.id AS device_id
        FROM rooms r
        JOIN devices d ON d.room_id = r.id';
if ($targetRoom !== null) {
    $sql .= ' WHERE r.room_code = :room_code';
}
$stmt = $pdo->prepare($sql);
$stmt->execute($targetRoom !== null ? ['room_code' => $targetRoom] : []);
$rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$rooms) {
    $roomDescription = $targetRoom !== null ? " với mã {$targetRoom}" : '';
    fwrite(STDERR, "[ERR] Không tìm thấy phòng có thiết bị{$roomDescription}.\n");
    exit(1);
}

$failedRooms = false;

if ($mode === 'history') {
    $range = SimulatorDataMapper::historyRange($days);
    $fromDate = $range['from'];
    $toDate = $range['to'];
    $fromUtc = $range['from_utc'];
    $toExclusiveUtc = $range['to_exclusive_utc'];
    $fromUtcString = $fromUtc->format('Y-m-d H:i:s');
    $totalInserted = 0;

    foreach ($rooms as $room) {
        try {
            $data = $simulatorClient->fetchEnergy($room['room_code'], $fromDate, $toDate, $scenario);
            SimulatorDataMapper::validateRoom($data, $room['room_code']);

            if (!isset($data['hourly']) || !is_array($data['hourly'])) {
                throw new UnexpectedValueException('Phản hồi API thiếu danh sách hourly hợp lệ.');
            }
            if ($data['hourly'] === []) {
                echo "[SKIP] Không có dữ liệu lịch sử cho {$room['room_code']}.\n";
                continue;
            }

            $pdo->beginTransaction();
            $roomInserted = 0;
            $lastStatement = $pdo->prepare(
                'SELECT energy_kwh
                 FROM power_readings
                 WHERE device_id = ? AND recorded_at < ?
                 ORDER BY recorded_at DESC
                 LIMIT 1'
            );
            $lastStatement->execute([$room['device_id'], $fromUtcString]);
            $previousEnergy = $lastStatement->fetchColumn();
            $cumulativeKwh = $previousEnergy === false ? 0.0 : (float) $previousEnergy;
            $readings = SimulatorDataMapper::mapHistoryReadings(
                $data['hourly'],
                $fromUtc,
                $toExclusiveUtc,
                $cumulativeKwh
            );

            $insert = $pdo->prepare(
                "INSERT IGNORE INTO power_readings
                    (room_id, device_id, recorded_at, sequence_no, voltage_v, current_a, power_w, energy_kwh, quality, is_missing)
                 VALUES (:room_id, :device_id, :recorded_at, :seq, :v, :a, :w, :kwh, 'estimated', 0)"
            );

            foreach ($readings as $reading) {
                $insert->execute([
                    'room_id' => $room['room_id'],
                    'device_id' => $room['device_id'],
                    'recorded_at' => $reading['recorded_at'],
                    'seq' => $reading['sequence_no'],
                    'v' => $reading['voltage_v'],
                    'a' => $reading['current_a'],
                    'w' => $reading['power_w'],
                    'kwh' => $reading['energy_kwh'],
                ]);
                $roomInserted += $insert->rowCount();
            }

            $pdo->commit();
            $totalInserted += $roomInserted;
            echo "[OK] Đã đồng bộ {$days} ngày cho phòng {$room['room_code']}.\n";
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $failedRooms = true;
            fwrite(STDERR, "[ERR] {$room['room_code']}: {$exception->getMessage()}\n");
        }
    }

    try {
        $anomalyResult = $detector->detectHistorical($fromUtc);
        $aggregateResult = $aggregator->rebuildAggregates($fromUtc);
        echo "[DONE] Đã thêm {$totalInserted} bản ghi; quét {$anomalyResult['evaluated']} số đo lịch sử; "
            . "tổng hợp {$aggregateResult['hourly_rows']} giờ, {$aggregateResult['daily_rows']} ngày, "
            . "{$aggregateResult['monthly_rows']} tháng.\n";
    } catch (Throwable $exception) {
        fwrite(STDERR, "[FAIL] Không thể quét bất thường hoặc tổng hợp dữ liệu: {$exception->getMessage()}\n");
        exit(1);
    }

    if ($failedRooms) {
        exit(1);
    }
} else {
    $result = (new SimulatorRealtimeSyncService($pdo, $simulatorClient))->sync($scenario, $targetRoom);
    foreach ($result['rooms'] as $roomResult) {
        if ($roomResult['success']) {
            echo "[LIVE] {$roomResult['room_code']} ({$roomResult['scenario']}): "
                . "{$roomResult['power_w']} W | {$roomResult['voltage_v']} V\n";
            continue;
        }

        $failedRooms = true;
        fwrite(STDERR, "[FAIL] {$roomResult['room_code']}: {$roomResult['error']}\n");
    }
}

if ($failedRooms) {
    exit(1);
}
