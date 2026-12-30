@component('components.card')
    @slot('header')
        Asset
    @endslot

    <div id="asset-chart" class="mt-3">
        <canvas id="assetChartCanvas"></canvas>
    </div>
@endcomponent