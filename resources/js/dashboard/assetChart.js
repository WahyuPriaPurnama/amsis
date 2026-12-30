let assetChartInstance = null;

function renderAssetChart(labels, data) {
    const ctx = document.getElementById('assetChartCanvas');
    if (!ctx) return; // Guard clause jika elemen tidak ditemukan

    const chartLabels = labels
        || window.dashboardChartData?.labels
        || window.assetLabels
        || [];

    const chartData = data
        || window.dashboardChartData?.assetData
        || window.assetData
        || [];

    if (assetChartInstance) {
        assetChartInstance.destroy();
    }

    assetChartInstance = new Chart(ctx.getContext('2d'), {
        type: 'bar',
        data: {
            labels: chartLabels,
            datasets: [{
                label: 'Asset',
                data: chartData,
                backgroundColor: [
                    '#198754', // AMS
                    '#0d6efd', // ELN1
                    '#ffc107', // ELN2
                    '#dc3545', // BOFI
                    '#6f42c1', // HK
                    '#20c997', // RMM
                    '#fd7e14', // Plant 7
                    '#6c757d'  // Plant 8
                ],
                borderRadius: 4
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { display: false },
                tooltip: { enabled: true }
            },
            scales: {
                y: {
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