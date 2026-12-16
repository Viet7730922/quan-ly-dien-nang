CREATE DATABASE IF NOT EXISTS quan_ly_dien_nang
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE quan_ly_dien_nang;

CREATE TABLE IF NOT EXISTS buildings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    building_code VARCHAR(30) NOT NULL UNIQUE,
    building_name VARCHAR(120) NOT NULL,
    address VARCHAR(255) NULL,
    model_path VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS floors (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    building_id INT UNSIGNED NOT NULL,
    floor_number INT NOT NULL,
    floor_name VARCHAR(100) NOT NULL,
    model_path VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_building_floor (building_id, floor_number),
    CONSTRAINT fk_floors_building
        FOREIGN KEY (building_id) REFERENCES buildings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rooms (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    floor_id INT UNSIGNED NULL,
    room_code VARCHAR(20) NOT NULL UNIQUE,
    room_name VARCHAR(100) NOT NULL,
    building VARCHAR(50) NULL,
    room_type ENUM('phong_hoc', 'ky_tuc_xa', 'phong_may') NOT NULL DEFAULT 'phong_hoc',
    baseline_power DECIMAL(10,2) NOT NULL DEFAULT 800,
    max_power DECIMAL(10,2) NOT NULL DEFAULT 3000,
    capacity SMALLINT UNSIGNED NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_rooms_floor
        FOREIGN KEY (floor_id) REFERENCES floors(id) ON DELETE SET NULL,
    INDEX idx_rooms_floor (floor_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS devices (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_id INT UNSIGNED NOT NULL,
    device_uid VARCHAR(80) NOT NULL UNIQUE,
    device_name VARCHAR(120) NOT NULL,
    mqtt_topic VARCHAR(180) NOT NULL,
    api_token_hash CHAR(64) NULL,
    firmware_version VARCHAR(40) NULL,
    status ENUM('online', 'offline', 'maintenance') NOT NULL DEFAULT 'offline',
    last_seen_at DATETIME NULL,
    installed_at DATE NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_devices_room
        FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
    INDEX idx_devices_room_status (room_id, status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS power_readings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_id INT UNSIGNED NOT NULL,
    device_id INT UNSIGNED NULL,
    recorded_at DATETIME NOT NULL,
    sequence_no BIGINT UNSIGNED NOT NULL,
    voltage_v DECIMAL(8,3) NULL,
    current_a DECIMAL(10,4) NULL,
    power_w DECIMAL(12,3) NOT NULL,
    power_factor DECIMAL(6,4) NULL,
    frequency_hz DECIMAL(6,3) NULL,
    energy_kwh DECIMAL(16,6) NOT NULL,
    signal_rssi SMALLINT NULL,
    quality ENUM('good', 'estimated', 'invalid') NOT NULL DEFAULT 'good',
    is_missing TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_readings_room
        FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
    CONSTRAINT fk_readings_device
        FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE SET NULL,
    UNIQUE KEY uniq_device_recorded (device_id, recorded_at),
    INDEX idx_readings_room_time (room_id, recorded_at),
    INDEX idx_readings_recorded (recorded_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS anomalies (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_id INT UNSIGNED NOT NULL,
    reading_id BIGINT UNSIGNED NULL,
    detected_at DATETIME NOT NULL,
    anomaly_type ENUM(
        'zscore',
        'moving_avg',
        'night_high',
        'sudden_spike',
        'missing_data',
        'overload',
        'power_outage'
    ) NOT NULL,
    severity ENUM('low', 'medium', 'high', 'critical') NOT NULL DEFAULT 'medium',
    power_value DECIMAL(12,3) NULL,
    expected_value DECIMAL(12,3) NULL,
    deviation_percent DECIMAL(10,2) NULL,
    z_score DECIMAL(8,3) NULL,
    description VARCHAR(255) NOT NULL,
    algorithm_version VARCHAR(30) NOT NULL DEFAULT 'rules-v1',
    metadata_json JSON NULL,
    is_resolved TINYINT(1) NOT NULL DEFAULT 0,
    resolved_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_anomalies_room
        FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
    CONSTRAINT fk_anomalies_reading
        FOREIGN KEY (reading_id) REFERENCES power_readings(id) ON DELETE SET NULL,
    UNIQUE KEY uniq_reading_anomaly (reading_id, anomaly_type),
    INDEX idx_anomalies_detected (detected_at),
    INDEX idx_anomalies_status (is_resolved, severity)
) ENGINE=InnoDB;

ALTER TABLE anomalies MODIFY anomaly_type ENUM(
    'zscore',
    'moving_avg',
    'night_high',
    'sudden_spike',
    'missing_data',
    'overload',
    'power_outage'
) NOT NULL;

CREATE TABLE IF NOT EXISTS room_statistics_hourly (
    room_id INT UNSIGNED NOT NULL,
    period_start DATETIME NOT NULL,
    sample_count INT UNSIGNED NOT NULL,
    avg_voltage_v DECIMAL(8,3) NULL,
    avg_current_a DECIMAL(10,4) NULL,
    avg_power_w DECIMAL(12,3) NOT NULL,
    min_power_w DECIMAL(12,3) NOT NULL,
    max_power_w DECIMAL(12,3) NOT NULL,
    energy_kwh DECIMAL(16,6) NOT NULL,
    anomaly_count INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (room_id, period_start),
    CONSTRAINT fk_hourly_room
        FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
    INDEX idx_hourly_period (period_start)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS room_statistics_daily (
    room_id INT UNSIGNED NOT NULL,
    usage_date DATE NOT NULL,
    sample_count INT UNSIGNED NOT NULL,
    avg_voltage_v DECIMAL(8,3) NULL,
    avg_current_a DECIMAL(10,4) NULL,
    avg_power_w DECIMAL(12,3) NOT NULL,
    min_power_w DECIMAL(12,3) NOT NULL,
    max_power_w DECIMAL(12,3) NOT NULL,
    energy_kwh DECIMAL(16,6) NOT NULL,
    anomaly_count INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (room_id, usage_date),
    CONSTRAINT fk_daily_room
        FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
    INDEX idx_daily_date (usage_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS room_statistics_monthly (
    room_id INT UNSIGNED NOT NULL,
    month_start DATE NOT NULL,
    sample_count INT UNSIGNED NOT NULL,
    avg_voltage_v DECIMAL(8,3) NULL,
    avg_current_a DECIMAL(10,4) NULL,
    avg_power_w DECIMAL(12,3) NOT NULL,
    min_power_w DECIMAL(12,3) NOT NULL,
    max_power_w DECIMAL(12,3) NOT NULL,
    energy_kwh DECIMAL(16,6) NOT NULL,
    anomaly_count INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (room_id, month_start),
    CONSTRAINT fk_monthly_room
        FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
    INDEX idx_monthly_start (month_start)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(50) NOT NULL UNIQUE,
    setting_value VARCHAR(100) NOT NULL,
    description VARCHAR(255) NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'operator', 'viewer') NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO buildings (building_code, building_name, address)
VALUES
    ('A', 'Khối giảng đường A', 'Khuôn viên chính'),
    ('B', 'Khối phòng máy B', 'Khuôn viên chính'),
    ('KT-A', 'Ký túc xá A', 'Khu ký túc xá'),
    ('KT-B', 'Ký túc xá B', 'Khu ký túc xá')
ON DUPLICATE KEY UPDATE building_name = VALUES(building_name);

INSERT INTO floors (building_id, floor_number, floor_name)
SELECT id, 1, 'Tầng 1' FROM buildings WHERE building_code IN ('A', 'KT-A')
ON DUPLICATE KEY UPDATE floor_name = VALUES(floor_name);

INSERT INTO floors (building_id, floor_number, floor_name)
SELECT id, 2, 'Tầng 2' FROM buildings WHERE building_code IN ('A', 'B', 'KT-B')
ON DUPLICATE KEY UPDATE floor_name = VALUES(floor_name);

-- Migrate the previous simulator demo room name when upgrading an existing database.
UPDATE rooms AS previous_room
LEFT JOIN rooms AS current_room ON current_room.room_code = 'KTX-B203'
SET previous_room.room_code = 'KTX-B203',
    previous_room.room_name = 'Ký túc xá B203'
WHERE previous_room.room_code = 'KT-B205'
  AND current_room.id IS NULL;

UPDATE devices AS previous_device
JOIN rooms AS migrated_room ON migrated_room.id = previous_device.room_id
SET previous_device.device_name = REPLACE(previous_device.device_name, 'KT-B205', 'KTX-B203'),
    previous_device.mqtt_topic = REPLACE(previous_device.mqtt_topic, 'KT-B205', 'KTX-B203')
WHERE migrated_room.room_code = 'KTX-B203'
  AND previous_device.mqtt_topic LIKE '%KT-B205%';

INSERT INTO rooms (
    floor_id,
    room_code,
    room_name,
    building,
    room_type,
    baseline_power,
    max_power,
    capacity,
    sort_order
)
VALUES
    ((SELECT f.id FROM floors f JOIN buildings b ON b.id = f.building_id WHERE b.building_code = 'A' AND f.floor_number = 1), 'P101', 'Phòng học 101', 'A', 'phong_hoc', 3300, 5000, 60, 1),
    ((SELECT f.id FROM floors f JOIN buildings b ON b.id = f.building_id WHERE b.building_code = 'A' AND f.floor_number = 1), 'P102', 'Phòng học 102', 'A', 'phong_hoc', 3600, 5600, 50, 2),
    ((SELECT f.id FROM floors f JOIN buildings b ON b.id = f.building_id WHERE b.building_code = 'B' AND f.floor_number = 2), 'P201', 'Phòng máy 201', 'B', 'phong_may', 3400, 5200, 45, 3),
    ((SELECT f.id FROM floors f JOIN buildings b ON b.id = f.building_id WHERE b.building_code = 'KT-A' AND f.floor_number = 1), 'KT-A101', 'Ký túc xá A101', 'KT-A', 'ky_tuc_xa', 3200, 4800, 8, 4),
    ((SELECT f.id FROM floors f JOIN buildings b ON b.id = f.building_id WHERE b.building_code = 'KT-A' AND f.floor_number = 1), 'KT-A102', 'Ký túc xá A102', 'KT-A', 'ky_tuc_xa', 3800, 5800, 8, 5),
    ((SELECT f.id FROM floors f JOIN buildings b ON b.id = f.building_id WHERE b.building_code = 'KT-B' AND f.floor_number = 2), 'KTX-B203', 'Ký túc xá B203', 'KT-B', 'ky_tuc_xa', 3800, 5800, 8, 6)
ON DUPLICATE KEY UPDATE
    floor_id = VALUES(floor_id),
    room_name = VALUES(room_name),
    baseline_power = VALUES(baseline_power),
    max_power = VALUES(max_power);

INSERT INTO devices (
    room_id,
    device_uid,
    device_name,
    mqtt_topic,
    api_token_hash,
    firmware_version,
    status,
    installed_at
)
SELECT
    r.id,
    CONCAT('ESP32-', r.room_code),
    CONCAT('Công tơ ', r.room_code),
    CONCAT('campus/', r.building, '/', r.room_code, '/telemetry'),
    SHA2(CONCAT('demo-', r.room_code, '-token'), 256),
    '1.0.0',
    'offline',
    CURRENT_DATE
FROM rooms r
WHERE 1 = 1
ON DUPLICATE KEY UPDATE
    room_id = VALUES(room_id),
    mqtt_topic = VALUES(mqtt_topic);

INSERT INTO settings (setting_key, setting_value, description)
VALUES
    ('zscore_threshold', '3.0', 'Ngưỡng Z-score để cảnh báo'),
    ('moving_avg_window', '12', 'Số điểm trong cửa sổ trung bình trượt'),
    ('spike_percent', '50', 'Phần trăm tăng đột ngột so với mẫu trước'),
    ('night_start', '22:00', 'Giờ bắt đầu ban đêm theo Asia/Bangkok'),
    ('night_end', '06:00', 'Giờ kết thúc ban đêm theo Asia/Bangkok'),
    ('night_max_power', '300', 'Công suất tối đa cho phép ban đêm (W)'),
    ('telemetry_interval_seconds', '10', 'Chu kỳ gửi dữ liệu kỳ vọng từ ESP32')
ON DUPLICATE KEY UPDATE
    setting_value = VALUES(setting_value),
    description = VALUES(description);
