<div class="page-heading d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
    <div>
        <span class="eyebrow">Digital twin vận hành</span>
        <h1 class="h3 mb-1">Tổng quan năng lượng khuôn viên</h1>
        <p class="text-secondary mb-0">Theo dõi tải điện, chất lượng dữ liệu và bất thường theo từng phòng.</p>
    </div>
    <div class="live-indicator">
        <span class="live-dot"></span>
        Làm mới mỗi 10 giây
    </div>
</div>

<?php if ($canOperate): ?>
<section class="panel mb-4 p-3 p-lg-4" aria-labelledby="simulatorScenarioHeading">
    <div class="d-flex flex-column flex-lg-row align-items-lg-end justify-content-between gap-3">
        <div class="scenario-copy">
            <span class="eyebrow">Dữ liệu giả lập</span>
            <h2 class="h5 mb-0" id="simulatorScenarioHeading">Scenario đồng hồ điện</h2>
            <p class="text-secondary mb-0">Chọn tình huống và đồng bộ ngay cho các phòng có thiết bị.</p>
        </div>
        <div class="d-flex flex-column flex-sm-row align-items-sm-end gap-2">
            <div>
                <label class="form-label mb-1" for="simulatorScenario">Tình huống</label>
                <select class="form-select" id="simulatorScenario">
                    <option value="normal">Bình thường</option>
                    <option value="peak">Giờ cao điểm</option>
                    <option value="outage">Mất điện</option>
                </select>
            </div>
            <button type="button" class="btn btn-info" id="applySimulatorScenarioBtn">
                <i class="bi bi-arrow-repeat me-1"></i>Áp dụng &amp; đồng bộ ngay
            </button>
        </div>
    </div>
    <p class="small mt-2 mb-0" id="simulatorScenarioStatus" role="status" aria-live="polite"></p>
</section>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <section class="metric-card">
            <div class="metric-icon text-success"><i class="bi bi-lightning-charge"></i></div>
            <div>
                <span>Tải hiện tại</span>
                <strong id="metricCurrentLoad"><?= number_format($currentLoad / 1000, 2) ?> kW</strong>
                <small>Tổng công suất tức thời</small>
            </div>
        </section>
    </div>
    <div class="col-sm-6 col-xl-3">
        <section class="metric-card">
            <div class="metric-icon text-success"><i class="bi bi-cpu"></i></div>
            <div>
                <span>Thiết bị trực tuyến</span>
                <strong id="metricOnlineDevices"><?= $onlineDevices ?>/<?= count($roomRows) ?></strong>
                <small>Nhận dữ liệu trong 15 phút</small>
            </div>
        </section>
    </div>
    <div class="col-sm-6 col-xl-3">
        <section class="metric-card">
            <div class="metric-icon text-success"><i class="bi bi-battery-charging"></i></div>
            <div>
                <span>Điện năng hôm nay</span>
                <strong id="metricTodayEnergy"><?= number_format($todayEnergy, 2) ?> kWh</strong>
                <small>Tổng hợp theo giờ</small>
            </div>
        </section>
    </div>
    <div class="col-sm-6 col-xl-3">
        <section class="metric-card">
            <div class="metric-icon text-warning"><i class="bi bi-exclamation-octagon"></i></div>
            <div>
                <span>Cảnh báo đang mở</span>
                <strong id="metricOpenAnomalies"><?= $openAnomalies ?></strong>
                <small>Cần kiểm tra hoặc xác nhận</small>
            </div>
        </section>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-xl-8">
        <section class="panel h-100 overflow-hidden">
            <div class="panel-header">
                <div>
                    <span class="eyebrow">Three.js</span>
                    <h2 class="h5 mb-0">Mô hình phòng 3D trực tiếp</h2>
                </div>
                <div class="twin-legend">
                    <span><i class="legend-dot normal"></i>Bình thường</span>
                    <span><i class="legend-dot warning"></i>Cao</span>
                    <span><i class="legend-dot danger"></i>Quá tải</span>
                    <span><i class="legend-dot offline"></i>Mất kết nối</span>
                </div>
            </div>
            <div id="digitalTwin" class="digital-twin" aria-label="Mô hình số 3D các phòng">
                <div class="twin-loading"><span class="spinner-border spinner-border-sm"></span> Đang dựng mô hình...</div>
            </div>
            <div id="roomInspector" class="room-inspector">
                <span>Nhấp vào một phòng để xem chi tiết cảm biến.</span>
            </div>
        </section>
    </div>
    <div class="col-xl-4">
        <section class="panel h-100">
            <div class="panel-header">
                <div>
                    <span class="eyebrow">24 giờ gần nhất</span>
                    <h2 class="h5 mb-0">Biểu đồ tổng tải</h2>
                </div>
            </div>
            <div class="chart-wrap"><canvas id="powerHistoryChart"></canvas></div>
        </section>
    </div>
</div>

<div class="row g-4 dashboard-activity-row">
    <div class="col-lg-7 dashboard-activity-column">
        <section class="panel dashboard-activity-panel">
            <div class="panel-header">
                <div>
                    <span class="eyebrow">Telemetry mới nhất</span>
                    <h2 class="h5 mb-0">Trạng thái theo phòng</h2>
                </div>
                <a href="index.php?page=rooms" class="btn btn-sm btn-outline-info">Xem tất cả</a>
            </div>
            <div class="table-responsive dashboard-activity-body dashboard-telemetry-body">
                <table class="table app-table align-middle mb-0">
                    <thead><tr><th>Phòng</th><th>Công suất</th><th>Điện áp</th><th>Trạng thái</th></tr></thead>
                    <tbody id="liveRoomTable">
                    <?php foreach ($roomRows as $room): ?>
                        <?php
                        [$deviceStatus, $statusClass] = statusLabel($room['last_seen_at']);
                        if (!empty($room['is_outage'])) {
                            $deviceStatus = 'Mất điện';
                            $statusClass = 'danger';
                        }
                        ?>
                        <tr>
                            <td><strong><?= e($room['room_code']) ?></strong><small><?= e($room['room_name']) ?></small></td>
                            <td><?= $room['power_w'] !== null ? number_format((float) $room['power_w'], 0) . ' W' : '—' ?></td>
                            <td><?= $room['voltage_v'] !== null ? number_format((float) $room['voltage_v'], 1) . ' V' : '—' ?></td>
                            <td><span class="badge text-bg-<?= e($statusClass) ?>"><?= e($deviceStatus) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
    <div class="col-lg-5 dashboard-activity-column">
        <section class="panel dashboard-activity-panel">
            <div class="panel-header">
                <div>
                    <span class="eyebrow">Ưu tiên xử lý</span>
                    <h2 class="h5 mb-0">Cảnh báo gần đây</h2>
                </div>
                <?php if ($canOperate): ?>
                    <a href="index.php?page=anomalies" class="btn btn-sm btn-outline-warning">Quản lý</a>
                <?php endif; ?>
            </div>
            <div class="alert-list dashboard-activity-body dashboard-alert-list">
                <?php if (!$recentAnomalies): ?>
                    <div class="empty-state"><i class="bi bi-shield-check"></i><span>Không có cảnh báo đang mở.</span></div>
                <?php endif; ?>
                <?php foreach ($recentAnomalies as $anomaly): ?>
                    <article class="alert-item severity-<?= e($anomaly['severity']) ?>">
                        <div><strong><?= e($anomaly['room_code']) ?> · <?= e($anomaly['anomaly_type'] === 'power_outage' ? 'Mất điện' : $anomaly['anomaly_type']) ?></strong><p><?= e($anomaly['description']) ?></p></div>
                        <time><?= e(utcDate($anomaly['detected_at'], 'H:i d/m')) ?></time>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
</div>

<script type="importmap">
{"imports":{"three":"https://cdn.jsdelivr.net/npm/three@0.169.0/build/three.module.js","three/addons/":"https://cdn.jsdelivr.net/npm/three@0.169.0/examples/jsm/"}}
</script>
<script>
window.energyDashboard = {
    liveEndpoint: 'backend/api/live_metrics.php',
    historyEndpoint: 'backend/api/get_power_data.php?interval=5m&hours=24',
    simulatorSyncEndpoint: 'backend/api/sync_simulator.php',
    csrfToken: <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>
};
</script>
<script src="frontend/assets/js/simulator-sync.js?v=<?= (int) filemtime(__DIR__ . '/../../assets/js/simulator-sync.js') ?>"></script>
<script type="module" src="frontend/assets/js/dashboard.js?v=<?= (int) filemtime(__DIR__ . '/../../assets/js/dashboard.js') ?>"></script>
