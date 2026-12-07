(() => {
    const theme = window.energyTheme;
    const colorInputs = [...document.querySelectorAll('[data-theme-color]')];
    const hexInputs = [...document.querySelectorAll('[data-theme-hex]')];
    const presetContainer = document.getElementById('themePresets');
    const status = document.getElementById('themeSaveStatus');
    const presetLabel = document.getElementById('themeCurrentPreset');
    const contrastLabel = document.getElementById('themeContrast');
    let changed = false;

    Object.entries(theme.presets).forEach(([key, preset]) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'theme-preset';
        button.dataset.preset = key;
        button.style.setProperty('--preset-bg', preset.colors.background);
        button.style.setProperty('--preset-panel', preset.colors.panel);
        button.style.setProperty('--preset-text', preset.colors.text);
        const swatches = document.createElement('span');
        swatches.className = 'theme-preset-swatches';
        swatches.setAttribute('aria-hidden', 'true');
        ['energy', 'telemetry', 'warning', 'critical'].forEach((role) => {
            const swatch = document.createElement('i');
            swatch.style.backgroundColor = preset.colors[role];
            swatches.appendChild(swatch);
        });
        const name = document.createElement('strong');
        name.textContent = preset.name;
        button.append(swatches, name);
        button.addEventListener('click', () => { changed = true; theme.apply(preset.colors); });
        presetContainer.appendChild(button);
    });

    function refresh() {
        colorInputs.forEach((input) => { input.value = theme.colors[input.dataset.themeColor]; });
        hexInputs.forEach((input) => {
            if (document.activeElement !== input) {
                input.value = theme.colors[input.dataset.themeHex];
                input.classList.remove('is-invalid');
                input.setAttribute('aria-invalid', 'false');
            }
        });
        let currentPreset = 'Tùy chỉnh';
        presetContainer.querySelectorAll('[data-preset]').forEach((button) => {
            const preset = theme.presets[button.dataset.preset];
            const selected = Object.keys(theme.colors).every((role) => theme.colors[role] === preset.colors[role]);
            button.setAttribute('aria-pressed', String(selected));
            if (selected) currentPreset = preset.name;
        });
        presetLabel.textContent = currentPreset;
        const ratio = Math.min(theme.contrast(theme.colors.text, theme.colors.panel), theme.contrast(theme.colors.text, theme.colors.background));
        contrastLabel.textContent = `Tương phản chữ ${ratio.toFixed(1)}:1`;
        contrastLabel.className = `severity-pill ${ratio >= 4.5 ? 'text-success' : 'medium'}`;
        const message = theme.storageAvailable
            ? (changed ? 'Đã lưu. Giao diện được áp dụng trên mọi trang.' : 'Thay đổi được lưu tự động trong trình duyệt này.')
            : 'Giao diện đã áp dụng, nhưng trình duyệt đang chặn lưu lựa chọn.';
        if (status.textContent !== message) status.textContent = message;
        const icon = status.previousElementSibling;
        icon.className = theme.storageAvailable ? 'bi bi-check-circle text-success' : 'bi bi-exclamation-triangle text-warning';
    }

    colorInputs.forEach((input) => input.addEventListener('input', () => {
        changed = true;
        theme.apply({[input.dataset.themeColor]: input.value});
    }));
    hexInputs.forEach((input) => input.addEventListener('input', () => {
        const valid = theme.isValidColor(input.value);
        input.classList.toggle('is-invalid', !valid);
        input.setAttribute('aria-invalid', String(!valid));
        if (valid) { changed = true; theme.apply({[input.dataset.themeHex]: input.value}); }
    }));
    document.getElementById('themeReset').addEventListener('click', () => { changed = true; theme.reset(); });
    window.addEventListener('energythemechange', refresh);

    if (window.Chart) {
        theme.updateCharts();
        new Chart(document.getElementById('themePreviewChart'), {
            type: 'line',
            data: {
                labels: ['00:00', '04:00', '08:00', '12:00', '16:00', '20:00'],
                datasets: [
                    {label: 'Năng lượng', data: [2, 1.5, 4, 3.2, 4.5, 2.8], themeRole: 'energy', borderColor: theme.colors.energy, backgroundColor: theme.withAlpha(theme.colors.energy, .1), fill: true, tension: .3, pointRadius: 2},
                    {label: 'Telemetry', data: [3, 2.8, 3.2, 3.5, 3.1, 3.4], themeRole: 'telemetry', borderColor: theme.colors.telemetry, backgroundColor: theme.withAlpha(theme.colors.telemetry, .1), tension: .3, pointRadius: 2}
                ]
            },
            options: {
                maintainAspectRatio: false,
                plugins: {legend: {labels: {color: theme.colors.muted, boxWidth: 12}}},
                scales: {
                    x: {ticks: {color: theme.colors.muted}, grid: {color: theme.colors.border}},
                    y: {ticks: {color: theme.colors.muted}, grid: {color: theme.colors.border}, beginAtZero: true}
                }
            }
        });
    }
    refresh();
})();
