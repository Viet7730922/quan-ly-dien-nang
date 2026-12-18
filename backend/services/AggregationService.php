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
        $fromUtcDateTime = DateTimeImmutable::createFromInterface($from)
            ->setTimezone(new DateTimeZone('UTC'));
        $hourlyFromUtc = $fromUtcDateTime->format('Y-m-d H:00:00');
        $dailyFromUtc = $fromUtcDateTime->format('Y-m-d 00:00:00');
        $monthStart = $fromUtcDateTime->format('Y-m-01');

        $hourlySql = <<<'SQL'
            INSERT INTO room_statistics_hourly (
                room_id, period_start, sample_count,
                avg_voltage_v, avg_current_a, avg_power_w,
                min_power_w, max_power_w, energy_kwh, anomaly_count
            )
            SELECT
                hourly.room_id,
                hourly.period_start,
                hourly.sample_count,
                hourly.avg_voltage_v,
                hourly.avg_current_a,
                hourly.avg_power_w,
                hourly.min_power_w,
                hourly.max_power_w,
                CASE
                    WHEN hourly.sample_count = 1 AND hourly.max_quality = 'estimated'
                        THEN hourly.max_power_w / 1000
                    WHEN hourly.prev_energy_kwh IS NOT NULL AND hourly.max_energy_kwh >= hourly.prev_energy_kwh
                        THEN hourly.max_energy_kwh - hourly.prev_energy_kwh
                    ELSE GREATEST(hourly.max_energy_kwh - hourly.min_energy_kwh, 0)
                END AS energy_kwh,
                hourly.anomaly_count
            FROM (
                SELECT
                    base.room_id,
                    base.period_start,
                    base.sample_count,
                    base.avg_voltage_v,
                    base.avg_current_a,
                    base.avg_power_w,
                    base.min_power_w,
                    base.max_power_w,
                    base.min_energy_kwh,
                    base.max_energy_kwh,
                    base.max_quality,
                    base.anomaly_count,
                    (
                        SELECT prev.energy_kwh
                        FROM power_readings prev
                        WHERE prev.room_id = base.room_id
                          AND prev.recorded_at < base.period_start
                          AND prev.quality <> 'invalid'
                        ORDER BY prev.recorded_at DESC, prev.id DESC
                        LIMIT 1
                    ) AS prev_energy_kwh
                FROM (
                    SELECT
                        readings.room_id,
                        DATE_FORMAT(readings.recorded_at, '%Y-%m-%d %H:00:00') AS period_start,
                        COUNT(*) AS sample_count,
                        AVG(readings.voltage_v) AS avg_voltage_v,
                        AVG(readings.current_a) AS avg_current_a,
                        AVG(readings.power_w) AS avg_power_w,
                        MIN(readings.power_w) AS min_power_w,
                        MAX(readings.power_w) AS max_power_w,
                        MIN(readings.energy_kwh) AS min_energy_kwh,
                        MAX(readings.energy_kwh) AS max_energy_kwh,
                        MAX(readings.quality) AS max_quality,
                        SUM((
                            SELECT COUNT(*)
                            FROM anomalies
                            WHERE anomalies.reading_id = readings.id
                        )) AS anomaly_count
                    FROM power_readings readings
                    WHERE readings.recorded_at >= ?
                      AND readings.quality <> 'invalid'
                    GROUP BY readings.room_id, DATE_FORMAT(readings.recorded_at, '%Y-%m-%d %H:00:00')
                ) base
            ) hourly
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
        $hourly->execute([$hourlyFromUtc]);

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
        $daily->execute([$dailyFromUtc]);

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
