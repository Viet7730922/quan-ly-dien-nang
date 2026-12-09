const filters = document.getElementById('reportFilters');
const {colors: chartColors, withAlpha} = window.energyTheme;
window.energyTheme.updateCharts();
let reportChart;
let energyChart;
let lastPoints = [];
let lastInterval = 'daily';
const unitPriceVnd = Number(filters?.dataset?.price || 3000);

function formatPeriod(value, interval) {
    const normalized = value.length > 10 ? value.replace(' ', 'T') + 'Z' : value + 'T00:00:00';
    const date = new Date(normalized);
    if (interval === 'monthly') return date.toLocaleDateString('vi-VN', {month: '2-digit', year: 'numeric'});
    if (interval === 'daily') return date.toLocaleDateString('vi-VN');
    return date.toLocaleString('vi-VN', {day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit'});
}

async function loadReport() {
    const roomId = document.getElementById('reportRoom').value;
    const interval = document.getElementById('reportInterval').value;
    const from = document.getElementById('reportFrom').value;
    const to = document.getElementById('reportTo').value;
    const query = new URLSearchParams({interval, from, to});
    if (roomId) query.set('room_id', roomId);

    const response = await fetch('backend/api/get_power_data.php?' + query.toString(), {cache: 'no-store'});
    const payload = await response.json();
    const points = payload.data || [];
    lastPoints = points;
    lastInterval = interval;

    const energy = points.reduce((total, point) => total + Number(point.energy_kwh || 0), 0);
    const costVnd = energy * unitPriceVnd;
    const average = points.length ? points.reduce((total, point) => total + Number(point.avg_power_w || 0), 0) / points.length : 0;
    const peak = points.reduce((maximum, point) => Math.max(maximum, Number(point.max_power_w || 0)), 0);
    const samples = points.reduce((total, point) => total + Number(point.sample_count || 0), 0);

    document.getElementById('reportEnergy').textContent = energy.toLocaleString('vi-VN', {maximumFractionDigits: 2}) + ' kWh';
    document.getElementById('reportCost').textContent = Math.round(costVnd).toLocaleString('vi-VN') + ' đ';
    document.getElementById('reportAverage').textContent = (average / 1000).toLocaleString('vi-VN', {maximumFractionDigits: 2}) + ' kW';
    document.getElementById('reportPeak').textContent = (peak / 1000).toLocaleString('vi-VN', {maximumFractionDigits: 2}) + ' kW';
    document.getElementById('reportSamples').textContent = samples.toLocaleString('vi-VN') + ' mẫu';

    const tbody = document.getElementById('reportTableBody');
    if (tbody) {
        if (!points.length) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-secondary py-4">Không có dữ liệu trong khoảng thời gian đã chọn.</td></tr>';
        } else {
            tbody.innerHTML = points.map((point) => {
                const pEnergy = Number(point.energy_kwh || 0);
                const pCost = Math.round(pEnergy * unitPriceVnd);
                return `<tr>
                    <td>${formatPeriod(point.period_start, interval)}</td>
                    <td>${Number(point.avg_power_w || 0).toLocaleString('vi-VN', {maximumFractionDigits: 1})}</td>
                    <td>${Number(point.max_power_w || 0).toLocaleString('vi-VN', {maximumFractionDigits: 1})}</td>
                    <td>${pEnergy.toLocaleString('vi-VN', {maximumFractionDigits: 3})}</td>
                    <td>${pCost.toLocaleString('vi-VN')} đ</td>
                    <td>${Number(point.sample_count || 0).toLocaleString('vi-VN')}</td>
                </tr>`;
            }).join('');
        }
    }

    const labels = points.map((point) => formatPeriod(point.period_start, interval));
    reportChart?.destroy();
    reportChart = new Chart(document.getElementById('reportChart'), {
        type: 'line',
        data: {
            labels,
            datasets: [
                {
                    themeRole: 'energy',
                    themeFillOpacity: .1,
                    label: 'Công suất TB (kW)',
                    data: points.map((point) => Number(point.avg_power_w) / 1000),
                    borderColor: chartColors.energy,
                    backgroundColor: withAlpha(chartColors.energy, .1),
                    fill: true,
                    tension: .28,
                    pointRadius: points.length > 50 ? 0 : 2,
                    yAxisID: 'y'
                },
                {
                    themeRole: 'energy',
                    themeFillOpacity: .18,
                    label: 'Điện năng (kWh)',
                    data: points.map((point) => Number(point.energy_kwh)),
                    borderColor: chartColors.energy,
                    backgroundColor: withAlpha(chartColors.energy, .18),
                    type: 'bar',
                    yAxisID: 'energy'
                }
            ]
        },
        options: {
            maintainAspectRatio: false,
            interaction: {intersect: false, mode: 'index'},
            plugins: {legend: {labels: {color: chartColors.muted}}},
            scales: {
                x: {ticks: {color: chartColors.muted, maxTicksLimit: 12}, grid: {color: chartColors.border}},
                y: {position: 'left', ticks: {color: chartColors.muted}, grid: {color: chartColors.border}},
                energy: {position: 'right', ticks: {color: chartColors.energy}, grid: {display: false}}
            }
        }
    });

    energyChart?.destroy();
    energyChart = new Chart(document.getElementById('energyChart'), {
        type: 'doughnut',
        data: {
            labels: labels.slice(-8),
            datasets: [{
                themeRole: 'distribution',
                data: points.slice(-8).map((point) => Number(point.energy_kwh)),
                backgroundColor: window.energyTheme.distributionColors(),
                borderColor: chartColors.panel,
                borderWidth: 3
            }]
        },
        options: {
            maintainAspectRatio: false,
            plugins: {legend: {position: 'bottom', labels: {color: chartColors.muted, boxWidth: 12}}}
        }
    });
}

document.getElementById('exportCsvBtn')?.addEventListener('click', () => {
    if (!lastPoints.length) return;
    const header = ['Thoi gian', 'Cong suat TB (W)', 'Cong suat cuc dai (W)', 'Dien nang (kWh)', 'Chi phi uoc tinh (VND)', 'So mau'];
    const rows = lastPoints.map((point) => {
        const pEnergy = Number(point.energy_kwh || 0);
        return [
            `"${formatPeriod(point.period_start, lastInterval)}"`,
            Number(point.avg_power_w || 0).toFixed(2),
            Number(point.max_power_w || 0).toFixed(2),
            pEnergy.toFixed(4),
            Math.round(pEnergy * unitPriceVnd),
            Number(point.sample_count || 0)
        ].join(',');
    });
    const csv = '\uFEFF' + [header.join(','), ...rows].join('\r\n');
    const blob = new Blob([csv], {type: 'text/csv;charset=utf-8;'});
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `bao-cao-dien-nang-${lastInterval}.csv`;
    link.click();
    URL.revokeObjectURL(url);
});

filters.addEventListener('submit', (event) => {
    event.preventDefault();
    loadReport().catch(console.error);
});

loadReport().catch(console.error);
