<!doctype html>
<html lang="vi" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#F3F4F6">
    <title><?= e($pageTitle) ?> · Campus Energy Twin</title>
    <link rel="preconnect" href="https://cdn.jsdelivr.net">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="frontend/assets/css/app.css?v=<?= (int) filemtime(__DIR__ . '/../../assets/css/app.css') ?>" rel="stylesheet">
    <script src="frontend/assets/js/theme.js?v=<?= (int) filemtime(__DIR__ . '/../../assets/js/theme.js') ?>"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.6/dist/chart.umd.min.js"></script>
</head>
<body>
<?php if (!empty($currentUser)): ?>
<nav class="navbar navbar-expand-lg app-navbar sticky-top">
    <div class="container-fluid px-lg-4">
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
            <span class="brand-mark"><i class="bi bi-lightning-charge-fill"></i></span>
            <span>
                <strong>Campus Energy Twin</strong>
                <small>Smart Building Lab</small>
            </span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavigation" aria-label="Mở menu điều hướng">
            <span class="navbar-toggler-icon"></span>
        </button>
        <?php
        $roleLabels = [
            'admin' => 'Quản trị',
            'operator' => 'Vận hành',
            'viewer' => 'Chỉ xem',
        ];
        $avatarInitial = mb_strtoupper(mb_substr($currentUser['username'], 0, 1));
        ?>
        <div class="dropdown account-menu ms-auto ms-lg-3 order-lg-3">
            <button
                class="account-avatar"
                type="button"
                id="accountMenuButton"
                data-bs-toggle="dropdown"
                aria-expanded="false"
                aria-label="Mở menu tài khoản"
                title="<?= e($currentUser['username']) ?>"
            >
                <?= e($avatarInitial) ?>
            </button>
            <div class="dropdown-menu dropdown-menu-end account-dropdown p-2" aria-labelledby="accountMenuButton">
                <div class="account-dropdown-summary">
                    <span class="account-avatar account-avatar-small" aria-hidden="true"><?= e($avatarInitial) ?></span>
                    <span class="min-w-0">
                        <strong class="d-block text-truncate"><?= e($currentUser['username']) ?></strong>
                        <small class="text-secondary"><?= e($roleLabels[$currentUser['role']] ?? $currentUser['role']) ?></small>
                    </span>
                </div>
                <hr class="dropdown-divider">
                <a class="dropdown-item rounded-2" href="index.php?page=account">
                    <i class="bi bi-person-vcard me-2"></i>Thông tin tài khoản
                </a>
                <form method="post" action="index.php?page=logout" class="m-0">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                    <button class="dropdown-item rounded-2 text-danger" type="submit">
                        <i class="bi bi-box-arrow-right me-2"></i>Đăng xuất
                    </button>
                </form>
            </div>
        </div>
        <div class="collapse navbar-collapse" id="mainNavigation">
            <ul class="navbar-nav ms-lg-auto gap-lg-1">
                <?php
                $navigation = [
                    'dashboard' => ['Tổng quan', 'bi-grid-1x2-fill'],
                    'rooms' => ['Phòng', 'bi-building'],
                    'anomalies' => ['Cảnh báo', 'bi-exclamation-triangle'],
                    'reports' => ['Báo cáo', 'bi-bar-chart-line'],
                    'users' => ['Phân quyền', 'bi-people'],
                    'settings' => ['Cấu hình', 'bi-sliders'],
                    'theme' => ['Giao diện', 'bi-palette'],
                ];
                foreach ($navigation as $key => [$label, $icon]):
                    if (in_array($key, ['settings', 'users'], true) && $currentUser['role'] !== 'admin') {
                        continue;
                    }
                    $openCount = (int) ($openAnomalyCount ?? 0);
                ?>
                    <li class="nav-item">
                        <a
                            class="nav-link <?= $activePage === $key ? 'active' : '' ?>"
                            href="index.php?page=<?= e($key) ?>"
                            <?php if ($key === 'anomalies'): ?>
                                aria-label="<?= e($label . ', ' . $openCount . ' cảnh báo chưa xử lý') ?>"
                                title="<?= e($openCount . ' cảnh báo chưa xử lý') ?>"
                            <?php endif; ?>
                        >
                            <i class="bi <?= e($icon) ?> me-1" aria-hidden="true"></i><?= e($label) ?>
                            <?php if ($key === 'anomalies' && $openCount > 0): ?>
                                <span class="nav-alert-count" aria-hidden="true"><?= $openCount > 99 ? '99+' : $openCount ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</nav>
<?php endif; ?>

<main class="container-fluid app-main px-3 px-lg-4 py-4">
