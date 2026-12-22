<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-sm-10 col-md-7 col-lg-5">
            <section class="panel p-4 p-md-5">
                <div class="text-center mb-4">
                    <span class="brand-mark d-inline-flex align-items-center justify-content-center mb-3"><i class="bi bi-person-plus-fill"></i></span>
                    <span class="eyebrow d-block">Campus Energy Twin</span>
                    <h1 class="h3 mb-1">Tạo tài khoản</h1>
                    <p class="text-secondary mb-0">Tài khoản đăng ký mới có quyền chỉ xem.</p>
                </div>

                <?php if ($error !== null): ?>
                    <div class="alert alert-danger d-flex align-items-start gap-2" role="alert">
                        <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <form id="registerForm" method="post" action="index.php?page=register" autocomplete="on" data-auth-form>
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                    <div class="mb-3">
                        <label class="form-label" for="username">Tên đăng nhập</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-person"></i></span>
                            <input class="form-control" id="username" name="username" value="<?= e($username) ?>" placeholder="vd: nguyen.van.a" minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]+" autocomplete="username" required autofocus>
                        </div>
                        <div class="form-text">3–50 ký tự: chữ không dấu, số, dấu chấm, gạch ngang hoặc gạch dưới.</div>
                    </div>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <label class="form-label" for="password">Mật khẩu</label>
                            <span id="registerCapsLock" class="badge text-bg-warning d-none">
                                <i class="bi bi-capslock-fill me-1"></i>Caps Lock đang bật
                            </span>
                        </div>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-lock"></i></span>
                            <input class="form-control" type="password" id="password" name="password" placeholder="Tối thiểu 12 ký tự" minlength="12" autocomplete="new-password" data-capslock-target="registerCapsLock" required>
                            <button class="btn btn-outline-secondary" type="button" data-toggle-password="password" aria-label="Hiện mật khẩu">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <div class="progress mt-2" style="height: 5px;">
                            <div id="passwordStrengthBar" class="progress-bar" role="progressbar" style="width: 0%;"></div>
                        </div>
                        <div id="passwordStrengthText" class="form-text text-secondary">Ít nhất 12 ký tự.</div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label" for="passwordConfirmation">Nhập lại mật khẩu</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-shield-lock"></i></span>
                            <input class="form-control" type="password" id="passwordConfirmation" name="password_confirmation" placeholder="Nhập lại mật khẩu" minlength="12" autocomplete="new-password" required>
                            <button class="btn btn-outline-secondary" type="button" data-toggle-password="passwordConfirmation" aria-label="Hiện mật khẩu">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <div id="passwordMatchFeedback" class="form-text"></div>
                    </div>
                    <button class="btn btn-info w-100 py-2 fw-semibold d-inline-flex align-items-center justify-content-center gap-2" type="submit" data-loading-text="Đang tạo tài khoản...">
                        <i class="bi bi-person-check"></i><span>Đăng ký</span>
                    </button>
                </form>

                <p class="text-center text-secondary mt-4 mb-0">
                    Đã có tài khoản? <a class="link-info text-decoration-none fw-semibold" href="index.php?page=login">Đăng nhập</a>
                </p>
            </section>
        </div>
    </div>
</div>
<script src="frontend/assets/js/auth.js"></script>
