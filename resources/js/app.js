import './bootstrap';
import * as bootstrap from 'bootstrap';
import Chart from 'chart.js/auto';
import { autocompleteField } from './components/autocompleteField';

window.Chart = Chart;

import './dashboard/karyawanChart.js';
import './dashboard/kendaraanChart.js';
import './dashboard/seamer-monitor.js';
import './dashboard/assetChart.js';

window.autocompleteField = autocompleteField;

document.addEventListener('alpine:init', () => {
    window.Alpine.data('autocompleteField', autocompleteField);
});

document.addEventListener('DOMContentLoaded', function () {
    const tooltipTriggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]');
    [...tooltipTriggerList].map(el => new bootstrap.Tooltip(el));

    const popoverTriggerList = document.querySelectorAll('[data-bs-toggle="popover"]');
    [...popoverTriggerList].map(el => new bootstrap.Popover(el));

    const importBtn = document.getElementById('importButton');
    if (importBtn) {
        new bootstrap.Tooltip(importBtn);
    }
});