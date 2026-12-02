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

        const color = canvas.dataset.sparklineColor || '#508064';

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
                        backgroundColor: '#d8a858',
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
                        backgroundColor: '#284034',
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
                            color: '#e5e7e2',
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
                        backgroundColor: ['#284034', '#507060', '#74ac90', '#b4d0ac', '#64746e'],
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
                        backgroundColor: ['#284034', '#508064', '#d8a858', '#587860', '#7ca088', '#284034', '#508064', '#d8a858'],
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
                            color: '#e5e7e2',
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

    Chart.defaults.color = '#5c665f';
    Chart.defaults.font.family = 'Figtree, ui-sans-serif, system-ui, sans-serif';

    initSparklines(rootElement);
    initBrandChart(data.brand);
    initCategoryChart(data.category);
    initOutgoingChart(data.outgoing);
};
