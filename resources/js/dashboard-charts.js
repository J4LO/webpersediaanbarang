import Chart from 'chart.js/auto';

let dashboardCharts = [];

const registerChart = (chart) => {
    dashboardCharts.push(chart);
    return chart;
};

const destroyCharts = () => {
    dashboardCharts.forEach((chart) => chart.destroy());
    dashboardCharts = [];
};

const parseDashboardData = () => {
    const element = document.getElementById('dashboard-charts-data');
    if (!element) {
        return {};
    }

    try {
        const parsed = JSON.parse(element.textContent || '{}');
        return typeof parsed === 'object' && parsed !== null ? parsed : {};
    } catch {
        return {};
    }
};

const donutCenterPlugin = (totalCount) => ({
    id: 'donutCenterText',
    beforeDraw(chart) {
        const { ctx, chartArea } = chart;
        if (!chartArea) {
            return;
        }

        const centerX = (chartArea.left + chartArea.right) / 2;
        const centerY = (chartArea.top + chartArea.bottom) / 2;

        ctx.save();
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';

        ctx.font = '700 26px Figtree, ui-sans-serif, system-ui, sans-serif';
        ctx.fillStyle = '#0f172a';
        ctx.fillText(Number(totalCount || 0).toLocaleString('id-ID'), centerX, centerY - 8);

        ctx.font = '500 11px Figtree, ui-sans-serif, system-ui, sans-serif';
        ctx.fillStyle = '#64748b';
        ctx.fillText('Jenis Barang', centerX, centerY + 14);
        ctx.restore();
    },
});

const initTrendChart = (config = {}) => {
    const canvas = document.getElementById('dashboard-trend-chart');
    const labels = Array.isArray(config.labels) ? config.labels : [];
    const tooltips = Array.isArray(config.tooltips) ? config.tooltips : [];
    const incoming = Array.isArray(config.incoming) ? config.incoming : [];
    const outgoing = Array.isArray(config.outgoing) ? config.outgoing : [];

    if (!canvas || labels.length === 0) {
        return;
    }

    registerChart(
        new Chart(canvas, {
            type: 'line',
            data: {
                labels,
                datasets: [
                    {
                        label: 'Barang Masuk',
                        data: incoming,
                        borderColor: '#284034',
                        backgroundColor: 'rgba(40, 64, 52, 0.08)',
                        borderWidth: 2,
                        pointRadius: labels.length <= 15 ? 3 : 1.5,
                        pointHoverRadius: 5,
                        pointBackgroundColor: '#284034',
                        tension: 0,
                        fill: true,
                    },
                    {
                        label: 'Barang Keluar',
                        data: outgoing,
                        borderColor: '#d8a858',
                        backgroundColor: 'rgba(216, 168, 88, 0.10)',
                        borderWidth: 2,
                        pointRadius: labels.length <= 15 ? 3 : 1.5,
                        pointHoverRadius: 5,
                        pointBackgroundColor: '#d8a858',
                        tension: 0,
                        fill: true,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: 'index',
                    intersect: false,
                },
                plugins: {
                    legend: {
                        display: false,
                    },
                    tooltip: {
                        backgroundColor: '#1f3329',
                        padding: 10,
                        callbacks: {
                            title: (items) => {
                                const idx = items[0]?.dataIndex ?? 0;
                                return tooltips[idx] || labels[idx] || '';
                            },
                            label: (context) => {
                                const val = Number(context.raw || 0).toLocaleString('id-ID');
                                return `${context.dataset.label}: ${val} unit`;
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        grid: {
                            display: false,
                        },
                        ticks: {
                            maxRotation: 0,
                            autoSkip: true,
                            maxTicksLimit: 8,
                        },
                    },
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0,
                            maxTicksLimit: 6,
                            callback: (value) => Number(value).toLocaleString('id-ID'),
                        },
                        grid: {
                            color: '#eef0ec',
                        },
                    },
                },
            },
        }),
    );
};

const initConditionChart = (config = {}) => {
    const canvas = document.getElementById('dashboard-condition-chart');
    const labels = Array.isArray(config.labels) ? config.labels : [];
    const values = Array.isArray(config.values) ? config.values : [];
    const colors = Array.isArray(config.colors) ? config.colors : ['#16A34A', '#EAB308', '#DC2626', '#94A3B8'];
    const urls = Array.isArray(config.urls) ? config.urls : [];
    const percents = Array.isArray(config.percents) ? config.percents : [];
    const total = Number(config.total || 0);

    if (!canvas || labels.length === 0 || total <= 0) {
        return;
    }

    registerChart(
        new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels,
                datasets: [
                    {
                        data: values,
                        backgroundColor: colors,
                        borderWidth: 2,
                        borderColor: '#ffffff',
                        hoverOffset: 4,
                    },
                ],
            },
            plugins: [donutCenterPlugin(total)],
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '68%',
                onHover: (event, elements) => {
                    const target = event?.native?.target;
                    if (!target) return;
                    const idx = elements[0]?.index;
                    target.style.cursor = idx !== undefined && urls[idx] ? 'pointer' : 'default';
                },
                onClick: (_event, elements) => {
                    const idx = elements[0]?.index;
                    if (idx !== undefined && urls[idx]) {
                        window.location.href = urls[idx];
                    }
                },
                plugins: {
                    legend: {
                        display: false,
                    },
                    tooltip: {
                        backgroundColor: '#1f3329',
                        padding: 10,
                        callbacks: {
                            label: (context) => {
                                const count = Number(context.raw || 0).toLocaleString('id-ID');
                                const pct = Number(percents[context.dataIndex] ?? 0).toLocaleString('id-ID');
                                return `${context.label}: ${count} barang (${pct}%)`;
                            },
                        },
                    },
                },
            },
        }),
    );
};

const initAgingChart = (config = {}) => {
    const canvas = document.getElementById('dashboard-aging-chart');
    const labels = Array.isArray(config.labels) ? config.labels : [];
    const values = Array.isArray(config.values) ? config.values : [];
    const colors = Array.isArray(config.colors) ? config.colors : ['#284034', '#508064', '#EAB308', '#EA580C'];
    const batches = Array.isArray(config.batches) ? config.batches : [];

    if (!canvas || labels.length === 0) {
        return;
    }

    registerChart(
        new Chart(canvas, {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    {
                        label: 'Sisa Stok (unit)',
                        data: values,
                        backgroundColor: colors,
                        borderRadius: 6,
                        borderSkipped: false,
                        barThickness: 20,
                    },
                ],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false,
                    },
                    tooltip: {
                        backgroundColor: '#1f3329',
                        padding: 10,
                        callbacks: {
                            label: (context) => {
                                const qty = Number(context.raw || 0).toLocaleString('id-ID');
                                const batchCount = Number(batches[context.dataIndex] ?? 0).toLocaleString('id-ID');
                                return `Stok: ${qty} unit (${batchCount} batch)`;
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0,
                            maxTicksLimit: 6,
                            callback: (value) => Number(value).toLocaleString('id-ID'),
                        },
                        grid: {
                            color: '#eef0ec',
                        },
                    },
                    y: {
                        grid: {
                            display: false,
                        },
                    },
                },
            },
        }),
    );
};

export const initDashboardCharts = () => {
    const rootElement = document.querySelector('[data-dashboard-root]');
    if (!rootElement) {
        return;
    }

    const data = parseDashboardData();

    destroyCharts();

    Chart.defaults.color = '#5c665f';
    Chart.defaults.font.family = 'Figtree, ui-sans-serif, system-ui, sans-serif';

    initTrendChart(data.trend);
    initConditionChart(data.condition);
    initAgingChart(data.aging);
};
