import Chart from 'chart.js/auto';

let dashboardCharts = [];

const parseValues = (rawValues = '') =>
    rawValues
        .split(',')
        .map((value) => Number(value.trim()))
        .filter((value) => Number.isFinite(value));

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

const initSparklines = (rootElement) => {
    const sparklineCanvases = rootElement.querySelectorAll('.dashboard-sparkline');

    sparklineCanvases.forEach((canvas) => {
        const values = parseValues(canvas.dataset.sparklineValues);
        if (values.length < 2) {
            return;
        }

        const color = canvas.dataset.sparklineColor || '#10b981';

        registerChart(
            new Chart(canvas, {
                type: 'line',
                data: {
                    labels: values.map((_, index) => `P${index + 1}`),
                    datasets: [
                        {
                            data: values,
                            borderColor: color,
                            borderWidth: 2,
                            fill: false,
                            tension: 0.42,
                            pointRadius: 0,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false,
                        },
                        tooltip: {
                            enabled: false,
                        },
                    },
                    scales: {
                        x: {
                            display: false,
                        },
                        y: {
                            display: false,
                        },
                    },
                    elements: {
                        line: {
                            capBezierPoints: true,
                        },
                    },
                },
            }),
        );
    });
};

const initBrandChart = (config = {}) => {
    const canvas = document.getElementById('dashboard-brand-chart');
    const labels = Array.isArray(config.labels) ? config.labels : [];
    const values = Array.isArray(config.values) ? config.values : [];

    if (!canvas || labels.length === 0 || values.length === 0) {
        return;
    }

    registerChart(
        new Chart(canvas, {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    {
                        label: 'Total Barang Masuk',
                        data: values,
                        backgroundColor: '#f59e0b',
                        borderRadius: 6,
                        borderSkipped: false,
                        maxBarThickness: 34,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false,
                    },
                    tooltip: {
                        backgroundColor: '#0f172a',
                    },
                },
                scales: {
                    x: {
                        grid: {
                            display: false,
                        },
                    },
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 10,
                        },
                        grid: {
                            color: '#e2e8f0',
                        },
                    },
                },
            },
        }),
    );
};

const initCategoryChart = (config = {}) => {
    const canvas = document.getElementById('dashboard-category-chart');
    const labels = Array.isArray(config.labels) ? config.labels : [];
    const values = Array.isArray(config.values) ? config.values : [];

    if (!canvas || labels.length === 0 || values.length === 0) {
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
                        backgroundColor: ['#4f8ee9', '#ef4444', '#f59e0b', '#22c55e', '#9333ea'],
                        borderWidth: 0,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '68%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            usePointStyle: true,
                            pointStyle: 'circle',
                            boxWidth: 8,
                            boxHeight: 8,
                        },
                    },
                },
            },
        }),
    );
};

const initOutgoingChart = (config = {}) => {
    const canvas = document.getElementById('dashboard-outgoing-chart');
    const labels = Array.isArray(config.labels) ? config.labels : [];
    const values = Array.isArray(config.values) ? config.values : [];

    if (!canvas || labels.length === 0 || values.length === 0) {
        return;
    }

    registerChart(
        new Chart(canvas, {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    {
                        label: 'Total Barang Keluar',
                        data: values,
                        backgroundColor: '#7c3aed',
                        borderRadius: 999,
                        borderSkipped: false,
                        barThickness: 8,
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
                        callbacks: {
                            label: (context) => `${context.raw}`,
                        },
                    },
                },
                scales: {
                    x: {
                        min: 0,
                        grid: {
                            color: '#e2e8f0',
                        },
                        ticks: {
                            precision: 0,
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

    Chart.defaults.color = '#64748b';
    Chart.defaults.font.family = 'Figtree, ui-sans-serif, system-ui, sans-serif';

    initSparklines(rootElement);
    initBrandChart(data.brand);
    initCategoryChart(data.category);
    initOutgoingChart(data.outgoing);
};
