<div class="page-heading mb-4">
    <span class="eyebrow">Tài sản IoT</span>
    <h1 class="h3 mb-1">Phòng và thiết bị đo</h1>
    <p class="text-secondary mb-0">Thông tin ESP32, chỉ số mới nhất và mức tải so với ngưỡng thiết kế.</p>
</div>

<div class="row g-4">
<?php foreach ($rooms as $room): ?>
    <?php
    [$deviceStatus, $statusClass] = statusLabel($room['last_seen_at']);
    $power = (float) ($room['power_w'] ?? 0);
    $loadPercent = (float) $room['max_power'] > 0 ? min(($power / (float) $room['max_power']) * 100, 100) : 0;
    $loadClass = $loadPercent >= 90 ? 'danger' : ($loadPercent >= 70 ? 'warning' : 'success');
    ?>
    <div class="col-md-6 col-xxl-4">
        <article class="room-card h-100">
            <header>
                <div>
                    <span class="room-code"><?= e($room['room_code']) ?></span>
                    <h2 class="h5 mb-1"><?= e($room['room_name']) ?></h2>
                    <small><?= e($room['building_name'] ?? $room['building']) ?> · Tầng <?= e($room['floor_number'] ?? '—') ?></small>
                </div>
                <span class="badge text-bg-<?= e($statusClass) ?>"><?= e($deviceStatus) ?></span>
            </header>
            <div class="room-power">
                <strong><?= $room['power_w'] !== null ? number_format($power, 0) : '—' ?></strong>
                <span>W</span>
                <small>/ <?= number_format((float) $room['max_power'], 0) ?> W tối đa</small>
            </div>
            <div class="progress app-progress" role="progressbar">
                <div class="progress-bar bg-<?= e($loadClass) ?>" style="width: <?= number_format($loadPercent, 1, '.', '') ?>%"></div>
            </div>
            <div class="room-metrics">
                <div><span>Điện áp</span><strong><?= $room['voltage_v'] !== null ? number_format((float) $room['voltage_v'], 1) . ' V' : '—' ?></strong></div>
                <div><span>Dòng điện</span><strong><?= $room['current_a'] !== null ? number_format((float) $room['current_a'], 2) . ' A' : '—' ?></strong></div>
                <div><span>Hệ số công suất</span><strong><?= $room['power_factor'] !== null ? number_format((float) $room['power_factor'], 2) : '—' ?></strong></div>
                <div class="room-energy"><span>Hôm nay</span><strong><?= number_format((float) $room['today_energy'], 2) ?> kWh</strong></div>
            </div>
            <footer>
                <span><i class="bi bi-cpu me-1"></i><?= e($room['device_uid'] ?? 'Chưa gán thiết bị') ?></span>
                <span><?= e($typeLabels[$room['room_type']] ?? $room['room_type']) ?></span>
            </footer>
        </article>
    </div>
<?php endforeach; ?>
</div>
