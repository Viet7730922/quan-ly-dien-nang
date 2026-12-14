<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-sm-10 col-md-7 col-lg-5">
            <section class="panel p-4 p-md-5">
                <div class="text-center mb-4">
                    <span class="brand-mark d-inline-flex mb-3"><i class="bi bi-person-plus-fill"></i></span>
                    <span class="eyebrow d-block">Campus Energy Twin</span>
                    <h1 class="h3 mb-1">Tạo tài khoản</h1>
                    <p class="text-secondary mb-0">Tài khoản đăng ký mới có quyền chỉ xem.</p>
                </div>

                <?php if ($error !== null): ?>
                    <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="post" action="index.php?page=register" autocomplete="on">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                    <div class="mb-3">
                        <label class="form-label" for="username">Tên đăng nhập</label>
                        <input class="form-control" id="username" name="username" value="<?= e($username) ?>" minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]+" autocomplete="username" required autofocus>
                        <div class="form-text">3–50 ký tự: chữ không dấu, số, dấu chấm, gạch ngang hoặc gạch dưới.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="password">Mật khẩu</label>
                        <input class="form-control" type="password" id="password" name="password" minlength="12" autocomplete="new-password" required>
                        <div class="form-text">Ít nhất 12 ký tự.</div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label" for="passwordConfirmation">Nhập lại mật khẩu</label>
                        <input class="form-control" type="password" id="passwordConfirmation" name="password_confirmation" minlength="12" autocomplete="new-password" required>
                    </div>
                    <button class="btn btn-info w-100" type="submit">
                        <i class="bi bi-person-check me-1"></i>Đăng ký
                    </button>
                </form>

                <p class="text-center text-secondary mt-4 mb-0">
                    Đã có tài khoản? <a href="index.php?page=login">Đăng nhập</a>
                </p>
            </section>
        </div>
    </div>
</div>
