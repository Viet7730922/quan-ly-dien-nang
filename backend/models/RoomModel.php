<?php

declare(strict_types=1);

/**
 * Model quản lý Phòng và Thiết bị đo IoT (Data Access Layer - Học phần 04, 05, 09).
 */
class RoomModel extends BaseModel
{
    public function getSimpleList(): array
    {
        return $this->pdo->query(
            'SELECT id, room_code, room_name FROM rooms ORDER BY room_code'
        )->fetchAll();
    }

    public function getDashboardRooms(): array
    {
        return $this->pdo->query(
            "SELECT
                r.id,
                r.room_code,
                r.room_name,
                r.room_type,
                r.baseline_power,
                r.max_power,
                r.sort_order,
                b.building_code,
                f.floor_number,
                d.device_uid,
                d.last_seen_at,
                latest.voltage_v,
                latest.current_a,
                latest.power_w,
                latest.power_factor,
                latest.energy_kwh,
                latest.recorded_at,
                EXISTS (
                    SELECT 1 FROM anomalies active_outage
                    WHERE active_outage.room_id = r.id
                      AND active_outage.anomaly_type = 'power_outage'
                      AND active_outage.is_resolved = 0
                ) AS is_outage
             FROM rooms r
             LEFT JOIN floors f ON f.id = r.floor_id
             LEFT JOIN buildings b ON b.id = f.building_id
             LEFT JOIN devices d ON d.room_id = r.id
             LEFT JOIN power_readings latest ON latest.id = (
                SELECT pr.id
                FROM power_readings pr
                WHERE pr.room_id = r.id
                ORDER BY pr.recorded_at DESC
                LIMIT 1
             )
             ORDER BY COALESCE(b.building_code, r.building), f.floor_number, r.sort_order, r.room_code"
        )->fetchAll();
    }

    public function getRoomsWithTodayEnergy(string $todayStartUtc): array
    {
        $statement = $this->pdo->prepare(
            "SELECT
                r.*,
                b.building_name,
                f.floor_number,
                d.device_uid,
                d.firmware_version,
                d.last_seen_at,
                d.status AS device_status,
                latest.voltage_v,
                latest.current_a,
                latest.power_w,
                latest.power_factor,
                latest.energy_kwh,
                latest.recorded_at,
                EXISTS (
                    SELECT 1 FROM anomalies active_outage
                    WHERE active_outage.room_id = r.id
                      AND active_outage.anomaly_type = 'power_outage'
                      AND active_outage.is_resolved = 0
                ) AS is_outage,
                COALESCE(today.energy_kwh, 0) AS today_energy
             FROM rooms r
             LEFT JOIN floors f ON f.id = r.floor_id
             LEFT JOIN buildings b ON b.id = f.building_id
             LEFT JOIN devices d ON d.room_id = r.id
             LEFT JOIN power_readings latest ON latest.id = (
                SELECT pr.id FROM power_readings pr
                WHERE pr.room_id = r.id
                ORDER BY pr.recorded_at DESC LIMIT 1
             )
             LEFT JOIN (
                SELECT room_id, SUM(energy_kwh) AS energy_kwh
                FROM room_statistics_hourly
                WHERE period_start >= ?
                GROUP BY room_id
             ) today ON today.room_id = r.id
             ORDER BY b.building_code, f.floor_number, r.sort_order, r.room_code"
        );
        $statement->execute([$todayStartUtc]);

        return $statement->fetchAll();
    }

    public function findDeviceByUid(string $deviceUid): array|false
    {
        $statement = $this->pdo->prepare(
            'SELECT d.*, r.room_code, r.room_name, r.room_type, r.baseline_power, r.max_power
             FROM devices d
             JOIN rooms r ON r.id = d.room_id
             WHERE d.device_uid = ?
             LIMIT 1'
        );
        $statement->execute([$deviceUid]);

        return $statement->fetch();
    }

    public function markDeviceOnline(int $deviceId, string $recordedAt, ?string $firmwareVersion): void
    {
        $statement = $this->pdo->prepare(
            "UPDATE devices
             SET status = 'online', last_seen_at = ?, firmware_version = COALESCE(?, firmware_version)
             WHERE id = ?"
        );
        $statement->execute([$recordedAt, $firmwareVersion, $deviceId]);
    }

    public function getFloorsWithBuildings(): array
    {
        return $this->pdo->query(
            'SELECT f.id, f.floor_number, f.floor_name, b.building_code, b.building_name
             FROM floors f
             JOIN buildings b ON b.id = f.building_id
             ORDER BY b.building_code, f.floor_number'
        )->fetchAll();
    }

    public function getBuildings(): array
    {
        return $this->pdo->query(
            'SELECT id, building_code, building_name FROM buildings ORDER BY building_code'
        )->fetchAll();
    }

    public function createRoomWithDevice(array $data): array
    {
        $this->pdo->beginTransaction();
        try {
            $buildingCode = null;
            if (!empty($data['floor_id'])) {
                $stmt = $this->pdo->prepare(
                    'SELECT b.building_code FROM floors f JOIN buildings b ON b.id = f.building_id WHERE f.id = ?'
                );
                $stmt->execute([(int) $data['floor_id']]);
                $buildingCode = $stmt->fetchColumn() ?: null;
            }

            $roomStmt = $this->pdo->prepare(
                'INSERT INTO rooms (floor_id, room_code, room_name, building, room_type, baseline_power, max_power, capacity, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $roomStmt->execute([
                $data['floor_id'] ?: null,
                $data['room_code'],
                $data['room_name'],
                $buildingCode,
                $data['room_type'],
                $data['baseline_power'],
                $data['max_power'],
                $data['capacity'] ?: null,
                $data['sort_order'] ?? 0,
            ]);
            $roomId = (int) $this->pdo->lastInsertId();

            $plainToken = null;
            if ($data['device_uid'] !== '') {
                $plainToken = bin2hex(random_bytes(16));
                $mqttTopic = $data['mqtt_topic'] !== ''
                    ? $data['mqtt_topic']
                    : sprintf('campus/%s/%s/telemetry', $buildingCode ?? 'default', $data['room_code']);

                $devStmt = $this->pdo->prepare(
                    'INSERT INTO devices (room_id, device_uid, device_name, mqtt_topic, api_token_hash, firmware_version, status, installed_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_DATE)'
                );
                $devStmt->execute([
                    $roomId,
                    $data['device_uid'],
                    $data['device_name'] !== '' ? $data['device_name'] : 'Công tơ ' . $data['room_code'],
                    $mqttTopic,
                    hash('sha256', $plainToken),
                    '1.0.0',
                    'offline',
                ]);
            }

            $this->pdo->commit();
            return ['room_id' => $roomId, 'plain_token' => $plainToken];
        } catch (Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }

    public function updateRoomWithDevice(int $roomId, array $data): array
    {
        $this->pdo->beginTransaction();
        try {
            $buildingCode = null;
            if (!empty($data['floor_id'])) {
                $stmt = $this->pdo->prepare(
                    'SELECT b.building_code FROM floors f JOIN buildings b ON b.id = f.building_id WHERE f.id = ?'
                );
                $stmt->execute([(int) $data['floor_id']]);
                $buildingCode = $stmt->fetchColumn() ?: null;
            }

            $roomStmt = $this->pdo->prepare(
                'UPDATE rooms
                 SET floor_id = ?, room_code = ?, room_name = ?, building = ?, room_type = ?,
                     baseline_power = ?, max_power = ?, capacity = ?
                 WHERE id = ?'
            );
            $roomStmt->execute([
                $data['floor_id'] ?: null,
                $data['room_code'],
                $data['room_name'],
                $buildingCode,
                $data['room_type'],
                $data['baseline_power'],
                $data['max_power'],
                $data['capacity'] ?: null,
                $roomId,
            ]);

            $plainToken = null;
            if ($data['device_uid'] !== '') {
                $existingDev = $this->pdo->prepare('SELECT id FROM devices WHERE room_id = ? LIMIT 1');
                $existingDev->execute([$roomId]);
                $deviceId = $existingDev->fetchColumn();

                $mqttTopic = $data['mqtt_topic'] !== ''
                    ? $data['mqtt_topic']
                    : sprintf('campus/%s/%s/telemetry', $buildingCode ?? 'default', $data['room_code']);

                if ($deviceId) {
                    $devStmt = $this->pdo->prepare(
                        'UPDATE devices SET device_uid = ?, device_name = ?, mqtt_topic = ? WHERE id = ?'
                    );
                    $devStmt->execute([
                        $data['device_uid'],
                        $data['device_name'] !== '' ? $data['device_name'] : 'Công tơ ' . $data['room_code'],
                        $mqttTopic,
                        $deviceId,
                    ]);
                } else {
                    $plainToken = bin2hex(random_bytes(16));
                    $devStmt = $this->pdo->prepare(
                        'INSERT INTO devices (room_id, device_uid, device_name, mqtt_topic, api_token_hash, firmware_version, status, installed_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_DATE)'
                    );
                    $devStmt->execute([
                        $roomId,
                        $data['device_uid'],
                        $data['device_name'] !== '' ? $data['device_name'] : 'Công tơ ' . $data['room_code'],
                        $mqttTopic,
                        hash('sha256', $plainToken),
                        '1.0.0',
                        'offline',
                    ]);
                }
            }

            $this->pdo->commit();
            return ['plain_token' => $plainToken];
        } catch (Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }

    public function deleteRoom(int $roomId): int
    {
        $statement = $this->pdo->prepare('DELETE FROM rooms WHERE id = ?');
        $statement->execute([$roomId]);

        return $statement->rowCount();
    }

    public function regenerateDeviceToken(int $roomId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, device_uid FROM devices WHERE room_id = ? LIMIT 1');
        $stmt->execute([$roomId]);
        $device = $stmt->fetch();

        if (!$device) {
            return null;
        }

        $plainToken = bin2hex(random_bytes(16));
        $update = $this->pdo->prepare('UPDATE devices SET api_token_hash = ? WHERE id = ?');
        $update->execute([hash('sha256', $plainToken), $device['id']]);

        return [
            'device_uid' => $device['device_uid'],
            'plain_token' => $plainToken,
        ];
    }
}
