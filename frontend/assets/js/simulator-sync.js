(() => {
    const config = window.energyDashboard;
    const button = document.getElementById('applySimulatorScenarioBtn');
    const scenarioSelect = document.getElementById('simulatorScenario');
    const status = document.getElementById('simulatorScenarioStatus');

    if (!config || !button || !scenarioSelect || !status) return;

    const idleButtonContent = button.innerHTML;

    button.addEventListener('click', async () => {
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
                body: JSON.stringify({scenario: scenarioSelect.value})
            });
            const payload = await response.json();

            if (!payload || typeof payload !== 'object') {
                throw new Error('Phản hồi đồng bộ không hợp lệ.');
            }

            if (!response.ok || !payload.success) {
                if (Number(payload.synced) > 0) {
                    status.className = 'small mt-2 mb-0 text-warning';
                    status.textContent = `Đã đồng bộ ${payload.synced} phòng; ${payload.failed} phòng chưa thành công. Dashboard sẽ tải lại.`;
                    window.setTimeout(() => window.location.reload(), 1200);
                    return;
                }

                throw new Error(payload.message || `Không thể đồng bộ simulator (HTTP ${response.status}).`);
            }

            status.className = 'small mt-2 mb-0 text-success';
            status.textContent = `Đã đồng bộ ${payload.synced} phòng. Dashboard đang cập nhật...`;
            window.setTimeout(() => window.location.reload(), 700);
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
