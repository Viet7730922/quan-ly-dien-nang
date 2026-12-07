<div class="page-heading mb-4">
    <span class="eyebrow">Phân tích tiêu thụ</span>
    <h1 class="h3 mb-1">Báo cáo giờ, ngày và tháng</h1>
    <p class="text-secondary mb-0">Dữ liệu được đọc từ các bảng tổng hợp để giữ truy vấn nhanh khi telemetry tăng.</p>
</div>

<section class="panel mb-4">
    <div class="panel-header">
        <form id="reportFilters" class="row g-3 align-items-end w-100">
            <div class="col-sm-6 col-lg-3">
                <label class="form-label" for="reportRoom">Phòng</label>
                <select class="form-select" id="reportRoom">
                    <option value="">Toàn khuôn viên</option>
                    <?php foreach ($rooms as $room): ?>
                        <option value="<?= (int) $room['id'] ?>"><?= e($room['room_code'] . ' — ' . $room['room_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label class="form-label" for="reportInterval">Chu kỳ</label>
                <select class="form-select" id="reportInterval">
                    <option value="hourly">Theo giờ</option>
                    <option value="daily" selected>Theo ngày</option>
                    <option value="monthly">Theo tháng</option>
                    <option value="5m">Mỗi 5 phút</option>
                </select>
            </div>
            <div class="col-sm-6 col-lg-3">
                <label class="form-label" for="reportFrom">Từ ngày</label>
                <input class="form-control" type="date" id="reportFrom" value="<?= e((new DateTimeImmutable('-14 days'))->format('Y-m-d')) ?>">
            </div>
            <div class="col-sm-6 col-lg-3">
                <label class="form-label" for="reportTo">Đến ngày</label>
                <input class="form-control" type="date" id="reportTo" value="<?= e((new DateTimeImmutable())->format('Y-m-d')) ?>">
            </div>
            <div class="col-lg-1 d-grid"><button class="btn btn-info" type="submit"><i class="bi bi-arrow-repeat"></i></button></div>
        </form>
    </div>
</section>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="report-kpi"><span>Tổng điện năng</span><strong id="reportEnergy">—</strong></div></div>
    <div class="col-sm-6 col-xl-3"><div class="report-kpi"><span>Công suất trung bình</span><strong id="reportAverage">—</strong></div></div>
    <div class="col-sm-6 col-xl-3"><div class="report-kpi"><span>Công suất cực đại</span><strong id="reportPeak">—</strong></div></div>
    <div class="col-sm-6 col-xl-3"><div class="report-kpi"><span>Số mẫu</span><strong id="reportSamples">—</strong></div></div>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <section class="panel">
            <div class="panel-header"><h2 class="h5 mb-0">Công suất và điện năng</h2></div>
            <div class="chart-wrap chart-wrap-large"><canvas id="reportChart"></canvas></div>
        </section>
    </div>
    <div class="col-xl-4">
        <section class="panel">
            <div class="panel-header"><h2 class="h5 mb-0">Phân bố điện năng</h2></div>
            <div class="chart-wrap chart-wrap-large"><canvas id="energyChart"></canvas></div>
        </section>
    </div>
</div>

<script src="frontend/assets/js/reports.js"></script>
