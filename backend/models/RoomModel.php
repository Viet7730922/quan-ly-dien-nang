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
                latest.recorded_at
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
}
