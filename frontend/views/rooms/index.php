<div class="page-heading d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div>
        <span class="eyebrow">Tài sản IoT</span>
        <h1 class="h3 mb-1">Phòng và thiết bị đo</h1>
        <p class="text-secondary mb-0">Thông tin ESP32, chỉ số mới nhất và mức tải so với ngưỡng thiết kế.</p>
    </div>
    <?php if ($canManageRooms): ?>
        <button type="button" class="btn btn-info" id="openCreateRoomBtn">
            <i class="bi bi-plus-lg me-1"></i>Thêm phòng
        </button>
    <?php endif; ?>
</div>

<?php if (!empty($flashSuccess)): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle me-2"></i><?= e($flashSuccess) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<?php if (!empty($flashError)): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle me-2"></i><?= e($flashError) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<?php if (!empty($generatedToken)): ?>
    <div class="alert alert-warning" role="alert">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <strong><i class="bi bi-key me-1"></i>Token mới cho thiết bị <?= e($generatedToken['device_uid']) ?>:</strong>
                <code class="ms-2 user-select-all" id="generatedTokenValue"><?= e($generatedToken['token']) ?></code>
                <div class="small mt-1">Hãy sao chép token này ngay — hệ thống chỉ lưu mã băm SHA-256 và không hiển thị lại.</div>
            </div>
            <button type="button" class="btn btn-sm btn-outline-dark" id="copyTokenBtn">
                <i class="bi bi-clipboard me-1"></i>Sao chép
            </button>
        </div>
    </div>
<?php endif; ?>

<section class="panel mb-4">
    <div class="panel-header">
        <div class="row g-2 align-items-center w-100">
            <div class="col-md-4">
                <input type="search" class="form-control form-control-sm" id="roomSearchInput" placeholder="Tìm mã phòng, tên phòng, ESP32...">
            </div>
            <div class="col-sm-4 col-md-3">
                <select class="form-select form-select-sm" id="roomBuildingFilter">
                    <option value="">Tất cả tòa nhà</option>
                    <?php foreach ($buildings as $b): ?>
                        <option value="<?= e($b['building_code']) ?>"><?= e($b['building_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-md-3">
                <select class="form-select form-select-sm" id="roomTypeFilter">
                    <option value="">Tất cả loại phòng</option>
                    <?php foreach ($typeLabels as $typeKey => $typeLabel): ?>
                        <option value="<?= e($typeKey) ?>"><?= e($typeLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-md-2">
                <select class="form-select form-select-sm" id="roomStatusFilter">
                    <option value="">Mọi trạng thái</option>
                    <option value="online">Trực tuyến</option>
                    <option value="offline">Ngoại tuyến</option>
                    <option value="outage">Mất điện</option>
                </select>
            </div>
        </div>
    </div>
</section>

<div class="row g-4" id="roomsGrid">
<?php foreach ($rooms as $room): ?>
    <?php
    [$deviceStatus, $statusClass] = statusLabel($room['last_seen_at']);
    $isOutage = !empty($room['is_outage']);
    if ($isOutage) {
        $deviceStatus = 'Mất điện';
        $statusClass = 'danger';
    }
    $isOnline = $deviceStatus === 'Trực tuyến';
    $power = (float) ($room['power_w'] ?? 0);
    $loadPercent = (float) $room['max_power'] > 0 ? min(($power / (float) $room['max_power']) * 100, 100) : 0;
    $loadClass = $loadPercent >= 90 ? 'danger' : ($loadPercent >= 70 ? 'warning' : 'success');
    $roomJson = htmlspecialchars(json_encode([
        'id' => (int) $room['id'],
        'floor_id' => $room['floor_id'] ? (int) $room['floor_id'] : '',
        'room_code' => $room['room_code'],
        'room_name' => $room['room_name'],
        'room_type' => $room['room_type'],
        'baseline_power' => (float) $room['baseline_power'],
        'max_power' => (float) $room['max_power'],
        'capacity' => $room['capacity'] !== null ? (int) $room['capacity'] : '',
        'device_uid' => $room['device_uid'] ?? '',
    ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
    ?>
    <div
        class="col-md-6 col-xxl-4 room-card-col"
        data-search="<?= e(mb_strtolower($room['room_code'] . ' ' . $room['room_name'] . ' ' . ($room['device_uid'] ?? ''))) ?>"
        data-building="<?= e($room['building'] ?? '') ?>"
        data-type="<?= e($room['room_type']) ?>"
        data-status="<?= $isOutage ? 'outage' : ($isOnline ? 'online' : 'offline') ?>"
    >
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
            <div class="d-flex flex-wrap gap-2 mt-3 pt-2 border-top border-secondary-subtle">
                <button type="button" class="btn btn-sm btn-outline-info flex-grow-1 view-room-btn" data-id="<?= (int) $room['id'] ?>" data-title="<?= e($room['room_code'] . ' — ' . $room['room_name']) ?>">
                    <i class="bi bi-graph-up me-1"></i>Chi tiết
                </button>
                <?php if ($canManageRooms): ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary edit-room-btn" data-room="<?= $roomJson ?>" title="Sửa phòng">
                        <i class="bi bi-pencil"></i>
                    </button>
                    <?php if (!empty($room['device_uid'])): ?>
                        <form method="post" action="index.php?page=rooms" class="d-inline" onsubmit="return confirm('Cấp lại token mới cho thiết bị <?= e($room['device_uid']) ?>? Token cũ sẽ ngừng hoạt động.');">
                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="action" value="regenerate_token">
                            <input type="hidden" name="room_id" value="<?= (int) $room['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-warning" title="Cấp lại token ESP32">
                                <i class="bi bi-key"></i>
                            </button>
                        </form>
                    <?php endif; ?>
                    <form method="post" action="index.php?page=rooms" class="d-inline" onsubmit="return confirm('Xóa phòng <?= e($room['room_code']) ?> và toàn bộ dữ liệu đo liên quan?');">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="room_id" value="<?= (int) $room['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Xóa phòng">
                            <i class="bi bi-trash"></i>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </article>
    </div>
<?php endforeach; ?>
</div>

<?php if ($canManageRooms): ?>
<!-- Modal Thêm / Sửa Phòng -->
<div class="modal fade" id="roomFormModal" tabindex="-1" aria-labelledby="roomFormModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" action="index.php?page=rooms" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="roomFormModalLabel">Thêm phòng mới</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="action" id="roomFormAction" value="create">
                <input type="hidden" name="room_id" id="roomFormId" value="">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="formRoomCode">Mã phòng *</label>
                        <input type="text" class="form-control" id="formRoomCode" name="room_code" required placeholder="VD: P301">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="formRoomName">Tên phòng *</label>
                        <input type="text" class="form-control" id="formRoomName" name="room_name" required placeholder="VD: Phòng học 301">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="formFloorId">Tòa nhà &amp; Tầng</label>
                        <select class="form-select" id="formFloorId" name="floor_id">
                            <option value="">-- Chưa chọn --</option>
                            <?php foreach ($floors as $floor): ?>
                                <option value="<?= (int) $floor['id'] ?>"><?= e($floor['building_name'] . ' · ' . $floor['floor_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="formRoomType">Loại phòng</label>
                        <select class="form-select" id="formRoomType" name="room_type">
                            <?php foreach ($typeLabels as $typeKey => $typeLabel): ?>
                                <option value="<?= e($typeKey) ?>"><?= e($typeLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="formBaselinePower">Công suất nền (W)</label>
                        <input type="number" class="form-control" id="formBaselinePower" name="baseline_power" value="800" min="0" step="10" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="formMaxPower">Công suất tối đa (W)</label>
                        <input type="number" class="form-control" id="formMaxPower" name="max_power" value="3000" min="100" step="50" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="formCapacity">Sức chứa</label>
                        <input type="number" class="form-control" id="formCapacity" name="capacity" min="1" placeholder="VD: 50">
                    </div>
                    <hr class="my-2">
                    <div class="col-md-6">
                        <label class="form-label" for="formDeviceUid">Mã thiết bị ESP32</label>
                        <input type="text" class="form-control" id="formDeviceUid" name="device_uid" placeholder="VD: ESP32-P301">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="formDeviceName">Tên thiết bị</label>
                        <input type="text" class="form-control" id="formDeviceName" name="device_name" placeholder="VD: Công tơ P301">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-info"><i class="bi bi-save me-1"></i>Lưu</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Modal Chi tiết phòng (Biểu đồ 24h) -->
<div class="modal fade" id="roomDetailModal" tabindex="-1" aria-labelledby="roomDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="roomDetailModalLabel">Chi tiết tiêu thụ 24 giờ</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="chart-wrap chart-wrap-large">
                    <canvas id="roomDetailChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const copyBtn = document.getElementById('copyTokenBtn');
    if (copyBtn) {
        copyBtn.addEventListener('click', () => {
            const token = document.getElementById('generatedTokenValue')?.textContent || '';
            navigator.clipboard?.writeText(token).then(() => {
                copyBtn.innerHTML = '<i class="bi bi-check2 me-1"></i>Đã sao chép';
            });
        });
    }

    // Lọc danh sách phòng
    const searchInput = document.getElementById('roomSearchInput');
    const buildingFilter = document.getElementById('roomBuildingFilter');
    const typeFilter = document.getElementById('roomTypeFilter');
    const statusFilter = document.getElementById('roomStatusFilter');
    const cards = Array.from(document.querySelectorAll('.room-card-col'));

    function applyRoomFilters() {
        const q = (searchInput.value || '').trim().toLowerCase();
        const b = buildingFilter.value;
        const t = typeFilter.value;
        const s = statusFilter.value;

        cards.forEach((card) => {
            const matchSearch = !q || card.dataset.search.includes(q);
            const matchBuilding = !b || card.dataset.building === b;
            const matchType = !t || card.dataset.type === t;
            const matchStatus = !s || card.dataset.status === s;
            card.classList.toggle('d-none', !(matchSearch && matchBuilding && matchType && matchStatus));
        });
    }

    [searchInput, buildingFilter, typeFilter, statusFilter].forEach((el) => {
        el?.addEventListener('input', applyRoomFilters);
        el?.addEventListener('change', applyRoomFilters);
    });

    // Modal Thêm / Sửa phòng
    const formModalEl = document.getElementById('roomFormModal');
    if (formModalEl) {
        const formModal = new bootstrap.Modal(formModalEl);

        document.getElementById('openCreateRoomBtn')?.addEventListener('click', () => {
            document.getElementById('roomFormModalLabel').textContent = 'Thêm phòng mới';
            document.getElementById('roomFormAction').value = 'create';
            document.getElementById('roomFormId').value = '';
            document.getElementById('formRoomCode').value = '';
            document.getElementById('formRoomName').value = '';
            document.getElementById('formFloorId').value = '';
            document.getElementById('formRoomType').value = 'phong_hoc';
            document.getElementById('formBaselinePower').value = '800';
            document.getElementById('formMaxPower').value = '3000';
            document.getElementById('formCapacity').value = '';
            document.getElementById('formDeviceUid').value = '';
            document.getElementById('formDeviceName').value = '';
            formModal.show();
        });

        document.querySelectorAll('.edit-room-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const data = JSON.parse(btn.dataset.room);
                document.getElementById('roomFormModalLabel').textContent = 'Sửa phòng ' + data.room_code;
                document.getElementById('roomFormAction').value = 'update';
                document.getElementById('roomFormId').value = data.id;
                document.getElementById('formRoomCode').value = data.room_code;
                document.getElementById('formRoomName').value = data.room_name;
                document.getElementById('formFloorId').value = data.floor_id;
                document.getElementById('formRoomType').value = data.room_type;
                document.getElementById('formBaselinePower').value = data.baseline_power;
                document.getElementById('formMaxPower').value = data.max_power;
                document.getElementById('formCapacity').value = data.capacity;
                document.getElementById('formDeviceUid').value = data.device_uid;
                document.getElementById('formDeviceName').value = '';
                formModal.show();
            });
        });
    }

    // Modal Chi tiết phòng (Biểu đồ 24h)
    const detailModalEl = document.getElementById('roomDetailModal');
    const detailModal = new bootstrap.Modal(detailModalEl);
    let detailChart = null;

    document.querySelectorAll('.view-room-btn').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const roomId = btn.dataset.id;
            document.getElementById('roomDetailModalLabel').textContent = 'Chi tiết 24h: ' + btn.dataset.title;
            detailModal.show();

            const res = await fetch(`backend/api/get_power_data.php?room_id=${encodeURIComponent(roomId)}&interval=hourly&hours=24`, {cache: 'no-store'});
            const payload = await res.json();
            const points = payload.data || [];
            const labels = points.map((p) => {
                const d = new Date(p.period_start.replace(' ', 'T') + 'Z');
                return d.toLocaleTimeString('vi-VN', {hour: '2-digit', minute: '2-digit'});
            });

            const colors = window.energyTheme?.colors || {energy: '#22c55e', muted: '#94a3b8', border: 'rgba(148,163,184,0.16)'};
            detailChart?.destroy();
            detailChart = new Chart(document.getElementById('roomDetailChart'), {
                type: 'line',
                data: {
                    labels,
                    datasets: [{
                        label: 'Công suất TB (W)',
                        data: points.map((p) => Number(p.avg_power_w)),
                        borderColor: colors.energy,
                        tension: 0.25,
                        fill: false
                    }]
                },
                options: {
                    maintainAspectRatio: false,
                    plugins: {legend: {labels: {color: colors.muted}}},
                    scales: {
                        x: {ticks: {color: colors.muted}, grid: {color: colors.border}},
                        y: {ticks: {color: colors.muted}, grid: {color: colors.border}}
                    }
                }
            });
        });
    });
});
</script>
