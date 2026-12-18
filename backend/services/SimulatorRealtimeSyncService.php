<?php

declare(strict_types=1);

final class SimulatorRealtimeSyncService
{
    private PDO $pdo;
    private SimulatorApiClient $simulator;
    private AggregationService $aggregator;

    public function __construct(
        ?PDO $pdo = null,
        ?SimulatorApiClient $simulator = null,
        ?AggregationService $aggregator = null
    ) {
        $this->pdo = $pdo ?? Database::getInstance()->getConnection();
        $this->simulator = $simulator ?? new SimulatorApiClient();
        $this->aggregator = $aggregator ?? new AggregationService($this->pdo);
    }

    public function sync(?string $scenario, ?string $targetRoom = null): array
    {
        if ($scenario !== null && !in_array($scenario, ['normal', 'peak', 'outage'], true)) {
            throw new InvalidArgumentException('Scenario không hợp lệ.');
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
        $statement = $this->pdo->prepare($sql);
        $statement->execute($targetRoom !== null ? ['room_code' => $targetRoom] : []);
        $rooms = $statement->fetchAll(PDO::FETCH_ASSOC);

        if (!$rooms) {
            throw new RuntimeException(
                'Không tìm thấy phòng có thiết bị' . ($targetRoom !== null ? " với mã {$targetRoom}" : '') . '.'
            );
        }

        $results = [];
        $earliestRecordedAt = null;
        $detector = new AnomalyDetectorService($this->pdo);
        foreach ($rooms as $room) {
            try {
                $data = $this->simulator->fetchNow($room['room_code'], $scenario);
                SimulatorDataMapper::validateRoom($data, $room['room_code']);
                $recordedAtDateTime = SimulatorDataMapper::parseDateTime($data['time'] ?? null, 'time');
                $recordedAt = $recordedAtDateTime->format('Y-m-d H:i:s');
                $powerKw = SimulatorDataMapper::requireNumber($data, 'power_kw');
                $powerW = round($powerKw * 1000, 3);
                $voltageV = SimulatorDataMapper::requireNumber($data, 'voltage_v');
                $currentA = SimulatorDataMapper::requireNumber($data, 'current_a');
                $powerFactor = array_key_exists('power_factor', $data)
                    ? SimulatorDataMapper::requireNumber($data, 'power_factor', 0.0, 1.0)
                    : null;
                $isOutage = SimulatorDataMapper::isOutage($data, $scenario);

                $previousStatement = $this->pdo->prepare(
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

                $this->pdo->beginTransaction();
                $insert = $this->pdo->prepare(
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
                $readingId = null;
                if ($insert->rowCount() > 0) {
                    $readingId = (int) $this->pdo->lastInsertId();
                    if ($readingId <= 0) {
                        throw new RuntimeException('Không thể xác định ID của số đo vừa lưu.');
                    }
                }

                $this->pdo->prepare("UPDATE devices SET status = 'online', last_seen_at = ? WHERE id = ?")
                    ->execute([$recordedAt, $room['device_id']]);

                if ($readingId !== null) {
                    $detector->detectRealtime($room, [
                        'id' => $readingId,
                        'recorded_at' => $recordedAt,
                        'power_w' => $powerW,
                    ], $isOutage);
                }

                $this->pdo->commit();
                if ($earliestRecordedAt === null || $recordedAtDateTime < $earliestRecordedAt) {
                    $earliestRecordedAt = $recordedAtDateTime;
                }
                $results[] = [
                    'room_code' => $room['room_code'],
                    'success' => true,
                    'scenario' => (string) ($data['scenario'] ?? $scenario ?? 'unknown'),
                    'power_w' => $powerW,
                    'voltage_v' => $voltageV,
                ];
            } catch (Throwable $exception) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                $results[] = [
                    'room_code' => $room['room_code'],
                    'success' => false,
                    'error' => $exception->getMessage(),
                ];
            }
        }

        $succeeded = count(array_filter(
            $results,
            static fn (array $result): bool => $result['success']
        ));

        if ($earliestRecordedAt !== null) {
            $this->aggregator->rebuildAggregates($earliestRecordedAt);
        }

        return [
            'succeeded' => $succeeded,
            'failed' => count($results) - $succeeded,
            'rooms' => $results,
        ];
    }
}
