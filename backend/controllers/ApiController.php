<?php

declare(strict_types=1);

/**
 * Controller xử lý các API JSON (tương tự JsonResult trong ASP.NET MVC - Học phần 08).
 */
class ApiController extends BaseController
{
    public function liveMetrics(): void
    {
        AuthService::requireApiRole(['admin', 'operator', 'viewer']);

        try {
            $roomModel = new RoomModel();
            $powerModel = new PowerReadingModel();
            $anomalyModel = new AnomalyModel();

            $rooms = $roomModel->getDashboardRooms();
            $onlineDevices = 0;
            $currentLoad = 0.0;

            foreach ($rooms as &$room) {
                [$label, $statusClass] = statusLabel($room['last_seen_at']);
                $isOutage = (bool) ($room['is_outage'] ?? false);
                $room['online'] = $label === 'Trực tuyến';
                $room['is_outage'] = $isOutage;
                $room['status_label'] = $isOutage ? 'Mất điện' : $label;
                $room['status_class'] = $isOutage ? 'danger' : $statusClass;
                $room['recorded_at_local'] = $room['recorded_at'] ? utcDate($room['recorded_at']) : null;
                $onlineDevices += $room['online'] ? 1 : 0;
                $currentLoad += (float) ($room['power_w'] ?? 0);
            }
            unset($room);

            $todayStart = (new DateTimeImmutable('today', new DateTimeZone('Asia/Bangkok')))
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d H:i:s');

            $this->json([
                'success' => true,
                'data' => [
                    'current_load_w' => round($currentLoad, 3),
                    'online_devices' => $onlineDevices,
                    'total_devices' => count($rooms),
                    'today_energy_kwh' => $powerModel->getTodayEnergyKwh($todayStart),
                    'open_anomalies' => $anomalyModel->countOpen(),
                    'rooms' => $rooms,
                    'server_time_utc' => gmdate(DATE_ATOM),
                ],
            ]);
        } catch (Throwable $exception) {
            error_log($exception->getMessage());
            $this->json(['success' => false, 'message' => 'Không thể đọc dữ liệu thời gian thực.'], 500);
        }
    }

    public function syncSimulator(): void
    {
        AuthService::requireApiRole(['admin', 'operator']);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Allow: POST');
            $this->json(['success' => false, 'message' => 'Chỉ hỗ trợ phương thức POST.'], 405);
        }

        if (!AuthService::isValidCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            $this->json(['success' => false, 'message' => 'Token bảo mật không hợp lệ.'], 403);
        }

        try {
            $payload = readJsonBody();
            $scenario = $payload['scenario'] ?? null;
            if (!is_string($scenario) || !in_array($scenario, ['normal', 'peak', 'outage'], true)) {
                $this->json(['success' => false, 'message' => 'Scenario không hợp lệ.'], 422);
            }

            $result = (new SimulatorRealtimeSyncService())->sync($scenario);
            foreach ($result['rooms'] as $room) {
                if (!$room['success']) {
                    error_log("Simulator sync failed for {$room['room_code']}: {$room['error']}");
                }
            }

            $openAnomalies = (new AnomalyModel())->countOpen();
            if ($result['failed'] > 0) {
                $this->json([
                    'success' => false,
                    'message' => 'Một số phòng chưa đồng bộ được.',
                    'synced' => $result['succeeded'],
                    'failed' => $result['failed'],
                    'scenario' => $scenario,
                    'open_anomalies' => $openAnomalies,
                ], 502);
            }

            $this->json([
                'success' => true,
                'message' => 'Đã đồng bộ simulator.',
                'synced' => $result['succeeded'],
                'scenario' => $scenario,
                'open_anomalies' => $openAnomalies,
            ]);
        } catch (Throwable $exception) {
            error_log($exception->getMessage());
            $this->json(['success' => false, 'message' => 'Không thể đồng bộ simulator.'], 500);
        }
    }

    public function getPowerData(): void
    {
        AuthService::requireApiRole(['admin', 'operator', 'viewer']);

        try {
            $roomId = requestInt('room_id');
            $interval = (string) ($_GET['interval'] ?? '5m');
            $allowedIntervals = ['raw', '5m', 'hourly', 'daily', 'monthly'];

            if (!in_array($interval, $allowedIntervals, true)) {
                $this->json(['success' => false, 'message' => 'Chu kỳ dữ liệu không hợp lệ.'], 422);
            }

            $hours = max(1, min(requestInt('hours', 24) ?? 24, 24 * 365));
            $from = isset($_GET['from']) && $_GET['from'] !== ''
                ? new DateTimeImmutable($_GET['from'] . ' 00:00:00', new DateTimeZone('Asia/Bangkok'))
                : new DateTimeImmutable("-{$hours} hours", new DateTimeZone('UTC'));
            $to = isset($_GET['to']) && $_GET['to'] !== ''
                ? new DateTimeImmutable($_GET['to'] . ' 23:59:59', new DateTimeZone('Asia/Bangkok'))
                : new DateTimeImmutable('now', new DateTimeZone('UTC'));

            $fromUtc = $from->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $toUtc = $to->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');

            $powerModel = new PowerReadingModel();
            $data = $powerModel->getPowerSeries($roomId, $interval, $fromUtc, $toUtc);

            $this->json([
                'success' => true,
                'meta' => [
                    'room_id' => $roomId,
                    'interval' => $interval,
                    'from_utc' => $fromUtc,
                    'to_utc' => $toUtc,
                    'count' => count($data),
                ],
                'data' => $data,
            ]);
        } catch (Throwable $exception) {
            error_log($exception->getMessage());
            $this->json(['success' => false, 'message' => 'Không thể đọc dữ liệu công suất.'], 500);
        }
    }

    public function anomalies(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            AuthService::requireApiRole(['admin', 'operator']);
            if (!AuthService::isValidCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
                $this->json(['success' => false, 'message' => 'Token bảo mật không hợp lệ.'], 403);
            }
        } else {
            AuthService::requireApiRole(['admin', 'operator', 'viewer']);
        }

        try {
            $anomalyModel = new AnomalyModel();

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $payload = readJsonBody();
                $action = (string) ($payload['action'] ?? '');

                if ($action === 'resolve_bulk' && is_array($payload['ids'] ?? null)) {
                    $updated = $anomalyModel->resolveMany($payload['ids']);
                    $this->json([
                        'success' => true,
                        'updated' => $updated,
                        'open_anomalies' => $anomalyModel->countOpen(),
                    ]);
                }

                if ($action === 'resolve_filtered') {
                    $sev = is_string($payload['severity'] ?? null) ? trim($payload['severity']) : '';
                    $rid = filter_var($payload['room_id'] ?? null, FILTER_VALIDATE_INT);
                    $rid = ($rid !== false && $rid > 0) ? (int) $rid : null;
                    $atype = is_string($payload['anomaly_type'] ?? null) ? trim($payload['anomaly_type']) : '';
                    $startDate = is_string($payload['start_date'] ?? null) ? trim($payload['start_date']) : '';
                    $endDate = is_string($payload['end_date'] ?? null) ? trim($payload['end_date']) : '';
                    $tz = new DateTimeZone('Asia/Bangkok');
                    $utc = new DateTimeZone('UTC');
                    $fromUtc = null;
                    $toExclusiveUtc = null;
                    if ($startDate !== '') {
                        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate, $tz);
                        if ($d !== false) {
                            $fromUtc = $d->setTimezone($utc)->format('Y-m-d H:i:s');
                        }
                    }
                    if ($endDate !== '') {
                        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate, $tz);
                        if ($d !== false) {
                            $toExclusiveUtc = $d->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
                        }
                    }
                    $updated = $anomalyModel->resolveFiltered($sev, $rid, $atype, $fromUtc, $toExclusiveUtc);
                    $this->json([
                        'success' => true,
                        'updated' => $updated,
                        'open_anomalies' => $anomalyModel->countOpen(),
                    ]);
                }

                $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);

                if ($action !== 'resolve' || !$id) {
                    $this->json(['success' => false, 'message' => 'Yêu cầu cập nhật không hợp lệ.'], 422);
                }

                $updated = $anomalyModel->resolveById((int) $id);
                $this->json([
                    'success' => true,
                    'updated' => $updated,
                    'open_anomalies' => $anomalyModel->countOpen(),
                ]);
            }

            $roomId = requestInt('room_id');
            $status = (string) ($_GET['status'] ?? 'open');
            $data = $anomalyModel->getFiltered($status, '', $roomId, 500, false);

            $this->json(['success' => true, 'data' => $data]);
        } catch (Throwable $exception) {
            error_log($exception->getMessage());
            $this->json(['success' => false, 'message' => 'Không thể xử lý dữ liệu cảnh báo.'], 500);
        }
    }

    public function ingest(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Allow: POST');
            $this->json(['success' => false, 'message' => 'Chỉ hỗ trợ phương thức POST.'], 405);
        }

        $pdo = Database::getInstance()->getConnection();

        try {
            $payload = readJsonBody();
            $deviceUid = trim((string) ($payload['device_id'] ?? $payload['device_uid'] ?? ''));
            $token = (string) ($_SERVER['HTTP_X_DEVICE_TOKEN'] ?? '');
            $sequence = filter_var($payload['sequence'] ?? null, FILTER_VALIDATE_INT);
            $power = filter_var($payload['active_power_w'] ?? $payload['power_w'] ?? null, FILTER_VALIDATE_FLOAT);
            $energy = filter_var($payload['energy_total_kwh'] ?? $payload['energy_kwh'] ?? null, FILTER_VALIDATE_FLOAT);

            if ($deviceUid === '' || $sequence === false || $power === false || $energy === false) {
                $this->json([
                    'success' => false,
                    'message' => 'Thiếu device_id, sequence, power_w hoặc energy_total_kwh.',
                ], 422);
            }

            $roomModel = new RoomModel($pdo);
            $device = $roomModel->findDeviceByUid($deviceUid);

            if (!$device || !$device['api_token_hash'] || !hash_equals($device['api_token_hash'], hash('sha256', $token))) {
                $this->json(['success' => false, 'message' => 'Thiết bị hoặc token không hợp lệ.'], 401);
            }

            $timestamp = new DateTimeImmutable(
                (string) ($payload['timestamp'] ?? 'now'),
                new DateTimeZone('UTC')
            );
            $recordedAt = $timestamp->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $quality = in_array(($payload['quality'] ?? 'good'), ['good', 'estimated', 'invalid'], true)
                ? $payload['quality']
                : 'good';

            $pdo->beginTransaction();

            $powerModel = new PowerReadingModel($pdo);
            $readingId = $powerModel->insertOrUpdateReading([
                'room_id' => $device['room_id'],
                'device_id' => $device['id'],
                'recorded_at' => $recordedAt,
                'sequence_no' => $sequence,
                'voltage_v' => $payload['voltage_v'] ?? null,
                'current_a' => $payload['current_a'] ?? null,
                'power_w' => $power,
                'power_factor' => $payload['power_factor'] ?? null,
                'frequency_hz' => $payload['frequency_hz'] ?? null,
                'energy_kwh' => $energy,
                'signal_rssi' => $payload['signal_rssi'] ?? null,
                'quality' => $quality,
            ]);

            $roomModel->markDeviceOnline(
                (int) $device['id'],
                $recordedAt,
                $payload['firmware_version'] ?? null
            );

            $detector = new AnomalyDetectorService($pdo);
            $events = $detector->detectRealtime($device, [
                'id' => $readingId,
                'recorded_at' => $recordedAt,
                'power_w' => $power,
            ]);

            $pdo->commit();

            if ($quality !== 'invalid') {
                (new AggregationService($pdo))->rebuildAggregates($timestamp);
            }

            $this->json([
                'success' => true,
                'reading_id' => $readingId,
                'anomalies' => $events,
            ], 202);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($exception->getMessage());
            $this->json(['success' => false, 'message' => 'Không thể lưu telemetry.'], 500);
        }
    }
}
