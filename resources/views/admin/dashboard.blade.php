@extends('layouts.app')
@section('title', 'Dashboard')

@push('styles')
<style>
    .dashboard-fill-card .card {
        height: 100%;
        display: flex;
        flex-direction: column;
    }

    .dashboard-fill-card .card-body {
        flex: 1 1 auto;
        display: flex;
        flex-direction: column;
        justify-content: center;
    }

    #asset-chart {
        position: relative;
        min-height: 240px;
        height: 100%;
    }

    #asset-chart canvas {
        width: 100% !important;
        height: 100% !important;
    }
</style>
@endpush

@section('content')
<div class="container">

    <livewire:release-notes />

    <div class="row g-4 align-items-stretch">
        {{-- Kolom Kiri: Karyawan (atas) & Asset (bawah) --}}
        <div class="col-md-6 d-flex flex-column gap-4">
            <div>
                @component('components.dashboard.karyawan')
                @endcomponent
            </div>

            <div class="flex-grow-1 d-flex flex-column dashboard-fill-card">
                @component('components.dashboard.asset')
                @endcomponent
            </div>
        </div>

        {{-- Kolom Kanan: Kendaraan (Pie) --}}
        <div class="col-md-6 d-flex flex-column dashboard-fill-card">
            <div class="h-100">
                @component('components.dashboard.kendaraan')
                @endcomponent
            </div>
        </div>
    </div>

    {{-- Bagian Live CCTV (MediaMTX WebRTC) --}}
    <div class="row g-4 mt-2">
        <div class="col-md-6">
            <div class="card shadow-sm">
                <div class="card-header fw-bold d-flex justify-content-between align-items-center">
                    <span>Live CCTV — Timur Gerbang</span>
                    <span class="badge bg-success-subtle text-success border border-success-subtle">BOFI 2</span>
                </div>
                <div class="card-body p-0">
                    <div class="ratio ratio-16x9">
                        <iframe
                            id="cctv-timur-gerbang"
                            src="http://localhost:8889/timur_gerbang/"
                            allow="autoplay; fullscreen"
                            style="border: 0; width: 100%; height: 100%;"
                            loading="eager"></iframe>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card shadow-sm">
                <div class="card-header fw-bold d-flex justify-content-between align-items-center">
                    <span>Live CCTV — Barat Gerbang</span>
                    <span class="badge bg-success-subtle text-success border border-success-subtle">BOFI 2</span>
                </div>
                <div class="card-body p-0">
                    <div class="ratio ratio-16x9">
                        <iframe
                            id="cctv-barat-gerbang"
                            src="http://localhost:8889/barat_gerbang/"
                            allow="autoplay; fullscreen"
                            style="border: 0; width: 100%; height: 100%;"
                            loading="eager"></iframe>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
    (function() {
        const serverData = @json($chartData ?? []);
        const labels = serverData.labels || [];
        const employeeData = serverData.employee || [];
        const vehicleData = serverData.vehicle || [];
        const assetData = serverData.asset || [];

        window.dashboardChartData = {
            labels,
            employeeData,
            vehicleData,
            assetData
        };

        window.initDashboardCharts = function() {
            if (typeof Chart === 'undefined') return;

            if (typeof window.renderKaryawanChart === 'function') {
                window.renderKaryawanChart(labels, employeeData);
            }
            if (typeof window.renderVehicleChart === 'function') {
                window.renderVehicleChart(labels, vehicleData);
            }
            if (typeof window.renderAssetChart === 'function') {
                window.renderAssetChart(labels, assetData);
            }
        };

        window.initDashboardCharts();
    })();

    document.addEventListener('DOMContentLoaded', function() {
        window.initDashboardCharts?.();
    });

    document.addEventListener('livewire:navigated', function() {
        window.initDashboardCharts?.();
    });
</script>
@endsection