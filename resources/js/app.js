import './bootstrap';
import { initDashboardCharts } from './dashboard-charts';
import { initRolePermissionMatrix } from './role-permission-matrix';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.start();

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        initDashboardCharts();
        initRolePermissionMatrix();
    });
} else {
    initDashboardCharts();
    initRolePermissionMatrix();
}
