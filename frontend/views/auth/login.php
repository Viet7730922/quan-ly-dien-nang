<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-sm-10 col-md-7 col-lg-5">
            <section class="panel p-4 p-md-5">
                <div class="text-center mb-4">
                    <span class="brand-mark d-inline-flex align-items-center justify-content-center mb-3"><i class="bi bi-lightning-charge-fill"></i></span>
                    <span class="eyebrow d-block">Campus Energy Twin</span>
                    <h1 class="h3 mb-1">Đăng nhập</h1>
                    <p class="text-secondary mb-0">Đăng nhập để giám sát và quản lý hệ thống.</p>
                </div>

                <?php if ($needsAdminSetup): ?>
                    <div class="alert alert-info d-flex align-items-start gap-2">
                        <i class="bi bi-info-circle-fill mt-1"></i>
                        <span>Chưa có tài khoản. Hãy tạo admin đầu tiên bằng lệnh CLI trong phần xác thực của README.</span>
                    </div>
                <?php endif; ?>

                <?php if ($error !== null): ?>
                    <div class="alert alert-danger d-flex align-items-start gap-2" role="alert">
                        <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <form method="post" action="index.php?page=login" autocomplete="on" data-auth-form>
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="next" value="<?= e($nextPage) ?>">
                    <div class="mb-3">
                        <label class="form-label" for="username">Tên đăng nhập</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-person"></i></span>
                            <input class="form-control" id="username" name="username" value="<?= e($username) ?>" placeholder="Nhập tên đăng nhập" autocomplete="username" required autofocus>
                        </div>
                    </div>
                    <div class="mb-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <label class="form-label" for="password">Mật khẩu</label>
                            <span id="loginCapsLock" class="badge text-bg-warning d-none">
                                <i class="bi bi-capslock-fill me-1"></i>Caps Lock đang bật
                            </span>
                        </div>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-lock"></i></span>
                            <input class="form-control" type="password" id="password" name="password" placeholder="Nhập mật khẩu" autocomplete="current-password" data-capslock-target="loginCapsLock" required>
                            <button class="btn btn-outline-secondary" type="button" data-toggle-password="password" aria-label="Hiện mật khẩu">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    <button class="btn btn-info w-100 py-2 fw-semibold d-inline-flex align-items-center justify-content-center gap-2" type="submit" data-loading-text="Đang đăng nhập...">
                        <i class="bi bi-box-arrow-in-right"></i><span>Đăng nhập</span>
                    </button>
                </form>
                <p class="text-center text-secondary mt-4 mb-0">
                    Chưa có tài khoản? <a class="link-info text-decoration-none fw-semibold" href="index.php?page=register">Đăng ký ngay</a>
                </p>
            </section>
        </div>
    </div>
</div>
<script src="frontend/assets/js/auth.js"></script>
