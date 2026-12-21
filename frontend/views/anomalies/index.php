<div class="page-heading d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div>
        <span class="eyebrow">Hybrid detection v1</span>
        <h1 class="h3 mb-1">Cảnh báo bất thường</h1>
        <p class="text-secondary mb-0">Kết hợp ngưỡng tải, tải ban đêm, bước nhảy và rolling Z-score.</p>
    </div>
    <div class="severity-summary">
        <span class="severity-pill critical">Nghiêm trọng <?= (int) ($openBySeverity['critical'] ?? 0) ?></span>
        <span class="severity-pill high">Cao <?= (int) ($openBySeverity['high'] ?? 0) ?></span>
        <span class="severity-pill medium">Vừa <?= (int) ($openBySeverity['medium'] ?? 0) ?></span>
    </div>
</div>

<section class="panel">
    <div class="panel-header d-flex flex-wrap justify-content-between align-items-end gap-3">
        <form class="row g-2 align-items-end" method="get">
            <input type="hidden" name="page" value="anomalies">
            <div class="col-auto">
                <label class="form-label">Trạng thái</label>
                <select class="form-select form-select-sm" name="status">
                    <option value="open" <?= $status === 'open' ? 'selected' : '' ?>>Đang mở</option>
                    <option value="resolved" <?= $status === 'resolved' ? 'selected' : '' ?>>Đã xử lý</option>
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Tất cả</option>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label">Mức độ</label>
                <select class="form-select form-select-sm" name="severity">
                    <option value="">Tất cả</option>
                    <?php foreach ($allowedSeverities as $item): ?>
                        <option value="<?= e($item) ?>" <?= $severity === $item ? 'selected' : '' ?>><?= e(ucfirst($item)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label">Phòng</label>
                <select class="form-select form-select-sm" name="room_id">
                    <option value="">Tất cả phòng</option>
                    <?php foreach ($rooms as $room): ?>
                        <option value="<?= (int) $room['id'] ?>" <?= $roomId === (int) $room['id'] ? 'selected' : '' ?>>
                            <?= e($room['room_code'] . ' — ' . $room['room_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label">Loại bất thường</label>
                <select class="form-select form-select-sm" name="anomaly_type">
                    <option value="">Tất cả loại</option>
                    <?php foreach ($allowedTypes as $typeKey => $typeLabel): ?>
                        <option value="<?= e($typeKey) ?>" <?= $anomalyType === $typeKey ? 'selected' : '' ?>><?= e($typeLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label" for="anomalyStartDate">Từ ngày</label>
                <input class="form-control form-control-sm" type="date" id="anomalyStartDate" name="start_date" value="<?= e($startDate) ?>">
            </div>
            <div class="col-auto">
                <label class="form-label" for="anomalyEndDate">Đến ngày</label>
                <input class="form-control form-control-sm" type="date" id="anomalyEndDate" name="end_date" value="<?= e($endDate) ?>">
            </div>
            <div class="col-auto"><button class="btn btn-sm btn-info">Lọc dữ liệu</button></div>
            <?php if ($startDate !== '' || $endDate !== ''): ?>
                <div class="col-auto"><a class="btn btn-sm btn-outline-secondary" href="index.php?page=anomalies">Xóa lọc ngày</a></div>
            <?php endif; ?>
        </form>
        <?php if ($canResolve): ?>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-sm btn-outline-success d-none" id="resolveBulkBtn">
                    <i class="bi bi-check2-all me-1"></i>Xác nhận đã chọn (<span id="selectedCount">0</span>)
                </button>
                <?php if ($status !== 'resolved' && $totalAnomalies > 0): ?>
                    <button type="button" class="btn btn-sm btn-success" id="resolveFilteredBtn" data-total="<?= (int) $totalAnomalies ?>">
                        <i class="bi bi-check-all me-1"></i>Xác nhận tất cả đang lọc (<?= (int) $totalAnomalies ?>)
                    </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($dateFilterError !== null): ?>
        <div class="alert alert-warning mx-3 mt-3 mb-0" role="alert"><?= e($dateFilterError) ?></div>
    <?php endif; ?>
    <div class="table-responsive">
        <table class="table app-table align-middle mb-0">
            <thead>
                <tr>
                    <th style="width: 36px;"><?php if ($canResolve): ?><input type="checkbox" class="form-check-input" id="selectAllAnomalies" title="Chọn tất cả"><?php endif; ?></th>
                    <th>Thời gian</th>
                    <th>Phòng</th>
                    <th>Loại</th>
                    <th>Chi tiết</th>
                    <th>Mức độ</th>
                    <th>Trạng thái</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$anomalies): ?>
                <tr><td colspan="8"><div class="empty-state py-5"><i class="bi bi-shield-check"></i><span>Không có cảnh báo phù hợp bộ lọc.</span></div></td></tr>
            <?php endif; ?>
            <?php foreach ($anomalies as $anomaly): ?>
                <tr id="anomaly-<?= (int) $anomaly['id'] ?>">
                    <td>
                        <?php if ($canResolve && !$anomaly['is_resolved']): ?>
                            <input type="checkbox" class="form-check-input anomaly-checkbox" value="<?= (int) $anomaly['id'] ?>">
                        <?php endif; ?>
                    </td>
                    <td><?= e(utcDate($anomaly['detected_at'])) ?></td>
                    <td><strong><?= e($anomaly['room_code']) ?></strong><small><?= e($anomaly['room_name']) ?></small></td>
                    <td><code><?= e($anomaly['anomaly_type'] === 'power_outage' ? 'Mất điện' : $anomaly['anomaly_type']) ?></code></td>
                    <td class="description-cell"><?= e($anomaly['description']) ?></td>
                    <td><span class="severity-pill <?= e($anomaly['severity']) ?>"><?= e($anomaly['severity']) ?></span></td>
                    <td><?= $anomaly['is_resolved'] ? '<span class="text-success">Đã xử lý</span>' : '<span class="text-warning">Đang mở</span>' ?></td>
                    <td>
                        <?php if ($canResolve && !$anomaly['is_resolved']): ?>
                            <button class="btn btn-sm btn-outline-success resolve-anomaly" data-id="<?= (int) $anomaly['id'] ?>">Xác nhận</button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalAnomalies > 0): ?>
        <?php
        $firstAnomaly = ($page - 1) * $pageSize + 1;
        $lastAnomaly = min($page * $pageSize, $totalAnomalies);
        $paginationPages = range(max(1, $page - 2), min($totalPages, $page + 2));
        $paginationParams = [
            'page' => 'anomalies',
            'status' => $status,
            'severity' => $severity,
            'room_id' => $roomId,
            'anomaly_type' => $anomalyType,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];
        $paginationUrl = static function (int $targetPage) use ($paginationParams): string {
            return 'index.php?' . http_build_query($paginationParams + ['page_number' => $targetPage]);
        };
        ?>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 p-3">
            <small class="text-secondary">
                Hiển thị <?= $firstAnomaly ?>–<?= $lastAnomaly ?> trên <?= $totalAnomalies ?> cảnh báo
            </small>
            <?php if ($totalPages > 1): ?>
                <nav aria-label="Phân trang cảnh báo">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e($paginationUrl(max(1, $page - 1))) ?>" aria-label="Trang trước">Trước</a>
                        </li>
                        <?php foreach ($paginationPages as $pageNumber): ?>
                            <li class="page-item <?= $pageNumber === $page ? 'active' : '' ?>">
                                <a class="page-link" href="<?= e($paginationUrl($pageNumber)) ?>" <?= $pageNumber === $page ? 'aria-current="page"' : '' ?>>
                                    <?= $pageNumber ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e($paginationUrl(min($totalPages, $page + 1))) ?>" aria-label="Trang sau">Sau</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

<script>
const csrfToken = <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
const selectAllEl = document.getElementById('selectAllAnomalies');
const bulkBtn = document.getElementById('resolveBulkBtn');
const selectedCountEl = document.getElementById('selectedCount');

function updateBulkButton() {
    const checked = document.querySelectorAll('.anomaly-checkbox:checked');
    selectedCountEl.textContent = String(checked.length);
    bulkBtn.classList.toggle('d-none', checked.length === 0);
}

selectAllEl?.addEventListener('change', () => {
    document.querySelectorAll('.anomaly-checkbox').forEach((cb) => {
        cb.checked = selectAllEl.checked;
    });
    updateBulkButton();
});

document.querySelectorAll('.anomaly-checkbox').forEach((cb) => {
    cb.addEventListener('change', updateBulkButton);
});

bulkBtn?.addEventListener('click', async () => {
    const ids = Array.from(document.querySelectorAll('.anomaly-checkbox:checked')).map((cb) => Number(cb.value));
    if (!ids.length) return;
    bulkBtn.disabled = true;
    const response = await fetch('backend/api/get_anomalies.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken},
        body: JSON.stringify({action: 'resolve_bulk', ids})
    });
    if (response.ok) {
        const data = await response.json().catch(() => ({}));
        window.updateNavAlertBadge?.(data.open_anomalies);
        window.showEnergyToast?.({
            type: 'success',
            title: 'Đã xác nhận cảnh báo',
            message: `Đã xử lý ${data.updated ?? ids.length} cảnh báo đã chọn.`
        });
        window.setTimeout(() => window.location.reload(), 900);
    } else {
        bulkBtn.disabled = false;
    }
});

const resolveFilteredBtn = document.getElementById('resolveFilteredBtn');
resolveFilteredBtn?.addEventListener('click', async () => {
    const total = Number(resolveFilteredBtn.dataset.total || 0);
    if (!total) return;
    if (!window.confirm(`Xác nhận đã xử lý toàn bộ ${total} cảnh báo đang mở theo bộ lọc hiện tại?`)) return;
    resolveFilteredBtn.disabled = true;
    const payload = {
        action: 'resolve_filtered',
        severity: <?= json_encode($severity) ?>,
        room_id: <?= json_encode($roomId) ?>,
        anomaly_type: <?= json_encode($anomalyType) ?>,
        start_date: <?= json_encode($startDate) ?>,
        end_date: <?= json_encode($endDate) ?>
    };
    const response = await fetch('backend/api/get_anomalies.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken},
        body: JSON.stringify(payload)
    });
    if (response.ok) {
        const data = await response.json().catch(() => ({}));
        window.updateNavAlertBadge?.(data.open_anomalies);
        window.showEnergyToast?.({
            type: 'success',
            title: 'Đã xử lý hàng loạt',
            message: `Đã xác nhận ${data.updated ?? total} cảnh báo theo bộ lọc.`
        });
        window.setTimeout(() => window.location.reload(), 1000);
    } else {
        resolveFilteredBtn.disabled = false;
        window.showEnergyToast?.({
            type: 'danger',
            title: 'Không thể xác nhận hàng loạt',
            message: 'Vui lòng thử lại hoặc kiểm tra quyền tài khoản.'
        });
    }
});

document.querySelectorAll('.resolve-anomaly').forEach((button) => {
    button.addEventListener('click', async () => {
        button.disabled = true;
        const response = await fetch('backend/api/get_anomalies.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken},
            body: JSON.stringify({action: 'resolve', id: Number(button.dataset.id)})
        });
        if (response.ok) {
            const data = await response.json().catch(() => ({}));
            window.updateNavAlertBadge?.(data.open_anomalies);
            window.showEnergyToast?.({
                type: 'success',
                title: 'Đã xác nhận',
                message: 'Cảnh báo đã được đánh dấu đã xử lý.'
            });
            document.getElementById('anomaly-' + button.dataset.id)?.classList.add('resolved-row');
            button.replaceWith('Đã xác nhận');
        } else {
            button.disabled = false;
        }
    });
});
</script>
