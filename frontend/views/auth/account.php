<?php
$roleLabels = [
    'admin' => 'Quản trị',
    'operator' => 'Vận hành',
    'viewer' => 'Chỉ xem',
];
$roleBadges = [
    'admin' => 'text-bg-danger',
    'operator' => 'text-bg-info',
    'viewer' => 'text-bg-secondary',
];
$roleDescriptions = [
    'admin' => [
        'Xem tổng quan năng lượng, phòng & thiết bị, cảnh báo và báo cáo',
        'Xử lý & xác nhận cảnh báo bất thường, điều khiển mô phỏng',
        'Quản lý danh sách phòng & thiết bị',
        'Truy cập và thay đổi cấu hình hệ thống',
    ],
    'operator' => [
        'Xem tổng quan năng lượng, phòng & thiết bị, cảnh báo và báo cáo',
        'Xử lý & xác nhận cảnh báo bất thường, điều khiển mô phỏng',
    ],
    'viewer' => [
        'Xem tổng quan năng lượng, phòng & thiết bị, cảnh báo và báo cáo',
    ],
];

$username = (string) ($account['username'] ?? $currentUser['username']);
$role = (string) ($account['role'] ?? $currentUser['role']);
$initial = mb_strtoupper(mb_substr($username, 0, 1));
$isActive = (bool) ($account['is_active'] ?? true);
$createdAt = !empty($account['created_at']) ? (string) $account['created_at'] : '—';
$lastLoginAt = !empty($account['last_login_at']) ? (string) $account['last_login_at'] : 'Chưa ghi nhận';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <span class="eyebrow d-block">Tài khoản cá nhân</span>
        <h1 class="h3 mb-1">Thông tin tài khoản</h1>
        <p class="text-secondary mb-0">Xem hồ sơ, quyền hạn hiện tại và cập nhật mật khẩu đăng nhập.</p>
    </div>
    <a class="btn btn-outline-secondary" href="index.php?page=dashboard">
        <i class="bi bi-arrow-left me-1"></i>Về tổng quan
    </a>
</div>

<div class="row g-4">
    <div class="col-lg-5">
        <section class="panel p-4 h-100">
            <div class="d-flex align-items-center gap-3 mb-4">
                <span class="account-avatar" style="width: 56px; height: 56px; font-size: 1.35rem;" aria-hidden="true">
                    <?= e($initial) ?>
                </span>
                <div class="min-w-0">
                    <h2 class="h4 mb-1 text-truncate"><?= e($username) ?></h2>
                    <div class="d-flex flex-wrap gap-2">
                        <span class="badge <?= e($roleBadges[$role] ?? 'text-bg-secondary') ?>">
                            <?= e($roleLabels[$role] ?? $role) ?>
                        </span>
                        <span class="badge <?= $isActive ? 'text-bg-success' : 'text-bg-secondary' ?>">
                            <?= $isActive ? 'Đang hoạt động' : 'Đã khóa' ?>
                        </span>
                    </div>
                </div>
            </div>

            <dl class="row mb-4 small">
                <dt class="col-5 text-secondary">Mã tài khoản</dt>
                <dd class="col-7">#<?= e((string) ($account['id'] ?? $currentUser['id'])) ?></dd>

                <dt class="col-5 text-secondary">Ngày tạo</dt>
                <dd class="col-7"><?= e($createdAt) ?></dd>

                <dt class="col-5 text-secondary">Đăng nhập gần nhất</dt>
                <dd class="col-7 mb-0"><?= e($lastLoginAt) ?></dd>
            </dl>

            <hr class="border-secondary-subtle">

            <h3 class="h6 mb-3"><i class="bi bi-shield-check me-2 text-info"></i>Quyền hạn của bạn</h3>
            <ul class="list-unstyled mb-0 d-grid gap-2 small text-secondary">
                <?php foreach ($roleDescriptions[$role] ?? $roleDescriptions['viewer'] as $perm): ?>
                    <li class="d-flex align-items-start gap-2">
                        <i class="bi bi-check-circle-fill text-success mt-1"></i>
                        <span><?= e($perm) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    </div>

    <div class="col-lg-7">
        <section class="panel p-4 h-100">
            <h2 class="h5 mb-1"><i class="bi bi-key me-2 text-info"></i>Đổi mật khẩu</h2>
            <p class="text-secondary small mb-4">Sử dụng mật khẩu tối thiểu 12 ký tự để bảo vệ tài khoản.</p>

            <?php if ($error !== null): ?>
                <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <?php if ($success !== null): ?>
                <div class="alert alert-success" role="alert"><?= e($success) ?></div>
            <?php endif; ?>

            <form method="post" action="index.php?page=account" autocomplete="off">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <div class="mb-3">
                    <label class="form-label" for="current_password">Mật khẩu hiện tại</label>
                    <input class="form-control" type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                </div>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label" for="new_password">Mật khẩu mới</label>
                        <input class="form-control" type="password" id="new_password" name="new_password" minlength="12" autocomplete="new-password" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="confirm_password">Xác nhận mật khẩu mới</label>
                        <input class="form-control" type="password" id="confirm_password" name="confirm_password" minlength="12" autocomplete="new-password" required>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button class="btn btn-info" type="submit">
                        <i class="bi bi-check2-circle me-1"></i>Cập nhật mật khẩu
                    </button>
                </div>
            </form>
        </section>
    </div>
</div>
