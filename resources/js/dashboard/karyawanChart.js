let karyawanChartInstance = null;

function renderKaryawanChart(labels, data) {
    const ctx = document.getElementById('chartCanvas');
    if (!ctx) return; // Guard clause jika elemen tidak ditemukan

    // 1. Ambil data dari parameter, jika kosong ambil fallback dari window object
    const rawLabels = labels || window.dashboardChartData?.labels || window.employeeLabels || [];
    const rawData = data || window.dashboardChartData?.employeeData || window.employeeData || [];

    const palette = [
        '#198754', // AMS
        '#0d6efd', // ELN1
        '#ffc107', // ELN2
        '#dc3545', // BOFI
        '#6f42c1', // HK
        '#20c997', // RMM
        '#fd7e14', // Orange (Plant 7)
        '#6c757d', // Abu-abu (Plant 8)
        '#0dcaf0'  // Plant 9
    ];

    // 2. Simpan hanya item dengan nilai > 0 agar label kosong/0 tidak tampil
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

    // 3. Destroy instance chart lama jika sudah ada (mencegah error canvas SPA)
    if (karyawanChartInstance) {
        karyawanChartInstance.destroy();
        karyawanChartInstance = null;
    }

    if (pairs.length === 0) {
        return;
    }

    // 4. Buat chart baru
    karyawanChartInstance = new Chart(ctx.getContext('2d'), {
        type: 'bar',
        data: {
            labels: pairs.map((item) => item.label),
            datasets: [{
                label: 'Karyawan',
                data: pairs.map((item) => item.value),
                backgroundColor: pairs.map((item) => item.color),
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

window.renderKaryawanChart = renderKaryawanChart;

// Pemicu Fallback (Jika file JS dipanggil secara terpisah)
document.addEventListener('DOMContentLoaded', () => renderKaryawanChart());
document.addEventListener('livewire:navigated', () => renderKaryawanChart());