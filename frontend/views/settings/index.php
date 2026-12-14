<div class="page-heading mb-4">
    <span class="eyebrow">Tham số vận hành</span>
    <h1 class="h3 mb-1">Cấu hình hệ thống</h1>
    <p class="text-secondary mb-0">Điều chỉnh ngưỡng phát hiện bất thường, chu kỳ telemetry và đơn giá điện ước tính.</p>
</div>

<?php if ($flashSuccess): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle me-2"></i><?= e($flashSuccess) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<?php if ($flashErrors): ?>
    <div class="alert alert-danger" role="alert">
        <strong class="d-block mb-1"><i class="bi bi-exclamation-triangle me-2"></i>Không thể lưu cấu hình:</strong>
        <ul class="mb-0 ps-3">
            <?php foreach ($flashErrors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<section class="panel">
    <div class="panel-header">
        <div>
            <span class="eyebrow">Bảng settings</span>
            <h2 class="h5 mb-0">Ngưỡng phân tích &amp; Đơn giá</h2>
        </div>
    </div>
    <form method="post" action="index.php?page=settings" class="p-4">
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
        <div class="row g-4">
            <?php foreach ($fields as $key => $field): ?>
                <div class="col-md-6">
                    <label class="form-label fw-semibold" for="setting-<?= e($key) ?>"><?= e($field['label']) ?></label>
                    <?php if ($field['type'] === 'time'): ?>
                        <input
                            type="time"
                            class="form-control"
                            id="setting-<?= e($key) ?>"
                            name="<?= e($key) ?>"
                            value="<?= e($field['value']) ?>"
                            required
                        >
                    <?php else: ?>
                        <input
                            type="number"
                            class="form-control"
                            id="setting-<?= e($key) ?>"
                            name="<?= e($key) ?>"
                            value="<?= e($field['value']) ?>"
                            min="<?= e((string) $field['min']) ?>"
                            max="<?= e((string) $field['max']) ?>"
                            step="<?= e((string) $field['step']) ?>"
                            required
                        >
                    <?php endif; ?>
                    <div class="form-text text-secondary">
                        <?= e($field['description']) ?>
                        <?php if (!empty($field['updated_at'])): ?>
                            <span class="ms-2">· Cập nhật: <?= e(utcDate($field['updated_at'])) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="mt-4 d-flex justify-content-end gap-2">
            <a href="index.php?page=settings" class="btn btn-outline-secondary">Khôi phục giá trị đã lưu</a>
            <button type="submit" class="btn btn-info"><i class="bi bi-save me-1"></i>Lưu cấu hình</button>
        </div>
    </form>
</section>
