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
$roleSummaries = [
    'admin' => 'Toàn quyền cấu hình, phòng & phân quyền',
    'operator' => 'Vận hành, đồng bộ & xử lý cảnh báo',
    'viewer' => 'Chỉ xem tổng quan, phòng & báo cáo',
];
?>

<div class="compact-page">
<div class="page-heading d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
        <span class="eyebrow">Quản trị truy cập (RBAC)</span>
        <h1 class="h4 mb-0">Phân quyền &amp; Tài khoản</h1>
        <p class="text-secondary small mb-0">Quản lý danh sách tài khoản, phân vai trò và trạng thái hoạt động của người dùng.</p>
    </div>
    <button type="button" class="btn btn-sm btn-info" id="openCreateUserBtn">
        <i class="bi bi-person-plus me-1"></i>Thêm tài khoản
    </button>
</div>

<?php if (!empty($flashSuccess)): ?>
    <div class="alert alert-success alert-dismissible fade show py-2 mb-3" role="alert">
        <i class="bi bi-check-circle me-2"></i><?= e($flashSuccess) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<?php if (!empty($flashError)): ?>
    <div class="alert alert-danger alert-dismissible fade show py-2 mb-3" role="alert">
        <i class="bi bi-exclamation-triangle me-2"></i><?= e($flashError) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-sm-6 col-xl-3">
        <section class="metric-card">
            <div class="metric-icon text-info"><i class="bi bi-people"></i></div>
            <div>
                <span>Tổng tài khoản</span>
                <strong><?= count($users) ?></strong>
                <small><?= (int) $activeCount ?> đang hoạt động</small>
            </div>
        </section>
    </div>
    <div class="col-sm-6 col-xl-3">
        <section class="metric-card">
            <div class="metric-icon text-danger"><i class="bi bi-shield-lock"></i></div>
            <div>
                <span>Quản trị (Admin)</span>
                <strong><?= (int) ($roleCounts['admin'] ?? 0) ?></strong>
                <small>Toàn quyền hệ thống</small>
            </div>
        </section>
    </div>
    <div class="col-sm-6 col-xl-3">
        <section class="metric-card">
            <div class="metric-icon text-success"><i class="bi bi-tools"></i></div>
            <div>
                <span>Vận hành (Operator)</span>
                <strong><?= (int) ($roleCounts['operator'] ?? 0) ?></strong>
                <small>Xử lý cảnh báo &amp; mô phỏng</small>
            </div>
        </section>
    </div>
    <div class="col-sm-6 col-xl-3">
        <section class="metric-card">
            <div class="metric-icon text-secondary"><i class="bi bi-eye"></i></div>
            <div>
                <span>Chỉ xem (Viewer)</span>
                <strong><?= (int) ($roleCounts['viewer'] ?? 0) ?></strong>
                <small>Theo dõi &amp; xem báo cáo</small>
            </div>
        </section>
    </div>
</div>

<section class="panel">
    <div class="panel-header">
        <div class="row g-2 align-items-center w-100">
            <div class="col-md-5">
                <input type="search" class="form-control form-control-sm" id="userSearchInput" placeholder="Tìm theo tên đăng nhập...">
            </div>
            <div class="col-sm-6 col-md-4">
                <select class="form-select form-select-sm" id="userRoleFilter">
                    <option value="">Tất cả vai trò</option>
                    <option value="admin">Quản trị (Admin)</option>
                    <option value="operator">Vận hành (Operator)</option>
                    <option value="viewer">Chỉ xem (Viewer)</option>
                </select>
            </div>
            <div class="col-sm-6 col-md-3">
                <select class="form-select form-select-sm" id="userStatusFilter">
                    <option value="">Mọi trạng thái</option>
                    <option value="active">Đang hoạt động</option>
                    <option value="inactive">Đã khóa</option>
                </select>
            </div>
        </div>
    </div>

    <div class="table-responsive users-table-wrap">
        <table class="table app-table align-middle mb-0">
            <thead>
                <tr>
                    <th style="width: 72px;">ID</th>
                    <th>Tên đăng nhập</th>
                    <th>Vai trò</th>
                    <th>Trạng thái</th>
                    <th>Đăng nhập gần nhất</th>
                    <th>Ngày tạo</th>
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody id="usersTableBody">
                <?php if (!$users): ?>
                    <tr>
                        <td colspan="7">
                            <div class="empty-state py-5">
                                <i class="bi bi-people"></i>
                                <span>Chưa có tài khoản nào trong hệ thống.</span>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($users as $user): ?>
                    <?php
                    $uid = (int) $user['id'];
                    $uname = (string) $user['username'];
                    $urole = (string) $user['role'];
                    $uactive = !empty($user['is_active']);
                    $isSelf = $uid === (int) $currentUser['id'];
                    $initial = mb_strtoupper(mb_substr($uname, 0, 1));
                    $userJson = htmlspecialchars(json_encode([
                        'id' => $uid,
                        'username' => $uname,
                        'role' => $urole,
                        'is_active' => $uactive ? 1 : 0,
                        'is_self' => $isSelf,
                    ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    ?>
                    <tr
                        class="user-row"
                        data-search="<?= e(mb_strtolower($uname)) ?>"
                        data-role="<?= e($urole) ?>"
                        data-status="<?= $uactive ? 'active' : 'inactive' ?>"
                    >
                        <td class="text-secondary">#<?= $uid ?></td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <span class="account-avatar account-avatar-small" aria-hidden="true"><?= e($initial) ?></span>
                                <div>
                                    <strong><?= e($uname) ?></strong>
                                    <?php if ($isSelf): ?>
                                        <span class="badge text-bg-light border ms-1">Bạn</span>
                                    <?php endif; ?>
                                    <small class="d-block text-secondary"><?= e($roleSummaries[$urole] ?? '') ?></small>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="badge <?= e($roleBadges[$urole] ?? 'text-bg-secondary') ?>">
                                <?= e($roleLabels[$urole] ?? $urole) ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge <?= $uactive ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                <?= $uactive ? 'Đang hoạt động' : 'Đã khóa' ?>
                            </span>
                        </td>
                        <td class="text-secondary small">
                            <?= !empty($user['last_login_at']) ? e((string) $user['last_login_at']) : 'Chưa đăng nhập' ?>
                        </td>
                        <td class="text-secondary small">
                            <?= !empty($user['created_at']) ? e((string) $user['created_at']) : '—' ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-info me-1 edit-user-btn"
                                data-user="<?= $userJson ?>"
                                title="Chỉnh sửa tài khoản"
                            >
                                <i class="bi bi-pencil-square me-1"></i>Sửa
                            </button>
                            <?php if ($isSelf): ?>
                                <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="Không thể xóa tài khoản đang đăng nhập">
                                    <i class="bi bi-trash"></i>
                                </button>
                            <?php else: ?>
                                <form
                                    method="post"
                                    action="index.php?page=users"
                                    class="d-inline"
                                    onsubmit="return confirm('Bạn có chắc muốn xóa tài khoản <?= e($uname) ?>?');"
                                >
                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="user_id" value="<?= $uid ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Xóa tài khoản">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
</div>

<!-- Modal Thêm / Sửa Tài khoản -->
<div class="modal fade" id="userModal" tabindex="-1" aria-labelledby="userModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="index.php?page=users" id="userModalForm" autocomplete="off">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="action" id="userFormAction" value="create">
                <input type="hidden" name="user_id" id="userFormId" value="">

                <div class="modal-header">
                    <h2 class="modal-title h5" id="userModalTitle">Thêm tài khoản mới</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>

                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label" for="modalUsername">Tên đăng nhập</label>
                        <input
                            type="text"
                            class="form-control"
                            id="modalUsername"
                            name="username"
                            minlength="3"
                            maxlength="50"
                            pattern="[A-Za-z0-9._-]+"
                            placeholder="vd: operator.a1"
                            required
                        >
                        <div class="form-text">3–50 ký tự: chữ không dấu, số, dấu chấm, gạch ngang hoặc gạch dưới.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="modalRole">Vai trò</label>
                        <select class="form-select" id="modalRole" name="role" required>
                            <option value="viewer">Chỉ xem (Viewer)</option>
                            <option value="operator">Vận hành (Operator)</option>
                            <option value="admin">Quản trị (Admin)</option>
                        </select>
                        <div class="form-text d-none text-warning" id="selfRoleHint">
                            Bạn không thể tự hạ quyền quản trị của chính mình.
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="modalPassword" id="modalPasswordLabel">Mật khẩu</label>
                        <input
                            type="password"
                            class="form-control"
                            id="modalPassword"
                            name="password"
                            minlength="12"
                            placeholder="Tối thiểu 12 ký tự"
                            autocomplete="new-password"
                        >
                        <div class="form-text" id="modalPasswordHelp">Tối thiểu 12 ký tự.</div>
                    </div>

                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="modalIsActive" name="is_active" value="1" checked>
                        <label class="form-check-label" for="modalIsActive">Tài khoản đang hoạt động</label>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-info" id="userModalSubmitBtn">
                        <i class="bi bi-check2-circle me-1"></i>Lưu tài khoản
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(() => {
    const searchInput = document.getElementById('userSearchInput');
    const roleFilter = document.getElementById('userRoleFilter');
    const statusFilter = document.getElementById('userStatusFilter');
    const rows = Array.from(document.querySelectorAll('.user-row'));

    const applyFilters = () => {
        const keyword = (searchInput?.value || '').trim().toLowerCase();
        const role = roleFilter?.value || '';
        const status = statusFilter?.value || '';

        rows.forEach((row) => {
            const matchesSearch = !keyword || (row.dataset.search || '').includes(keyword);
            const matchesRole = !role || row.dataset.role === role;
            const matchesStatus = !status || row.dataset.status === status;
            row.classList.toggle('d-none', !(matchesSearch && matchesRole && matchesStatus));
        });
    };

    searchInput?.addEventListener('input', applyFilters);
    roleFilter?.addEventListener('change', applyFilters);
    statusFilter?.addEventListener('change', applyFilters);

    const modalEl = document.getElementById('userModal');
    const formAction = document.getElementById('userFormAction');
    const formId = document.getElementById('userFormId');
    const modalTitle = document.getElementById('userModalTitle');
    const modalUsername = document.getElementById('modalUsername');
    const modalRole = document.getElementById('modalRole');
    const modalPassword = document.getElementById('modalPassword');
    const modalPasswordLabel = document.getElementById('modalPasswordLabel');
    const modalPasswordHelp = document.getElementById('modalPasswordHelp');
    const modalIsActive = document.getElementById('modalIsActive');
    const selfRoleHint = document.getElementById('selfRoleHint');

    let userModal = null;
    const getModal = () => {
        if (!userModal && modalEl && window.bootstrap) {
            userModal = new window.bootstrap.Modal(modalEl);
        }
        return userModal;
    };

    document.getElementById('openCreateUserBtn')?.addEventListener('click', () => {
        formAction.value = 'create';
        formId.value = '';
        modalTitle.textContent = 'Thêm tài khoản mới';
        modalUsername.value = '';
        modalRole.value = 'viewer';
        modalRole.disabled = false;
        modalPassword.value = '';
        modalPassword.required = true;
        modalPasswordLabel.textContent = 'Mật khẩu';
        modalPasswordHelp.textContent = 'Tối thiểu 12 ký tự.';
        modalIsActive.checked = true;
        modalIsActive.disabled = false;
        selfRoleHint.classList.add('d-none');
        getModal()?.show();
    });

    document.querySelectorAll('.edit-user-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            const data = JSON.parse(btn.dataset.user || '{}');
            formAction.value = 'update';
            formId.value = String(data.id || '');
            modalTitle.textContent = `Cập nhật tài khoản: ${data.username || ''}`;
            modalUsername.value = data.username || '';
            modalRole.value = data.role || 'viewer';
            modalPassword.value = '';
            modalPassword.required = false;
            modalPasswordLabel.textContent = 'Mật khẩu mới (không bắt buộc)';
            modalPasswordHelp.textContent = 'Để trống nếu giữ nguyên mật khẩu hiện tại. Nếu đổi, cần tối thiểu 12 ký tự.';
            modalIsActive.checked = Boolean(data.is_active);

            const isSelf = Boolean(data.is_self);
            // If editing self, keep values submitted via hidden inputs or keep fields enabled with hint
            modalIsActive.disabled = false;
            modalRole.disabled = false;
            selfRoleHint.classList.toggle('d-none', !isSelf);
            getModal()?.show();
        });
    });
})();
</script>
