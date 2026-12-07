<?php

declare(strict_types=1);

/**
 * Model quản lý dữ liệu đo điện năng (Raw Telemetry & Bảng tổng hợp - Học phần 04, 05).
 */
class PowerReadingModel extends BaseModel
{
    public function getTodayEnergyKwh(string $todayStartUtc): float
    {
        $statement = $this->pdo->prepare(
            'SELECT COALESCE(SUM(energy_kwh), 0)
             FROM room_statistics_hourly
             WHERE period_start >= ?'
        );
        $statement->execute([$todayStartUtc]);

        return (float) $statement->fetchColumn();
    }

    public function getPowerSeries(?int $roomId, string $interval, string $fromUtc, string $toUtc): array
    {
        if ($interval === 'raw') {
            $sql = 'SELECT
                        recorded_at AS period_start,
                        voltage_v AS avg_voltage_v,
                        current_a AS avg_current_a,
                        power_w AS avg_power_w,
                        power_w AS min_power_w,
                        power_w AS max_power_w,
                        0 AS energy_kwh,
                        1 AS sample_count,
                        0 AS anomaly_count
                    FROM power_readings
                    WHERE recorded_at BETWEEN ? AND ?';
            $parameters = [$fromUtc, $toUtc];
            if ($roomId !== null) {
                $sql .= ' AND room_id = ?';
                $parameters[] = $roomId;
            }
            $sql .= ' ORDER BY recorded_at ASC LIMIT 5000';
            $statement = $this->pdo->prepare($sql);
            $statement->execute($parameters);

            return $statement->fetchAll();
        }

        if ($interval === '5m') {
            $roomFilter = $roomId !== null ? 'AND room_id = ?' : '';
            $parameters = [$fromUtc, $toUtc];
            if ($roomId !== null) {
                $parameters[] = $roomId;
            }

            $sql = "SELECT
                        period_start,
                        SUM(sample_count) AS sample_count,
                        AVG(avg_voltage_v) AS avg_voltage_v,
                        SUM(avg_current_a) AS avg_current_a,
                        SUM(avg_power_w) AS avg_power_w,
                        SUM(min_power_w) AS min_power_w,
                        SUM(max_power_w) AS max_power_w,
                        SUM(energy_kwh) AS energy_kwh,
                        0 AS anomaly_count
                    FROM (
                        SELECT
                            room_id,
                            FROM_UNIXTIME(FLOOR(UNIX_TIMESTAMP(recorded_at) / 300) * 300) AS period_start,
                            COUNT(*) AS sample_count,
                            AVG(voltage_v) AS avg_voltage_v,
                            AVG(current_a) AS avg_current_a,
                            AVG(power_w) AS avg_power_w,
                            MIN(power_w) AS min_power_w,
                            MAX(power_w) AS max_power_w,
                            GREATEST(MAX(energy_kwh) - MIN(energy_kwh), 0) AS energy_kwh
                        FROM power_readings
                        WHERE recorded_at BETWEEN ? AND ?
                          AND quality <> 'invalid'
                          $roomFilter
                        GROUP BY room_id, FROM_UNIXTIME(FLOOR(UNIX_TIMESTAMP(recorded_at) / 300) * 300)
                    ) buckets
                    GROUP BY period_start
                    ORDER BY period_start";
            $statement = $this->pdo->prepare($sql);
            $statement->execute($parameters);

            return $statement->fetchAll();
        }

        $sources = [
            'hourly' => ['table' => 'room_statistics_hourly', 'column' => 'period_start'],
            'daily' => ['table' => 'room_statistics_daily', 'column' => 'usage_date'],
            'monthly' => ['table' => 'room_statistics_monthly', 'column' => 'month_start'],
        ];
        $source = $sources[$interval];
        $roomFilter = $roomId !== null ? 'AND room_id = ?' : '';
        $parameters = [$fromUtc, $toUtc];
        if ($roomId !== null) {
            $parameters[] = $roomId;
        }

        $sql = sprintf(
            'SELECT
                %1$s AS period_start,
                SUM(sample_count) AS sample_count,
                AVG(avg_voltage_v) AS avg_voltage_v,
                SUM(avg_current_a) AS avg_current_a,
                SUM(avg_power_w) AS avg_power_w,
                SUM(min_power_w) AS min_power_w,
                SUM(max_power_w) AS max_power_w,
                SUM(energy_kwh) AS energy_kwh,
                SUM(anomaly_count) AS anomaly_count
             FROM %2$s
             WHERE %1$s BETWEEN ? AND ?
             %3$s
             GROUP BY %1$s
             ORDER BY %1$s',
            $source['column'],
            $source['table'],
            $roomFilter
        );
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function insertOrUpdateReading(array $data): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO power_readings (
                room_id, device_id, recorded_at, sequence_no,
                voltage_v, current_a, power_w, power_factor,
                frequency_hz, energy_kwh, signal_rssi, quality
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                sequence_no = VALUES(sequence_no),
                voltage_v = VALUES(voltage_v),
                current_a = VALUES(current_a),
                power_w = VALUES(power_w),
                power_factor = VALUES(power_factor),
                frequency_hz = VALUES(frequency_hz),
                energy_kwh = VALUES(energy_kwh),
                signal_rssi = VALUES(signal_rssi),
                quality = VALUES(quality),
                id = LAST_INSERT_ID(id)'
        );
        $statement->execute([
            $data['room_id'],
            $data['device_id'],
            $data['recorded_at'],
            $data['sequence_no'],
            $data['voltage_v'],
            $data['current_a'],
            $data['power_w'],
            $data['power_factor'],
            $data['frequency_hz'],
            $data['energy_kwh'],
            $data['signal_rssi'],
            $data['quality'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }
}
