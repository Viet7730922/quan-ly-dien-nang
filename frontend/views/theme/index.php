<div class="page-heading d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
    <div>
        <span class="eyebrow">Cá nhân hóa</span>
        <h1 class="h3 mb-1">Tùy chỉnh giao diện</h1>
        <p class="text-secondary mb-0">Áp dụng ngay trên mọi trang. Lựa chọn được lưu riêng trong trình duyệt này.</p>
    </div>
    <a class="btn btn-sm btn-outline-info" href="index.php"><i class="bi bi-grid-1x2 me-1"></i>Về tổng quan</a>
</div>

<noscript><p class="text-warning">Vui lòng bật JavaScript để tùy chỉnh và lưu giao diện.</p></noscript>

<section class="panel mb-4">
    <div class="panel-header">
        <h2 class="h5 mb-0">Bộ màu mẫu</h2>
        <span id="themeCurrentPreset" class="severity-pill">Slate &amp; Emerald</span>
    </div>
    <div class="theme-presets" id="themePresets" aria-label="Chọn bộ màu mẫu"></div>
</section>

<div class="row g-4">
    <div class="col-xl-7">
        <section class="panel">
            <div class="panel-header">
                <h2 class="h5 mb-0">Màu tùy chỉnh</h2>
                <button id="themeReset" type="button" class="btn btn-sm btn-outline-warning"><i class="bi bi-arrow-counterclockwise me-1"></i>Khôi phục mặc định</button>
            </div>
            <div class="theme-fields">
                <?php foreach ($themeFields as $key => [$label, $description, $default]): ?>
                    <div class="theme-color-row" data-theme-row="<?= e($key) ?>">
                        <div class="theme-color-copy">
                            <label for="themeColor-<?= e($key) ?>"><?= e($label) ?></label>
                            <p id="themeHelp-<?= e($key) ?>"><?= e($description) ?></p>
                        </div>
                        <div class="theme-color-controls">
                            <input id="themeColor-<?= e($key) ?>" type="color" class="form-control form-control-color" value="<?= e($default) ?>" data-theme-color="<?= e($key) ?>" aria-describedby="themeHelp-<?= e($key) ?>">
                            <div class="theme-hex-wrap">
                                <label class="visually-hidden" for="themeHex-<?= e($key) ?>">Mã HEX: <?= e($label) ?></label>
                                <input id="themeHex-<?= e($key) ?>" type="text" class="form-control theme-hex-input" value="<?= e($default) ?>" data-theme-hex="<?= e($key) ?>" maxlength="7" pattern="#[0-9A-Fa-f]{6}" autocomplete="off" spellcheck="false" required aria-describedby="themeHelp-<?= e($key) ?> themeError-<?= e($key) ?>">
                                <div id="themeError-<?= e($key) ?>" class="invalid-feedback">Nhập mã dạng #10B981.</div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="theme-save-line">
                <i class="bi bi-check-circle text-success" aria-hidden="true"></i>
                <span id="themeSaveStatus" role="status" aria-live="polite">Thay đổi được lưu tự động.</span>
            </div>
        </section>
    </div>
    <div class="col-xl-5">
        <section class="panel theme-preview">
            <div class="panel-header">
                <h2 class="h5 mb-0">Xem trước</h2>
                <span id="themeContrast" class="severity-pill"></span>
            </div>
            <div class="theme-preview-content">
                <div class="row g-3 mb-3">
                    <div class="col-6"><div class="report-kpi"><span>Điện năng hôm nay</span><strong class="text-success">64.15 kWh</strong></div></div>
                    <div class="col-6"><div class="report-kpi"><span>Điện áp</span><strong class="text-info">220.5 V</strong></div></div>
                </div>
                <div class="theme-preview-chart"><canvas id="themePreviewChart" aria-label="Biểu đồ minh họa màu năng lượng và telemetry" role="img"></canvas></div>
                <p class="text-secondary small mt-2 mb-4">Dữ liệu minh họa để so sánh màu.</p>
                <h3 class="h6">Màu trạng thái phòng</h3>
                <div class="theme-room-states">
                    <div><span class="theme-room-icon text-success"><i class="bi bi-building"></i></span><small>Bình thường</small></div>
                    <div><span class="theme-room-icon text-warning"><i class="bi bi-building"></i></span><small>Tải cao</small></div>
                    <div><span class="theme-room-icon text-danger"><i class="bi bi-building"></i></span><small>Quá tải</small></div>
                    <div><span class="theme-room-icon text-secondary"><i class="bi bi-building"></i></span><small>Offline</small></div>
                </div>
                <article class="alert-item mt-4"><div><strong><i class="bi bi-exclamation-triangle text-warning me-1"></i>Cảnh báo tải cao</strong><p>Màu cảnh báo giúp nhận biết những phòng cần kiểm tra.</p></div></article>
                <article class="alert-item severity-critical"><div><strong><i class="bi bi-exclamation-octagon text-danger me-1"></i>Cảnh báo nghiêm trọng</strong><p>Màu nghiêm trọng được dùng khi phòng quá tải.</p></div></article>
            </div>
        </section>
    </div>
</div>

<script src="frontend/assets/js/theme-settings.js"></script>
