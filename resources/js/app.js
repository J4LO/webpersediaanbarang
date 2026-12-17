import { reportFilters } from './report-filters';
import { initFifoPreview } from './fifo-preview';
import { initBusinessDates } from './business-date';
import './bootstrap';
import { initDashboardCharts } from './dashboard-charts';
import { initRolePermissionMatrix } from './role-permission-matrix';

import Alpine from 'alpinejs';

window.Alpine = Alpine;
Alpine.data('reportFilters', reportFilters);

Alpine.start();

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        initBusinessDates();
        initFifoPreview();
        initDashboardCharts();
        initRolePermissionMatrix();
    });
} else {
    initBusinessDates();
    initFifoPreview();
    initDashboardCharts();
    initRolePermissionMatrix();
}
