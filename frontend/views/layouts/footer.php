</main>

<footer class="container-fluid app-footer px-4 pb-4 text-secondary small">
    <div class="footer-line d-flex flex-wrap justify-content-between gap-2 pt-3">
        <span>Đồ án giám sát năng lượng thông minh cho khuôn viên trường</span>
        <span>Dữ liệu thời gian thực qua ESP32 · MQTT · MySQL</span>
    </div>
</footer>

<div id="energyToastStack" class="energy-toast-stack" aria-live="polite" aria-atomic="true"></div>

<style>
.energy-toast-stack {
    position: fixed;
    top: 74px;
    right: 20px;
    z-index: 1090;
    display: flex;
    flex-direction: column;
    gap: 10px;
    max-width: 380px;
    width: calc(100vw - 32px);
    pointer-events: none;
}
.energy-toast {
    pointer-events: auto;
    background: var(--surface, #ffffff);
    color: var(--text, #111827);
    border: 1px solid var(--border, #d1d5db);
    border-left: 4px solid #10b981;
    border-radius: 10px;
    box-shadow: 0 10px 28px rgba(15, 23, 42, 0.18);
    padding: 12px 14px;
    display: flex;
    align-items: flex-start;
    gap: 10px;
    transform: translateX(120%);
    opacity: 0;
    transition: transform 0.32s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.25s ease;
}
.energy-toast.is-visible {
    transform: translateX(0);
    opacity: 1;
}
.energy-toast.is-leaving {
    transform: translateX(120%);
    opacity: 0;
}
.energy-toast.toast-warning { border-left-color: #f59e0b; }
.energy-toast.toast-danger  { border-left-color: #ef4444; }
.energy-toast.toast-info    { border-left-color: #06b6d4; }
.energy-toast-title { font-weight: 700; font-size: 0.9rem; margin-bottom: 2px; }
.energy-toast-msg { font-size: 0.84rem; opacity: 0.86; }
</style>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
window.showEnergyToast = function ({ title = 'Thông báo', message = '', type = 'success', actionHref = '', actionLabel = '', duration = 4500 } = {}) {
    const stack = document.getElementById('energyToastStack');
    if (!stack) return;
    const icons = {
        success: 'bi-check-circle-fill text-success',
        warning: 'bi-exclamation-triangle-fill text-warning',
        danger: 'bi-exclamation-octagon-fill text-danger',
        info: 'bi-info-circle-fill text-info'
    };
    const toast = document.createElement('div');
    toast.className = `energy-toast toast-${type}`;
    toast.innerHTML = `
        <i class="bi ${icons[type] || icons.success} fs-5 mt-1"></i>
        <div class="flex-grow-1 min-w-0">
            <div class="energy-toast-title"></div>
            <div class="energy-toast-msg"></div>
            ${actionHref ? `<a class="btn btn-sm btn-outline-secondary mt-2 py-0 px-2" href="${actionHref}">${actionLabel || 'Xem chi tiết'}</a>` : ''}
        </div>
        <button type="button" class="btn-close btn-sm" aria-label="Đóng"></button>
    `;
    toast.querySelector('.energy-toast-title').textContent = title;
    toast.querySelector('.energy-toast-msg').textContent = message;
    const close = () => {
        toast.classList.remove('is-visible');
        toast.classList.add('is-leaving');
        window.setTimeout(() => toast.remove(), 320);
    };
    toast.querySelector('.btn-close').addEventListener('click', close);
    stack.appendChild(toast);
    window.requestAnimationFrame(() => toast.classList.add('is-visible'));
    if (duration > 0) window.setTimeout(close, duration);
};

window.updateNavAlertBadge = function (count) {
    const num = Math.max(0, Number(count) || 0);
    const link = document.querySelector('a.nav-link[href="index.php?page=anomalies"]');
    if (!link) return;
    let badge = link.querySelector('.nav-alert-count');
    if (num === 0) {
        badge?.remove();
        link.setAttribute('title', '0 cảnh báo chưa xử lý');
        return;
    }
    if (!badge) {
        badge = document.createElement('span');
        badge.className = 'nav-alert-count';
        badge.setAttribute('aria-hidden', 'true');
        link.appendChild(badge);
    }
    badge.textContent = num > 99 ? '99+' : String(num);
    link.setAttribute('title', `${num} cảnh báo chưa xử lý`);
};
</script>
<script src="frontend/assets/js/page-transitions.js?v=<?= (int) filemtime(__DIR__ . '/../../assets/js/page-transitions.js') ?>"></script>
</body>
</html>
