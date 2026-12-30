let vehicleChartInstance = null;

function renderVehicleChart(labels, data) {
    const canvas = document.getElementById('vehicleCanvas');
    if (!canvas) return;

    const rawLabels = labels || window.dashboardChartData?.labels || window.vehicleLabels || [];
    const rawData = data || window.dashboardChartData?.vehicleData || window.vehicleData || [];

    const palette = [
        '#6c757d',
        '#6610f2',
        '#fd7e14',
        '#198754',
        '#0dcaf0',
        '#d63384',
        '#20c997',
        '#ffc107',
        '#0d6efd'
    ];

    // Ambil hanya item yang punya nilai > 0 agar label kosong/0 tidak ikut tampil
    const pairs = rawLabels
        .map((label, idx) => ({
            label,
            value: Number(rawData[idx]) || 0,
            color: palette[idx % palette.length]
        }))
        .filter((item) => item.value > 0);

    if (vehicleChartInstance) {
        vehicleChartInstance.destroy();
        vehicleChartInstance = null;
    }

    // Jika tidak ada data sama sekali, jangan tampilkan chart/label
    if (pairs.length === 0) {
        return;
    }

    const vehicleCtx = canvas.getContext('2d');
    vehicleChartInstance = new Chart(vehicleCtx, {
        type: 'pie',
        data: {
            labels: pairs.map((item) => item.label),
            datasets: [{
                label: 'Kendaraan',
                data: pairs.map((item) => item.value),
                backgroundColor: pairs.map((item) => item.color),
                borderColor: '#ffffff',
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    display: true,
                    position: 'bottom'
                },
                tooltip: {
                    enabled: true
                }
            }
        }
    });
}

window.renderVehicleChart = renderVehicleChart;

document.addEventListener('DOMContentLoaded', () => renderVehicleChart());
document.addEventListener('livewire:navigated', () => renderVehicleChart());