<div class="compact-page">
    <div class="page-heading d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
        <div>
            <span class="eyebrow">Tham số vận hành</span>
            <h1 class="h4 mb-0">Cấu hình hệ thống</h1>
            <p class="text-secondary small mb-0">Điều chỉnh ngưỡng phát hiện bất thường, chu kỳ telemetry và đơn giá điện ước tính.</p>
        </div>
    </div>

    <?php if ($flashSuccess): ?>
        <div class="alert alert-success alert-dismissible fade show py-2 mb-3" role="alert">
            <i class="bi bi-check-circle me-2"></i><?= e($flashSuccess) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    <?php endif; ?>

    <?php if ($flashErrors): ?>
        <div class="alert alert-danger py-2 mb-3" role="alert">
            <strong class="d-block mb-1"><i class="bi bi-exclamation-triangle me-2"></i>Không thể lưu cấu hình:</strong>
            <ul class="mb-0 ps-3 small">
                <?php foreach ($flashErrors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <section class="panel">
        <div class="panel-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <span class="eyebrow">Bảng settings</span>
                <h2 class="h6 mb-0">Ngưỡng phân tích &amp; Đơn giá</h2>
            </div>
            <div class="d-flex gap-2">
                <a href="index.php?page=settings" class="btn btn-sm btn-outline-secondary">Khôi phục giá trị đã lưu</a>
                <button type="submit" form="settingsForm" class="btn btn-sm btn-info">
                    <i class="bi bi-save me-1"></i>Lưu cấu hình
                </button>
            </div>
        </div>
        <form id="settingsForm" method="post" action="index.php?page=settings" class="p-3">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <div class="row g-3">
                <?php foreach ($fields as $key => $field): ?>
                    <div class="col-md-6 col-lg-3">
                        <label class="form-label fw-semibold small mb-1" for="setting-<?= e($key) ?>"><?= e($field['label']) ?></label>
                        <?php if ($field['type'] === 'time'): ?>
                            <input
                                type="time"
                                class="form-control form-control-sm"
                                id="setting-<?= e($key) ?>"
                                name="<?= e($key) ?>"
                                value="<?= e($field['value']) ?>"
                                required
                            >
                        <?php else: ?>
                            <input
                                type="number"
                                class="form-control form-control-sm"
                                id="setting-<?= e($key) ?>"
                                name="<?= e($key) ?>"
                                value="<?= e($field['value']) ?>"
                                min="<?= e((string) $field['min']) ?>"
                                max="<?= e((string) $field['max']) ?>"
                                step="<?= e((string) $field['step']) ?>"
                                required
                            >
                        <?php endif; ?>
                        <div class="form-text text-secondary settings-field-desc mt-1">
                            <?= e($field['description']) ?>
                            <?php if (!empty($field['updated_at'])): ?>
                                <span class="d-block opacity-75">Cập nhật: <?= e(utcDate($field['updated_at'])) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </form>
    </section>
</div>
