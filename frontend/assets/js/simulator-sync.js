(() => {
    const config = window.energyDashboard;
    const button = document.getElementById('applySimulatorScenarioBtn');
    const scenarioSelect = document.getElementById('simulatorScenario');
    const status = document.getElementById('simulatorScenarioStatus');

    if (!config || !button || !scenarioSelect || !status) return;

    const STORAGE_KEY = 'campus_energy_simulator_scenario';
    const TOAST_KEY = 'campus_energy_pending_toast';
    const savedScenario = window.localStorage.getItem(STORAGE_KEY);
    if (savedScenario && ['normal', 'peak', 'outage'].includes(savedScenario)) {
        scenarioSelect.value = savedScenario;
    }

    const pendingToastRaw = window.sessionStorage.getItem(TOAST_KEY);
    if (pendingToastRaw) {
        window.sessionStorage.removeItem(TOAST_KEY);
        try {
            const pendingToast = JSON.parse(pendingToastRaw);
            if (typeof window.showEnergyToast === 'function') {
                window.showEnergyToast(pendingToast);
            }
        } catch (_) {}
    }

    const idleButtonContent = button.innerHTML;

    button.addEventListener('click', async () => {
        const selectedScenario = scenarioSelect.value;
        button.disabled = true;
        scenarioSelect.disabled = true;
        button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Đang đồng bộ...';
        status.className = 'small mt-2 mb-0 text-secondary';
        status.textContent = 'Đang lấy số đo từ simulator cho các phòng...';

        try {
            const response = await fetch(config.simulatorSyncEndpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': config.csrfToken
                },
                body: JSON.stringify({scenario: selectedScenario})
            });
            const payload = await response.json();

            if (!payload || typeof payload !== 'object') {
                throw new Error('Phản hồi đồng bộ không hợp lệ.');
            }

            if (!response.ok || !payload.success) {
                if (Number(payload.synced) > 0) {
                    window.localStorage.setItem(STORAGE_KEY, selectedScenario);
                    status.className = 'small mt-2 mb-0 text-warning';
                    status.textContent = `Đã đồng bộ ${payload.synced} phòng; ${payload.failed} phòng chưa thành công. Dashboard sẽ tải lại.`;
                    window.setTimeout(() => window.location.reload(), 1200);
                    return;
                }

                throw new Error(payload.message || `Không thể đồng bộ simulator (HTTP ${response.status}).`);
            }

            const sc = payload.scenario || selectedScenario;
            window.localStorage.setItem(STORAGE_KEY, sc);
            if (typeof window.updateNavAlertBadge === 'function' && payload.open_anomalies !== undefined) {
                window.updateNavAlertBadge(payload.open_anomalies);
            }
            const toastMap = {
                normal: {
                    type: 'success',
                    title: 'Đồng bộ thành công (Bình thường)',
                    message: `Đã cập nhật ${payload.synced} phòng. Hệ thống hoạt động ổn định.`
                },
                peak: {
                    type: 'warning',
                    title: 'Cảnh báo kịch bản Cao điểm',
                    message: `Đã đồng bộ ${payload.synced} phòng. Hiện có ${payload.open_anomalies ?? 0} cảnh báo đang mở.`,
                    actionHref: 'index.php?page=anomalies',
                    actionLabel: 'Xem cảnh báo'
                },
                outage: {
                    type: 'danger',
                    title: 'Cảnh báo Mất điện cục bộ!',
                    message: `Đã kích hoạt kịch bản mất điện cho ${payload.synced} phòng. Cần kiểm tra ngay.`,
                    actionHref: 'index.php?page=anomalies',
                    actionLabel: 'Mở danh sách cảnh báo'
                }
            };
            const toastCfg = toastMap[sc] || toastMap.normal;
            window.sessionStorage.setItem(TOAST_KEY, JSON.stringify(toastCfg));
            if (typeof window.showEnergyToast === 'function') {
                window.showEnergyToast(toastCfg);
            }

            status.className = 'small mt-2 mb-0 text-success';
            status.textContent = `Đã đồng bộ ${payload.synced} phòng. Dashboard đang cập nhật...`;
            window.setTimeout(() => window.location.reload(), 600);
        } catch (error) {
            status.className = 'small mt-2 mb-0 text-danger';
            status.textContent = error instanceof Error ? error.message : 'Không thể đồng bộ simulator.';
        } finally {
            button.disabled = false;
            scenarioSelect.disabled = false;
            button.innerHTML = idleButtonContent;
        }
    });
})();
