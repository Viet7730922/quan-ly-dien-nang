<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-sm-10 col-md-7 col-lg-5">
            <section class="panel p-4 p-md-5">
                <div class="text-center mb-4">
                    <span class="brand-mark d-inline-flex mb-3"><i class="bi bi-lightning-charge-fill"></i></span>
                    <span class="eyebrow d-block">Campus Energy Twin</span>
                    <h1 class="h3 mb-1">Đăng nhập</h1>
                    <p class="text-secondary mb-0">Đăng nhập để xem và quản lý hệ thống.</p>
                </div>

                <?php if ($needsAdminSetup): ?>
                    <div class="alert alert-info">
                        Chưa có tài khoản. Hãy tạo admin đầu tiên bằng lệnh CLI trong phần xác thực của README.
                    </div>
                <?php endif; ?>

                <?php if ($error !== null): ?>
                    <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="post" action="index.php?page=login" autocomplete="on">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="next" value="<?= e($nextPage) ?>">
                    <div class="mb-3">
                        <label class="form-label" for="username">Tên đăng nhập</label>
                        <input class="form-control" id="username" name="username" value="<?= e($username) ?>" autocomplete="username" required autofocus>
                    </div>
                    <div class="mb-4">
                        <label class="form-label" for="password">Mật khẩu</label>
                        <input class="form-control" type="password" id="password" name="password" autocomplete="current-password" required>
                    </div>
                    <button class="btn btn-info w-100" type="submit">
                        <i class="bi bi-box-arrow-in-right me-1"></i>Đăng nhập
                    </button>
                </form>
                <p class="text-center text-secondary mt-4 mb-0">
                    Chưa có tài khoản? <a href="index.php?page=register">Đăng ký</a>
                </p>
            </section>
        </div>
    </div>
</div>
