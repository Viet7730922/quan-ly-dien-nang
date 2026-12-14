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
$baseUrl = 'https://sim.anvatkimchi.store/v1/power';
$pdo = Database::getInstance()->getConnection();
$detector = new AnomalyDetectorService($pdo);
$aggregator = new AggregationService($pdo);

function normalizeSimulatorPayload(array $payload): array
{
    $normalized = [];
    foreach ($payload as $key => $value) {
        $normalizedKey = is_string($key) ? trim($key) : $key;
        if (array_key_exists($normalizedKey, $normalized)) {
            throw new UnexpectedValueException('Phản hồi API có khóa JSON trùng sau khi loại khoảng trắng.');
        }
        $normalized[$normalizedKey] = is_array($value) ? normalizeSimulatorPayload($value) : $value;
    }

    return $normalized;
}

function callSimulatorApi(string $url): array
{
    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('Không thể khởi tạo kết nối cURL.');
    }

    $configured = curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    if (!$configured) {
        $error = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('Không thể cấu hình cURL: ' . $error);
    }

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        throw new RuntimeException('Lỗi cURL: ' . $curlError);
    }
    if ($httpCode !== 200) {
        throw new RuntimeException("API giả lập trả HTTP {$httpCode}.");
    }

    try {
        $data = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        throw new RuntimeException('API giả lập trả JSON không hợp lệ.', 0, $exception);
    }

    if (!is_array($data)) {
        throw new RuntimeException('Phản hồi API giả lập phải là một đối tượng JSON.');
    }

    return normalizeSimulatorPayload($data);
}

function parseSimulatorDateTime(mixed $value, string $field): DateTimeImmutable
{
    if (!is_string($value) || trim($value) === '') {
        throw new UnexpectedValueException("Thiếu trường thời gian hợp lệ: {$field}.");
    }

    try {
        $dateTime = new DateTimeImmutable(trim($value), new DateTimeZone('Asia/Bangkok'));
    } catch (Throwable $exception) {
        throw new UnexpectedValueException("Trường thời gian {$field} không hợp lệ.", 0, $exception);
    }

    $errors = DateTimeImmutable::getLastErrors();
    if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
        throw new UnexpectedValueException("Trường thời gian {$field} không hợp lệ.");
    }

    return $dateTime->setTimezone(new DateTimeZone('UTC'));
}

function validateSimulatorRoom(array $data, string $roomCode): void
{
    if (!isset($data['room']) || !is_string($data['room']) || trim($data['room']) !== $roomCode) {
        throw new UnexpectedValueException("Phản hồi API không khớp mã phòng {$roomCode}.");
    }
}

function requireNumericField(array $data, string $field, float $minimum = 0.0, ?float $maximum = null): float
{
    if (!array_key_exists($field, $data) || !is_numeric($data[$field])) {
        throw new UnexpectedValueException("Thiếu trường số hợp lệ: {$field}.");
    }

    $value = (float) $data[$field];
    if (!is_finite($value) || $value < $minimum || ($maximum !== null && $value > $maximum)) {
        throw new UnexpectedValueException("Giá trị trường {$field} nằm ngoài phạm vi cho phép.");
    }

    return $value;
}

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
    $timezone = new DateTimeZone('Asia/Bangkok');
    $fromLocal = (new DateTimeImmutable('today', $timezone))->modify('-' . ($days - 1) . ' days');
    $toLocal = new DateTimeImmutable('today', $timezone);
    $fromDate = $fromLocal->format('Y-m-d');
    $toDate = $toLocal->format('Y-m-d');
    $fromUtc = $fromLocal->setTimezone(new DateTimeZone('UTC'));
    $toExclusiveUtc = $toLocal->modify('+1 day')->setTimezone(new DateTimeZone('UTC'));
    $fromUtcString = $fromUtc->format('Y-m-d H:i:s');
    $totalInserted = 0;

    foreach ($rooms as $room) {
        try {
            $queryParameters = ['from' => $fromDate, 'to' => $toDate];
            if ($scenario !== null) {
                $queryParameters['scenario'] = $scenario;
            }
            $url = $baseUrl . '/' . rawurlencode($room['room_code']) . '/energy?' . http_build_query($queryParameters);
            $data = callSimulatorApi($url);
            validateSimulatorRoom($data, $room['room_code']);

            if (!isset($data['hourly']) || !is_array($data['hourly'])) {
                throw new UnexpectedValueException('Phản hồi API thiếu danh sách hourly hợp lệ.');
            }
            if ($data['hourly'] === []) {
                echo "[SKIP] Không có dữ liệu lịch sử cho {$room['room_code']}.\n";
                continue;
            }

            $readings = [];
            foreach ($data['hourly'] as $item) {
                if (!is_array($item)) {
                    throw new UnexpectedValueException('Một phần tử hourly không hợp lệ.');
                }
                $recordedAt = parseSimulatorDateTime($item['hour_start'] ?? null, 'hour_start');
                if ($recordedAt < $fromUtc || $recordedAt >= $toExclusiveUtc) {
                    throw new UnexpectedValueException('hour_start nằm ngoài khoảng ngày được yêu cầu.');
                }
                $readings[] = [
                    'recorded_at' => $recordedAt,
                    'kwh' => requireNumericField($item, 'kwh'),
                ];
            }
            usort(
                $readings,
                static fn (array $left, array $right): int => $left['recorded_at'] <=> $right['recorded_at']
            );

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

            $insert = $pdo->prepare(
                "INSERT IGNORE INTO power_readings
                    (room_id, device_id, recorded_at, sequence_no, voltage_v, current_a, power_w, energy_kwh, quality, is_missing)
                 VALUES (:room_id, :device_id, :recorded_at, :seq, :v, :a, :w, :kwh, 'estimated', 0)"
            );

            foreach ($readings as $reading) {
                $recordedAt = $reading['recorded_at']->format('Y-m-d H:i:s');
                $kwh = $reading['kwh'];
                $powerW = round($kwh * 1000, 3);
                $voltageV = $powerW > 0 ? 220.0 : 0.0;
                $currentA = $voltageV > 0 ? round($powerW / ($voltageV * 0.92), 4) : 0.0;
                $cumulativeKwh += $kwh;

                $insert->execute([
                    'room_id' => $room['room_id'],
                    'device_id' => $room['device_id'],
                    'recorded_at' => $recordedAt,
                    'seq' => $reading['recorded_at']->getTimestamp(),
                    'v' => $voltageV,
                    'a' => $currentA,
                    'w' => $powerW,
                    'kwh' => round($cumulativeKwh, 6),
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
    foreach ($rooms as $room) {
        try {
            $query = $scenario !== null ? '?' . http_build_query(['scenario' => $scenario]) : '';
            $url = $baseUrl . '/' . rawurlencode($room['room_code']) . '/now' . $query;
            $data = callSimulatorApi($url);
            validateSimulatorRoom($data, $room['room_code']);

            $recordedAtDateTime = parseSimulatorDateTime($data['time'] ?? null, 'time');
            $recordedAt = $recordedAtDateTime->format('Y-m-d H:i:s');
            $powerKw = requireNumericField($data, 'power_kw');
            $powerW = round($powerKw * 1000, 3);
            $voltageV = requireNumericField($data, 'voltage_v');
            $currentA = requireNumericField($data, 'current_a');
            $powerFactor = array_key_exists('power_factor', $data)
                ? requireNumericField($data, 'power_factor', 0.0, 1.0)
                : null;

            $previousStatement = $pdo->prepare(
                'SELECT recorded_at, energy_kwh
                 FROM power_readings
                 WHERE device_id = ?
                 ORDER BY recorded_at DESC
                 LIMIT 1'
            );
            $previousStatement->execute([$room['device_id']]);
            $previous = $previousStatement->fetch(PDO::FETCH_ASSOC);
            $deltaHours = 10 / 3600;

            if ($previous) {
                $previousAt = new DateTimeImmutable($previous['recorded_at'], new DateTimeZone('UTC'));
                $deltaHours = max(0, $recordedAtDateTime->getTimestamp() - $previousAt->getTimestamp()) / 3600;
            }
            $cumulativeKwh = ($previous ? (float) $previous['energy_kwh'] : 0.0) + ($powerKw * $deltaHours);

            $pdo->beginTransaction();
            $insert = $pdo->prepare(
                "INSERT IGNORE INTO power_readings
                    (room_id, device_id, recorded_at, sequence_no, voltage_v, current_a, power_w, power_factor, energy_kwh, quality, is_missing)
                 VALUES (:room_id, :device_id, :recorded_at, :seq, :v, :a, :w, :pf, :kwh, 'good', 0)"
            );
            $insert->execute([
                'room_id' => $room['room_id'],
                'device_id' => $room['device_id'],
                'recorded_at' => $recordedAt,
                'seq' => time(),
                'v' => $voltageV,
                'a' => $currentA,
                'w' => $powerW,
                'pf' => $powerFactor,
                'kwh' => round($cumulativeKwh, 6),
            ]);

            $pdo->prepare("UPDATE devices SET status = 'online', last_seen_at = ? WHERE id = ?")
                ->execute([$recordedAt, $room['device_id']]);

            if ($insert->rowCount() > 0) {
                $readingId = (int) $pdo->lastInsertId();
                $detector->detectRealtime($room, [
                    'id' => $readingId,
                    'recorded_at' => $recordedAt,
                    'power_w' => $powerW,
                ]);
            }

            $pdo->commit();
            $scenarioLabel = (string) ($data['scenario'] ?? 'unknown');
            echo "[LIVE] {$room['room_code']} ({$scenarioLabel}): {$powerW} W | {$voltageV} V\n";
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $failedRooms = true;
            fwrite(STDERR, "[FAIL] {$room['room_code']}: {$exception->getMessage()}\n");
        }
    }
}

if ($failedRooms) {
    exit(1);
}
