<!doctype html>
<html lang="vi" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0B0F17">
    <title><?= e($pageTitle) ?> · Campus Energy Twin</title>
    <link rel="preconnect" href="https://cdn.jsdelivr.net">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="frontend/assets/css/app.css" rel="stylesheet">
    <script src="frontend/assets/js/theme.js"></script>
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
        <div class="collapse navbar-collapse" id="mainNavigation">
            <ul class="navbar-nav ms-auto gap-lg-1">
                <?php
                $navigation = [
                    'dashboard' => ['Tổng quan', 'bi-grid-1x2-fill'],
                    'rooms' => ['Phòng', 'bi-building'],
                    'anomalies' => ['Cảnh báo', 'bi-exclamation-triangle'],
                    'reports' => ['Báo cáo', 'bi-bar-chart-line'],
                    'settings' => ['Cấu hình', 'bi-sliders'],
                    'theme' => ['Giao diện', 'bi-palette'],
                ];
                foreach ($navigation as $key => [$label, $icon]):
                    if ($key === 'settings' && $currentUser['role'] !== 'admin') {
                        continue;
                    }
                ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $activePage === $key ? 'active' : '' ?>" href="index.php?page=<?= e($key) ?>">
                            <i class="bi <?= e($icon) ?> me-1"></i><?= e($label) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
                <li class="nav-item d-flex align-items-center ms-lg-2">
                    <span class="nav-link small text-secondary" title="<?= e($currentUser['role']) ?>">
                        <?= e($currentUser['username']) ?> · <?= e([
                            'admin' => 'Quản trị',
                            'operator' => 'Vận hành',
                            'viewer' => 'Chỉ xem',
                        ][$currentUser['role']] ?? $currentUser['role']) ?>
                    </span>
                </li>
                <li class="nav-item d-flex align-items-center">
                    <form method="post" action="index.php?page=logout" class="m-0">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                        <button class="btn btn-sm btn-outline-secondary" type="submit">
                            <i class="bi bi-box-arrow-right me-1"></i>Đăng xuất
                        </button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</nav>
<?php endif; ?>

<main class="container-fluid px-3 px-lg-4 py-4">
