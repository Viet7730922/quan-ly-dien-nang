<?php

declare(strict_types=1);

final class SimulatorDataMapper
{
    public static function normalizePayload(array $payload): array
    {
        $normalized = [];
        foreach ($payload as $key => $value) {
            $normalizedKey = is_string($key) ? trim($key) : $key;
            if (array_key_exists($normalizedKey, $normalized)) {
                throw new UnexpectedValueException('Phản hồi API có khóa JSON trùng sau khi loại khoảng trắng.');
            }
            $normalized[$normalizedKey] = is_array($value) ? self::normalizePayload($value) : $value;
        }

        return $normalized;
    }

    public static function parseDateTime(mixed $value, string $field): DateTimeImmutable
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

    public static function validateRoom(array $data, string $roomCode): void
    {
        if (!isset($data['room']) || !is_string($data['room']) || trim($data['room']) !== $roomCode) {
            throw new UnexpectedValueException("Phản hồi API không khớp mã phòng {$roomCode}.");
        }
    }

    public static function isOutage(array $data, ?string $requestedScenario = null): bool
    {
        if ($requestedScenario === 'outage' || ($data['scenario'] ?? null) === 'outage') {
            return true;
        }

        return isset($data['voltage_v'], $data['power_kw'])
            && is_numeric($data['voltage_v'])
            && is_numeric($data['power_kw'])
            && (float) $data['voltage_v'] === 0.0
            && (float) $data['power_kw'] === 0.0;
    }

    public static function requireNumber(
        array $data,
        string $field,
        float $minimum = 0.0,
        ?float $maximum = null
    ): float {
        if (!array_key_exists($field, $data) || !is_numeric($data[$field])) {
            throw new UnexpectedValueException("Thiếu trường số hợp lệ: {$field}.");
        }

        $value = (float) $data[$field];
        if (!is_finite($value) || $value < $minimum || ($maximum !== null && $value > $maximum)) {
            throw new UnexpectedValueException("Giá trị trường {$field} nằm ngoài phạm vi cho phép.");
        }

        return $value;
    }

    public static function historyRange(int $days, ?DateTimeImmutable $today = null): array
    {
        if ($days < 1 || $days > 31) {
            throw new InvalidArgumentException('Số ngày lịch sử phải từ 1 đến 31.');
        }

        $timezone = new DateTimeZone('Asia/Bangkok');
        $todayLocal = ($today ?? new DateTimeImmutable('today', $timezone))
            ->setTimezone($timezone)
            ->setTime(0, 0);
        $fromLocal = $todayLocal->modify('-' . ($days - 1) . ' days');
        $toExclusiveLocal = $todayLocal->modify('+1 day');

        return [
            'from' => $fromLocal->format('Y-m-d'),
            'to' => $todayLocal->format('Y-m-d'),
            'from_utc' => $fromLocal->setTimezone(new DateTimeZone('UTC')),
            'to_exclusive_utc' => $toExclusiveLocal->setTimezone(new DateTimeZone('UTC')),
        ];
    }

    public static function mapHistoryReadings(
        array $hourly,
        DateTimeImmutable $fromUtc,
        DateTimeImmutable $toExclusiveUtc,
        float $baselineKwh
    ): array {
        if (!is_finite($baselineKwh) || $baselineKwh < 0) {
            throw new InvalidArgumentException('Chỉ số điện năng nền không hợp lệ.');
        }

        $parsed = [];
        foreach ($hourly as $item) {
            if (!is_array($item)) {
                throw new UnexpectedValueException('Một phần tử hourly không hợp lệ.');
            }

            $recordedAt = self::parseDateTime($item['hour_start'] ?? null, 'hour_start');
            if ($recordedAt < $fromUtc || $recordedAt >= $toExclusiveUtc) {
                throw new UnexpectedValueException('hour_start nằm ngoài khoảng ngày được yêu cầu.');
            }
            $parsed[] = [
                'recorded_at' => $recordedAt,
                'kwh' => self::requireNumber($item, 'kwh'),
            ];
        }

        usort(
            $parsed,
            static fn (array $left, array $right): int => $left['recorded_at'] <=> $right['recorded_at']
        );

        $readings = [];
        $cumulativeKwh = $baselineKwh;
        $previousTimestamp = null;
        foreach ($parsed as $reading) {
            $timestamp = $reading['recorded_at']->getTimestamp();
            if ($timestamp === $previousTimestamp) {
                throw new UnexpectedValueException('Phản hồi hourly có giờ đo trùng lặp.');
            }
            $previousTimestamp = $timestamp;

            $kwh = $reading['kwh'];
            $powerW = round($kwh * 1000, 3);
            $voltageV = $powerW > 0 ? 220.0 : 0.0;
            $currentA = $voltageV > 0 ? round($powerW / ($voltageV * 0.92), 4) : 0.0;
            $cumulativeKwh += $kwh;

            $readings[] = [
                'recorded_at' => $reading['recorded_at']->format('Y-m-d H:i:s'),
                'sequence_no' => $timestamp,
                'voltage_v' => $voltageV,
                'current_a' => $currentA,
                'power_w' => $powerW,
                'energy_kwh' => round($cumulativeKwh, 6),
            ];
        }

        return $readings;
    }
}
