<?php

declare(strict_types=1);

require_once __DIR__ . '/../backend/services/SimulatorDataMapper.php';

$passed = 0;
$failed = 0;

function runTest(string $name, callable $test): void
{
    global $passed, $failed;

    try {
        $test();
        $passed++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $exception) {
        $failed++;
        fwrite(STDERR, "[FAIL] {$name}: {$exception->getMessage()}\n");
    }
}

function assertSameValue(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf('Expected %s, got %s.', var_export($expected, true), var_export($actual, true)));
    }
}

function assertThrows(string $exceptionClass, callable $operation): void
{
    try {
        $operation();
    } catch (Throwable $exception) {
        if ($exception instanceof $exceptionClass) {
            return;
        }
        throw new RuntimeException("Expected {$exceptionClass}, got " . get_class($exception) . '.');
    }

    throw new RuntimeException("Expected {$exceptionClass} to be thrown.");
}

runTest('normalizes whitespace-padded API keys recursively', static function (): void {
    $payload = SimulatorDataMapper::normalizePayload([
        'room ' => 'KTX-B203 ',
        'hourly' => [['hour_start ' => '2026-12-14T00:00:00+07:00', 'kwh ' => 0.4]],
    ]);

    assertSameValue('KTX-B203 ', $payload['room']);
    assertSameValue('2026-12-14T00:00:00+07:00', $payload['hourly'][0]['hour_start']);
    assertSameValue(0.4, $payload['hourly'][0]['kwh']);
});

runTest('rejects duplicate keys created by trimming', static function (): void {
    assertThrows(UnexpectedValueException::class, static function (): void {
        SimulatorDataMapper::normalizePayload(['room' => 'A', 'room ' => 'B']);
    });
});

runTest('validates that the response belongs to the requested room', static function (): void {
    SimulatorDataMapper::validateRoom(['room' => ' KTX-B203 '], 'KTX-B203');
    assertThrows(UnexpectedValueException::class, static function (): void {
        SimulatorDataMapper::validateRoom(['room' => 'P101'], 'KTX-B203');
    });
});

runTest('parses simulator timestamps as UTC, assuming Bangkok when no offset is present', static function (): void {
    $offsetTimestamp = SimulatorDataMapper::parseDateTime('2026-12-14T01:00:00+07:00', 'time');
    $localTimestamp = SimulatorDataMapper::parseDateTime('2026-12-14 01:00:00', 'time');

    assertSameValue('2026-12-13 18:00:00', $offsetTimestamp->format('Y-m-d H:i:s'));
    assertSameValue('2026-12-13 18:00:00', $localTimestamp->format('Y-m-d H:i:s'));
    assertThrows(UnexpectedValueException::class, static function (): void {
        SimulatorDataMapper::parseDateTime('not-a-date', 'time');
    });
});

runTest('accepts zero load and rejects invalid numeric values and power factors', static function (): void {
    assertSameValue(0.0, SimulatorDataMapper::requireNumber(['power_kw' => 0], 'power_kw'));
    assertSameValue(1.0, SimulatorDataMapper::requireNumber(['power_factor' => 1], 'power_factor', 0, 1));
    assertThrows(UnexpectedValueException::class, static function (): void {
        SimulatorDataMapper::requireNumber(['power_factor' => 1.1], 'power_factor', 0, 1);
    });
    assertThrows(UnexpectedValueException::class, static function (): void {
        SimulatorDataMapper::requireNumber(['power_kw' => -0.1], 'power_kw');
    });
    assertThrows(UnexpectedValueException::class, static function (): void {
        SimulatorDataMapper::requireNumber(['power_kw' => INF], 'power_kw');
    });
});

runTest('detects explicit simulator outages without treating a normal zero-load sample as an outage', static function (): void {
    assertSameValue(true, SimulatorDataMapper::isOutage(['power_kw' => 0.0, 'voltage_v' => 220.0], 'outage'));
    assertSameValue(true, SimulatorDataMapper::isOutage(['scenario' => 'outage']));
    assertSameValue(true, SimulatorDataMapper::isOutage(['power_kw' => 0.0, 'voltage_v' => 0.0]));
    assertSameValue(false, SimulatorDataMapper::isOutage(['power_kw' => 0.0, 'voltage_v' => 220.0], 'normal'));
});

runTest('creates an inclusive history date range of exactly the requested number of days', static function (): void {
    $today = new DateTimeImmutable('2026-12-14 12:00:00', new DateTimeZone('Asia/Bangkok'));
    $oneDay = SimulatorDataMapper::historyRange(1, $today);
    $thirtyOneDays = SimulatorDataMapper::historyRange(31, $today);

    assertSameValue('2026-12-14', $oneDay['from']);
    assertSameValue('2026-12-14', $oneDay['to']);
    assertSameValue('2026-12-13 17:00:00', $oneDay['from_utc']->format('Y-m-d H:i:s'));
    assertSameValue('2026-12-14 17:00:00', $oneDay['to_exclusive_utc']->format('Y-m-d H:i:s'));
    assertSameValue('2026-11-14', $thirtyOneDays['from']);

    assertThrows(InvalidArgumentException::class, static function (): void {
        SimulatorDataMapper::historyRange(32);
    });
});

runTest('sorts hourly samples and accumulates energy from the previous meter value', static function (): void {
    $range = SimulatorDataMapper::historyRange(
        1,
        new DateTimeImmutable('2026-12-14 12:00:00', new DateTimeZone('Asia/Bangkok'))
    );
    $readings = SimulatorDataMapper::mapHistoryReadings(
        [
            ['hour_start' => '2026-12-14T01:00:00+07:00', 'kwh' => 0.6],
            ['hour_start' => '2026-12-14T00:00:00+07:00', 'kwh' => 0.4],
        ],
        $range['from_utc'],
        $range['to_exclusive_utc'],
        10.0
    );

    assertSameValue(2, count($readings));
    assertSameValue('2026-12-13 17:00:00', $readings[0]['recorded_at']);
    assertSameValue('2026-12-13 18:00:00', $readings[1]['recorded_at']);
    assertSameValue(10.4, $readings[0]['energy_kwh']);
    assertSameValue(11.0, $readings[1]['energy_kwh']);
    assertSameValue(400.0, $readings[0]['power_w']);
    assertSameValue(1.9763, $readings[0]['current_a']);
});

runTest('rejects out-of-range and duplicate hourly samples', static function (): void {
    $range = SimulatorDataMapper::historyRange(
        1,
        new DateTimeImmutable('2026-12-14 12:00:00', new DateTimeZone('Asia/Bangkok'))
    );

    assertThrows(UnexpectedValueException::class, static function () use ($range): void {
        SimulatorDataMapper::mapHistoryReadings(
            [['hour_start' => '2026-12-13T23:00:00+07:00', 'kwh' => 0.4]],
            $range['from_utc'],
            $range['to_exclusive_utc'],
            0.0
        );
    });
    assertThrows(UnexpectedValueException::class, static function () use ($range): void {
        SimulatorDataMapper::mapHistoryReadings(
            [
                ['hour_start' => '2026-12-14T00:00:00+07:00', 'kwh' => 0.4],
                ['hour_start' => '2026-12-14T00:00:00+07:00', 'kwh' => 0.5],
            ],
            $range['from_utc'],
            $range['to_exclusive_utc'],
            0.0
        );
    });
});

echo "{$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
