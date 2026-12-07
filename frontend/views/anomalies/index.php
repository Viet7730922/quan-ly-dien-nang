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
    <div class="panel-header">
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
            <div class="col-auto"><button class="btn btn-sm btn-info">Lọc dữ liệu</button></div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table app-table align-middle mb-0">
            <thead><tr><th>Thời gian</th><th>Phòng</th><th>Loại</th><th>Chi tiết</th><th>Mức độ</th><th>Trạng thái</th><th></th></tr></thead>
            <tbody>
            <?php if (!$anomalies): ?>
                <tr><td colspan="7"><div class="empty-state py-5"><i class="bi bi-shield-check"></i><span>Không có cảnh báo phù hợp bộ lọc.</span></div></td></tr>
            <?php endif; ?>
            <?php foreach ($anomalies as $anomaly): ?>
                <tr id="anomaly-<?= (int) $anomaly['id'] ?>">
                    <td><?= e(utcDate($anomaly['detected_at'])) ?></td>
                    <td><strong><?= e($anomaly['room_code']) ?></strong><small><?= e($anomaly['room_name']) ?></small></td>
                    <td><code><?= e($anomaly['anomaly_type']) ?></code></td>
                    <td class="description-cell"><?= e($anomaly['description']) ?></td>
                    <td><span class="severity-pill <?= e($anomaly['severity']) ?>"><?= e($anomaly['severity']) ?></span></td>
                    <td><?= $anomaly['is_resolved'] ? '<span class="text-success">Đã xử lý</span>' : '<span class="text-warning">Đang mở</span>' ?></td>
                    <td>
                        <?php if (!$anomaly['is_resolved']): ?>
                            <button class="btn btn-sm btn-outline-success resolve-anomaly" data-id="<?= (int) $anomaly['id'] ?>">Xác nhận</button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<script>
document.querySelectorAll('.resolve-anomaly').forEach((button) => {
    button.addEventListener('click', async () => {
        button.disabled = true;
        const response = await fetch('backend/api/get_anomalies.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({action: 'resolve', id: Number(button.dataset.id)})
        });
        if (response.ok) {
            document.getElementById('anomaly-' + button.dataset.id)?.classList.add('resolved-row');
            button.replaceWith('Đã xác nhận');
        } else {
            button.disabled = false;
        }
    });
});
</script>
