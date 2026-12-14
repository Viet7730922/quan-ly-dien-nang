<?php
$roleLabels = [
    'admin' => 'Quản trị',
    'operator' => 'Vận hành',
    'viewer' => 'Chỉ xem',
];
?>
<div class="page-heading mb-4">
    <span class="eyebrow">Tài khoản</span>
    <h1 class="h3 mb-1">Thông tin tài khoản</h1>
    <p class="text-secondary mb-0">Thông tin hồ sơ và quyền truy cập hiện tại.</p>
</div>

<section class="panel p-4 account-details">
    <div class="account-avatar account-avatar-large mb-3" aria-hidden="true">
        <?= e(mb_strtoupper(mb_substr($account['username'], 0, 1))) ?>
    </div>
    <dl class="row mb-0">
        <dt class="col-sm-4">Tên đăng nhập</dt>
        <dd class="col-sm-8"><?= e($account['username']) ?></dd>
        <dt class="col-sm-4">Vai trò</dt>
        <dd class="col-sm-8"><?= e($roleLabels[$account['role']] ?? $account['role']) ?></dd>
        <dt class="col-sm-4">Tạo lúc</dt>
        <dd class="col-sm-8"><?= e(utcDate($account['created_at'])) ?></dd>
        <dt class="col-sm-4">Đăng nhập gần nhất</dt>
        <dd class="col-sm-8"><?= $account['last_login_at'] ? e(utcDate($account['last_login_at'])) : '—' ?></dd>
    </dl>
</section>
