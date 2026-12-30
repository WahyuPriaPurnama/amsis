let assetChartInstance = null;

function renderAssetChart(labels, data) {
    const ctx = document.getElementById('assetChartCanvas');
    if (!ctx) return; // Guard clause jika elemen tidak ditemukan

    const rawLabels = labels
        || window.dashboardChartData?.labels
        || window.assetLabels
        || [];

    const rawData = data
        || window.dashboardChartData?.assetData
        || window.assetData
        || [];

    const palette = [
        '#198754', // AMS
        '#0d6efd', // ELN1
        '#ffc107', // ELN2
        '#dc3545', // BOFI
        '#6f42c1', // HK
        '#20c997', // RMM
        '#fd7e14', // Plant 7
        '#6c757d', // Plant 8
        '#0dcaf0'  // Plant 9
    ];

    // Simpan hanya item dengan nilai > 0 agar label kosong/0 tidak tampil di sumbu Y
    const pairs = rawLabels
        .map((label, idx) => {
            const rawVal = rawData[idx];
            const numericVal = rawVal === null || rawVal === undefined || rawVal === ''
                ? 0
                : Number(rawVal);

            return {
                label,
                value: Number.isFinite(numericVal) ? numericVal : 0,
                color: palette[idx % palette.length]
            };
        })
        .filter((item) => item.value > 0);

    if (assetChartInstance) {
        assetChartInstance.destroy();
        assetChartInstance = null;
    }

    if (pairs.length === 0) {
        return;
    }

    assetChartInstance = new Chart(ctx.getContext('2d'), {
        type: 'bar',
        data: {
            labels: pairs.map((item) => item.label),
            datasets: [{
                label: 'Asset',
                data: pairs.map((item) => item.value),
                backgroundColor: pairs.map((item) => item.color),
                borderRadius: 4
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { enabled: true }
            },
            scales: {
                x: {
                    beginAtZero: true,
                    ticks: { precision: 0 }
                }
            }
        }
    });
}

window.renderAssetChart = renderAssetChart;

document.addEventListener('DOMContentLoaded', () => renderAssetChart());
document.addEventListener('livewire:navigated', () => renderAssetChart());