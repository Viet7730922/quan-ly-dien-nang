<?php

declare(strict_types=1);

/**
 * Service phát hiện bất thường điện năng (Business Logic Layer - Học phần 09 & Học phần 13 Xác suất Thống kê).
 * Kết hợp kiểm tra ngưỡng cố định, bước nhảy công suất, tải ban đêm và Rolling Z-score.
 */
class AnomalyDetectorService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getInstance()->getConnection();
    }

    /**
     * Tính chỉ số Z-score (Học phần 13): Z = (X - E(X)) / sigma(X).
     *
     * @return array{mean: float, z_score: float}|null
     */
    private function calculateZScore(float $power, array $window): ?array
    {
        $count = count($window);
        if ($count === 0) {
            return null;
        }

        $mean = array_sum($window) / $count;
        $variance = array_sum(array_map(
            static fn (float $value): float => ($value - $mean) ** 2,
            $window
        )) / $count;
        $standardDeviation = sqrt($variance);
        $zScore = $standardDeviation > 1 ? ($power - $mean) / $standardDeviation : 0.0;

        return [
            'mean' => $mean,
            'z_score' => $zScore,
        ];
    }

    /**
     * Phát hiện bất thường theo thời gian thực cho một mẫu telemetry mới nhận.
     */
    public function detectRealtime(array $room, array $reading, bool $isOutage = false): array
    {
        $events = [];
        $roomId = (int) ($room['room_id'] ?? $room['id']);
        $power = (float) $reading['power_w'];
        $maxPower = (float) $room['max_power'];
        $baseline = max((float) $room['baseline_power'], 1.0);

        if ($isOutage) {
            $activeOutage = $this->pdo->prepare(
                "SELECT 1 FROM anomalies
                 WHERE room_id = ? AND anomaly_type = 'power_outage' AND is_resolved = 0
                 LIMIT 1"
            );
            $activeOutage->execute([$roomId]);
            if ($activeOutage->fetchColumn() === false) {
                $events[] = [
                    'type' => 'power_outage',
                    'severity' => 'critical',
                    'expected' => null,
                    'deviation' => null,
                    'z_score' => null,
                    'description' => 'Phát hiện mất điện theo dữ liệu công tơ.',
                ];
            }
        } else {
            $this->pdo->prepare(
                "UPDATE anomalies
                 SET is_resolved = 1, resolved_at = ?
                 WHERE room_id = ? AND anomaly_type = 'power_outage' AND is_resolved = 0"
            )->execute([$reading['recorded_at'], $roomId]);
        }

        if ($power > $maxPower) {
            $events[] = [
                'type' => 'overload',
                'severity' => $power > $maxPower * 1.25 ? 'critical' : 'high',
                'expected' => $maxPower,
                'deviation' => (($power - $maxPower) / $maxPower) * 100,
                'z_score' => null,
                'description' => sprintf('Công suất %.0f W vượt giới hạn %.0f W.', $power, $maxPower),
            ];
        }

        $previousStatement = $this->pdo->prepare(
            'SELECT power_w, recorded_at
             FROM power_readings
             WHERE room_id = ? AND recorded_at < ?
             ORDER BY recorded_at DESC
             LIMIT 1'
        );
        $previousStatement->execute([$roomId, $reading['recorded_at']]);
        $previous = $previousStatement->fetch();

        if ($previous) {
            $previousPower = max((float) $previous['power_w'], 1.0);
            $increase = (($power - $previousPower) / $previousPower) * 100;
            $threshold = (float) getSetting($this->pdo, 'spike_percent', '50');

            if ($increase >= $threshold && ($power - $previousPower) >= 300) {
                $events[] = [
                    'type' => 'sudden_spike',
                    'severity' => $increase >= 100 ? 'high' : 'medium',
                    'expected' => $previousPower,
                    'deviation' => $increase,
                    'z_score' => null,
                    'description' => sprintf('Công suất tăng đột ngột %.1f%% so với mẫu trước.', $increase),
                ];
            }
        }

        $historyStatement = $this->pdo->prepare(
            'SELECT power_w
             FROM power_readings
             WHERE room_id = ? AND recorded_at < ?
             ORDER BY recorded_at DESC
             LIMIT 24'
        );
        $historyStatement->execute([$roomId, $reading['recorded_at']]);
        $values = array_map('floatval', array_column($historyStatement->fetchAll(), 'power_w'));

        if (count($values) >= 12) {
            $stats = $this->calculateZScore($power, $values);
            $zThreshold = (float) getSetting($this->pdo, 'zscore_threshold', '3.0');

            if ($stats !== null && $stats['z_score'] >= $zThreshold && $power > $baseline) {
                $mean = $stats['mean'];
                $events[] = [
                    'type' => 'zscore',
                    'severity' => $stats['z_score'] >= 5 ? 'high' : 'medium',
                    'expected' => $mean,
                    'deviation' => $mean > 0 ? (($power - $mean) / $mean) * 100 : null,
                    'z_score' => $stats['z_score'],
                    'description' => sprintf('Z-score %.2f vượt ngưỡng %.1f.', $stats['z_score'], $zThreshold),
                ];
            }
        }

        $localTime = (new DateTimeImmutable($reading['recorded_at'], new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('Asia/Bangkok'));
        $hourMinute = $localTime->format('H:i');
        $nightStart = getSetting($this->pdo, 'night_start', '22:00');
        $nightEnd = getSetting($this->pdo, 'night_end', '06:00');
        $nightLimit = (float) getSetting($this->pdo, 'night_max_power', '300');
        $isNight = $hourMinute >= $nightStart || $hourMinute < $nightEnd;

        if ($isNight && $power > $nightLimit && $room['room_type'] !== 'ky_tuc_xa') {
            $events[] = [
                'type' => 'night_high',
                'severity' => $power > $nightLimit * 3 ? 'high' : 'medium',
                'expected' => $nightLimit,
                'deviation' => (($power - $nightLimit) / $nightLimit) * 100,
                'z_score' => null,
                'description' => sprintf('Tải ban đêm %.0f W vượt ngưỡng %.0f W.', $power, $nightLimit),
            ];
        }

        $insert = $this->pdo->prepare(
            'INSERT IGNORE INTO anomalies (
                room_id, reading_id, detected_at, anomaly_type, severity,
                power_value, expected_value, deviation_percent, z_score,
                description, algorithm_version, metadata_json
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        foreach ($events as $event) {
            $insert->execute([
                $roomId,
                $reading['id'],
                $reading['recorded_at'],
                $event['type'],
                $event['severity'],
                $power,
                $event['expected'],
                $event['deviation'],
                $event['z_score'],
                $event['description'],
                'hybrid-v1',
                json_encode(['source' => 'realtime'], JSON_UNESCAPED_UNICODE),
            ]);
        }

        return $events;
    }

    /**
     * Quét lại dữ liệu lịch sử theo lô (Batch) để phát hiện bất thường.
     */
    public function detectHistorical(DateTimeInterface $from): array
    {
        $windowSize = max(6, (int) getSetting($this->pdo, 'moving_avg_window', '12'));
        $zThreshold = (float) getSetting($this->pdo, 'zscore_threshold', '3.0');
        $spikeThreshold = (float) getSetting($this->pdo, 'spike_percent', '50');
        $nightStart = getSetting($this->pdo, 'night_start', '22:00');
        $nightEnd = getSetting($this->pdo, 'night_end', '06:00');
        $nightLimit = (float) getSetting($this->pdo, 'night_max_power', '300');
        $expectedInterval = max(5, (int) getSetting($this->pdo, 'telemetry_interval_seconds', '10'));
        $rooms = $this->pdo->query('SELECT * FROM rooms ORDER BY id')->fetchAll();
        $inserted = 0;
        $evaluated = 0;

        $insert = $this->pdo->prepare(
            'INSERT IGNORE INTO anomalies (
                room_id, reading_id, detected_at, anomaly_type, severity,
                power_value, expected_value, deviation_percent, z_score,
                description, algorithm_version, metadata_json
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        foreach ($rooms as $room) {
            $statement = $this->pdo->prepare(
                'SELECT id, recorded_at, power_w
                 FROM power_readings
                 WHERE room_id = ? AND recorded_at >= ?
                 ORDER BY recorded_at'
            );
            $statement->execute([$room['id'], $from->format('Y-m-d H:i:s')]);
            $readings = $statement->fetchAll();
            $window = [];
            $previous = null;

            foreach ($readings as $reading) {
                $evaluated++;
                $power = (float) $reading['power_w'];
                $events = [];

                if ($previous) {
                    $previousPower = max((float) $previous['power_w'], 1);
                    $increase = (($power - $previousPower) / $previousPower) * 100;
                    if ($increase >= $spikeThreshold && ($power - $previousPower) >= 300) {
                        $events[] = [
                            'sudden_spike',
                            $increase >= 100 ? 'high' : 'medium',
                            $previousPower,
                            $increase,
                            null,
                            sprintf('Công suất tăng đột ngột %.1f%% so với mẫu trước.', $increase),
                        ];
                    }

                    $gapSeconds = strtotime($reading['recorded_at']) - strtotime($previous['recorded_at']);
                    if ($gapSeconds > max($expectedInterval * 3, 900)) {
                        $events[] = [
                            'missing_data',
                            $gapSeconds > 3600 ? 'high' : 'medium',
                            null,
                            null,
                            null,
                            sprintf('Không nhận được dữ liệu trong %d phút.', (int) round($gapSeconds / 60)),
                        ];
                    }
                }

                if ($power > (float) $room['max_power']) {
                    $deviation = (($power - (float) $room['max_power']) / (float) $room['max_power']) * 100;
                    $events[] = [
                        'overload',
                        $power > (float) $room['max_power'] * 1.25 ? 'critical' : 'high',
                        (float) $room['max_power'],
                        $deviation,
                        null,
                        sprintf('Công suất %.0f W vượt giới hạn phòng %.0f W.', $power, (float) $room['max_power']),
                    ];
                }

                if (count($window) >= $windowSize) {
                    $stats = $this->calculateZScore($power, $window);
                    if ($stats !== null && $stats['z_score'] >= $zThreshold && $power > (float) $room['baseline_power']) {
                        $mean = $stats['mean'];
                        $events[] = [
                            'zscore',
                            $stats['z_score'] >= 5 ? 'high' : 'medium',
                            $mean,
                            $mean > 0 ? (($power - $mean) / $mean) * 100 : null,
                            $stats['z_score'],
                            sprintf('Rolling Z-score %.2f vượt ngưỡng %.1f.', $stats['z_score'], $zThreshold),
                        ];
                    }
                }

                $localTime = (new DateTimeImmutable($reading['recorded_at'], new DateTimeZone('UTC')))
                    ->setTimezone(new DateTimeZone('Asia/Bangkok'));
                $hourMinute = $localTime->format('H:i');
                $isNight = $hourMinute >= $nightStart || $hourMinute < $nightEnd;
                if ($isNight && $power > $nightLimit && $room['room_type'] !== 'ky_tuc_xa') {
                    $events[] = [
                        'night_high',
                        $power > $nightLimit * 3 ? 'high' : 'medium',
                        $nightLimit,
                        (($power - $nightLimit) / $nightLimit) * 100,
                        null,
                        sprintf('Tải ban đêm %.0f W vượt ngưỡng %.0f W.', $power, $nightLimit),
                    ];
                }

                foreach ($events as [$type, $severity, $expected, $deviationPercent, $zScore, $description]) {
                    $insert->execute([
                        $room['id'],
                        $reading['id'],
                        $reading['recorded_at'],
                        $type,
                        $severity,
                        $power,
                        $expected,
                        $deviationPercent,
                        $zScore,
                        $description,
                        'hybrid-v1',
                        json_encode(['source' => 'batch'], JSON_UNESCAPED_UNICODE),
                    ]);
                    $inserted += $insert->rowCount();
                }

                $window[] = $power;
                if (count($window) > $windowSize) {
                    array_shift($window);
                }
                $previous = $reading;
            }
        }

        return ['evaluated' => $evaluated, 'inserted' => $inserted];
    }
}
