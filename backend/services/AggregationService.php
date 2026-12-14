<?php

declare(strict_types=1);

/**
 * Service tổng hợp dữ liệu điện năng theo giờ, ngày, tháng (Business Logic Layer - Học phần 09).
 */
class AggregationService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getInstance()->getConnection();
    }

    public function rebuildAggregates(DateTimeInterface $from): array
    {
        $fromUtc = $from->format('Y-m-d H:i:s');

        $hourlySql = <<<'SQL'
            INSERT INTO room_statistics_hourly (
                room_id, period_start, sample_count,
                avg_voltage_v, avg_current_a, avg_power_w,
                min_power_w, max_power_w, energy_kwh, anomaly_count
            )
            SELECT
                readings.room_id,
                DATE_FORMAT(readings.recorded_at, '%Y-%m-%d %H:00:00') AS period_start,
                COUNT(*) AS sample_count,
                AVG(readings.voltage_v),
                AVG(readings.current_a),
                AVG(readings.power_w),
                MIN(readings.power_w),
                MAX(readings.power_w),
                CASE
                    WHEN COUNT(*) = 1 AND MAX(readings.quality) = 'estimated'
                        THEN MAX(readings.power_w) / 1000
                    ELSE GREATEST(MAX(readings.energy_kwh) - MIN(readings.energy_kwh), 0)
                END,
                SUM((
                    SELECT COUNT(*)
                    FROM anomalies
                    WHERE anomalies.reading_id = readings.id
                ))
            FROM power_readings readings
            WHERE readings.recorded_at >= ?
              AND readings.quality <> 'invalid'
            GROUP BY readings.room_id, DATE_FORMAT(readings.recorded_at, '%Y-%m-%d %H:00:00')
            ON DUPLICATE KEY UPDATE
                sample_count = VALUES(sample_count),
                avg_voltage_v = VALUES(avg_voltage_v),
                avg_current_a = VALUES(avg_current_a),
                avg_power_w = VALUES(avg_power_w),
                min_power_w = VALUES(min_power_w),
                max_power_w = VALUES(max_power_w),
                energy_kwh = VALUES(energy_kwh),
                anomaly_count = VALUES(anomaly_count)
        SQL;

        $hourly = $this->pdo->prepare($hourlySql);
        $hourly->execute([$fromUtc]);

        $dailySql = <<<'SQL'
            INSERT INTO room_statistics_daily (
                room_id, usage_date, sample_count,
                avg_voltage_v, avg_current_a, avg_power_w,
                min_power_w, max_power_w, energy_kwh, anomaly_count
            )
            SELECT
                room_id,
                DATE(period_start),
                SUM(sample_count),
                SUM(avg_voltage_v * sample_count) / NULLIF(SUM(sample_count), 0),
                SUM(avg_current_a * sample_count) / NULLIF(SUM(sample_count), 0),
                SUM(avg_power_w * sample_count) / NULLIF(SUM(sample_count), 0),
                MIN(min_power_w),
                MAX(max_power_w),
                SUM(energy_kwh),
                SUM(anomaly_count)
            FROM room_statistics_hourly
            WHERE period_start >= ?
            GROUP BY room_id, DATE(period_start)
            ON DUPLICATE KEY UPDATE
                sample_count = VALUES(sample_count),
                avg_voltage_v = VALUES(avg_voltage_v),
                avg_current_a = VALUES(avg_current_a),
                avg_power_w = VALUES(avg_power_w),
                min_power_w = VALUES(min_power_w),
                max_power_w = VALUES(max_power_w),
                energy_kwh = VALUES(energy_kwh),
                anomaly_count = VALUES(anomaly_count)
        SQL;

        $daily = $this->pdo->prepare($dailySql);
        $daily->execute([$fromUtc]);

        $monthStart = $from->format('Y-m-01');
        $monthlySql = <<<'SQL'
            INSERT INTO room_statistics_monthly (
                room_id, month_start, sample_count,
                avg_voltage_v, avg_current_a, avg_power_w,
                min_power_w, max_power_w, energy_kwh, anomaly_count
            )
            SELECT
                room_id,
                DATE_FORMAT(usage_date, '%Y-%m-01'),
                SUM(sample_count),
                SUM(avg_voltage_v * sample_count) / NULLIF(SUM(sample_count), 0),
                SUM(avg_current_a * sample_count) / NULLIF(SUM(sample_count), 0),
                SUM(avg_power_w * sample_count) / NULLIF(SUM(sample_count), 0),
                MIN(min_power_w),
                MAX(max_power_w),
                SUM(energy_kwh),
                SUM(anomaly_count)
            FROM room_statistics_daily
            WHERE usage_date >= ?
            GROUP BY room_id, DATE_FORMAT(usage_date, '%Y-%m-01')
            ON DUPLICATE KEY UPDATE
                sample_count = VALUES(sample_count),
                avg_voltage_v = VALUES(avg_voltage_v),
                avg_current_a = VALUES(avg_current_a),
                avg_power_w = VALUES(avg_power_w),
                min_power_w = VALUES(min_power_w),
                max_power_w = VALUES(max_power_w),
                energy_kwh = VALUES(energy_kwh),
                anomaly_count = VALUES(anomaly_count)
        SQL;

        $monthly = $this->pdo->prepare($monthlySql);
        $monthly->execute([$monthStart]);

        return [
            'hourly_rows' => $hourly->rowCount(),
            'daily_rows' => $daily->rowCount(),
            'monthly_rows' => $monthly->rowCount(),
        ];
    }
}
